<?php
/**
 * Drivers in the mobile app. The company invites a driver (portal → Drivers, or POST /drivers/{id}/invite);
 * the driver gets an email with a sign-in link that works once, for 7 days. The link opens the app
 * (airporttransportation://driver?c=…) through a small page at /driver-app/, which also shows the code
 * to paste if the app is not installed yet.
 *
 * Signed in, a driver has an app key tied to their company and to them (api_keys.driver_id). They see only
 * the rides assigned to them, with what they need on the road: no prices, no payouts.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Driver_App {

	const PATH     = 'driver-app';
	const LINK_TTL = 7 * DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 2 );
	}

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/* ---------- Invite and sign-in ---------- */

	/** Send the driver their sign-in link. $email (optional) saves a new email first. */
	public static function invite( int $pid, int $driver_id, string $email = '' ) {
		global $wpdb;
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'drivers' ) . " WHERE id = %d AND party_id = %d AND status = 'active'", $driver_id, $pid ), ARRAY_A );
		if ( ! $d ) {
			return new WP_Error( 'atc_driver', 'Driver not found.', array( 'status' => 404 ) );
		}
		$email = trim( $email );
		if ( '' !== $email ) {
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'atc_driver', 'That email doesn’t look right.', array( 'status' => 400 ) );
			}
			$d['email'] = strtolower( sanitize_email( $email ) );
		}
		if ( ! is_email( (string) $d['email'] ) ) {
			return new WP_Error( 'atc_driver_email', 'Add the driver’s email first: the sign-in link goes there.', array( 'status' => 400 ) );
		}
		if ( ! ATC_Partner::rate_ok( 'driver_invite', 30 ) ) {
			return new WP_Error( 'atc_slow', 'Too many invitations. Wait a few minutes.', array( 'status' => 429 ) );
		}
		$code = wp_generate_password( 32, false, false );
		$wpdb->update(
			self::t( 'drivers' ),
			array(
				'email'          => $d['email'],
				'app_code'       => hash( 'sha256', $code ),
				'app_code_until' => gmdate( 'Y-m-d H:i:s', time() + self::LINK_TTL ),
				'app_invited_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $driver_id )
		);
		$p    = ATC_Catalog::party( $pid );
		$co   = (string) ( $p['name'] ?? 'your company' );
		$url  = add_query_arg( 'c', $code, home_url( '/' . self::PATH . '/' ) );
		$body = ATC_Mail::p( 'Hi ' . esc_html( $d['name'] ) . ', ' . esc_html( $co ) . ' added you as a driver in the Airport Transportation app. In the app you see the rides they give you: time, flight, pickup, drop-off and the traveler’s phone.' )
			. ATC_Mail::p( 'Open this email on your phone and tap the button. The link works once, for 7 days. If the app is not installed yet, install it first, then tap the button again.' );
		ATC_Mail::send( (string) $d['email'], 'Sign in to the driver app · ' . $co, ATC_Mail::wrap( 'Your driver app', $body, 'Sign in to the app', $url ), array( 'kind' => 'driver_invite' ) );
		ATC_Install::log( 'driver', $driver_id, 'app_invited', array( 'party' => $pid ) );
		return array( 'ok' => true, 'email' => $d['email'], 'drivers' => ATC_Trips::drivers( $pid ) );
	}

	/** The code from the link → an app key for this driver. The link works once. */
	public static function sign_in( string $code, string $device ) {
		global $wpdb;
		if ( ! ATC_Partner::rate_ok( 'driver_link', 10 ) ) {
			return new WP_Error( 'atc_api_slow', 'Too many tries. Wait a few minutes.', array( 'status' => 429 ) );
		}
		$code = preg_replace( '/[^A-Za-z0-9]/', '', $code );
		if ( 32 !== strlen( $code ) ) {
			return new WP_Error( 'atc_api_link', 'This link is not complete. Open it again from the email.', array( 'status' => 400 ) );
		}
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'drivers' ) . " WHERE app_code = %s AND status = 'active'", hash( 'sha256', $code ) ), ARRAY_A );
		if ( ! $d || strtotime( $d['app_code_until'] . ' UTC' ) < time() ) {
			return new WP_Error( 'atc_api_link', 'This link has expired or was already used. Ask your company to send a new one.', array( 'status' => 401 ) );
		}
		$p = ATC_Catalog::party( (int) $d['party_id'] );
		if ( ! $p || in_array( $p['status'], array( 'closed', 'archived' ), true ) ) {
			return new WP_Error( 'atc_api_closed', 'This account is closed.', array( 'status' => 403 ) );
		}
		$wpdb->update( self::t( 'drivers' ), array( 'app_code' => null, 'app_code_until' => null ), array( 'id' => (int) $d['id'] ) );
		$k  = ATC_API::create( (int) $d['party_id'], 'app', 'App · driver ' . $d['name'] . ' · ' . sanitize_text_field( $device ?: 'phone' ), 0, (string) $d['email'] );
		$wpdb->update( ATC_API::t(), array( 'driver_id' => (int) $d['id'] ), array( 'id' => (int) $k['row']['id'] ) );
		ATC_Install::log( 'driver', (int) $d['id'], 'app_signed_in', array( 'key' => (int) $k['row']['id'] ) );
		return array( 'key' => $k['key'], 'kind' => 'driver', 'driver' => $d['name'], 'company' => $p['name'] );
	}

	/** Removed driver: every app key of theirs stops working, and their phones stop getting alerts. */
	public static function sign_out_driver( int $driver_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ATC_API::t() . ' SET revoked_at = %s WHERE driver_id = %d AND revoked_at IS NULL', gmdate( 'Y-m-d H:i:s' ), $driver_id ) ); // phpcs:ignore
		ATC_App_Push::forget_driver( $driver_id );
	}

	/** Which of this company's drivers are signed in to the app: driver id => number of keys. */
	public static function signed_in( int $pid ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT driver_id, COUNT(*) n FROM ' . ATC_API::t() . ' WHERE party_id = %d AND driver_id IS NOT NULL AND revoked_at IS NULL GROUP BY driver_id', $pid ), ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['driver_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/* ---------- The link page ---------- */

	public static function maybe_render(): void {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		if ( self::PATH !== $path ) {
			return;
		}
		$code = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $_GET['c'] ?? '' ) ); // phpcs:ignore
		$app  = 'airporttransportation://driver?c=' . rawurlencode( $code );
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		// The code is not checked here: opening the page must not use up the link.
		?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Driver app · Airport Transportation</title>
