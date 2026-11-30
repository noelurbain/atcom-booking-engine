<?php
/**
 * TEMPORARY: demo rides for Control → Operations, built from CAT's operation sheet of 30 Nov 2026
 * (assets/demo-ops.json). Everything it creates is marked so one call removes it all:
 * bookings numbered DEMO…, drivers and units with status "demo". No emails, no traveler emails stored,
 * rides are "accepted" so no at-risk alerts. Remove this file once the test is over.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Demo {

	const PARTY = 313; // Cancun Airport Transportation (Noel's own).

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/** CAT's services at CUN by class: Private → Minivan, Luxury → Premium SUV, Group → Minibus. */
	private static function service( string $cls ): int {
		global $wpdb;
		$want = array( 'Luxury' => 'Premium SUV', 'Group' => 'Minibus' )[ $cls ] ?? 'Minivan';
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT s.id FROM ' . self::t( 'services' ) . ' s JOIN ' . self::t( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id JOIN ' . self::t( 'airports' ) . " a ON a.id = s.airport_id WHERE s.party_id = %d AND a.iata = 'CUN' AND v.name = %s LIMIT 1", self::PARTY, $want ) ); // phpcs:ignore
	}

	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'bookings' ) . " WHERE number LIKE 'DEMO%'" ); // phpcs:ignore
	}

	public static function load() {
		global $wpdb;
		if ( self::count() ) {
			return new WP_Error( 'atc_demo', 'Demo rides are already loaded. Remove them first.', array( 'status' => 400 ) );
		}
		$rows = json_decode( (string) file_get_contents( ATC_DIR . 'assets/demo-ops.json' ), true );
		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'atc_demo', 'Demo file missing.', array( 'status' => 500 ) );
		}
		// One deliberate duplicate, to see the flag: CAT 42 booked a second time, 10 minutes later.
		foreach ( $rows as $r ) {
			if ( 'CAT 42' === $r['ref'] ) {
				$r['ref']   = 'CAT 42 (copy)';
				$r['time']  = '12:10';
				$r['notes'] = 'Demo: same traveler booked twice.';
				$rows[]     = $r;
			}
		}
		$tz      = new DateTimeZone( 'America/Cancun' );
		$day     = ( new DateTime( 'now', $tz ) )->format( 'Y-m-d' );
		$now     = current_time( 'mysql', true );
		$drivers = array();
		$units   = array();
		$n       = 0;
		foreach ( $rows as $r ) {
			++$n;
			$svc = self::service( (string) $r['cls'] );
			$loc = new DateTime( $day . ' ' . $r['time'], $tz );
			$loc->setTimezone( new DateTimeZone( 'UTC' ) );
			$utc = $loc->format( 'Y-m-d H:i:s' );
			// Driver and unit as on the sheet (made once per name, marked demo).
			$did = null;
			$vid = null;
			$dn  = trim( (string) $r['driver'] );
			if ( '' !== $dn && 'PROVEEDOR' !== strtoupper( $dn ) ) {
				if ( ! isset( $drivers[ $dn ] ) ) {
					$wpdb->insert( self::t( 'drivers' ), array( 'party_id' => self::PARTY, 'name' => ucwords( strtolower( $dn ) ), 'status' => 'demo' ) );
					$drivers[ $dn ] = (int) $wpdb->insert_id;
				}
				$did = $drivers[ $dn ];
			}
			$un = trim( (string) $r['unit'] );
			if ( '' !== $un ) {
				if ( ! isset( $units[ $un ] ) ) {
					$vt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT vehicle_type_id FROM ' . self::t( 'services' ) . ' WHERE id = %d', $svc ) ); // phpcs:ignore
					$wpdb->insert( self::t( 'vehicles' ), array( 'party_id' => self::PARTY, 'vehicle_type_id' => $vt, 'make_model' => $un, 'plate' => null, 'status' => 'demo' ) );
					$units[ $un ] = (int) $wpdb->insert_id;
				}
				$vid = $units[ $un ];
			}
			$named   = (bool) preg_match( '/\s/', (string) $r['name'] );
			$parts   = $named ? explode( ' ', trim( (string) $r['name'] ), 2 ) : array( (string) $r['name'], '' );
			$net     = (int) round( (float) $r['net_mxn'] / 17.5 * 100 );
			$xnet    = (int) round( (float) $r['extras_mxn'] / 17.5 * 100 );
			$retail  = (int) ( ceil( $net * 1.33 / 100 ) * 100 );
			$xretail = (int) round( $xnet * 1.33 );
			$snap    = array( 'demo' => true, 'iata' => 'CUN', 'timezone' => 'America/Cancun', 'vehicle' => $r['cls'], 'details' => array( 'notes' => $r['notes'] ) );
			$wpdb->insert(
				self::t( 'bookings' ),
				array(
					'number'       => sprintf( 'DEMO%03d', $n ),
					'status'       => 'confirmed',
					'channel'      => $r['affiliate'] ? 'affiliate' : 'web',
					'trip_type'    => $r['trip'],
					'first_name'   => $parts[0],
					'last_name'    => $parts[1] ?? '',
					'email'        => '',
					'phone'        => $r['phone'] ? '+1 ' . $r['phone'] : '',
					'adults'       => max( 1, (int) $r['pax'] ),
					'children'     => 0,
					'retail_cents' => $retail + $xretail,
					'total_cents'  => $retail + $xretail,
					'snapshot'     => wp_json_encode( $snap ),
					'service_code' => 'DEMO',
					'created_at'   => gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS ),
					'updated_at'   => $now,
				)
			);
			$bid     = (int) $wpdb->insert_id;
			$arr     = 'arrival' === $r['kind'];
			$airport = 'Cancún International Airport';
			$fl      = trim( (string) $r['flight'] );
			// "Air Canada 1811" → Air Canada + 1811; "United UA1196" → United + UA1196; "Jetblue B6 771" → Jetblue + B6771.
			$fnum = '';
			$fair = $fl;
			if ( preg_match( '/^(.*?)\s+([A-Z0-9]{2})\s?(\d{1,4})$/i', $fl, $m ) && preg_match( '/\d|^[A-Z]{2}$/', $m[2] ) && ! preg_match( '/^[a-z]+$/', $m[2] ) ) {
				$fair = trim( $m[1] );
				$fnum = strtoupper( $m[2] ) . $m[3];
			} elseif ( preg_match( '/^(.*?)\s*([A-Z]{2})(\d{1,4})$/', $fl, $m ) && '' !== trim( $m[1] ) ) {
				$fair = trim( $m[1] );
				$fnum = $m[2] . $m[3];
			} elseif ( preg_match( '/^(.*?)\s+(\d{1,4})$/', $fl, $m ) ) {
				$fair = trim( $m[1] );
				$fnum = $m[2];
			}
			$wpdb->insert(
				self::t( 'booking_legs' ),
				array(
					'booking_id'      => $bid,
					'direction'       => $arr ? 'arrival' : 'departure',
					'service_id'      => $svc,
					'party_id'        => self::PARTY,
					'zone_id'         => (int) $r['zone'] ?: null,
					'pickup_at'       => $utc,
					'flight_airline'  => $fair,
					'flight_number'   => $fnum,
					'flight_time'     => $arr ? $utc : null,
					'from_place'      => $arr ? $airport : $r['place'],
					'to_place'        => $arr ? $r['place'] : $airport,
					'suitcases'       => (int) $r['pax'],
					'notes'           => trim( $r['notes'] . ( $r['late'] ? ' · ' . $r['late'] : '' ) ),
					'driver_id'       => $did,
					'vehicle_id'      => $vid,
					'retail_cents'    => $retail,
					'provider_cents'  => $net,
					'status'          => 'accepted',
					'acknowledged_at' => $now,
				)
			);
			$lid = (int) $wpdb->insert_id;
			foreach ( (array) $r['extras'] as $x ) {
				$wpdb->insert( self::t( 'booking_extras' ), array( 'booking_id' => $bid, 'leg_id' => $lid, 'extra_id' => 0, 'qty' => (int) $x[0], 'retail_cents' => 0, 'provider_cents' => 0, 'name' => (string) $x[1], 'unit' => 'per_booking' ) );
			}
		}
		return array( 'loaded' => $n, 'date' => $day );
	}

	public static function clear(): array {
		global $wpdb;
		$b   = self::t( 'bookings' );
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$b} WHERE number LIKE 'DEMO%'" ) ); // phpcs:ignore
		if ( $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( 'DELETE FROM ' . self::t( 'booking_extras' ) . " WHERE booking_id IN ({$in})" ); // phpcs:ignore
			$wpdb->query( 'DELETE FROM ' . self::t( 'booking_legs' ) . " WHERE booking_id IN ({$in})" ); // phpcs:ignore
			$wpdb->query( "DELETE FROM {$b} WHERE id IN ({$in})" ); // phpcs:ignore
		}
		// Noel (30 Nov): keep CAT's drivers and units from the sheet as real ones, editable in the portal.
		$d = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'drivers' ) . " SET status = 'active' WHERE party_id = %d AND status = 'demo'", self::PARTY ) ); // phpcs:ignore
		$v = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'vehicles' ) . " SET status = 'active' WHERE party_id = %d AND status = 'demo'", self::PARTY ) ); // phpcs:ignore
		return array( 'removed' => count( $ids ), 'drivers' => $d, 'units' => $v, 'left' => self::count() );
	}
}
