<?php
/**
 * Push notifications in the mobile app, through Expo's push service (https://exp.host/--/api/v2/push/send).
 * The app sends us its Expo push token after sign-in; we keep one row per phone in app_tokens.
 *
 * Who gets what (the same moments as the emails and browser alerts):
 * - company (provider staff): every alert the portal's browser push gets (new booking to confirm, changed,
 *   cancelled, moved, "please confirm"), plus the day-before reminder;
 * - driver: a ride assigned to them (or taken off them), and the day-before reminder;
 * - traveler: booking confirmed, driver assigned (name and vehicle), driver on the way / arrived, the day before.
 *
 * Sends are queued during the request and go out at shutdown in batches of 100. Phones that uninstalled
 * the app (DeviceNotRegistered) are deleted.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_App_Push {

	const SEND_URL = 'https://exp.host/--/api/v2/push/send';

	private static array $queue = array();

	public static function init(): void {
		add_action( 'shutdown', array( __CLASS__, 'flush' ), 100 );
		add_action( 'atc_booking_confirmed', array( __CLASS__, 'booking_confirmed' ), 20 );
		add_action( 'atc_driver_assigned', array( __CLASS__, 'driver_assigned' ), 10, 4 );
		add_action( 'atc_hourly', array( __CLASS__, 'day_before' ), 20 );
	}

	private static function t(): string {
		return ATC_Schema::table( 'app_tokens' );
	}

	/* ---------- Tokens ---------- */

	public static function valid_token( string $token ): bool {
		return (bool) preg_match( '/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]{10,190}\]$/', $token );
	}

	/**
	 * Save a phone's token. $who: role (company|driver|traveler), party_id, driver_id, key_id, email.
	 * The same phone signing in as someone else replaces its row.
	 */
	public static function register( string $token, string $platform, array $who ) {
		global $wpdb;
		$token = trim( $token );
		if ( ! self::valid_token( $token ) ) {
			return new WP_Error( 'atc_push_token', 'This is not an Expo push token.', array( 'status' => 400 ) );
		}
		$row = array(
			'token'      => $token,
			'platform'   => in_array( $platform, array( 'ios', 'android' ), true ) ? $platform : '',
			'role'       => in_array( $who['role'] ?? '', array( 'company', 'driver', 'traveler' ), true ) ? $who['role'] : 'company',
			'party_id'   => (int) ( $who['party_id'] ?? 0 ) ?: null,
			'driver_id'  => (int) ( $who['driver_id'] ?? 0 ) ?: null,
			'key_id'     => (int) ( $who['key_id'] ?? 0 ) ?: null,
			'email'      => '' !== (string) ( $who['email'] ?? '' ) ? strtolower( mb_substr( (string) $who['email'], 0, 190 ) ) : null,
			'fails'      => 0,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		$hash = md5( $token );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE token_hash = %s', $hash ) ); // phpcs:ignore
		if ( $id ) {
			$wpdb->update( self::t(), $row, array( 'id' => $id ) );
		} else {
			$wpdb->insert( self::t(), $row + array( 'token_hash' => $hash, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			$id = (int) $wpdb->insert_id;
		}
		return array( 'ok' => true, 'id' => $id, 'role' => $row['role'] );
	}

	public static function unregister( string $token ): void {
		global $wpdb;
		$wpdb->delete( self::t(), array( 'token_hash' => md5( trim( $token ) ) ) );
	}

	/** Sign out or a revoked key: its phones stop getting alerts. */
	public static function forget_key( int $key_id ): void {
		global $wpdb;
		if ( $key_id ) {
			$wpdb->delete( self::t(), array( 'key_id' => $key_id ) );
		}
	}

	public static function forget_driver( int $driver_id ): void {
		global $wpdb;
		if ( $driver_id ) {
			$wpdb->delete( self::t(), array( 'driver_id' => $driver_id, 'role' => 'driver' ) );
		}
	}

	/** Rows for one role, only while the app key they came with still works. */
	private static function rows( string $where, array $args ): array {
		global $wpdb;
		$k = ATC_API::t();
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT t.* FROM ' . self::t() . " t LEFT JOIN {$k} k ON k.id = t.key_id WHERE {$where} AND ( t.key_id IS NULL OR k.revoked_at IS NULL )", ...$args ), ARRAY_A ); // phpcs:ignore
	}

	/** Is any phone signed up at all? Saves work in the hourly run. */
	public static function has_any(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( 'SELECT id FROM ' . self::t() . ' LIMIT 1' ); // phpcs:ignore
	}

	/* ---------- Queueing ---------- */

	/** $msg: title, body, data (kind, number, leg). */
	public static function to_party( int $party_id, array $msg ): void {
		if ( $party_id ) {
			self::queue( self::rows( "t.role = 'company' AND t.party_id = %d", array( $party_id ) ), $msg );
		}
	}

	public static function to_driver( int $driver_id, array $msg ): void {
		if ( $driver_id ) {
			self::queue( self::rows( "t.role = 'driver' AND t.driver_id = %d", array( $driver_id ) ), $msg );
		}
	}

	public static function to_traveler( string $email, array $msg ): void {
		$email = strtolower( trim( $email ) );
		if ( is_email( $email ) ) {
			self::queue( self::rows( "t.role = 'traveler' AND t.email = %s", array( $email ) ), $msg );
		}
	}

	/**
	 * The portal's browser alerts reach the company's phones too (called from ATC_Push::to_party).
	 * The alert's portal link says which booking it is about.
	 */
	public static function from_web_push( int $party_id, array $msg ): void {
		$url  = (string) ( $msg['url'] ?? '' );
		$data = array( 'kind' => 'company' );
		if ( preg_match( '#/portal/bookings/([A-Za-z0-9]+)/#', $url, $m ) ) {
			$data += array( 'number' => $m[1] );
		}
		self::to_party( $party_id, array( 'title' => (string) ( $msg['title'] ?? '' ), 'body' => (string) ( $msg['body'] ?? '' ), 'data' => $data ) );
	}

	private static function queue( array $rows, array $msg ): void {
		foreach ( $rows as $r ) {
			self::$queue[] = array( $r, $msg );
		}
	}

	/* ---------- Sending ---------- */

	public static function flush(): void {
		if ( ! self::$queue ) {
			return;
		}
		$queue       = self::$queue;
		self::$queue = array();
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		$seen = array();
		$msgs = array();
		$rows = array();
		foreach ( $queue as [ $row, $msg ] ) {
			$key = $row['id'] . '|' . md5( (string) wp_json_encode( $msg ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$msgs[]       = array(
				'to'        => (string) $row['token'],
				'title'     => mb_substr( (string) ( $msg['title'] ?? 'Airport Transportation' ), 0, 120 ),
				'body'      => mb_substr( (string) ( $msg['body'] ?? '' ), 0, 300 ),
				'data'      => (array) ( $msg['data'] ?? array() ) + array( 'role' => (string) $row['role'] ),
				'sound'     => 'default',
				'priority'  => 'high',
				'channelId' => 'default',
			);
			$rows[]       = $row;
		}
		foreach ( array_chunk( array_keys( $msgs ), 100 ) as $chunk ) {
			self::send_batch( array_map( static fn( $i ) => $msgs[ $i ], $chunk ), array_map( static fn( $i ) => $rows[ $i ], $chunk ) );
		}
	}

	/** One call to Expo with up to 100 messages; tickets come back in the same order. */
	private static function send_batch( array $msgs, array $rows ): void {
		global $wpdb;
		$headers = array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' );
		// Only if Expo "enhanced push security" is turned on for the project: the token goes in wp-config.php.
		if ( defined( 'ATC_EXPO_ACCESS_TOKEN' ) && ATC_EXPO_ACCESS_TOKEN ) {
			$headers['Authorization'] = 'Bearer ' . ATC_EXPO_ACCESS_TOKEN;
		}
		$res = wp_remote_post( self::SEND_URL, array( 'timeout' => 10, 'headers' => $headers, 'body' => wp_json_encode( $msgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			ATC_Install::log( 'push', 0, 'app_push_failed', array( 'error' => is_wp_error( $res ) ? $res->get_error_message() : (int) wp_remote_retrieve_response_code( $res ), 'count' => count( $msgs ) ) );
			return;
		}
		$out     = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$tickets = (array) ( $out['data'] ?? array() );
		$now     = gmdate( 'Y-m-d H:i:s' );
		foreach ( $rows as $i => $row ) {
			$tk = (array) ( $tickets[ $i ] ?? array() );
			if ( 'ok' === ( $tk['status'] ?? '' ) ) {
				$wpdb->update( self::t(), array( 'fails' => 0, 'last_ok_at' => $now ), array( 'id' => (int) $row['id'] ) );
			} elseif ( 'DeviceNotRegistered' === ( $tk['details']['error'] ?? '' ) ) {
				$wpdb->delete( self::t(), array( 'id' => (int) $row['id'] ) ); // the app was uninstalled or alerts turned off
			} else {
				$fails = (int) $row['fails'] + 1;
				if ( $fails >= 20 ) {
					$wpdb->delete( self::t(), array( 'id' => (int) $row['id'] ) );
				} else {
					$wpdb->update( self::t(), array( 'fails' => $fails ), array( 'id' => (int) $row['id'] ) );
				}
			}
		}
	}

	/* ---------- The moments ---------- */

	private static function when( ?string $utc, array $b ): string {
		return ATC_Mail::local( $utc, (string) ( $b['snap']['timezone'] ?? 'UTC' ), 'D j M, H:i' );
	}

	/** Paid: the traveler's phone. (The provider's phones get the "new booking" through the web push.) */
	public static function booking_confirmed( $booking_id ): void {
		$b = ATC_Checkout::find( '', (int) $booking_id );
		if ( ! $b || ! empty( $b['snap']['legacy'] ) || ATC_Estimates::on_hold( $b ) ) {
			return;
		}
		self::to_traveler(
			(string) $b['email'],
			array(
				'title' => '✅ Booking confirmed · ' . $b['number'],
				'body'  => ATC_Mail::subject_route( $b ) . ' · ' . self::when( $b['legs'][0]['pickup_at'] ?? null, $b ),
				'data'  => array( 'kind' => 'booking', 'number' => $b['number'] ),
			)
		);
	}

	/** A ride got a driver (or another one, or another vehicle). Fired by ATC_Trips::assign. */
	public static function driver_assigned( $leg_id, $driver_id, $old_driver_id, $vehicle_id ): void {
		global $wpdb;
		$leg_id    = (int) $leg_id;
		$driver_id = (int) $driver_id;
		$old       = (int) $old_driver_id;
		$l         = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ATC_Schema::table( 'booking_legs' ) . ' WHERE id = %d', $leg_id ), ARRAY_A );
		$b         = $l ? ATC_Checkout::find( '', (int) $l['booking_id'] ) : null;
		if ( ! $l || ! $b || strtotime( $l['pickup_at'] . ' UTC' ) < time() - HOUR_IN_SECONDS ) {
			return;
		}
		$when  = self::when( $l['pickup_at'], $b );
		$route = trim( $l['from_place'] . ' → ' . $l['to_place'] );
		if ( $old && $old !== $driver_id ) {
			self::to_driver( $old, array( 'title' => '↩️ Ride taken off your list · ' . $when, 'body' => $route . ' · ' . $b['number'], 'data' => array( 'kind' => 'driver_ride', 'leg' => $leg_id ) ) );
		}
		if ( ! $driver_id ) {
			return;
		}
		if ( $old !== $driver_id ) {
			$pax = (int) $b['adults'] + (int) $b['children'];
			self::to_driver( $driver_id, array( 'title' => '🚗 New ride · ' . $when, 'body' => $route . ' · ' . trim( $b['first_name'] . ' ' . $b['last_name'] ) . ' · ' . $pax . ' pax', 'data' => array( 'kind' => 'driver_ride', 'leg' => $leg_id ) ) );
		}
		$d = $wpdb->get_row( $wpdb->prepare( 'SELECT name FROM ' . ATC_Schema::table( 'drivers' ) . ' WHERE id = %d', $driver_id ), ARRAY_A );
		$v = (int) $vehicle_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT make_model, plate FROM ' . ATC_Schema::table( 'vehicles' ) . ' WHERE id = %d', (int) $vehicle_id ), ARRAY_A ) : null;
		$car = $v ? trim( $v['make_model'] . ( $v['plate'] ? ' · ' . $v['plate'] : '' ) ) : '';
		self::to_traveler(
			(string) $b['email'],
			array(
				'title' => '🚗 Your driver: ' . ( $d['name'] ?? 'assigned' ),
				'body'  => ( $car ? $car . ' · ' : '' ) . $when . ' · ' . $b['number'],
				'data'  => array( 'kind' => 'booking', 'number' => $b['number'] ),
			)
		);
	}

	/** The driver pressed "On my way" or "I'm here" in the app. */
	public static function driver_status( array $b, array $l, string $state, string $driver_name ): void {
		$msg = 'arrived' === $state
			? array( 'title' => '📍 Your driver is here', 'body' => $driver_name . ' is waiting for you' . ( 'arrival' === $l['direction'] ? ' at the meeting point.' : ' at ' . $l['from_place'] . '.' ) )
			: array( 'title' => '🚗 Your driver is on the way', 'body' => $driver_name . ' is on the way for your ' . ( 'arrival' === $l['direction'] ? 'airport pickup.' : 'ride to the airport.' ) );
		self::to_traveler( (string) $b['email'], $msg + array( 'data' => array( 'kind' => 'booking', 'number' => $b['number'] ) ) );
	}

	/** The day before (rides picking up in 20 to 28 hours), once per ride: company, driver and traveler phones. */
	public static function day_before(): void {
		global $wpdb;
		if ( ! self::has_any() ) {
			return;
		}
		$t    = ATC_Schema::table( 'bookings' );
		$l    = ATC_Schema::table( 'booking_legs' );
		$now  = time();
		$legs = $wpdb->get_results( $wpdb->prepare( "SELECT l.* FROM {$l} l JOIN {$t} b ON b.id = l.booking_id WHERE b.status = 'confirmed' AND b.snapshot NOT LIKE '%%\"legacy\":true%%' AND l.status IN ('new','accepted') AND l.pickup_at BETWEEN %s AND %s LIMIT 200", gmdate( 'Y-m-d H:i:s', $now + 20 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $now + 28 * HOUR_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $legs as $leg ) {
			$b    = ATC_Checkout::find( '', (int) $leg['booking_id'] );
			$done = (array) ( $b['snap']['app_reminded'] ?? array() );
			if ( ! $b || in_array( (int) $leg['id'], $done, true ) ) {
				continue;
			}
			$done[]                    = (int) $leg['id'];
			$b['snap']['app_reminded'] = $done;
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );

			$when   = self::when( $leg['pickup_at'], $b );
			$route  = trim( $leg['from_place'] . ' → ' . $leg['to_place'] );
			$is_arr = 'arrival' === $leg['direction'];
			$pid    = (int) $leg['party_id'];
			if ( $pid && ! ATC_Estimates::is( $pid ) ) {
				self::to_party( $pid, array( 'title' => '⏰ Tomorrow · ' . $when, 'body' => $route . ' · ' . $b['number'] . ( $leg['driver_id'] ? '' : ' · no driver assigned yet' ), 'data' => array( 'kind' => 'company', 'number' => $b['number'], 'leg' => (int) $leg['id'] ) ) );
			}
			if ( (int) $leg['driver_id'] ) {
				self::to_driver( (int) $leg['driver_id'], array( 'title' => '⏰ Tomorrow · ' . $when, 'body' => $route . ' · ' . trim( $b['first_name'] . ' ' . $b['last_name'] ), 'data' => array( 'kind' => 'driver_ride', 'leg' => (int) $leg['id'] ) ) );
			}
			self::to_traveler( (string) $b['email'], array( 'title' => $is_arr ? '✈️ Your airport pickup is tomorrow' : '🧳 Your ride to the airport is tomorrow', 'body' => $when . ' · ' . $route . '. Check your flight details are right.', 'data' => array( 'kind' => 'booking', 'number' => $b['number'] ) ) );
		}
	}
}