<style>body{margin:0;font:16px/1.5 -apple-system,system-ui,Segoe UI,Roboto,sans-serif;background:#F6F4F0;color:#15171C}main{max-width:480px;margin:0 auto;padding:32px 16px}h1{font-size:24px;margin:0 0 8px}.card{background:#fff;border:1px solid #E3DFD8;border-radius:14px;padding:18px;margin-top:16px}.btn{display:block;text-align:center;background:#FBA53E;color:#15171C;font-weight:800;text-decoration:none;border-radius:12px;padding:14px}code{display:block;font:15px Menlo,Consolas,monospace;word-break:break-all;background:#F6F4F0;border-radius:8px;padding:10px;margin-top:8px;user-select:all}.muted{color:#6D6D71;font-size:14px}</style>
</head><body><main>
<h1>Driver app</h1>
<?php if ( '' === $code ) : ?>
<p>This link is not complete. Open it again from the email.</p>
<?php else : ?>
<p>Tap the button to sign in to the Airport Transportation app as a driver.</p>
<a class="btn" href="<?php echo esc_attr( $app ); ?>">Open the app</a>
<div class="card"><strong>App not installed yet?</strong><p class="muted">Install the Airport Transportation app, then come back and tap the button. Or open the app, choose “I’m a driver” and paste this code:</p><code><?php echo esc_html( $code ); ?></code></div>
<?php endif; ?>
</main></body></html>
		<?php
		exit;
	}

	/* ---------- Rides of one driver ---------- */

	private static function select(): string {
		return 'SELECT l.*, b.number, b.status AS bstatus, b.first_name, b.last_name, b.phone, b.adults, b.children, b.snapshot, b.service_code_attempts, v.name AS vehicle, a.iata, a.timezone, vh.make_model, vh.plate
			FROM ' . self::t( 'booking_legs' ) . ' l
			JOIN ' . self::t( 'bookings' ) . ' b ON b.id = l.booking_id
			LEFT JOIN ' . self::t( 'services' ) . ' s ON s.id = l.service_id
			LEFT JOIN ' . self::t( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id
			LEFT JOIN ' . self::t( 'airports' ) . ' a ON a.id = s.airport_id
			LEFT JOIN ' . self::t( 'vehicles' ) . ' vh ON vh.id = l.vehicle_id';
	}

	/** today | upcoming | past, in the airport's local time. */
	public static function rides( int $pid, int $driver_id, string $filter ): array {
		global $wpdb;
		$filter = in_array( $filter, array( 'today', 'upcoming', 'past' ), true ) ? $filter : 'today';
		$now    = time();
		$base   = self::select() . " WHERE l.driver_id = %d AND l.party_id = %d AND b.status IN ('confirmed','completed') AND l.status NOT IN ('cancelled','released')";
		if ( 'today' === $filter ) {
			$sql = $wpdb->prepare( $base . ' AND l.pickup_at BETWEEN %s AND %s ORDER BY l.pickup_at ASC LIMIT 100', $driver_id, $pid, gmdate( 'Y-m-d H:i:s', $now - 36 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $now + 36 * HOUR_IN_SECONDS ) ); // phpcs:ignore
		} elseif ( 'upcoming' === $filter ) {
			$sql = $wpdb->prepare( $base . " AND l.status IN ('new','accepted') AND l.pickup_at >= %s ORDER BY l.pickup_at ASC LIMIT 100", $driver_id, $pid, gmdate( 'Y-m-d H:i:s', $now - 12 * HOUR_IN_SECONDS ) ); // phpcs:ignore
		} else {
			$sql = $wpdb->prepare( $base . ' AND l.pickup_at < %s ORDER BY l.pickup_at DESC LIMIT 50', $driver_id, $pid, gmdate( 'Y-m-d H:i:s', $now + 36 * HOUR_IN_SECONDS ) ); // phpcs:ignore
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) { // phpcs:ignore
			$tz    = (string) ( $r['timezone'] ?: 'UTC' );
			$day   = ATC_Mail::local( $r['pickup_at'], $tz, 'Y-m-d' );
			$today = ATC_Mail::local( gmdate( 'Y-m-d H:i:s', $now ), $tz, 'Y-m-d' );
			// Sort by the airport's own calendar day.
			if ( ( 'today' === $filter && $day !== $today ) || ( 'upcoming' === $filter && $day <= $today ) || ( 'past' === $filter && $day >= $today ) ) {
				continue;
			}
			$out[] = self::row( $r, false );
		}
		return array( 'filter' => $filter, 'rows' => $out );
	}

	/** One ride, if it is assigned to this driver. */
	public static function ride( int $pid, int $driver_id, int $leg_id ) {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( self::select() . ' WHERE l.id = %d AND l.driver_id = %d AND l.party_id = %d', $leg_id, $driver_id, $pid ), ARRAY_A ); // phpcs:ignore
		if ( ! $r || 'held' === $r['bstatus'] ) {
			return new WP_Error( 'atc_not_found', 'Ride not found. It may have been given to another driver.', array( 'status' => 404 ) );
		}
		return self::row( $r, true );
	}

	/** What a driver sees. No prices. */
	private static function row( array $r, bool $full ): array {
		$tz      = (string) ( $r['timezone'] ?: 'UTC' );
		$snap    = json_decode( (string) $r['snapshot'], true ) ?: array();
		$arrival = 'arrival' === $r['direction'];
		$pickup  = strtotime( $r['pickup_at'] . ' UTC' );
		$open    = in_array( $r['status'], array( 'new', 'accepted' ), true ) && 'confirmed' === $r['bstatus'];
		[ , $label ] = ATC_Trips::status_label( (string) $r['status'], (string) $r['bstatus'] );
		$state   = $open ? self::state( (int) $r['id'] ) : '';
		$out     = array(
			'leg'          => (int) $r['id'],
			'number'       => $r['number'],
			'day'          => ATC_Mail::local( $r['pickup_at'], $tz, 'D j M' ),
			'time'         => ATC_Mail::local( $r['pickup_at'], $tz, 'H:i' ),
			'date'         => ATC_Mail::local( $r['pickup_at'], $tz, 'Y-m-d' ),
			'direction'    => $arrival ? 'Arrival' : 'Departure',
			'flight'       => trim( (string) $r['flight_airline'] . ' ' . (string) $r['flight_number'] ) ?: ( $arrival ? 'Flight not given yet' : '' ),
			'flight_time'  => $r['flight_time'] ? ATC_Mail::local( $r['flight_time'], $tz, 'H:i' ) : '',
			'from'         => (string) $r['from_place'],
			'to'           => (string) $r['to_place'],
			'iata'         => (string) $r['iata'],
			'vehicle'      => (string) ( $r['vehicle'] ?: ( $snap['vehicle'] ?? '' ) ),
			'unit'         => trim( (string) $r['make_model'] . ( $r['plate'] ? ' · ' . $r['plate'] : '' ) ),
			'adults'       => (int) $r['adults'],
			'children'     => (int) $r['children'],
			'pax'          => (int) $r['adults'] + (int) $r['children'],
			'bags'         => (int) $r['suitcases'],
			'carry_ons'    => (int) $r['carry_ons'],
			'traveler'     => trim( $r['first_name'] . ' ' . $r['last_name'] ),
			'status'       => $state ? ( 'arrived' === $state ? 'Arrived' : 'On my way' ) : $label,
			'state'        => $state,
			'open'         => $open,
			'can_code'     => $open && $pickup - time() < 12 * HOUR_IN_SECONDS,
			'can_noshow'   => $open && time() > $pickup,
			'can_move'     => $open && $pickup - time() < 12 * HOUR_IN_SECONDS,
		);
		if ( ! $full ) {
			return $out;
		}
		$d   = (array) ( $snap['details'] ?? array() );
		$aid = (int) ( $snap['airport_id'] ?? 0 );
		if ( ! $aid && ! empty( $snap['iata'] ) ) {
			$a   = ATC_Search::find_airport( (string) $snap['iata'] );
			$aid = $a ? (int) $a['id'] : 0;
		}
		$out += array(
			'phone'    => (string) $r['phone'],
			'whatsapp' => ! empty( $snap['whatsapp'] ),
			'hotel'    => (string) ( $d['hotel_name'] ?? '' ),
			'notes'    => (string) ( $d['notes'] ?? '' ),
			'extras'   => array_values( array_map( static fn( $x ) => (string) ( $x['label'] ?? '' ), (array) ATC_Extras::lines( (int) $r['booking_id'] ) ) ),
			// Arrivals: the steps the traveler got to find the driver. Departures: the hotel or address.
			'meeting'  => $arrival ? ATC_Meeting::for_booking( $aid, (int) $r['party_id'] )['sets'] : array( array( 'terminal' => '', 'steps' => array( array( 'title' => 'Entrance or lobby of ' . $r['from_place'], 'text' => 'The traveler waits there at the pickup time.' ) ) ) ),
			'tries'    => max( 0, (int) ATC_Settings::get( 'service_code_attempts' ) - (int) $r['service_code_attempts'] ),
		);
		return $out;
	}

	/** Last thing the driver said about this ride in the app: on_way, arrived or ''. */
	private static function state( int $leg_id ): string {
		global $wpdb;
		$a = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT action FROM ' . self::t( 'events' ) . " WHERE object_type = 'leg' AND object_id = %d AND action IN ('driver_on_way','driver_arrived') ORDER BY id DESC LIMIT 1", $leg_id ) ); // phpcs:ignore
		return 'driver_arrived' === $a ? 'arrived' : ( 'driver_on_way' === $a ? 'on_way' : '' );
	}

	/* ---------- What a driver can do ---------- */

	/** "On my way" or "I'm here": logged on the ride, and the traveler's phone is told. */
	public static function mark( int $pid, int $driver_id, int $leg_id, string $state ) {
		global $wpdb;
		$ride = self::ride( $pid, $driver_id, $leg_id );
		if ( is_wp_error( $ride ) ) {
			return $ride;
		}
		if ( ! $ride['open'] ) {
			return new WP_Error( 'atc_closed', 'This ride is already closed.', array( 'status' => 409 ) );
		}
		if ( ! $ride['can_move'] ) {
			return new WP_Error( 'atc_early', 'You can do this from 12 hours before pickup.', array( 'status' => 409 ) );
		}
		$state = 'arrived' === $state ? 'arrived' : 'on_way';
		if ( $ride['state'] !== $state ) {
			ATC_Install::log( 'leg', $leg_id, 'driver_' . $state, array( 'driver' => $driver_id ) );
			$b    = ATC_Checkout::find( $ride['number'] );
			$l    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'booking_legs' ) . ' WHERE id = %d', $leg_id ), ARRAY_A );
			$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . self::t( 'drivers' ) . ' WHERE id = %d', $driver_id ) );
			if ( $b && $l ) {
				ATC_App_Push::driver_status( $b, $l, $state, $name ?: 'Your driver' );
			}
		}
		return self::ride( $pid, $driver_id, $leg_id );
	}

	public static function complete( int $pid, int $driver_id, int $leg_id, string $code ) {
		$ride = self::ride( $pid, $driver_id, $leg_id );
		if ( is_wp_error( $ride ) ) {
			return $ride;
		}
		$res = ATC_Trips::complete_with_code( $pid, $leg_id, $code );
		return is_wp_error( $res ) ? $res : self::ride( $pid, $driver_id, $leg_id );
	}

	public static function no_show( int $pid, int $driver_id, int $leg_id, string $note ) {
		$ride = self::ride( $pid, $driver_id, $leg_id );
		if ( is_wp_error( $ride ) ) {
			return $ride;
		}
		$res = ATC_Trips::no_show( $pid, $leg_id, $note );
		return is_wp_error( $res ) ? $res : self::ride( $pid, $driver_id, $leg_id );
	}
}
