<?php
/**
 * Control → Operations: every ride of one day, like CAT's daily operation sheet (Dexter's "OPE" view).
 * One line per ride ("leg"), in the airport's local time: type (arrival, departure, transfer; one way or
 * round trip), time, from, traveler and phone, passengers, to and flight, provider, driver and vehicle,
 * provider status, notes, payment, zone, reference, what the provider gets, extras and total.
 * A ride belongs to the day of its pickup in the airport's own time zone. Reads only.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Operations {

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/** Date in Y-m-d, or today in Cancún time when empty or invalid. */
	private static function date( string $d ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && strtotime( $d . ' 00:00:00 UTC' ) ) {
			return $d;
		}
		$now = new DateTime( 'now', new DateTimeZone( 'America/Cancun' ) );
		if ( 'tomorrow' === $d ) {
			$now->modify( '+1 day' );
		}
		return $now->format( 'Y-m-d' );
	}

	/** Flight time as local H:i. A full date and time is stored in UTC (like pickup_at); a bare time is already local. */
	private static function hm( string $t, string $tz ): string {
		$t = trim( $t );
		if ( '' === $t || str_starts_with( $t, '0000-00-00' ) ) {
			return '';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $t ) ) {
			try {
				$d = new DateTime( $t, new DateTimeZone( 'UTC' ) );
				$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
				return $d->format( 'H:i' );
			} catch ( Exception $e ) {
				return '';
			}
		}
		if ( preg_match( '/(\d{1,2}):(\d{2})/', $t, $m ) ) {
			return sprintf( '%02d:%s', (int) $m[1], $m[2] );
		}
		return '';
	}

	private static function local( string $utc, string $tz ): string {
		try {
			$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
			return $d->format( 'j M Y, H:i' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/** Lowercase letters only, so "Jesse  Reséndiz" and "jesse resendiz" match. */
	private static function norm( string $s ): string {
		$s = remove_accents( mb_strtolower( $s ) );
		return (string) preg_replace( '/[^a-z0-9]/', '', $s );
	}

	/**
	 * Attention flags on each ride (like the "Attn" flags of dispatch grids):
	 * duplicate (same traveler, or same flight, same airport and direction within 3 hours, on another booking),
	 * no flight number on an airport ride, not paid, booked less than 24 h before pickup, child seat asked.
	 * Cancelled rides get no flags.
	 */
	private static function flag( array &$rows ): void {
		$n = count( $rows );
		foreach ( $rows as &$r ) {
			$r['flags'] = array();
		}
		unset( $r );
		$dup = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$a = $rows[ $i ];
			if ( 'cancelled' === $a['status'] ) {
				continue;
			}
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$b = $rows[ $j ];
				if ( 'cancelled' === $b['status'] || $a['_bid'] === $b['_bid'] || $a['airport'] !== $b['airport'] || $a['kind'] !== $b['kind'] ) {
					continue;
				}
				if ( abs( strtotime( $a['utc'] . ' UTC' ) - strtotime( $b['utc'] . ' UTC' ) ) > 3 * HOUR_IN_SECONDS ) {
					continue;
				}
				$why = '';
				if ( '' !== $a['email'] && strtolower( $a['email'] ) === strtolower( $b['email'] ) ) {
					$why = 'same email';
				} elseif ( '' !== self::norm( $a['traveler'] ) && self::norm( $a['traveler'] ) === self::norm( $b['traveler'] ) ) {
					$why = 'same name';
				} elseif ( '' !== self::norm( $a['phone'] ) && strlen( self::norm( $a['phone'] ) ) >= 7 && substr( self::norm( $a['phone'] ), -8 ) === substr( self::norm( $b['phone'] ), -8 ) ) {
					$why = 'same phone';
				} elseif ( '' !== self::norm( $a['flight'] ) && self::norm( $a['flight'] ) === self::norm( $b['flight'] ) && self::norm( $a['to'] . $a['from'] ) === self::norm( $b['to'] . $b['from'] ) && $a['pax'] === $b['pax'] ) {
					$why = 'same flight and hotel';
				}
				if ( '' !== $why ) {
					$dup[ $i ][ $b['number'] ] = $why;
					$dup[ $j ][ $a['number'] ] = $why;
				}
			}
		}
		foreach ( $dup as $i => $with ) {
			$rows[ $i ]['flags'][] = array( 'key' => 'duplicate', 'tone' => 'red', 'text' => 'Possible duplicate of ' . implode( ', ', array_map( static fn( $num, $why ) => $num . ' (' . $why . ')', array_keys( $with ), $with ) ) );
		}
		foreach ( $rows as &$r ) {
			if ( 'cancelled' !== $r['status'] ) {
				if ( 'Transfer' !== $r['kind'] && '' === trim( $r['flight'] ) ) {
					$r['flags'][] = array( 'key' => 'no_flight', 'tone' => 'red', 'text' => 'No flight number' );
				}
				if ( ! $r['paid'] && ! $r['legacy'] ) {
					$r['flags'][] = array( 'key' => 'not_paid', 'tone' => 'red', 'text' => 'Not paid' );
				}
				if ( $r['_booked'] && strtotime( $r['utc'] . ' UTC' ) - $r['_booked'] < DAY_IN_SECONDS ) {
					$r['flags'][] = array( 'key' => 'last_minute', 'tone' => 'orange', 'text' => 'Booked less than 24 h before' );
				}
				$seat = (bool) array_filter( $r['extras'], static fn( $e ) => (bool) preg_match( '/seat|silla|booster/i', $e ) );
				if ( $seat ) {
					$r['flags'][] = array( 'key' => 'child_seat', 'tone' => 'blue', 'text' => 'Child seat' );
				} elseif ( $r['children'] ) {
					$r['flags'][] = array( 'key' => 'child_seat', 'tone' => 'orange', 'text' => 'Children, no child seat booked' );
				}
			}
			unset( $r['_bid'], $r['_booked'] );
		}
		unset( $r );
	}

	public static function day( array $q ): array {
		global $wpdb;
		$date    = self::date( (string) ( $q['date'] ?? '' ) );
		$iata    = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $q['airport'] ?? '' ) ) );
		$party   = (int) ( $q['provider'] ?? 0 );
		$all     = ! empty( $q['cancelled'] );
		// Every time zone is between UTC-12 and UTC+14: the UTC window covers the local day anywhere.
		$from = gmdate( 'Y-m-d H:i:s', strtotime( $date . ' 00:00:00 UTC' ) - 15 * HOUR_IN_SECONDS );
		$to   = gmdate( 'Y-m-d H:i:s', strtotime( $date . ' 23:59:59 UTC' ) + 13 * HOUR_IN_SECONDS );

		$b = self::t( 'bookings' );
		$l = self::t( 'booking_legs' );
		$p = self::t( 'parties' );
		$s = self::t( 'services' );
		$z = self::t( 'zones' );
		$a = self::t( 'airports' );
		$v = self::t( 'vehicle_types' );
		$dr = self::t( 'drivers' );
		$vh = self::t( 'vehicles' );

		$where  = 'l.pickup_at BETWEEN %s AND %s';
		$args   = array( $from, $to );
		$where .= $all ? " AND b.status <> 'held'" : " AND b.status IN ('confirmed','completed') AND l.status NOT IN ('cancelled','held')";
		if ( $party ) {
			$where .= ' AND l.party_id = %d';
			$args[] = $party;
		}
		$sql = "SELECT l.*, b.number, b.status bstatus, b.created_at booked_at, b.trip_type, b.channel, b.affiliate_id, b.first_name, b.last_name, b.email, b.phone,
				b.adults, b.children, b.total_cents btotal, b.currency, b.snapshot,
				p.name provider, p.phone pphone, v.name vehicle, z.name zone, z.provider_name zone_public,
				a.iata, a.timezone, dr.name driver, dr.phone dphone, vh.make_model, vh.plate
			FROM {$l} l JOIN {$b} b ON b.id = l.booking_id
			LEFT JOIN {$p} p ON p.id = l.party_id
			LEFT JOIN {$s} s ON s.id = l.service_id LEFT JOIN {$v} v ON v.id = s.vehicle_type_id
			LEFT JOIN {$z} z ON z.id = l.zone_id
			LEFT JOIN {$a} a ON a.id = COALESCE(s.airport_id, z.airport_id)
			LEFT JOIN {$dr} dr ON dr.id = l.driver_id
			LEFT JOIN {$vh} vh ON vh.id = l.vehicle_id
			WHERE {$where} ORDER BY l.pickup_at";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore

		// Extras per ride (or per booking when not tied to one ride).
		$ids    = array_unique( array_map( static fn( $r ) => (int) $r['booking_id'], $rows ) );
		$extras = array();
		if ( $ids ) {
			$x = self::t( 'booking_extras' );
			foreach ( $wpdb->get_results( 'SELECT booking_id, leg_id, name, qty, retail_cents, provider_cents FROM ' . $x . ' WHERE booking_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ) as $e ) { // phpcs:ignore
				$extras[ (int) $e['booking_id'] ][] = $e;
			}
		}
		$legs_per = array();
		foreach ( $rows as $r ) {
			$legs_per[ (int) $r['booking_id'] ] = ( $legs_per[ (int) $r['booking_id'] ] ?? 0 ) + 1;
		}

		// A group in several vehicles: each ride says which vehicle it is ("Minibus · 2 of 3").
		$car_n = array();
		$car_i = array();
		foreach ( $rows as $r ) {
			$k           = (int) $r['booking_id'] . ':' . $r['direction'];
			$car_n[ $k ] = ( $car_n[ $k ] ?? 0 ) + 1;
		}

		$out      = array();
		$airports = array();
		$parties  = array();
		foreach ( $rows as $r ) {
			$ck           = (int) $r['booking_id'] . ':' . $r['direction'];
			$car_i[ $ck ] = ( $car_i[ $ck ] ?? 0 ) + 1;
			$car_of       = $car_n[ $ck ] > 1 ? ' · ' . $car_i[ $ck ] . ' of ' . $car_n[ $ck ] : '';
			$snap = json_decode( (string) $r['snapshot'], true ) ?: array();
			$tz   = (string) ( $r['timezone'] ?: ( $snap['timezone'] ?? 'UTC' ) );
			try {
				$d = new DateTime( $r['pickup_at'], new DateTimeZone( 'UTC' ) );
				$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
			} catch ( Exception $e ) {
				continue;
			}
			if ( $d->format( 'Y-m-d' ) !== $date ) {
				continue;
			}
			$code = (string) ( $r['iata'] ?: ( $snap['iata'] ?? '' ) );
			if ( $code ) {
				$airports[ $code ] = ( $airports[ $code ] ?? 0 ) + 1;
			}
			if ( $iata && $code !== $iata ) {
				continue;
			}
			if ( (int) $r['party_id'] ) {
				$parties[ (int) $r['party_id'] ] = (string) $r['provider'];
			}
			$x   = array();
			$xr  = 0;
			$xp  = 0;
			foreach ( $extras[ (int) $r['booking_id'] ] ?? array() as $e ) {
				if ( (int) $e['leg_id'] && (int) $e['leg_id'] !== (int) $r['id'] ) {
					continue;
				}
				$x[] = ( (int) $e['qty'] > 1 ? (int) $e['qty'] . ' × ' : '' ) . $e['name'];
				$xr += (int) $e['retail_cents'] * max( 1, (int) $e['qty'] );
				$xp += (int) $e['provider_cents'] * max( 1, (int) $e['qty'] );
			}
			$dir   = (string) $r['direction'];
			$kind  = 'arrival' === $dir ? 'Arrival' : ( 'departure' === $dir ? 'Departure' : 'Transfer' );
			$det   = (array) ( $snap['details'] ?? array() );
			$notes = trim( (string) $r['notes'] );
			if ( '' === $notes && ! empty( $det['notes'] ) ) {
				$notes = (string) $det['notes'];
			}
			$state = (string) $r['status'];
			if ( 'cancelled' === $r['bstatus'] ) {
				$state = 'cancelled';
			} elseif ( 'new' === $state && $r['acknowledged_at'] ) {
				$state = 'seen';
			}
			$out[] = array(
				'leg_id'    => (int) $r['id'],
				'number'    => (string) $r['number'],
				'time'      => $d->format( 'H:i' ),
				'utc'       => (string) $r['pickup_at'],
				'airport'   => $code,
				'kind'      => $kind,
				'trip'      => 'round_trip' === $r['trip_type'] ? 'RT' : 'OW',
				'from'      => (string) $r['from_place'],
				'to'        => (string) $r['to_place'],
				'flight'    => trim( (string) $r['flight_airline'] . ' ' . (string) $r['flight_number'] ),
				'flight_at' => self::hm( (string) $r['flight_time'], $tz ),
				'traveler'  => trim( $r['first_name'] . ' ' . $r['last_name'] ),
				'phone'     => (string) $r['phone'],
				'email'     => (string) $r['email'],
				'pax'       => (int) $r['adults'] + (int) $r['children'],
				'children'  => (int) $r['children'],
				'bags'      => (int) $r['suitcases'] + (int) $r['carry_ons'],
				'vehicle'   => (string) ( $r['vehicle'] ?: ( $snap['vehicle'] ?? '' ) ) . $car_of,
				'party_id'  => (int) $r['party_id'],
				'provider'  => (string) ( $r['provider'] ?: '' ),
				'pphone'    => (string) $r['pphone'],
				'driver_id' => (int) $r['driver_id'],
				'vehicle_id'=> (int) $r['vehicle_id'],
				'driver'    => trim( (string) $r['driver'] . ( $r['dphone'] ? ' · ' . $r['dphone'] : '' ) ),
				'unit'      => trim( (string) $r['make_model'] . ( $r['plate'] ? ' · ' . $r['plate'] : '' ) ),
				'status'    => $state,
				'notes'     => $notes,
				'paid'      => in_array( $r['bstatus'], array( 'confirmed', 'completed' ), true ),
				'legacy'    => ! empty( $snap['legacy'] ),
				'channel'   => (string) $r['channel'],
				'affiliate' => (int) $r['affiliate_id'],
				'zone'      => (string) ( $r['zone_public'] ?: ( $r['zone'] ?: ( $snap['zone'] ?? '' ) ) ),
				'retail'    => (int) $r['retail_cents'] + $xr,
				'net'       => (int) $r['provider_cents'] + $xp,
				'extras'    => $x,
				'booked'    => $r['booked_at'] ? self::local( (string) $r['booked_at'], $tz ) : '',
				'_bid'      => (int) $r['booking_id'],
				'_booked'   => $r['booked_at'] ? strtotime( $r['booked_at'] . ' UTC' ) : 0,
			);
		}

		self::flag( $out );
		$flags = array();
		foreach ( $out as $r ) {
			foreach ( $r['flags'] as $f ) {
				$flags[ $f['key'] ] = ( $flags[ $f['key'] ] ?? 0 ) + 1;
			}
		}

		$count = static fn( string $k ) => count( array_filter( $out, static fn( $r ) => $r['status'] === $k ) );
		ksort( $airports );
		asort( $parties );
		$local = new DateTime( $date . ' 12:00:00' );
		return array(
			'date'     => $date,
			'label'    => $local->format( 'l j F Y' ),
			'prev'     => gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC' ) - DAY_IN_SECONDS ),
			'next'     => gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC' ) + DAY_IN_SECONDS ),
			'today'    => self::date( '' ),
			'rows'     => $out,
			'airports' => $airports,
			'parties'  => array_map( static fn( $id, $n ) => array( 'id' => $id, 'name' => $n ), array_keys( $parties ), array_values( $parties ) ),
			'totals'   => array(
				'rides'      => count( $out ),
				'pax'        => array_sum( array_column( $out, 'pax' ) ),
				'retail'     => array_sum( array_column( $out, 'retail' ) ),
				'net'        => array_sum( array_column( $out, 'net' ) ),
				'new'        => $count( 'new' ),
				'seen'       => $count( 'seen' ),
				'accepted'   => $count( 'accepted' ),
				'completed'  => $count( 'completed' ),
				'no_provider'=> count( array_filter( $out, static fn( $r ) => ! $r['party_id'] ) ),
				'flags'      => $flags,
			),
		);
	}

	/**
	 * The provider portal's day view: the same rides, only this provider's, without what the traveler paid,
	 * affiliates or our own flags. Comes with the provider's saved drivers and units so each ride can get one.
	 */
	public static function provider_day( int $pid, array $q ): array {
		$d = self::day( array( 'date' => (string) ( $q['date'] ?? '' ), 'provider' => $pid, 'cancelled' => ! empty( $q['cancelled'] ) ) );
		$keep = array( 'no_flight', 'child_seat', 'last_minute' );
		foreach ( $d['rows'] as &$r ) {
			unset( $r['retail'], $r['affiliate'], $r['channel'], $r['email'], $r['paid'], $r['legacy'], $r['provider'], $r['pphone'], $r['party_id'] );
			$r['flags'] = array_values( array_filter( $r['flags'], static fn( $f ) => in_array( $f['key'], $keep, true ) ) );
		}
		unset( $r );
		$t = $d['totals'];
		$d['totals'] = array(
			'rides'      => $t['rides'],
			'pax'        => $t['pax'],
			'net'        => $t['net'],
			'new'        => $t['new'] + $t['seen'],
			'accepted'   => $t['accepted'],
			'completed'  => $t['completed'],
			'no_driver'  => count( array_filter( $d['rows'], static fn( $r ) => ! $r['driver_id'] && 'cancelled' !== $r['status'] ) ),
		);
		unset( $d['parties'] );
		$d['drivers']       = self::drivers( $pid );
		$d['vehicles']      = self::units( $pid );
		$d['vehicle_types'] = array_map( static fn( $v ) => array( 'id' => (int) $v['id'], 'name' => $v['name'] ), ATC_Catalog::vehicle_types() );
		return $d;
	}

	/** Every saved driver of the provider (most used first), for the picker. */
	public static function drivers( int $pid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.id, d.name, d.phone, (SELECT COUNT(*) FROM ' . self::t( 'booking_legs' ) . ' l WHERE l.driver_id = d.id) used FROM ' . self::t( 'drivers' ) . " d WHERE d.party_id = %d AND d.status IN ('active','demo') ORDER BY used DESC, d.name", $pid ), ARRAY_A ); // phpcs:ignore
		return array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'name' => (string) $r['name'], 'phone' => (string) $r['phone'] ), $rows );
	}

	/** Every saved unit (car) of the provider, for the picker. */
	public static function units( int $pid ): array {
		return array_map(
			static fn( $v ) => array( 'id' => (int) $v['id'], 'label' => trim( $v['make_model'] . ( $v['plate'] ? ' · ' . $v['plate'] : '' ) ), 'type' => (string) $v['vehicle_type'] ),
			ATC_Catalog::vehicles( $pid )
		);
	}

	/** Add a unit from the day view (a unit number or a make and model, a plate, a category); saved for next time. */
	public static function add_unit( int $pid, array $in ) {
		$res = ATC_Catalog::save_vehicle( $pid, array( 'make_model' => $in['name'] ?? '', 'plate' => $in['plate'] ?? '', 'vehicle_type_id' => $in['vehicle_type_id'] ?? 0 ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'atc_vehicle', 'Give the unit a name or number and pick its category.', array( 'status' => 400 ) );
		}
		return array( 'id' => (int) $res['id'], 'vehicles' => self::units( $pid ) );
	}
}
