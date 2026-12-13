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
	/* ------------------------------------------------------------------
	 * App Review demo (10 Dec 2026): a hidden demo company for Apple and Google reviewers.
	 * Company "Demo Transfers (App Review)", status pending (never in search or the directory),
	 * login hello+appreview@airporttransportation.com (Noel sets the password in WP admin).
	 * Two Cancún rides in January: one new (to confirm), one accepted with driver and vehicle.
	 * Bookings ATAPPRV1/2, traveler hello+apptraveler@airporttransportation.com. No emails are sent.
	 * ------------------------------------------------------------------ */
	const REVIEW_EMAIL    = 'hello+appreview@airporttransportation.com';
	const REVIEW_TRAVELER = 'hello+apptraveler@airporttransportation.com';

	public static function review_party(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'parties' ) . " WHERE type = 'provider' AND email = %s LIMIT 1", self::REVIEW_EMAIL ) ); // phpcs:ignore
	}

	public static function review_load() {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$pid = self::review_party();
		if ( ! $pid ) {
			$cun = (int) $wpdb->get_var( 'SELECT id FROM ' . self::t( 'airports' ) . " WHERE iata = 'CUN' LIMIT 1" ); // phpcs:ignore
			$wpdb->insert( self::t( 'parties' ), array( 'type' => 'provider', 'name' => 'Demo Transfers (App Review)', 'country' => 'MX', 'email' => self::REVIEW_EMAIL, 'phone' => '+1 786 943 8732', 'languages' => 'English, Spanish', 'contact_name' => 'App Review', 'home_airport_id' => $cun ?: null, 'status' => 'pending', 'about' => 'Demo company for app store reviewers. Not a real provider; never shown on the site.', 'created_at' => $now, 'updated_at' => $now ) );
			$pid = (int) $wpdb->insert_id;
		}
		$uid = (int) email_exists( self::REVIEW_EMAIL );
		if ( ! $uid ) {
			$uid = wp_insert_user( array( 'user_login' => 'appreview', 'user_email' => self::REVIEW_EMAIL, 'user_pass' => wp_generate_password( 32, true, true ), 'display_name' => 'App Review', 'role' => 'atc_provider' ) );
			if ( is_wp_error( $uid ) ) {
				return $uid;
			}
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT party_id FROM ' . self::t( 'party_users' ) . ' WHERE party_id = %d AND user_id = %d', $pid, $uid ) ) ) { // phpcs:ignore
			$wpdb->insert( self::t( 'party_users' ), array( 'party_id' => $pid, 'user_id' => (int) $uid, 'role' => 'owner' ) );
		}
		if ( $wpdb->get_var( "SELECT id FROM " . self::t( 'bookings' ) . " WHERE number LIKE 'ATAPPRV%' LIMIT 1" ) ) { // phpcs:ignore
			return array( 'party' => $pid, 'user' => (int) $uid, 'bookings' => 'already there' );
		}
		$did = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'drivers' ) . ' WHERE party_id = %d LIMIT 1', $pid ) ); // phpcs:ignore
		if ( ! $did ) {
			$wpdb->insert( self::t( 'drivers' ), array( 'party_id' => $pid, 'name' => 'Carlos Demo', 'phone' => '+52 998 000 0000', 'languages' => 'English, Spanish', 'status' => 'active' ) );
			$did = (int) $wpdb->insert_id;
			$wpdb->insert( self::t( 'drivers' ), array( 'party_id' => $pid, 'name' => 'Ana Demo', 'phone' => '+52 998 000 0001', 'languages' => 'English, Spanish', 'status' => 'active' ) );
		}
		$svc = self::service( 'Private' ); // a Cancún minivan service (only used for the vehicle type)
		$vt  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT vehicle_type_id FROM ' . self::t( 'services' ) . ' WHERE id = %d', $svc ) ); // phpcs:ignore
		$vid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'vehicles' ) . ' WHERE party_id = %d LIMIT 1', $pid ) ); // phpcs:ignore
		if ( ! $vid ) {
			$wpdb->insert( self::t( 'vehicles' ), array( 'party_id' => $pid, 'vehicle_type_id' => $vt ?: 5, 'make_model' => 'Toyota Hiace', 'year' => 2023, 'plate' => 'DEMO-01', 'seats' => 8, 'status' => 'active' ) );
			$vid = (int) $wpdb->insert_id;
		}
		$tz    = new DateTimeZone( 'America/Cancun' );
		$rides = array(
			array( 'ATAPPRV1', 'Emma', 'Reviewer', '2027-01-15 14:30', 'American Airlines', 'AA1234', 'Hyatt Ziva Cancún', 'new', null, null ),
			array( 'ATAPPRV2', 'Liam', 'Reviewer', '2027-01-20 11:15', 'Delta', 'DL567', 'Hotel Xcaret México, Playa del Carmen', 'accepted', $did, $vid ),
		);
		$made = array();
		foreach ( $rides as $r ) {
			$loc = new DateTime( $r[3], $tz );
			$loc->setTimezone( new DateTimeZone( 'UTC' ) );
			$utc  = $loc->format( 'Y-m-d H:i:s' );
			$snap = array( 'demo' => true, 'app_review' => true, 'iata' => 'CUN', 'timezone' => 'America/Cancun', 'vehicle' => 'Minivan' );
			$wpdb->insert( self::t( 'bookings' ), array( 'number' => $r[0], 'status' => 'confirmed', 'channel' => 'web', 'trip_type' => 'one_way', 'first_name' => $r[1], 'last_name' => $r[2], 'email' => self::REVIEW_TRAVELER, 'phone' => '+1 305 555 0100', 'adults' => 2, 'children' => 0, 'retail_cents' => 6000, 'total_cents' => 6000, 'snapshot' => wp_json_encode( $snap ), 'service_code' => 'DEMO', 'created_at' => $now, 'updated_at' => $now ) );
			$bid = (int) $wpdb->insert_id;
			$wpdb->insert( self::t( 'booking_legs' ), array( 'booking_id' => $bid, 'direction' => 'arrival', 'service_id' => $svc ?: null, 'party_id' => $pid, 'pickup_at' => $utc, 'flight_airline' => $r[4], 'flight_number' => $r[5], 'flight_time' => $utc, 'from_place' => 'Cancún International Airport', 'to_place' => $r[6], 'suitcases' => 2, 'notes' => 'Demo ride for app review.', 'driver_id' => $r[8], 'vehicle_id' => $r[9], 'retail_cents' => 6000, 'provider_cents' => 4500, 'status' => $r[7], 'acknowledged_at' => 'accepted' === $r[7] ? $now : null ) );
			$made[] = $r[0];
		}
		return array( 'party' => $pid, 'user' => (int) $uid, 'login' => self::REVIEW_EMAIL, 'bookings' => $made, 'traveler' => self::REVIEW_TRAVELER );
	}
	/**
	 * Test bookings for a provider testing our API (ticket T00005, Ride Montenegro): 3 rides on its own services,
	 * marked TEST everywhere, status "new" so the company can accept/decline/assign through the API.
	 * snap demo = no reminders, no hand-over; no emails, no money lines, no payout. Re-runnable (no duplicates).
	 */
	public static function api_test( int $pid ) {
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name FROM ' . self::t( 'parties' ) . " WHERE id = %d AND type = 'provider'", $pid ), ARRAY_A ); // phpcs:ignore
		if ( ! $p ) {
			return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
		}
		$svcs = $wpdb->get_results( $wpdb->prepare( 'SELECT s.id, s.max_passengers, s.airport_id, a.iata, a.name airport, a.timezone, vt.name vt FROM ' . self::t( 'services' ) . ' s JOIN ' . self::t( 'airports' ) . ' a ON a.id = s.airport_id JOIN ' . self::t( 'vehicle_types' ) . " vt ON vt.id = s.vehicle_type_id WHERE s.party_id = %d AND s.status = 'live' ORDER BY s.max_passengers", $pid ), ARRAY_A ); // phpcs:ignore
		if ( ! $svcs ) {
			return new WP_Error( 'atc_demo', 'This provider has no live service to test with.', array( 'status' => 400 ) );
		}
		$now   = current_time( 'mysql', true );
		$big   = end( $svcs );
		$small = $svcs[0];
		$mid   = $svcs[ (int) floor( count( $svcs ) / 2 ) ];
		$day   = static fn( int $d ) => gmdate( 'Y-m-d', time() + $d * DAY_IN_SECONDS );
		// number suffix, service, direction, local time, airline, flight, place, adults, bags, provider cents
		$rides = array(
			array( 'A', $small, 'arrival', $day( 30 ) . ' 14:30', 'TEST Air', 'TS101', 'Hotel TEST, city centre', 2, 2, 4000 ),
			array( 'B', $big, 'departure', $day( 33 ) . ' 09:15', 'TEST Air', 'TS202', 'Villa TEST, old town', min( 6, (int) $big['max_passengers'] ), 5, 7000 ),
			array( 'C', $mid, 'arrival', $day( 37 ) . ' 21:40', 'TEST Air', 'TS303', 'Apartment TEST, seafront', min( 4, (int) $mid['max_passengers'] ), 4, 5500 ),
		);
		$made = array();
		foreach ( $rides as $r ) {
			$num = 'ATTEST' . $pid . $r[0];
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'bookings' ) . ' WHERE number = %s', $num ) ) ) { // phpcs:ignore
				$made[] = $num . ' (already there)';
				continue;
			}
			$s   = $r[1];
			$tz  = new DateTimeZone( (string) ( $s['timezone'] ?: 'UTC' ) );
			$loc = new DateTime( $r[3], $tz );
			$loc->setTimezone( new DateTimeZone( 'UTC' ) );
			$utc  = $loc->format( 'Y-m-d H:i:s' );
			$arr  = 'arrival' === $r[2];
			$ret  = (int) ( ceil( $r[9] * 1.34 / 100 ) * 100 );
			$ap   = (string) $s['airport'];
			$snap = array( 'demo' => true, 'api_test' => true, 'iata' => $s['iata'], 'timezone' => $tz->getName(), 'vehicle' => $s['vt'], 'details' => array( 'notes' => 'TEST BOOKING for your API integration. Do not send a driver.' ) );
			$wpdb->insert( self::t( 'bookings' ), array( 'number' => $num, 'status' => 'confirmed', 'channel' => 'web', 'trip_type' => 'one_way', 'first_name' => 'TEST', 'last_name' => 'Traveler ' . $r[0], 'email' => 'hello+apitest@airporttransportation.com', 'phone' => '+1 786 943 8732', 'adults' => $r[7], 'children' => 0, 'retail_cents' => $ret, 'total_cents' => $ret, 'snapshot' => wp_json_encode( $snap ), 'service_code' => 'TEST', 'created_at' => $now, 'updated_at' => $now ) );
			$bid = (int) $wpdb->insert_id;
			$wpdb->insert( self::t( 'booking_legs' ), array( 'booking_id' => $bid, 'direction' => $arr ? 'arrival' : 'departure', 'service_id' => (int) $s['id'], 'party_id' => $pid, 'pickup_at' => $utc, 'flight_airline' => $r[4], 'flight_number' => $r[5], 'flight_time' => $utc, 'from_place' => $arr ? $ap : $r[6], 'to_place' => $arr ? $r[6] : $ap, 'suitcases' => $r[8], 'notes' => 'TEST BOOKING for your API integration. Do not send a driver. You can accept, decline or assign a driver to test.', 'retail_cents' => $ret, 'provider_cents' => $r[9], 'status' => 'new' ) );
			ATC_Install::log( 'booking', $bid, 'api_test_made', array( 'party' => $pid ) );
			if ( class_exists( 'ATC_API' ) ) {
				ATC_API::webhook( $pid, 'booking.new', $num );
			}
			$made[] = $num;
		}
		return array( 'provider' => $p['name'], 'bookings' => $made );
	}

	/** Remove a provider's API test bookings: cancelled (a booking.cancelled webhook goes out if they set one). */
	public static function api_test_cancel( int $pid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, number FROM ' . self::t( 'bookings' ) . " WHERE number LIKE %s AND status <> 'cancelled'", 'ATTEST' . $pid . '%' ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			$wpdb->update( self::t( 'bookings' ), array( 'status' => 'cancelled', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $r['id'] ) );
			$wpdb->update( self::t( 'booking_legs' ), array( 'status' => 'cancelled' ), array( 'booking_id' => (int) $r['id'] ) );
			if ( class_exists( 'ATC_API' ) ) {
				ATC_API::webhook( $pid, 'booking.cancelled', (string) $r['number'] );
			}
		}
		return array( 'cancelled' => array_column( $rows, 'number' ) );
	}

	/**
	 * Put the review demo back as Apple/Google expect to find it: ATAPPRV1 and ATAPPRV5 waiting to be confirmed
	 * (no driver, no vehicle), the others accepted with a driver; ATAPPRV3/4 moved to tomorrow so "Next 24 h" isn't empty.
	 * No emails are sent.
	 */
	public static function review_reset() {
		global $wpdb;
		$pid = self::review_party();
		if ( ! $pid ) {
			return new WP_Error( 'atc_demo', 'Load the review demo first.', array( 'status' => 400 ) );
		}
		$b   = self::t( 'bookings' );
		$l   = self::t( 'booking_legs' );
		$did = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'drivers' ) . ' WHERE party_id = %d ORDER BY id LIMIT 1', $pid ) ); // phpcs:ignore
		$vid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'vehicles' ) . ' WHERE party_id = %d ORDER BY id LIMIT 1', $pid ) ); // phpcs:ignore
		$wpdb->query( "UPDATE {$l} l JOIN {$b} b ON b.id = l.booking_id SET l.status = 'new', l.driver_id = NULL, l.vehicle_id = NULL, l.acknowledged_at = NULL, l.completed_at = NULL WHERE b.number IN ('ATAPPRV1','ATAPPRV5')" ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "UPDATE {$l} l JOIN {$b} b ON b.id = l.booking_id SET l.status = 'accepted', l.driver_id = COALESCE(l.driver_id, %d), l.vehicle_id = COALESCE(l.vehicle_id, %d), l.completed_at = NULL WHERE b.number IN ('ATAPPRV2','ATAPPRV3','ATAPPRV4','ATAPPRV6')", $did, $vid ) ); // phpcs:ignore
		$tz  = new DateTimeZone( 'America/Cancun' );
		$tom = ( new DateTime( 'tomorrow', $tz ) )->format( 'Y-m-d' );
		foreach ( array( 'ATAPPRV3' => '10:40', 'ATAPPRV4' => '16:05' ) as $num => $hm ) {
			$d = new DateTime( $tom . ' ' . $hm, $tz );
			$d->setTimezone( new DateTimeZone( 'UTC' ) );
			$u = $d->format( 'Y-m-d H:i:s' );
			$wpdb->query( $wpdb->prepare( "UPDATE {$l} l JOIN {$b} b ON b.id = l.booking_id SET l.pickup_at = %s, l.flight_time = IF(l.direction = 'arrival', %s, l.flight_time) WHERE b.number = %s", $u, $u, $num ) ); // phpcs:ignore
		}
		$wpdb->query( "UPDATE {$b} SET status = 'confirmed' WHERE number LIKE 'ATAPPRV%'" ); // phpcs:ignore
		return array(
			'rides' => $wpdb->get_results( "SELECT b.number, l.status, l.pickup_at, l.driver_id FROM {$b} b JOIN {$l} l ON l.booking_id = b.id WHERE b.number LIKE 'ATAPPRV%' ORDER BY b.number", ARRAY_A ), // phpcs:ignore
		);
	}

	/** More demo rides for store screenshots (ATAPPRV3–6). Near-term ones are already accepted, so no alerts. */
	public static function review_more() {
		global $wpdb;
		$pid = self::review_party();
		if ( ! $pid ) {
			return new WP_Error( 'atc_demo', 'Load the review demo first.', array( 'status' => 400 ) );
		}
		if ( $wpdb->get_var( "SELECT id FROM " . self::t( 'bookings' ) . " WHERE number = 'ATAPPRV3'" ) ) { // phpcs:ignore
			return array( 'bookings' => 'already there' );
		}
		$now  = current_time( 'mysql', true );
		$svc  = self::service( 'Private' );
		$lux  = self::service( 'Luxury' );
		$dr   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'drivers' ) . ' WHERE party_id = %d ORDER BY id', $pid ) ) ); // phpcs:ignore
		$vid  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'vehicles' ) . ' WHERE party_id = %d LIMIT 1', $pid ) ); // phpcs:ignore
		$tz   = new DateTimeZone( 'America/Cancun' );
		$tom  = ( new DateTime( 'tomorrow', $tz ) )->format( 'Y-m-d' );
		// number, first, last, local pickup, airline, flight, place, direction, status, driver, vehicle, service, adults, children, bags, provider cents
		$rides = array(
			array( 'ATAPPRV3', 'Sophie', 'Martin', $tom . ' 10:40', 'Air France', 'AF438', 'Grand Velas Riviera Maya', 'arrival', 'accepted', $dr[0] ?? null, $vid, $lux, 2, 1, 3, 8500 ),
			array( 'ATAPPRV4', 'James', 'Walker', $tom . ' 16:05', 'United', 'UA1196', 'Hard Rock Hotel Cancún', 'departure', 'accepted', $dr[1] ?? null, $vid, $svc, 4, 0, 4, 4500 ),
			array( 'ATAPPRV5', 'Lucía', 'Fernández', '2027-01-08 13:20', 'Aeroméxico', 'AM542', 'Secrets Akumal Riviera Maya', 'arrival', 'new', null, null, $svc, 2, 2, 4, 6500 ),
			array( 'ATAPPRV6', 'Daniel', 'Kim', '2027-01-12 09:00', 'JetBlue', 'B6771', 'Breathless Cancún Soul', 'arrival', 'accepted', $dr[0] ?? null, $vid, $svc, 3, 0, 3, 4500 ),
		);
		$made = array();
		foreach ( $rides as $r ) {
			$loc = new DateTime( $r[3], $tz );
			$loc->setTimezone( new DateTimeZone( 'UTC' ) );
			$utc   = $loc->format( 'Y-m-d H:i:s' );
			$arr   = 'arrival' === $r[7];
			$ret   = (int) ( ceil( $r[15] * 1.34 / 100 ) * 100 );
			$snap  = array( 'demo' => true, 'app_review' => true, 'iata' => 'CUN', 'timezone' => 'America/Cancun', 'vehicle' => $r[11] === $lux ? 'Premium SUV' : 'Minivan' );
			$wpdb->insert( self::t( 'bookings' ), array( 'number' => $r[0], 'status' => 'confirmed', 'channel' => 'web', 'trip_type' => 'one_way', 'first_name' => $r[1], 'last_name' => $r[2], 'email' => self::REVIEW_TRAVELER, 'phone' => '+1 305 555 0100', 'adults' => $r[12], 'children' => $r[13], 'retail_cents' => $ret, 'total_cents' => $ret, 'snapshot' => wp_json_encode( $snap ), 'service_code' => 'DEMO', 'created_at' => $now, 'updated_at' => $now ) );
			$bid = (int) $wpdb->insert_id;
			$wpdb->insert( self::t( 'booking_legs' ), array( 'booking_id' => $bid, 'direction' => $arr ? 'arrival' : 'departure', 'service_id' => $r[11] ?: null, 'party_id' => $pid, 'pickup_at' => $utc, 'flight_airline' => $r[4], 'flight_number' => $r[5], 'flight_time' => $arr ? $utc : null, 'from_place' => $arr ? 'Cancún International Airport' : $r[6], 'to_place' => $arr ? $r[6] : 'Cancún International Airport', 'suitcases' => $r[14], 'notes' => 'Demo ride for app review.', 'driver_id' => $r[9], 'vehicle_id' => $r[10], 'retail_cents' => $ret, 'provider_cents' => $r[15], 'status' => $r[8], 'acknowledged_at' => 'accepted' === $r[8] ? $now : null ) );
			$made[] = $r[0];
		}
		return array( 'bookings' => $made );
	}
}
