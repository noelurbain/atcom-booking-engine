<?php
/**
 * What our team does to a booking from Control: give a ride to another provider (handed back, or any
 * reason), decide a reported no-show, unlock a service code after too many wrong tries, refund part or all
 * of the payment (cancelling it when it is all), and send the confirmation again.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Ops {

	/** Old providers of rides moved in one go, so each gets one email. */
	private static array $moved_from = array();

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function now(): string {
		return current_time( 'mysql', true );
	}

	private static function booking( string $number ) {
		$b = ATC_Checkout::find( $number );
		return $b ?: new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
	}

	private static function leg_of( array $b, int $leg_id ): ?array {
		foreach ( $b['legs'] as $l ) {
			if ( (int) $l['id'] === $leg_id ) {
				return $l;
			}
		}
		return null;
	}

	/* ---------- Change provider ---------- */

	/**
	 * Who else can do this ride: live services at the same airport serving the ride's zone, with what that
	 * provider gets for it (their one-way price, or half their round-trip price on a round trip).
	 */
	public static function candidates( array $b, array $leg ): array {
		global $wpdb;
		$zone = (int) $leg['zone_id'];
		$air  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT airport_id FROM ' . self::t( 'services' ) . ' WHERE id = %d', (int) $leg['service_id'] ) );
		if ( ! $air && $zone ) {
			$air = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT airport_id FROM ' . self::t( 'zones' ) . ' WHERE id = %d', $zone ) );
		}
		if ( ! $air ) {
			return array();
		}
		$round = 'round_trip' === $b['trip_type'];
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id service_id, s.party_id, p.name provider, v.name vehicle, s.max_passengers, pr.provider_cents, pr.retail_cents
				FROM ' . self::t( 'services' ) . ' s
				JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.type = 'provider' AND p.status IN ('live','approved','pending')
				JOIN " . self::t( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id
				LEFT JOIN ' . self::t( 'service_zones' ) . ' sz ON sz.service_id = s.id AND sz.zone_id = %d
				LEFT JOIN ' . self::t( 'prices' ) . ' pr ON pr.service_id = s.id AND pr.zone_id = %d AND pr.direction = %s AND pr.valid_from IS NULL
				WHERE s.airport_id = %d AND s.status IN (\'live\',\'draft\') AND s.max_passengers >= %d
				ORDER BY (sz.zone_id IS NULL), v.sort, pr.provider_cents',
				$zone,
				$zone,
				$round ? 'round_trip' : 'one_way',
				$air,
				(int) $b['adults'] + (int) $b['children']
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $r ) {
			$amount = null === $r['provider_cents'] ? null : (int) $r['provider_cents'];
			if ( null !== $amount && $round ) {
				$amount = intdiv( $amount, 2 );
			}
			$out[] = array(
				'service_id' => (int) $r['service_id'],
				'party_id'   => (int) $r['party_id'],
				'label'      => $r['provider'] . ' · ' . $r['vehicle'] . ' (up to ' . (int) $r['max_passengers'] . ')',
				'suggested'  => $amount,
				'retail'     => null === $r['retail_cents'] ? null : ( $round ? intdiv( (int) $r['retail_cents'], 2 ) : (int) $r['retail_cents'] ),
				'current'    => (int) $r['service_id'] === (int) $leg['service_id'] && (int) $r['party_id'] === (int) $leg['party_id'],
			);
		}
		return $out;
	}

	/** An old-site ride given to a provider here: it has a provider line in our ledger, so we pay it. */
	public static function paid_here( int $leg_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t( 'ledger' ) . " WHERE leg_id = %d AND role = 'provider' AND status <> 'cancelled' LIMIT 1", $leg_id ) ); // phpcs:ignore
	}

	public static function paid_here_booking( int $booking_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t( 'ledger' ) . " WHERE booking_id = %d AND role = 'provider' AND status <> 'cancelled' LIMIT 1", $booking_id ) ); // phpcs:ignore
	}

	/**
	 * Give several rides of one booking (e.g. both ways of a round trip) to the same provider in one go,
	 * so each provider gets one email with the right total instead of one per ride.
	 */
	public static function reassign_many( string $number, array $leg_ids, int $service_id, int $amount_cents, bool $tell ) {
		$leg_ids = array_values( array_unique( array_filter( array_map( 'intval', $leg_ids ) ) ) );
		if ( count( $leg_ids ) < 2 ) {
			return self::reassign( $number, (int) ( $leg_ids[0] ?? 0 ), $service_id, $amount_cents, $tell );
		}
		$out = null;
		foreach ( $leg_ids as $i => $leg ) {
			$out = self::reassign( $number, $leg, $service_id, $amount_cents, $tell, count( $leg_ids ) - 1 === $i );
			if ( is_wp_error( $out ) ) {
				return $out;
			}
		}
		return $out;
	}

	public static function reassign( string $number, int $leg_id, int $service_id, int $amount_cents, bool $tell, bool $mail = true ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$leg = self::leg_of( $b, $leg_id );
		if ( ! $leg ) {
			return new WP_Error( 'atc_not_found', 'Ride not found.', array( 'status' => 404 ) );
		}
		if ( 'confirmed' !== $b['status'] || ! in_array( $leg['status'], array( 'new', 'accepted', 'released' ), true ) ) {
			return new WP_Error( 'atc_closed', 'Only open rides of a paid booking can change provider.', array( 'status' => 409 ) );
		}
		if ( ! empty( $b['snap']['legacy'] ) && ( ! $leg['pickup_at'] || strtotime( $leg['pickup_at'] . ' UTC' ) <= time() ) ) {
			return new WP_Error( 'atc_closed', 'This old-site ride is already past.', array( 'status' => 409 ) );
		}
		$svc = $wpdb->get_row( $wpdb->prepare( 'SELECT id, party_id FROM ' . self::t( 'services' ) . ' WHERE id = %d', $service_id ), ARRAY_A );
		if ( ! $svc ) {
			return new WP_Error( 'atc_service', 'Pick a provider from the list.', array( 'status' => 400 ) );
		}
		if ( $amount_cents < 0 || $amount_cents > (int) $leg['retail_cents'] * 3 ) {
			return new WP_Error( 'atc_amount', 'Check the amount the provider gets.', array( 'status' => 400 ) );
		}
		$old = (int) $leg['party_id'];
		$new = (int) $svc['party_id'];
		if ( ATC_Estimates::is( $new ) ) {
			return new WP_Error( 'atc_service', 'Give the ride to a real provider.', array( 'status' => 400 ) );
		}
		// Estimated price: the card is only held. Giving the ride to a real provider charges it first.
		if ( ATC_Estimates::is( $old ) && ATC_Estimates::on_hold( $b ) ) {
			$cap = ATC_Estimates::capture( $b );
			if ( is_wp_error( $cap ) ) {
				return $cap;
			}
		}
		$wpdb->update(
			self::t( 'booking_legs' ),
			array( 'party_id' => $new, 'service_id' => $service_id, 'provider_cents' => $amount_cents, 'status' => 'new', 'acknowledged_at' => null, 'driver_id' => null, 'vehicle_id' => null ),
			array( 'id' => $leg_id )
		);
		// Money: the old provider's line goes, a new one comes.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'ledger' ) . " SET status = 'cancelled', note = 'Ride given to another provider', updated_at = %s WHERE leg_id = %d AND role = 'provider' AND status = 'pending'", self::now(), $leg_id ) ); // phpcs:ignore
		$month = $leg['pickup_at'] ? substr( $leg['pickup_at'], 0, 7 ) : null;
		$wpdb->insert( self::t( 'ledger' ), array( 'booking_id' => (int) $b['id'], 'leg_id' => $leg_id, 'party_id' => $new, 'role' => 'provider', 'amount_cents' => $amount_cents, 'currency' => 'USD', 'status' => 'pending', 'service_month' => $month, 'created_at' => self::now(), 'updated_at' => self::now() ) );
		self::rebalance_platform( (int) $b['id'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'provider_changed', array( 'leg' => $leg_id, 'from' => $old, 'to' => $new, 'amount' => $amount_cents, 'from_cents' => (int) $leg['provider_cents'], 'driver_assigned' => ! empty( $leg['driver_id'] ) ) );
		if ( ! $mail ) {
			// Several rides move together: the emails go once, after the last one (old providers kept for that).
			self::$moved_from[] = array( $old, $leg['status'] );
			return ATC_Bookings::get( $number );
		}
		$b    = ATC_Checkout::find( '', (int) $b['id'] );
		$from = array_merge( self::$moved_from, array( array( $old, $leg['status'] ) ) );
		self::$moved_from = array();
		$told = array();
		foreach ( $from as [ $was, $status ] ) {
			if ( $was && $was !== $new && 'released' !== $status && ! isset( $told[ $was ] ) ) {
				ATC_Mail::provider_removed( $b, $was );
				$told[ $was ] = true;
			}
		}
		ATC_Mail::provider_new( $b );
		$from_estimate = (bool) array_filter( $from, static fn( $f ) => ATC_Estimates::is( (int) $f[0] ) );
		if ( $from_estimate ) {
			// Booked at an estimated price: now it's a real booking, so the traveler gets the full confirmation.
			ATC_Mail::booking_confirmed( (int) $b['id'], true );
			ATC_Quotes::close_for_booking( (string) $b['number'], 'won' );
		} elseif ( $tell ) {
			ATC_Mail::traveler_provider_changed( $b );
		}
		return ATC_Bookings::get( $number );
	}

	/** Our share = what the traveler paid, minus refunds, minus what the providers get. */
	public static function rebalance_platform( int $booking_id ): void {
		global $wpdb;
		$l       = self::t( 'ledger' );
		$b       = ATC_Checkout::find( '', $booking_id );
		$paid    = (int) $b['total_cents'] - (int) ( $b['snap']['refunded'] ?? 0 );
		$prov    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount_cents),0) FROM {$l} WHERE booking_id = %d AND role = 'provider' AND status NOT IN ('cancelled')", $booking_id ) ); // phpcs:ignore
		$current = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$l} WHERE booking_id = %d AND role = 'platform' AND status NOT IN ('cancelled') ORDER BY id DESC LIMIT 1", $booking_id ), ARRAY_A ); // phpcs:ignore
		$aff     = ATC_Affiliates::rebalance( $b, $paid );
		if ( $current ) {
			$wpdb->update( $l, array( 'amount_cents' => $paid - $prov - $aff, 'updated_at' => self::now() ), array( 'id' => (int) $current['id'] ) );
		}
	}

	/* ---------- No-show ---------- */

	/** Pay the provider for the no-show, or don't (the ride then counts as not done). */
	public static function no_show_decision( string $number, int $leg_id, bool $pay, string $note ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$leg = self::leg_of( $b, $leg_id );
		if ( ! $leg || 'no_show' !== $leg['status'] ) {
			return new WP_Error( 'atc_noshow', 'This ride has no no-show to decide.', array( 'status' => 409 ) );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'ledger' ) . ' SET status = %s, note = %s, updated_at = %s WHERE leg_id = %d AND role = \'provider\' AND status = \'pending\'', $pay ? 'earned' : 'cancelled', $pay ? 'No-show accepted' : 'No-show rejected', self::now(), $leg_id ) ); // phpcs:ignore
		$wpdb->update( self::t( 'booking_legs' ), array( 'completed_how' => $pay ? 'no_show_paid' : 'no_show_rejected' ), array( 'id' => $leg_id ) );
		self::rebalance_platform( (int) $b['id'] );
		ATC_Install::log( 'booking', (int) $b['id'], $pay ? 'no_show_accepted' : 'no_show_rejected', array( 'leg' => $leg_id, 'note' => mb_substr( sanitize_textarea_field( $note ), 0, 500 ) ) );
		return ATC_Bookings::get( $number );
	}

	/* ---------- Service code ---------- */

	public static function unlock_code( string $number ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$wpdb->update( self::t( 'bookings' ), array( 'service_code_attempts' => 0 ), array( 'id' => (int) $b['id'] ) );
		ATC_Install::log( 'booking', (int) $b['id'], 'code_unlocked' );
		return ATC_Bookings::get( $number );
	}

	/* ---------- Refund / cancel ---------- */

	/**
	 * Refund some or all of what the traveler paid. All of it (or $cancel) also cancels the booking:
	 * rides cancelled, provider money cancelled, emails to traveler and provider.
	 */
	/**
	 * Control: cancel a booking that was never paid (status "held", no payment). Nobody is emailed unless notify is set;
	 * a quote it came from is closed. Paid bookings must use refund instead.
	 */
	public static function cancel_unpaid( string $number, string $reason, bool $notify ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		if ( 'held' !== $b['status'] || ! empty( $b['stripe_payment_intent'] ) || ATC_Estimates::on_hold( $b ) ) {
			return new WP_Error( 'atc_cancel', 'Only unpaid bookings (status held, no payment or card hold) can be cancelled here. For paid bookings use refund with cancel.', array( 'status' => 409 ) );
		}
		$t = ATC_Schema::table( 'bookings' );
		$wpdb->update( $t, array( 'status' => 'cancelled', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $b['id'], 'status' => 'held' ) );
		$wpdb->update( ATC_Schema::table( 'booking_legs' ), array( 'status' => 'cancelled' ), array( 'booking_id' => (int) $b['id'] ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ATC_Schema::table( 'ledger' ) . " SET status = 'cancelled' WHERE booking_id = %d AND status = 'pending'", (int) $b['id'] ) ); // phpcs:ignore
		$snap                  = (array) ( $b['snap'] ?? array() );
		$snap['cancel_reason'] = $reason ?: 'Never paid';
		$snap['cancel_note']   = 'Cancelled unpaid by our team';
		ATC_Checkout::snapshot( (int) $b['id'], $snap );
		// The request it was made from (quotes keep "booking":"{number}" in their snapshot).
		$qt    = ATC_Schema::table( 'quotes' );
		$quote = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$qt} WHERE snapshot LIKE %s ORDER BY id DESC LIMIT 1", '%"booking":"' . $wpdb->esc_like( $number ) . '"%' ) ); // phpcs:ignore
		if ( $quote ) {
			$wpdb->update( $qt, array( 'status' => 'closed', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $quote ) );
		}
		ATC_Bookings::add_note( $number, 'Cancelled unpaid by our team' . ( $reason ? ': ' . $reason : '' ) . '. ' . ( $notify ? 'Traveler emailed.' : 'No email sent.' ) );
		ATC_Install::log( 'booking', (int) $b['id'], 'cancelled_unpaid', array( 'why' => $reason, 'notify' => $notify, 'quote' => $quote ) );
		if ( $notify ) {
			ATC_Mail::booking_cancelled( ATC_Checkout::find( '', (int) $b['id'] ), 0 );
		}
		return array( 'cancelled' => true, 'booking' => $number, 'quote_closed' => $quote ?: null, 'emailed' => $notify );
	}

	/**
	 * The provider did not do the ride (provider no-show, nobody came): its payout line for that ride is cancelled,
	 * whether still pending, earned or on hold, as long as it is not in a payout yet. The ride is stamped
	 * provider_no_show so completing it later (auto-complete, code, team) never makes a new line earn.
	 * Noel, 18 Dec 2026: "We don't pay providers no-shows."
	 */
	public static function void_provider_line( string $number, int $leg_id, string $reason ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$leg = self::leg_of( $b, $leg_id );
		if ( ! $leg ) {
			return new WP_Error( 'atc_not_found', 'Ride not found on this booking.', array( 'status' => 404 ) );
		}
		$l      = self::t( 'ledger' );
		$in_pay = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$l} WHERE leg_id = %d AND role = 'provider' AND payout_id IS NOT NULL AND status <> 'cancelled'", $leg_id ) ); // phpcs:ignore
		if ( $in_pay ) {
			return new WP_Error( 'atc_payout', 'This ride is already in an approved or paid payout. Take it off the provider\'s next payout by hand.', array( 'status' => 409 ) );
		}
		$reason = mb_substr( trim( sanitize_text_field( $reason ) ), 0, 180 ) ?: 'Provider no-show: not paid';
		$n      = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$l} SET status = 'cancelled', note = %s, updated_at = %s WHERE leg_id = %d AND role = 'provider' AND payout_id IS NULL AND status IN ('pending','earned','on_hold')", $reason, self::now(), $leg_id ) ); // phpcs:ignore
		$wpdb->update( self::t( 'booking_legs' ), array( 'completed_how' => 'provider_no_show' ), array( 'id' => $leg_id ) );
		self::rebalance_platform( (int) $b['id'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'provider_line_voided', array( 'leg' => $leg_id, 'lines' => $n, 'reason' => $reason, 'by' => get_current_user_id() ) );
		ATC_Bookings::add_note( $number, 'Provider payout cancelled for ride ' . $leg_id . ' (' . $n . ' line' . ( 1 === $n ? '' : 's' ) . '): ' . $reason );
		return array( 'ok' => true, 'leg' => $leg_id, 'lines_cancelled' => $n );
	}

	/** A provider line on hold (refunded booking, ticket) goes back to earned: it joins the next payout. */
	public static function release_provider_line( string $number, int $leg_id, string $reason ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		if ( ! self::leg_of( $b, $leg_id ) ) {
			return new WP_Error( 'atc_not_found', 'Ride not found on this booking.', array( 'status' => 404 ) );
		}
		$n = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'ledger' ) . " SET status = 'earned', note = %s, updated_at = %s WHERE leg_id = %d AND role = 'provider' AND status = 'on_hold' AND payout_id IS NULL", mb_substr( sanitize_text_field( $reason ), 0, 180 ) ?: 'Released by our team', self::now(), $leg_id ) ); // phpcs:ignore
		if ( ! $n ) {
			return new WP_Error( 'atc_payout', 'Nothing on hold for this ride.', array( 'status' => 409 ) );
		}
		self::rebalance_platform( (int) $b['id'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'provider_line_released', array( 'leg' => $leg_id, 'by' => get_current_user_id() ) );
		ATC_Bookings::add_note( $number, 'Provider payout released for ride ' . $leg_id . ( $reason ? ': ' . $reason : '' ) );
		return array( 'ok' => true, 'leg' => $leg_id, 'lines_released' => $n );
	}

	public static function refund( string $number, int $amount_cents, bool $cancel, string $reason, array $provider_no_show = array() ) {
		global $wpdb;
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		if ( ! in_array( $b['status'], array( 'confirmed', 'completed' ), true ) ) {
			return new WP_Error( 'atc_refund', 'Only paid bookings can be refunded.', array( 'status' => 409 ) );
		}
		$left = (int) $b['total_cents'] - (int) ( $b['snap']['refunded'] ?? 0 );
		if ( $amount_cents < 0 || $amount_cents > $left ) {
			return new WP_Error( 'atc_refund', 'You can refund up to ' . ATC_Book::money( $left ) . '.', array( 'status' => 400 ) );
		}
		if ( ATC_Estimates::on_hold( $b ) ) {
			// Nothing was charged: cancelling releases the hold; there is nothing to refund.
			if ( ! $cancel ) {
				return new WP_Error( 'atc_refund', 'The card is only on hold, so there is nothing to refund. Tick cancel to release the hold.', array( 'status' => 409 ) );
			}
			$r = ATC_Estimates::release( $b, $reason ?: 'Cancelled by our team', false );
			return is_wp_error( $r ) ? $r : ATC_Bookings::get( $number );
		}
		if ( ! $amount_cents && ! $cancel ) {
			return new WP_Error( 'atc_refund', 'Type an amount to refund, or tick cancel.', array( 'status' => 400 ) );
		}
		if ( $amount_cents ) {
			if ( empty( $b['stripe_payment_intent'] ) ) {
				return new WP_Error( 'atc_refund', 'This booking was not paid through Stripe here, so refund it where it was paid.', array( 'status' => 409 ) );
			}
			// The booking may have been paid in parts (an upgrade paid later): newest payment first.
			if ( ! isset( $b['snap']['pi_refunded'] ) ) {
				$b['snap']['pi_refunded'] = array( $b['stripe_payment_intent'] => (int) ( $b['snap']['refunded'] ?? 0 ) );
			}
			$sources = ATC_Charges::refund_sources( $b );
			$need    = $amount_cents;
			$sent    = 0;
			foreach ( $sources as $pi => $room ) {
				if ( $need <= 0 ) {
					break;
				}
				$part = min( $need, $room );
				$r    = ATC_Fx::refund( $b, (string) $pi, $part, array( 'booking' => $b['number'], 'by' => (string) get_current_user_id() ) ); // in the currency paid
				if ( is_wp_error( $r ) ) {
					if ( ! $sent ) {
						return new WP_Error( 'atc_refund', 'Stripe refused the refund: ' . $r->get_error_message(), array( 'status' => 502 ) );
					}
					break;
				}
				$got                             = (int) $r['usd'];
				$b['snap']['pi_refunded'][ $pi ] = (int) ( $b['snap']['pi_refunded'][ $pi ] ?? 0 ) + $got;
				$b['snap']['refunded']           = (int) ( $b['snap']['refunded'] ?? 0 ) + $got;
				ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
				$wpdb->insert( self::t( 'ledger' ), array( 'booking_id' => (int) $b['id'], 'party_id' => null, 'role' => 'refund', 'amount_cents' => -$got, 'currency' => 'USD', 'status' => 'paid', 'note' => mb_substr( $reason, 0, 255 ) ?: 'Refund', 'created_at' => self::now(), 'updated_at' => self::now() ) );
				ATC_Install::log( 'booking', (int) $b['id'], 'refunded', array( 'amount' => $got, 'reason' => $reason, 'stripe' => $r['id'] ?? '' ) );
				$need -= $got;
				$sent += $got;
			}
			$amount_cents = $sent;
		}
		// Rides the provider did not do: their payout lines go before anything else is decided.
		foreach ( $provider_no_show as $nleg ) {
			if ( $nleg > 0 ) {
				self::void_provider_line( $number, $nleg, $reason ?: 'Provider no-show: refunded' );
			}
		}
		$b = ATC_Checkout::find( '', (int) $b['id'] );
		if ( $cancel || (int) $b['snap']['refunded'] >= (int) $b['total_cents'] ) {
			if ( 'confirmed' === $b['status'] ) {
				ATC_Manage::cancelled( $b, $reason ?: 'Cancelled by our team', $amount_cents );
			} else {
				// Completed booking refunded in full: the provider's money for it is not paid automatically any more.
				// It waits on hold until our team voids it (provider no-show) or releases it (Noel, 18 Dec 2026).
				$held = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'ledger' ) . " SET status = 'on_hold', note = 'Booking refunded: team to decide', updated_at = %s WHERE booking_id = %d AND role = 'provider' AND payout_id IS NULL AND status IN ('pending','earned')", self::now(), (int) $b['id'] ) ); // phpcs:ignore
				if ( $held ) {
					ATC_Install::log( 'booking', (int) $b['id'], 'provider_lines_held_refunded', array( 'lines' => $held ) );
					ATC_Mail::team_note( '⏸ PAYOUT HELD · refunded after the ride · ' . $b['number'], 'This booking was refunded in full after its ride was completed. The provider\'s payout for it is on hold. Void it (provider no-show) or release it (ride was done) in Control.', $b, $reason ?: 'Refund' );
				}
				self::rebalance_platform( (int) $b['id'] ); // our line follows the money
			}
		} else {
			self::rebalance_platform( (int) $b['id'] );
			ATC_Mail::refund_only( $b, $amount_cents );
		}
		return ATC_Bookings::get( $number );
	}

	public static function resend( string $number ) {
		$b = self::booking( $number );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		if ( ! in_array( $b['status'], array( 'confirmed', 'completed' ), true ) ) {
			return new WP_Error( 'atc_resend', 'Only paid bookings have a confirmation.', array( 'status' => 409 ) );
		}
		ATC_Mail::booking_confirmed( (int) $b['id'], true );
		ATC_Install::log( 'booking', (int) $b['id'], 'confirmation_resent' );
		return ATC_Bookings::get( $number );
	}
}
