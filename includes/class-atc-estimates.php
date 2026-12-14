<?php
/**
 * Estimated prices: where no provider sells yet, we sell at the market price we found online + 50%.
 *
 * The prices belong to a house provider, "Local partner", so search, the price tables on our pages and
 * checkout work as for any provider. Its bookings only put a hold on the card (Stripe manual capture,
 * about 7 days). The booking becomes a quote request to the companies at that airport; when our team
 * gives the ride to a real provider in Control, the card is charged. If nobody is found before the hold
 * runs out (or the traveler cancels), the hold is released: the traveler pays nothing, and Stripe keeps
 * no fee because nothing was captured.
 *
 * Estimated prices only show where no real provider has a price for that address.
 *
 * Rule (Noel, 1 Dec 2026): each estimated price is one real company's own price + 25%, so every booking
 * at an estimated price is tied to the company whose price it is (estimates.company_id, a directory
 * profile). With 1 company priced: its price; 2: the cheaper; 3 or more: the middle one.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Estimates {

	const OPT     = 'atc_estimate_party';
	const MARKUP  = 1.50;            // what travelers see: market price + 50% (Noel, 14 Dec 2026: real prices came in ~20% above +25%)
	const SHARE   = 0.75;            // what the provider would get: our usual 75% of the price
	const NOTICE  = 2880;            // minutes: two days to find the provider before the trip
	const RELEASE = 12 * HOUR_IN_SECONDS; // release this long before Stripe's hold runs out
	const NAME    = 'Local partner';

	public static function init(): void {
		add_action( 'atc_hourly', array( __CLASS__, 'hourly' ) );
		add_action( 'atc_booking_confirmed', array( __CLASS__, 'on_booked' ), 5 );
	}

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function now(): string {
		return current_time( 'mysql', true );
	}

	/* ---------- The house provider ---------- */

	/** The "Local partner" provider that holds the estimated prices; created the first time it's needed. */
	public static function party_id( bool $create = false ): int {
		global $wpdb;
		$id = (int) get_option( self::OPT, 0 );
		if ( $id && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'parties' ) . ' WHERE id = %d', $id ) ) ) {
			return $id;
		}
		if ( ! $create ) {
			return 0;
		}
		$wpdb->insert(
			self::t( 'parties' ),
			array(
				'type'               => 'provider',
				'name'               => self::NAME,
				'legal_name'         => 'Estimated price (Airport Transportation finds the provider)',
				'email'              => (string) ATC_Settings::get( 'from_email' ),
				'min_notice_minutes' => self::NOTICE,
				'about'              => 'Not a real company: estimated prices where no provider sells yet. Bookings hold the card until our team gives the ride to a real provider.',
				'status'             => 'live',
				'created_at'         => self::now(),
				'updated_at'         => self::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		update_option( self::OPT, $id, false );
		return $id;
	}

	public static function is( int $party_id ): bool {
		return $party_id > 0 && $party_id === self::party_id();
	}

	/** A booking sold at an estimated price (still with the Local partner, or moved since). */
	public static function is_booking( array $b ): bool {
		if ( ! empty( $b['snap']['estimate'] ) ) {
			return true;
		}
		foreach ( (array) ( $b['legs'] ?? array() ) as $l ) {
			if ( self::is( (int) $l['party_id'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** The card is on hold, not charged yet. */
	public static function on_hold( array $b ): bool {
		return 'authorized' === ( $b['snap']['payment'] ?? '' ) && ! empty( $b['stripe_payment_intent'] );
	}

	/* ---------- The price list ---------- */

	public static function price( int $market_cents ): int {
		return (int) ( 100 * ceil( $market_cents * self::MARKUP / 100 ) );
	}

	/** Zones (shared destinations) of an airport, the vehicle types, and the market prices we saved. */
	public static function list( int $airport_id ): array {
		global $wpdb;
		$zones = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM ' . self::t( 'zones' ) . " WHERE airport_id = %d AND status = 'active' AND party_id IS NULL ORDER BY sort, name", $airport_id ), ARRAY_A ); // phpcs:ignore
		$ids   = array_map( 'intval', array_column( $zones, 'id' ) );
		$rows  = array();
		if ( $ids ) {
			$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t( 'estimates' ) . ' WHERE zone_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ); // phpcs:ignore
		}
		// Who else sells there: estimated prices don't show where a real provider has a price.
		$real = array();
		if ( $ids ) {
			$pid = self::party_id();
			foreach ( $wpdb->get_results( 'SELECT DISTINCT x.zone_id FROM ' . self::t( 'prices' ) . ' x JOIN ' . self::t( 'services' ) . ' s ON s.id = x.service_id AND s.status = \'live\' JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' WHERE x.valid_from IS NULL AND x.zone_id IN (" . implode( ',', $ids ) . ') AND s.party_id <> ' . (int) $pid, ARRAY_A ) as $r ) { // phpcs:ignore
				$real[ (int) $r['zone_id'] ] = true;
			}
		}
		return array(
			'markup'   => self::MARKUP,
			'share'    => self::SHARE,
			'notice_h' => (int) ( self::NOTICE / 60 ),
			'vehicles' => array_map( static fn( $v ) => array( 'id' => (int) $v['id'], 'name' => $v['name'], 'max_passengers' => (int) $v['max_passengers'] ), ATC_Catalog::vehicle_types() ),
			'zones'    => array_map( static fn( $z ) => array( 'id' => (int) $z['id'], 'name' => $z['name'], 'real' => isset( $real[ (int) $z['id'] ] ) ), $zones ),
			'prices'   => array_map(
				static fn( $r ) => array(
					'id'         => (int) $r['id'],
					'zone_id'    => (int) $r['zone_id'],
					'vehicle'    => (int) $r['vehicle_type_id'],
					'market'     => (int) $r['market_cents'],
					'round_trip' => null === $r['round_trip_cents'] ? null : (int) $r['round_trip_cents'],
					'price'      => self::price( (int) $r['market_cents'] ),
					'price_rt'   => self::price( null === $r['round_trip_cents'] ? 2 * (int) $r['market_cents'] : (int) $r['round_trip_cents'] ),
					'source'     => (string) $r['source'],
					'company_id' => (int) ( $r['company_id'] ?? 0 ),
					'company'    => ! empty( $r['company_id'] ) ? html_entity_decode( get_the_title( (int) $r['company_id'] ), ENT_QUOTES ) : '',
					'updated'    => substr( (string) $r['updated_at'], 0, 10 ),
				),
				$rows
			),
		);
	}

	/** Save one market price (USD, one way; round trip optional, else twice the one way). Empty = remove. */
	public static function save( array $in ) {
		global $wpdb;
		$zone = ATC_Catalog::zone( (int) ( $in['zone_id'] ?? 0 ) );
		if ( ! $zone || ! empty( $zone['party_id'] ) ) {
			return new WP_Error( 'atc_zone', 'Choose one of our destinations (shared zones).', array( 'status' => 400 ) );
		}
		$vt = (int) ( $in['vehicle'] ?? 0 );
		if ( ! in_array( $vt, array_map( 'intval', array_column( ATC_Catalog::vehicle_types(), 'id' ) ), true ) ) {
			return new WP_Error( 'atc_vehicle', 'Choose a vehicle type.', array( 'status' => 400 ) );
		}
		$cents  = static fn( $v ) => '' === trim( (string) $v ) ? null : (int) round( 100 * (float) str_replace( ',', '.', (string) $v ) );
		$market = $cents( $in['market'] ?? '' );
		$rt     = $cents( $in['round_trip'] ?? '' );
		$t      = self::t( 'estimates' );
		if ( ! $market ) {
			$wpdb->delete( $t, array( 'zone_id' => (int) $zone['id'], 'vehicle_type_id' => $vt ) );
			self::sync( (int) $zone['id'], $vt );
			return self::list( (int) $zone['airport_id'] );
		}
		$data = array(
			'zone_id'          => (int) $zone['id'],
			'vehicle_type_id'  => $vt,
			'market_cents'     => $market,
			'round_trip_cents' => $rt ?: null,
			'source'           => mb_substr( sanitize_text_field( (string) ( $in['source'] ?? '' ) ), 0, 255 ),
			'company_id'       => ! empty( $in['company_id'] ) ? (int) $in['company_id'] : null,
			'updated_by'       => get_current_user_id() ?: null,
			'updated_at'       => self::now(),
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE zone_id = %d AND vehicle_type_id = %d", (int) $zone['id'], $vt ) ); // phpcs:ignore
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $t, $data );
		}
		self::sync( (int) $zone['id'], $vt );
		ATC_Install::log( 'zone', (int) $zone['id'], 'estimate_saved', array( 'vehicle' => $vt, 'market' => $market ) );
		return self::list( (int) $zone['airport_id'] );
	}

	/** Rebuild every estimated price from its saved market price (after MARKUP changes). Returns how many. */
	public static function reprice_all(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT zone_id, vehicle_type_id FROM ' . self::t( 'estimates' ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			self::sync( (int) $r['zone_id'], (int) $r['vehicle_type_id'] );
		}
		ATC_Install::log( 'estimates', 0, 'repriced', array( 'pairs' => count( $rows ), 'markup' => self::MARKUP ) );
		return array( 'repriced' => count( $rows ), 'markup' => self::MARKUP );
	}

	/** The Local partner's service and prices for one destination and vehicle, from the saved market price. */
	private static function sync( int $zone_id, int $vt ): void {
		global $wpdb;
		$zone = ATC_Catalog::zone( $zone_id );
		if ( ! $zone ) {
			return;
		}
		$airport = (int) $zone['airport_id'];
		$pid     = self::party_id( true );
		$s       = self::t( 'services' );
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'estimates' ) . ' WHERE zone_id = %d AND vehicle_type_id = %d', $zone_id, $vt ), ARRAY_A );
		$sid     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$s} WHERE party_id = %d AND airport_id = %d AND vehicle_type_id = %d", $pid, $airport, $vt ) ); // phpcs:ignore
		if ( ! $sid && $row ) {
			$v = $wpdb->get_row( $wpdb->prepare( 'SELECT max_passengers, max_bags FROM ' . self::t( 'vehicle_types' ) . ' WHERE id = %d', $vt ), ARRAY_A );
			$wpdb->insert( $s, array( 'party_id' => $pid, 'airport_id' => $airport, 'vehicle_type_id' => $vt, 'max_passengers' => (int) ( $v['max_passengers'] ?? 3 ), 'max_bags' => (int) ( $v['max_bags'] ?? 3 ), 'free_wait_minutes' => 60, 'min_notice_minutes' => self::NOTICE, 'status' => 'live', 'created_at' => self::now(), 'updated_at' => self::now() ) );
			$sid = (int) $wpdb->insert_id;
		}
		if ( ! $sid ) {
			return;
		}
		$wpdb->delete( self::t( 'prices' ), array( 'service_id' => $sid, 'zone_id' => $zone_id ) );
		if ( ! $row ) {
			$wpdb->delete( self::t( 'service_zones' ), array( 'service_id' => $sid, 'zone_id' => $zone_id ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::t( 'service_zones' ) . ' (service_id, zone_id) VALUES (%d, %d)', $sid, $zone_id ) ); // phpcs:ignore
			$one = self::price( (int) $row['market_cents'] );
			$rt  = self::price( null === $row['round_trip_cents'] ? 2 * (int) $row['market_cents'] : (int) $row['round_trip_cents'] );
			foreach ( array( 'one_way' => $one, 'round_trip' => $rt ) as $dir => $retail ) {
				$wpdb->insert( self::t( 'prices' ), array( 'service_id' => $sid, 'zone_id' => $zone_id, 'direction' => $dir, 'retail_cents' => $retail, 'provider_cents' => (int) round( $retail * self::SHARE ), 'currency' => 'USD', 'updated_by' => get_current_user_id() ?: null, 'updated_at' => self::now() ) );
			}
		}
		// The route pages read the price grid from a 30-minute cache.
		$a = ATC_Catalog::airport( $airport );
		if ( $a && $a['iata'] ) {
			delete_transient( 'atc_grid_' . strtoupper( (string) $a['iata'] ) );
		}
	}

	/* ---------- Bookings ---------- */

	/** Paid (held) at an estimated price: ask the companies at that airport for their price. */
	public static function on_booked( int $booking_id ): void {
		$b = ATC_Checkout::find( '', $booking_id );
		if ( ! $b || ! self::is_booking( $b ) || ! empty( $b['snap']['estimate_quote'] ) || ! empty( $b['snap']['quote_booking'] ) ) {
			return;
		}
		$b['snap']['estimate_for'] = self::companies_for( $b );
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		$number = ATC_Quotes::from_booking( $b );
		if ( $number ) {
			$b['snap']['estimate_quote'] = $number;
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		}
	}

	/**
	 * The company whose price each estimated-price ride was sold at (from the estimate behind that
	 * destination and vehicle): [{leg, direction, company_id, company, email, phone, market}].
	 */
	public static function companies_for( array $b ): array {
		global $wpdb;
		$out = array();
		foreach ( (array) ( $b['legs'] ?? array() ) as $l ) {
			if ( ! self::is( (int) $l['party_id'] ) || empty( $l['zone_id'] ) ) {
				continue;
			}
			$vt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT vehicle_type_id FROM ' . self::t( 'services' ) . ' WHERE id = %d', (int) ( $l['service_id'] ?? 0 ) ) );
			$e  = $wpdb->get_row( $wpdb->prepare( 'SELECT company_id, market_cents, round_trip_cents, source FROM ' . self::t( 'estimates' ) . ' WHERE zone_id = %d AND vehicle_type_id = %d', (int) $l['zone_id'], $vt ), ARRAY_A );
			if ( ! $e ) {
				continue;
			}
			$cid   = (int) ( $e['company_id'] ?? 0 );
			$c     = $cid ? (array) get_post_meta( $cid, ATC_Directory::CLAIM_CONTACT, true ) : array();
			$m     = $cid ? (array) get_post_meta( $cid, '_atc', true ) : array();
			$out[] = array(
				'leg'        => (int) $l['id'],
				'direction'  => (string) ( $l['direction'] ?? '' ),
				'company_id' => $cid,
				'company'    => $cid ? html_entity_decode( get_the_title( $cid ), ENT_QUOTES ) : '',
				'email'      => (string) ( $c['email'] ?? '' ),
				'phone'      => (string) ( $c['phone'] ?? ( $m['phone'] ?? '' ) ),
				'market'     => (int) $e['market_cents'],
				'source'     => (string) $e['source'],
			);
		}
		return $out;
	}

	/** Charge the held card: our team gave the ride to a real provider. */
	public static function capture( array $b ) {
		if ( ! self::on_hold( $b ) ) {
			return true;
		}
		$pi = ATC_Checkout::stripe( 'POST', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) . '/capture', array( 'expand' => array( 'latest_charge.balance_transaction' ) ) );
		if ( is_wp_error( $pi ) ) {
			return new WP_Error( 'atc_capture', 'The card could not be charged: ' . $pi->get_error_message() . ' Nothing was changed.', array( 'status' => 502 ) );
		}
		$snap            = $b['snap'];
		$snap['payment'] = 'paid';
		$snap['captured_at'] = self::now();
		$bt = $pi['latest_charge']['balance_transaction'] ?? null;
		if ( is_array( $bt ) ) {
			$snap['stripe_fee'] = (int) ( $bt['fee'] ?? 0 );
			$snap['stripe_net'] = (int) ( $bt['net'] ?? 0 );
		}
		ATC_Checkout::snapshot( (int) $b['id'], $snap );
		ATC_Install::log( 'booking', (int) $b['id'], 'captured', array( 'amount' => (int) ( $pi['amount_received'] ?? 0 ) ) );
		return true;
	}

	/**
	 * Release the hold and cancel: nobody found in time, our team gave up, or the traveler cancelled.
	 * The traveler gets one email saying the card was not charged.
	 */
	public static function release( array $b, string $why, bool $no_provider = true ) {
		if ( ! self::on_hold( $b ) ) {
			return new WP_Error( 'atc_hold', 'This booking has no card on hold.', array( 'status' => 409 ) );
		}
		$pi = ATC_Checkout::stripe( 'POST', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) . '/cancel', array( 'cancellation_reason' => $no_provider ? 'abandoned' : 'requested_by_customer' ) );
		if ( is_wp_error( $pi ) ) {
			// Already released by Stripe (the hold ran out): go on and cancel the booking.
			$st = ATC_Checkout::stripe( 'GET', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) );
			if ( is_wp_error( $st ) || 'canceled' !== ( $st['status'] ?? '' ) ) {
				return new WP_Error( 'atc_release', 'Stripe did not release the hold: ' . $pi->get_error_message(), array( 'status' => 502 ) );
			}
		}
		$b['snap']['payment']      = 'released';
		$b['snap']['released_at']  = self::now();
		$b['snap']['release_why']  = $no_provider ? 'no_provider' : 'cancelled';
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		ATC_Manage::cancelled( $b, $why, 0 );
		ATC_Quotes::close_for_booking( (string) $b['number'] );
		return array( 'released' => true );
	}

	/** Where Stripe's hold runs out: release it 12 hours before, if nobody took the ride. */
	public static function hold_until( array $b ): int {
		return (int) ( $b['snap']['hold_until'] ?? 0 );
	}

	public static function hourly(): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'bookings' ) . " WHERE status = 'confirmed' AND snapshot LIKE %s LIMIT 50", '%"payment":"authorized"%' ) ); // phpcs:ignore
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$b = ATC_Checkout::find( '', $id );
			if ( ! $b || ! self::on_hold( $b ) ) {
				continue;
			}
			$until = self::hold_until( $b );
			if ( $until && $until - self::RELEASE <= time() ) {
				$r = self::release( $b, 'No provider found before the card hold ran out' );
				ATC_Mail::send(
					(string) ATC_Settings::get( 'from_email' ),
					( is_wp_error( $r ) ? '⚠️ COULD NOT RELEASE HOLD · ' : '🟡 HOLD RELEASED, NO PROVIDER · ' ) . $b['number'],
					ATC_Mail::wrap( 'Estimated-price booking ' . $b['number'], ATC_Mail::p( is_wp_error( $r ) ? 'Stripe refused to release the hold: ' . esc_html( $r->get_error_message() ) . ' Release it in Stripe.' : 'Nobody took this ride before the card hold ran out, so we released it and cancelled the booking. The traveler was told and pays nothing.' ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) ),
					array( 'kind' => 'team' )
				);
			}
		}
	}

	/** For "Needs you today": estimated-price bookings still waiting for a provider. */
	public static function waiting(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'bookings' ) . " WHERE status = 'confirmed' AND snapshot LIKE %s ORDER BY created_at LIMIT 30", '%"payment":"authorized"%' ), ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( $rows as $r ) {
			$b = ATC_Checkout::find( '', (int) $r['id'] );
			if ( ! $b || ! self::on_hold( $b ) ) {
				continue;
			}
			$s     = $b['snap'];
			$until = self::hold_until( $b );
			$q     = ! empty( $s['estimate_quote'] ) ? ATC_Quotes::get_by_number( (string) $s['estimate_quote'] ) : null;
			$out[] = array(
				'number'   => $b['number'],
				'route'    => trim( ( $s['iata'] ?? '' ) . ' → ' . ( $s['to'] ?? '' ) ),
				'when'     => ! empty( $b['legs'][0]['pickup_at'] ) ? ATC_Search::local( $b['legs'][0]['pickup_at'], (string) ( $s['timezone'] ?? 'UTC' ) ) : '',
				'vehicle'  => (string) ( $s['vehicle'] ?? '' ),
				'total'    => (int) $b['total_cents'],
				'provider_max' => (int) round( (int) $b['total_cents'] * self::SHARE ),
				'release'  => $until ? ATC_Search::local( gmdate( 'Y-m-d H:i:s', $until - self::RELEASE ), 'Europe/Paris' ) : '',
				'hours_left' => $until ? max( 0, (int) floor( ( $until - self::RELEASE - time() ) / HOUR_IN_SECONDS ) ) : null,
				'quote'    => $q ? $q['number'] : '',
				'asked'    => $q ? count( $q['snap']['asked'] ) : 0,
				'offers'   => $q ? count( $q['snap']['offers'] ) : 0,
			);
		}
		return $out;
	}
}
