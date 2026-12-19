<?php
/**
 * Bookings for the control panel: the list with filters, and one booking in full.
 * Read-only for now, plus internal notes. Changing a provider, editing a trip, refunds and
 * resending vouchers arrive with checkout, when bookings are taken here.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Bookings {

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function local( ?string $utc, string $tz, string $fmt = 'D j M Y, H:i' ): ?string {
		if ( ! $utc ) {
			return null;
		}
		try {
			$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
			return $d->format( $fmt );
		} catch ( Exception $e ) {
			return $utc . ' UTC';
		}
	}

	/** What the list and the detail call each status. */
	public static function status_label( string $status, array $snap ): array {
		if ( 'cancelled' === $status ) {
			return array( 'grey', 'refunded' === ( $snap['payment'] ?? '' ) ? 'Cancelled, refunded' : ( 'released' === ( $snap['payment'] ?? '' ) ? 'Cancelled, hold released' : 'Cancelled' ) );
		}
		if ( 'confirmed' === $status && 'authorized' === ( $snap['payment'] ?? '' ) ) {
			return array( 'orange', 'Card on hold · find a provider' );
		}
		if ( 'held' === $status ) {
			return array( 'orange', 'Not paid' );
		}
		if ( 'completed' === $status ) {
			return array( 'green', 'Completed' );
		}
		return array( 'green', 'Paid' );
	}

	/** Shared joins: each leg with its airport, zone, vehicle and provider. */
	private static function legs_sql(): string {
		$l = self::t( 'booking_legs' );
		$s = self::t( 'services' );
		$v = self::t( 'vehicle_types' );
		$p = self::t( 'parties' );
		$z = self::t( 'zones' );
		$a = self::t( 'airports' );
		return "FROM {$l} l
			LEFT JOIN {$s} s ON s.id = l.service_id LEFT JOIN {$v} v ON v.id = s.vehicle_type_id
			LEFT JOIN {$p} p ON p.id = l.party_id LEFT JOIN {$z} z ON z.id = l.zone_id
			LEFT JOIN {$a} a ON a.id = COALESCE(s.airport_id, z.airport_id)";
	}

	/**
	 * The list. Filters: status (paid|unpaid|cancelled|upcoming|no_provider), q (reference),
	 * airport (IATA), provider (party id), page.
	 */
	public static function list( array $f ): array {
		global $wpdb;
		$b     = self::t( 'bookings' );
		$where = array( '1=1' );
		$args  = array();
		$now   = current_time( 'mysql', true );
		switch ( (string) ( $f['status'] ?? '' ) ) {
			case 'paid':
				$where[] = "b.status IN ('confirmed','completed')";
				break;
			case 'unpaid':
				$where[] = "b.status = 'held'";
				break;
			case 'cancelled':
				$where[] = "b.status = 'cancelled'";
				break;
			case 'upcoming':
				$where[] = "b.status IN ('confirmed','completed') AND EXISTS (SELECT 1 FROM " . self::t( 'booking_legs' ) . " x WHERE x.booking_id = b.id AND x.status <> 'cancelled' AND x.pickup_at >= %s)";
				$args[]  = $now;
				break;
			case 'no_provider':
				$where[] = "b.status IN ('confirmed','completed') AND EXISTS (SELECT 1 FROM " . self::t( 'booking_legs' ) . " x WHERE x.booking_id = b.id AND x.status <> 'cancelled' AND x.party_id = 0 AND x.pickup_at >= %s)";
				$args[]  = $now;
				break;
		}
		$q = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $f['q'] ?? '' ) ) );
		if ( '' !== $q ) {
			$where[] = 'b.number LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $q ) . '%';
		}
		$provider = (int) ( $f['provider'] ?? 0 );
		if ( $provider ) {
			$where[] = 'EXISTS (SELECT 1 FROM ' . self::t( 'booking_legs' ) . ' x WHERE x.booking_id = b.id AND x.party_id = %d)';
			$args[]  = $provider;
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$b} b WHERE {$sql_where}";
		$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql ); // phpcs:ignore
		$per       = 50;
		$page      = max( 1, (int) ( $f['page'] ?? 1 ) );
		$list_sql  = "SELECT b.id, b.number, b.status, b.channel, b.trip_type, b.adults, b.children, b.total_cents, b.created_at, b.snapshot, b.first_name, b.last_name
			FROM {$b} b WHERE {$sql_where} ORDER BY b.created_at DESC LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore

		$out = array();
		foreach ( $rows as $r ) {
			$snap = json_decode( (string) $r['snapshot'], true ) ?: array();
			$leg  = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT l.direction, l.pickup_at, l.from_place, l.to_place, l.party_id, a.iata, a.name airport, a.timezone, z.name zone, p.name provider, v.name vehicle ' . self::legs_sql() . ' WHERE l.booking_id = %d ORDER BY l.pickup_at, l.id LIMIT 1',
					(int) $r['id']
				),
				ARRAY_A
			); // phpcs:ignore
			$tz   = (string) ( $leg['timezone'] ?? '' ) ?: (string) ( $snap['timezone'] ?? 'UTC' );
			$iata = $leg['iata'] ?? '' ?: ( $snap['iata'] ?? '' );
			if ( $leg && 'arrival' === $leg['direction'] ) {
				$route = $iata . ' → ' . ( $leg['zone'] ?: $leg['to_place'] );
			} elseif ( $leg ) {
				$route = ( $leg['zone'] ?: $leg['from_place'] ) . ' → ' . $iata;
			} else {
				$route = $iata;
			}
			[ $tone, $label ] = self::status_label( $r['status'], $snap );
			$name             = trim( $r['first_name'] . ' ' . $r['last_name'] );
			$out[]            = array(
				'number'   => $r['number'],
				'travel'   => $leg ? self::local( $leg['pickup_at'], $tz ) : null,
				'booked'   => self::local( $r['created_at'], 'UTC', 'j M Y' ),
				'route'    => $route,
				'vehicle'  => $leg['vehicle'] ?? null,
				'provider' => $leg['provider'] ?? null,
				'pax'      => (int) $r['adults'] + (int) $r['children'],
				'trip'     => $r['trip_type'],
				'total'    => (int) $r['total_cents'],
				'tone'     => $tone,
				'status'   => $label,
				'traveler' => '' !== $name ? $name : null,
				'legacy'   => ! empty( $snap['legacy'] ),
			);
		}
		return array( 'bookings' => $out, 'total' => $total, 'page' => $page, 'pages' => (int) max( 1, ceil( $total / $per ) ) );
	}

	/** One booking in full. */
	public static function get( string $number ) {
		global $wpdb;
		$b = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'bookings' ) . ' WHERE number = %s', strtoupper( $number ) ), ARRAY_A );
		if ( ! $b ) {
			return new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
		}
		$snap = json_decode( (string) $b['snapshot'], true ) ?: array();
		$legs = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.*, a.iata, a.name airport, a.timezone, z.name zone, p.name provider, p.phone provider_phone, v.name vehicle ' . self::legs_sql() . ' WHERE l.booking_id = %d ORDER BY l.pickup_at, l.id',
				(int) $b['id']
			),
			ARRAY_A
		); // phpcs:ignore
		$tz      = '';
		$out_leg = array();
		$prov    = 0;
		$full    = ATC_Checkout::find( '', (int) $b['id'] );
		foreach ( $legs as $l ) {
			// Old-site rides can change provider too, while they are still ahead (the new provider is then paid here).
			$open_ride = 'confirmed' === $b['status'] && in_array( $l['status'], array( 'new', 'accepted', 'released' ), true ) && ( empty( $snap['legacy'] ) || ( $l['pickup_at'] && strtotime( $l['pickup_at'] . ' UTC' ) > time() ) );
			$tz        = $tz ?: ( (string) $l['timezone'] ?: (string) ( $snap['timezone'] ?? 'UTC' ) );
			$prov     += (int) $l['provider_cents'];
			$out_leg[] = array(
				'direction' => $l['direction'],
				'pickup'    => self::local( $l['pickup_at'], $tz ),
				'timezone'  => $tz,
				'from'      => $l['from_place'],
				'to'        => $l['to_place'],
				'airport'   => $l['iata'] ?: ( $snap['iata'] ?? '' ),
				'zone'      => $l['zone'],
				'vehicle'   => $l['vehicle'],
				'provider'  => $l['provider'],
				'party_id'  => (int) $l['party_id'],
				'flight'    => trim( $l['flight_airline'] . ' ' . $l['flight_number'] ),
				'bags'      => (int) $l['suitcases'],
				'notes'     => $l['notes'],
				'status'    => $l['status'],
				'retail'    => (int) $l['retail_cents'],
				'paid_out'  => (int) $l['provider_cents'],
				'id'            => (int) $l['id'],
				'completed_how' => (string) $l['completed_how'],
				'can_reassign'  => $open_ride,
				'legacy'        => ! empty( $snap['legacy'] ),
				'moved'         => ! empty( $snap['legacy'] ) && ATC_Ops::paid_here( (int) $l['id'] ),
				'can_ack'       => $open_ride && 'new' === $l['status'] && (int) $l['party_id'] > 0,
				'acknowledged'  => $l['acknowledged_at'] ? self::local( $l['acknowledged_at'], $tz ) : '',
				'candidates'    => $open_ride && $full ? ATC_Ops::candidates( $full, $l ) : array(),
				'noshow_open'   => 'no_show' === $l['status'] && 'no_show' === $l['completed_how'],
			);
		}
		$legacy = ! empty( $snap['legacy'] );
		$xtot   = ATC_Extras::totals( (int) $b['id'] );
		$prov  += $xtot['provider'];
		$paid   = in_array( $b['status'], array( 'confirmed', 'completed' ), true );
		$total  = (int) $b['total_cents'];
		$money  = array( array( 'Traveler paid (Suggested retail price)', $paid ? ( ! empty( $snap['method'] ) ? 'with ' . ucfirst( (string) $snap['method'] ) : 'captured' ) : 'not paid', $paid ? $total : 0 ) );
		if ( (int) $b['discount_cents'] > 0 ) {
			$money[] = array( 'Discount code ' . $b['coupon_code'], 'affiliate' === ( $snap['coupon']['owner'] ?? '' ) ? 'from the affiliate’s commission · price was ' . ATC_Book::money( (int) $b['retail_cents'] ) : 'from our share · price was ' . ATC_Book::money( (int) $b['retail_cents'] ), -(int) $b['discount_cents'] );
		}
		if ( $paid ) {
			$moved   = $legacy && ATC_Ops::paid_here_booking( (int) $b['id'] );
			$money[] = array( 'Provider (Amount you will get paid)', $moved ? 'given to a new provider, paid by us once completed' : ( $legacy ? 'old site, ' . ( $total ? round( 100 * $prov / $total ) : 0 ) . '% · settled there' : 'pending until completed' ), $prov );
			$aff_lines = $legacy ? array() : $wpdb->get_results( $wpdb->prepare( 'SELECT x.role, x.amount_cents, x.status, p.name FROM ' . self::t( 'ledger' ) . ' x LEFT JOIN ' . self::t( 'parties' ) . " p ON p.id = x.party_id WHERE x.booking_id = %d AND x.role IN ('affiliate','referrer') AND x.status <> 'cancelled'", (int) $b['id'] ), ARRAY_A );
			$aff_sum   = 0;
			foreach ( $aff_lines as $x ) {
				$money[]  = array( ( 'affiliate' === $x['role'] ? 'Affiliate · ' : 'Referring affiliate · ' ) . $x['name'], $x['status'], (int) $x['amount_cents'] );
				$aff_sum += (int) $x['amount_cents'];
			}
			$money[] = array( 'Airport Transportation keeps', $moved ? 'paid on the old site' : ( $legacy ? 'old site, 30% commission' : 'before Stripe fees' ), $total - $prov - $aff_sum );
		}
		if ( ! empty( $snap['refunded'] ) ) {
			$money[] = array( 'Refunded to the traveler', '', -(int) $snap['refunded'] );
		}
		$events = array_map(
			static function ( $e ) {
				$u    = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
				$data = json_decode( (string) $e['data'], true ) ?: array();
				return array(
					'when' => self::local( $e['created_at'], 'UTC', 'j M Y, H:i' ) . ' UTC',
					'what' => 'note' === $e['action'] ? (string) ( $data['text'] ?? '' ) : ( 'leg' === $e['object_type'] ? 'Ride: ' : '' ) . ucfirst( str_replace( '_', ' ', $e['action'] ) ) . self::event_detail( (string) $e['action'], $data ) . ( ! empty( $data['note'] ) && 'note' !== $e['action'] ? ' · “' . $data['note'] . '”' : '' ) . ( ! empty( $data['reason'] ) ? ' · “' . $data['reason'] . '”' : '' ),
					'who'  => $u ? $u->display_name : 'system',
					'note' => 'note' === $e['action'],
				);
			},
			$wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'events' ) . " WHERE (object_type = 'booking' AND object_id = %d) OR (object_type = 'leg' AND object_id IN (SELECT id FROM " . self::t( 'booking_legs' ) . ' WHERE booking_id = %d)) ORDER BY id DESC LIMIT 80', (int) $b['id'], (int) $b['id'] ), ARRAY_A )
		);
		$events[] = array( 'when' => self::local( $b['created_at'], 'UTC', 'j M Y, H:i' ) . ' UTC', 'what' => $legacy ? 'Booked on the old site' : 'Booked', 'who' => $b['channel'], 'note' => false );

		[ $tone, $label ] = self::status_label( $b['status'], $snap );
		return array(
			'number'   => $b['number'],
			'status'   => $label,
			'tone'     => $tone,
			'legacy'   => $legacy,
			'booked'   => self::local( $b['created_at'], 'UTC', 'j M Y, H:i' ) . ' UTC',
			'channel'  => $b['channel'],
			'lang'     => $b['lang'],
			'trip'     => $b['trip_type'],
			'pax'      => array( 'adults' => (int) $b['adults'], 'children' => (int) $b['children'] ),
			'traveler' => array(
				'name'  => trim( $b['first_name'] . ' ' . $b['last_name'] ),
				'email' => $b['email'],
				'phone' => $b['phone'],
				'account' => $b['user_id'] ? 'Has an account' : 'Guest',
			),
			'legs'     => $out_leg,
			'money'    => array_map( static fn( $m ) => array( 'party' => $m[0], 'status' => $m[1], 'amount' => $m[2] ), $money ),
			'payment'  => array(
				'state'    => (string) ( $snap['payment'] ?? ( $paid ? 'paid' : 'unpaid' ) ),
				'method'   => (string) ( $snap['method'] ?? '' ),
				'stripe'   => (string) $b['stripe_payment_intent'],
				'refunded' => (int) ( $snap['refunded'] ?? 0 ),
				'hold'     => 'authorized' === ( $snap['payment'] ?? '' ) && ! empty( $snap['hold_until'] ) ? ATC_Search::local( gmdate( 'Y-m-d H:i:s', (int) $snap['hold_until'] - ATC_Estimates::RELEASE ), 'Europe/Paris' ) . ' (Paris)' : '',
				'estimate' => ! empty( $snap['estimate'] ),
				'estimate_for' => array_values( (array) ( $snap['estimate_for'] ?? array() ) ),
				'quote'    => (string) ( $snap['estimate_quote'] ?? '' ),
			),
			'source'   => array(
				'site'      => $legacy ? 'airporttransportation.com (old site)' : (string) ( $snap['site'] ?? '' ),
				'country'   => (string) ( $snap['from_country'] ?? '' ),
				'device'    => (string) ( $snap['device'] ?? '' ),
				'trail'     => (array) ( $snap['trail'] ?? array() ),
				'ads'       => (array) ( $snap['src'] ?? array() ), // click ids and utm_ of the visit that led here
				'ga'        => ! empty( $snap['ga_mp'] ) ? 'GA4 purchase sent from the server ' . $snap['ga_mp'] . ' UTC' : ( ! empty( $snap['ga_sent'] ) ? 'GA4 purchase sent from the confirmation page ' . $snap['ga_sent'] . ' UTC' : '' ),
				'twin'      => 'held' === $b['status'] ? ATC_Checkout::twin( array_merge( $b, array( 'snap' => $snap ) ) ) : array(),
				'reminded'  => (string) ( $snap['reminded'] ?? '' ),
				'pay_errors' => array_values( (array) ( $snap['pay_errors'] ?? array() ) ),
				'affiliate' => $b['affiliate_id'] ? ( ATC_Catalog::party( (int) $b['affiliate_id'] )['name'] ?? '' ) : '',
				'coupon'    => (string) $b['coupon_code'],
				'affiliate_id' => (int) $b['affiliate_id'],
				'referrer'  => $b['referrer_id'] ? ( ATC_Catalog::party( (int) $b['referrer_id'] )['name'] ?? '' ) : '',
				'booked_by' => ! empty( $snap['booked_by'] ) ? ( 'team' === ( $snap['booked_by']['as'] ?? '' ) ? 'Our team' . ( ! empty( $snap['booked_by']['name'] ) ? ' (' . $snap['booked_by']['name'] . ')' : '' ) : 'The affiliate, for a client' ) : '',
				'link_sent' => (string) ( $snap['link_sent'] ?? '' ),
				'area'      => (string) ( $snap['area'] ?? '' ),
			),
			'events'   => $events,
			'extras'   => ATC_Extras::lines( (int) $b['id'] ),
			'tickets'  => ATC_Tickets::list( array( 'status' => 'all', 'booking_id' => (int) $b['id'] ) )['tickets'],
			'actions'  => array(
				'refund_left'  => $paid && ! $legacy && $b['stripe_payment_intent'] && 'authorized' !== ( $snap['payment'] ?? '' ) ? $total - (int) ( $snap['refunded'] ?? 0 ) : 0,
				'can_cancel'   => 'confirmed' === $b['status'] && ! $legacy,
				'can_resend'   => $paid && ! $legacy,
				'code_tries'   => (int) $b['service_code_attempts'],
				'code_locked'  => (int) $b['service_code_attempts'] >= (int) ATC_Settings::get( 'service_code_attempts' ),
				'service_code' => $legacy ? '' : (string) $b['service_code'],
				'can_charge'   => ATC_Charges::can_charge( $full ),
			),
			'charges'  => array_map(
				static fn( $c ) => array( 'id' => $c['id'], 'amount' => (int) $c['amount'], 'reason' => (string) $c['reason'], 'status' => (string) $c['status'], 'created' => substr( (string) $c['created'], 0, 16 ), 'paid_at' => $c['paid_at'] ? substr( (string) $c['paid_at'], 0, 16 ) : '' ),
				ATC_Charges::all( $full )
			),
		);
	}

	public static function add_note( string $number, string $text ) {
		global $wpdb;
		$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'bookings' ) . ' WHERE number = %s', strtoupper( $number ) ) );
		$text = trim( sanitize_textarea_field( $text ) );
		if ( ! $id ) {
			return new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
		}
		if ( '' === $text ) {
			return new WP_Error( 'atc_note', 'Write the note first.', array( 'status' => 400 ) );
		}
		ATC_Install::log( 'booking', $id, 'note', array( 'text' => mb_substr( $text, 0, 2000 ) ) );
		return self::get( $number );
	}

	/**
	 * The details of a trip change or a provider change, in words, for the booking's history.
	 * Older events only have the provider ids; newer ones also have the vehicle, amounts and driver.
	 */
	private static function event_detail( string $action, array $d ): string {
		if ( ! in_array( $action, array( 'trip_changed_by_traveler', 'provider_changed' ), true ) ) {
			return '';
		}
		$name = static function ( $id ): string {
			$p = $id ? ATC_Catalog::party( (int) $id ) : null;
			return $p ? (string) $p['name'] : ( $id ? 'provider #' . (int) $id : 'none' );
		};
		$out = array();
		if ( 'trip_changed_by_traveler' === $action ) {
			foreach ( (array) ( $d['changes'] ?? array() ) as $c ) {
				// The provider is shown below with the amounts.
				$c = preg_replace( '/ \(new provider: [^)]*\)$/', '', (string) $c );
				if ( ! empty( $d['from_vehicle'] ) && 0 === strpos( $c, 'Vehicle: ' ) && $d['from_vehicle'] !== ( $d['to_vehicle'] ?? '' ) ) {
					$c = 'Vehicle: ' . $d['from_vehicle'] . ' → ' . substr( $c, 9 );
				}
				$out[] = $c;
			}
			$diff = (int) ( $d['diff'] ?? 0 );
			if ( $diff > 0 ) {
				$out[] = 'Traveler paid ' . ATC_Book::money( $diff ) . ' more';
			} elseif ( $diff < 0 ) {
				$out[] = 'Refunded ' . ATC_Book::money( -$diff );
			}
			$from = (int) ( $d['from_party'] ?? 0 );
			$to   = (int) ( $d['to_party'] ?? 0 );
		} else {
			$from = (int) ( $d['from'] ?? 0 );
			$to   = (int) ( $d['to'] ?? 0 );
			$d   += array( 'to_cents' => $d['amount'] ?? null );
		}
		if ( $from !== $to ) {
			$fc    = isset( $d['from_cents'] ) ? ' (' . ATC_Book::money( (int) $d['from_cents'] ) . ')' : '';
			$tc    = isset( $d['to_cents'] ) ? ' (' . ATC_Book::money( (int) $d['to_cents'] ) . ')' : '';
			$out[] = 'Provider: ' . $name( $from ) . $fc . ' → ' . $name( $to ) . $tc;
			if ( ! empty( $d['driver_assigned'] ) ) {
				$out[] = 'old provider had already assigned a driver';
			}
		} elseif ( isset( $d['from_cents'], $d['to_cents'] ) && (int) $d['from_cents'] !== (int) $d['to_cents'] ) {
			$out[] = 'Provider gets ' . ATC_Book::money( (int) $d['from_cents'] ) . ' → ' . ATC_Book::money( (int) $d['to_cents'] );
		}
		return $out ? ' · ' . implode( ' · ', $out ) : '';
	}
}
