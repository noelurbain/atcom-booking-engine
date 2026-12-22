<?php
/**
 * Traveler accounts, for the app and the website. No password: we email a 6-digit code (or the traveler uses the
 * My bookings link, which proves the same thing). The account keeps what a traveler types on every booking
 * (name, mobile, country, usual note for the driver) and the people who often travel with them.
 *
 * The account belongs to a verified email, and shows every booking made with that email. A signed-in phone or
 * browser holds an API key of kind "traveler": the app sends it as a Bearer key, the website keeps it in an
 * HttpOnly cookie. Deleting the account removes the details, the saved people and every sign-in; bookings stay,
 * because we must keep them (payments, the ride itself).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Traveler {

	const COOKIE      = 'atc_acct';
	const HINT        = 'atc_in';
	const OPEN_PATH   = 'account-open';
	const CODE_TTL    = 15 * MINUTE_IN_SECONDS;
	const CODE_TRIES  = 5;
	const CODE_SENDS  = 3;   // per email, per CODE_TTL
	const IDLE_DAYS   = 180; // a sign-in not used for this long stops working
	const MAX_PEOPLE  = 20;
	const RELATIONS   = array( 'partner', 'child', 'family', 'friend', 'colleague', 'other' );
	const SEATS       = array( '', 'infant', 'child', 'booster' );

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_open' ), 1 );
	}

	private static function t( string $n = 'travelers' ): string {
		return ATC_Schema::table( $n );
	}

	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	private static function clean_email( string $email ): string {
		$email = strtolower( trim( sanitize_email( $email ) ) );
		return is_email( $email ) && strlen( $email ) <= 190 ? $email : '';
	}

	private static function err( string $code, string $msg, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $msg, array( 'status' => $status ) );
	}

	/* ---------- Sign-in ---------- */

	/** Email a 6-digit code. The answer never says whether the email already has an account or bookings. */
	public static function send_code( string $email ) {
		$email = self::clean_email( $email );
		if ( '' === $email ) {
			return self::err( 'atc_email', 'Please check the email.' );
		}
		$sends = 'atc_tsend_' . md5( $email );
		$n     = (int) get_transient( $sends );
		if ( $n >= self::CODE_SENDS || ! ATC_Partner::rate_ok( 'traveler_code', 10 ) ) {
			return self::err( 'atc_slow', 'We already sent you a few codes. Check your inbox and spam, or try again in 15 minutes.', 429 );
		}
		set_transient( $sends, $n + 1, self::CODE_TTL );
		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		set_transient( 'atc_tcode_' . md5( $email ), array( 'hash' => self::code_hash( $email, $code ), 'tries' => 0, 'until' => time() + self::CODE_TTL ), self::CODE_TTL );
		$body = ATC_Mail::p( 'Type this code to sign in to your Airport Transportation account:' )
			. '<p translate="no" style="margin:18px 0;font-size:32px;font-weight:800;letter-spacing:8px">' . esc_html( $code ) . '</p>'
			. ATC_Mail::p( 'It works for 15 minutes. If you didn’t ask for it, you can ignore this email: nobody can sign in without the code.' );
		if ( ! ATC_Mail::send( $email, 'Your sign-in code', ATC_Mail::wrap( 'Your sign-in code', $body ), array( 'kind' => 'traveler_code' ) ) ) {
			return self::err( 'atc_mail', 'We could not send the code. Please try again.', 500 );
		}
		return array( 'ok' => true, 'minutes' => 15 );
	}

	private static function code_hash( string $email, string $code ): string {
		return hash_hmac( 'sha256', $email . '|' . $code, wp_salt( 'auth' ) . 'atc-traveler-code' );
	}

	/** The email once its code is right; the code works once. */
	private static function check_code( string $email, string $code ) {
		$email = self::clean_email( $email );
		$slot  = 'atc_tcode_' . md5( $email );
		$c     = get_transient( $slot );
		if ( ! ATC_Partner::rate_ok( 'traveler_verify', 30 ) ) {
			return self::err( 'atc_slow', 'Too many tries. Wait a few minutes.', 429 );
		}
		if ( '' === $email || ! is_array( $c ) || $c['until'] < time() ) {
			return self::err( 'atc_code', 'That code has expired. Ask for a new one.', 401 );
		}
		if ( ! hash_equals( (string) $c['hash'], self::code_hash( $email, preg_replace( '/\D/', '', $code ) ) ) ) {
			++$c['tries'];
			if ( $c['tries'] >= self::CODE_TRIES ) {
				delete_transient( $slot );
				return self::err( 'atc_code', 'Too many wrong codes. Ask for a new one.', 401 );
			}
			set_transient( $slot, $c, max( 1, $c['until'] - time() ) );
			return self::err( 'atc_code', 'That code isn’t right. Check the email and try again.', 401 );
		}
		delete_transient( $slot );
		return $email;
	}

	/**
	 * Sign in, and make the account the first time. $in: {email, code} or {t} (the My bookings link's token).
	 * Returns {key, …the account}. With $web the key goes into the browser's cookie and is not returned.
	 */
	public static function sign_in( array $in, bool $web = false ) {
		if ( ! empty( $in['t'] ) ) {
			$email = self::clean_email( ATC_Account::email_of( (string) $in['t'] ) );
			if ( '' === $email ) {
				return self::err( 'atc_api_link', 'This link has expired. Ask for a new one.', 401 );
			}
		} else {
			$email = self::check_code( (string) ( $in['email'] ?? '' ), (string) ( $in['code'] ?? '' ) );
			if ( is_wp_error( $email ) ) {
				return $email;
			}
		}
		$who = self::find_or_create( $email );
		if ( ! $who ) {
			return self::err( 'atc_account', 'We could not open your account. Please try again.', 500 );
		}
		$k   = ATC_API::create( 0, 'traveler', $web ? 'Web' : 'App · ' . sanitize_text_field( (string) ( $in['device'] ?? 'phone' ) ), 0, $email );
		$out = self::view( $who );
		if ( $web ) {
			self::set_cookie( $k['key'] );
			return $out;
		}
		return array( 'key' => $k['key'], 'kind' => 'traveler' ) + $out;
	}

	private static function by_email( string $email ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE email = %s', $email ), ARRAY_A ); // phpcs:ignore
		return $r ?: null;
	}

	/** A new account starts with the name and mobile of the latest booking made with this email. */
	private static function find_or_create( string $email ): ?array {
		global $wpdb;
		$r = self::by_email( $email );
		if ( $r ) {
			return $r;
		}
		$b    = $wpdb->get_row( $wpdb->prepare( 'SELECT first_name, last_name, phone, snapshot FROM ' . self::t( 'bookings' ) . " WHERE email = %s AND status IN ('confirmed','completed','cancelled') ORDER BY created_at DESC LIMIT 1", $email ), ARRAY_A ); // phpcs:ignore
		$snap = $b ? (array) json_decode( (string) $b['snapshot'], true ) : array();
		$tel  = $b ? self::phone( (string) $b['phone'], (string) ( $snap['phone_country'] ?? '' ) ) : null;
		$tel  = is_array( $tel ) ? $tel : array( 'phone' => '', 'phone_country' => '' );
		$wpdb->query( $wpdb->prepare( // two phones signing in at once make one account
			'INSERT IGNORE INTO ' . self::t() . ' (email, first_name, last_name, phone, phone_country, whatsapp, created_at, updated_at) VALUES (%s,%s,%s,%s,%s,%d,%s,%s)', // phpcs:ignore
			$email,
			mb_substr( (string) ( $b['first_name'] ?? '' ), 0, 100 ),
			mb_substr( (string) ( $b['last_name'] ?? '' ), 0, 100 ),
			$tel['phone'],
			$tel['phone_country'],
			empty( $snap['whatsapp'] ) ? 0 : 1,
			self::now(),
			self::now()
		) );
		return self::by_email( $email );
	}

	/* ---------- Who is signed in ---------- */

	/** The traveler of an API key row, or null. */
	private static function of_key( ?array $k ): ?array {
		if ( ! $k || 'traveler' !== $k['kind'] || '' === (string) $k['email'] ) {
			return null;
		}
		$seen = strtotime( ( $k['last_used_at'] ?: $k['created_at'] ) . ' UTC' );
		if ( $seen < time() - self::IDLE_DAYS * DAY_IN_SECONDS ) {
			ATC_API::revoke( (int) $k['id'] );
			return null;
		}
		$r = self::by_email( (string) $k['email'] );
		return $r ? $r + array( 'key_id' => (int) $k['id'] ) : null;
	}

	/** The traveler signed in on this browser (cookie), for our own pages. */
	public static function web(): ?array {
		$c = (string) ( $_COOKIE[ self::COOKIE ] ?? '' ); // phpcs:ignore
		return '' === $c ? null : self::of_key( ATC_API::key_row( $c ) );
	}

	/**
	 * The traveler behind an API request: the app's Bearer key, or the browser's cookie. The cookie only counts with
	 * our own header, which another website cannot send.
	 */
	private static function current(): ?array {
		$k = ATC_API::request_key();
		if ( $k ) {
			return self::of_key( $k );
		}
		return '1' === (string) ( $_SERVER['HTTP_X_ATC_ACCOUNT'] ?? '' ) ? self::web() : null; // phpcs:ignore
	}

	private static function set_cookie( string $value ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => '' === $value ? time() - DAY_IN_SECONDS : time() + self::IDLE_DAYS * DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		// Tells our scripts somebody is signed in, so they only ask for details then. Holds nothing about the person.
		setcookie( self::HINT, '' === $value ? '' : '1', array( 'expires' => '' === $value ? time() - DAY_IN_SECONDS : time() + self::IDLE_DAYS * DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
	}

	/** The My bookings content (html), for account.js. */
	private static function page( string $t ): array {
		$me = self::current();
		if ( $me && empty( $_COOKIE[ self::HINT ] ) && ! ATC_API::request_key() && ! empty( $_COOKIE[ self::COOKIE ] ) ) {
			self::set_cookie( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) ); // signed in before the hint existed
		} elseif ( ! $me && ! empty( $_COOKIE[ self::COOKIE ] ) ) {
			self::set_cookie( '' ); // signed out elsewhere, or too long unused
		}
		return array( 'html' => ATC_Account::content( $t, $me ) );
	}

	/** What the checkout form fills in for a signed-in traveler. */
	private static function checkout( array $r ): array {
		[ $code, $num ] = self::phone_parts( $r );
		return array(
			'first_name'  => (string) $r['first_name'],
			'last_name'   => (string) $r['last_name'],
			'email'       => (string) $r['email'],
			'phone_code'  => $code,
			'phone'       => $num,
			'whatsapp'    => (bool) (int) $r['whatsapp'],
			'driver_note' => (string) $r['driver_note'],
			'people'      => ATC_Account::picker( $r ),
		);
	}

	/* ---------- Details ---------- */

	/** '+52 998 123 4567' → {phone, phone_country}. '' is allowed (no number yet). */
	private static function phone( string $raw, string $iso = '' ) {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array( 'phone' => '', 'phone_country' => '' );
		}
		$digits = preg_replace( '/\D/', '', $raw );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( '+' !== $raw[0] ) {
			return self::err( 'atc_phone', 'Type the mobile number with + and your country code, like +1 305 555 0100.' );
		}
		if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return self::err( 'atc_phone', 'Please check the mobile number.' );
		}
		$all = require ATC_DIR . 'includes/phone-codes.php';
		$iso = strtoupper( $iso );
		if ( ! isset( $all[ $iso ] ) || 0 !== strpos( '+' . $digits, $all[ $iso ][1] ) ) {
			// The longest calling code that fits; countries that share one (+1, +44…) take the usual one.
			$iso  = '';
			$best = 0;
			foreach ( array( 'US', 'GB', 'IT', 'AU', 'NO', 'RU', 'MA', 'FR' ) as $c ) {
				if ( isset( $all[ $c ] ) && 0 === strpos( '+' . $digits, $all[ $c ][1] ) && strlen( $all[ $c ][1] ) > $best ) {
					$iso  = $c;
					$best = strlen( $all[ $c ][1] );
				}
			}
			foreach ( $all as $c => $x ) {
				if ( strlen( $x[1] ) > $best && 0 === strpos( '+' . $digits, $x[1] ) ) {
					$iso  = $c;
					$best = strlen( $x[1] );
				}
			}
			if ( '' === $iso ) {
				return self::err( 'atc_phone', 'We don’t know that country code. Please check the number.' );
			}
		}
		$code = $all[ $iso ][1];
		return array( 'phone' => $code . ' ' . substr( $digits, strlen( $code ) - 1 ), 'phone_country' => $iso );
	}

	/** A saved number split for the checkout form: ['+52|MX', '9981234567']. */
	public static function phone_parts( array $r ): array {
		$p = explode( ' ', (string) $r['phone'], 2 );
		return isset( $p[1] ) ? array( $p[0] . '|' . $r['phone_country'], $p[1] ) : array( '', '' );
	}

	private static function text( $v, int $max ): string {
		return mb_substr( trim( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ) ), 0, $max );
	}

	public static function people( int $id ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'traveler_people' ) . ' WHERE traveler_id = %d ORDER BY first_name, last_name, id', $id ), ARRAY_A ); // phpcs:ignore
	}

	private static function person_view( array $p ): array {
		return array(
			'id'         => (int) $p['id'],
			'first_name' => (string) $p['first_name'],
			'last_name'  => (string) $p['last_name'],
			'relation'   => (string) $p['relation'],
			'is_child'   => (bool) (int) $p['is_child'],
			'seat'       => (string) $p['seat'],
			'phone'      => (string) $p['phone'],
		);
	}

	/** What the app and the page show. */
	public static function view( array $r ): array {
		return array(
			'profile' => array(
				'email'        => (string) $r['email'],
				'first_name'   => (string) $r['first_name'],
				'last_name'    => (string) $r['last_name'],
				'phone'        => (string) $r['phone'],
				'whatsapp'     => (bool) (int) $r['whatsapp'],
				'country'      => (string) $r['country'],
				'home_airport' => (string) $r['home_airport'],
				'driver_note'  => (string) $r['driver_note'],
			),
			'people'  => array_map( array( __CLASS__, 'person_view' ), self::people( (int) $r['id'] ) ),
		);
	}

	/** Save the fields that were sent; the others stay. The email cannot change: it is what proves the account. */
	public static function save( array $r, array $in ) {
		global $wpdb;
		$set = array();
		foreach ( array( 'first_name' => 100, 'last_name' => 100 ) as $k => $max ) {
			if ( array_key_exists( $k, $in ) ) {
				$set[ $k ] = self::text( $in[ $k ], $max );
				if ( '' === $set[ $k ] ) {
					return self::err( 'atc_name', 'Please type your first and last name.' );
				}
			}
		}
		if ( array_key_exists( 'phone', $in ) ) {
			$tel = self::phone( (string) $in['phone'], (string) ( $r['phone_country'] ?? '' ) );
			if ( is_wp_error( $tel ) ) {
				return $tel;
			}
			$set += $tel;
		}
		if ( array_key_exists( 'whatsapp', $in ) ) {
			$set['whatsapp'] = empty( $in['whatsapp'] ) ? 0 : 1;
		}
		if ( array_key_exists( 'country', $in ) ) {
			$c = strtoupper( self::text( $in['country'], 2 ) );
			if ( '' !== $c && ! isset( ( require ATC_DIR . 'includes/phone-codes.php' )[ $c ] ) ) {
				return self::err( 'atc_country', 'Pick your country from the list.' );
			}
			$set['country'] = $c;
		}
		if ( array_key_exists( 'home_airport', $in ) ) {
			$a = strtoupper( self::text( $in['home_airport'], 10 ) );
			if ( '' !== $a && ! preg_match( '/^[A-Z]{3}$/', $a ) ) {
				return self::err( 'atc_airport', 'Type the airport’s 3-letter code, like MIA.' );
			}
			$set['home_airport'] = $a;
		}
		if ( array_key_exists( 'driver_note', $in ) ) {
			$set['driver_note'] = mb_substr( trim( sanitize_textarea_field( (string) $in['driver_note'] ) ), 0, 300 );
		}
		if ( $set ) {
			$wpdb->update( self::t(), $set + array( 'updated_at' => self::now() ), array( 'id' => (int) $r['id'] ) );
		}
		return self::view( (array) self::by_email( (string) $r['email'] ) );
	}

	/** Add ($pid 0) or change one of the people who travel with them. */
	public static function save_person( array $r, int $pid, array $in ) {
		global $wpdb;
		$t   = self::t( 'traveler_people' );
		$old = $pid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND traveler_id = %d", $pid, (int) $r['id'] ), ARRAY_A ) : array(); // phpcs:ignore
		if ( $pid && ! $old ) {
			return self::err( 'atc_not_found', 'That person is not in your list.', 404 );
		}
		if ( ! $pid && count( self::people( (int) $r['id'] ) ) >= self::MAX_PEOPLE ) {
			return self::err( 'atc_people', sprintf( 'You can save up to %d people.', self::MAX_PEOPLE ) );
		}
		$in  = array_merge( $old, $in );
		$tel = self::phone( (string) ( $in['phone'] ?? '' ), (string) ( $old['phone_country'] ?? '' ) );
		if ( is_wp_error( $tel ) ) {
			return $tel;
		}
		$child = ! empty( $in['is_child'] );
		$row   = array(
			'first_name' => self::text( $in['first_name'] ?? '', 100 ),
			'last_name'  => self::text( $in['last_name'] ?? '', 100 ),
			'relation'   => in_array( $in['relation'] ?? '', self::RELATIONS, true ) ? $in['relation'] : '',
			'is_child'   => $child ? 1 : 0,
			'seat'       => $child && in_array( $in['seat'] ?? '', self::SEATS, true ) ? $in['seat'] : '',
			'updated_at' => self::now(),
		) + $tel;
		if ( '' === $row['first_name'] || '' === $row['last_name'] ) {
			return self::err( 'atc_name', 'Please type their first and last name.' );
		}
		if ( $pid ) {
			$wpdb->update( $t, $row, array( 'id' => $pid ) );
		} else {
			$wpdb->insert( $t, $row + array( 'traveler_id' => (int) $r['id'], 'created_at' => self::now() ) );
		}
		return self::view( $r );
	}

	public static function delete_person( array $r, int $pid ): array {
		global $wpdb;
		$wpdb->delete( self::t( 'traveler_people' ), array( 'id' => $pid, 'traveler_id' => (int) $r['id'] ) );
		return self::view( $r );
	}

	/** Delete the account: details, people, every sign-in and phone. Bookings stay on record. */
	public static function delete( array $r ): array {
		global $wpdb;
		$wpdb->delete( self::t( 'traveler_people' ), array( 'traveler_id' => (int) $r['id'] ) );
		$wpdb->delete( self::t( 'app_tokens' ), array( 'role' => 'traveler', 'email' => $r['email'] ) );
		$wpdb->delete( self::t( 'api_keys' ), array( 'kind' => 'traveler', 'email' => $r['email'] ) );
		$wpdb->delete( self::t(), array( 'id' => (int) $r['id'] ) );
		self::set_cookie( '' );
		ATC_Install::log( 'traveler', (int) $r['id'], 'account_deleted' );
		return array( 'ok' => true );
	}

	/** The name of a browser sign-in that was opened from an app sign-in. */
	private static function from_app( int $key_id ): string {
		return 'Web from app ' . $key_id;
	}

	/** Signing out of the app also signs out the booking window it opened. */
	public static function sign_out( array $r ): array {
		global $wpdb;
		ATC_API::revoke( (int) $r['key_id'] );
		$wpdb->update( self::t( 'api_keys' ), array( 'revoked_at' => self::now() ), array( 'kind' => 'traveler', 'email' => $r['email'], 'name' => self::from_app( (int) $r['key_id'] ), 'revoked_at' => null ) );
		ATC_App_Push::forget_key( (int) $r['key_id'] );
		self::set_cookie( '' );
		return array( 'ok' => true );
	}

	/* ---------- From the app to the website, signed in ---------- */

	/** A link that works once, for 2 minutes: opens the site signed in, so checkout is filled in. */
	public static function web_link( array $r ): array {
		$s = wp_generate_password( 40, false, false );
		set_transient( 'atc_topen_' . hash( 'sha256', $s ), array( 'email' => $r['email'], 'key_id' => (int) $r['key_id'] ), 2 * MINUTE_IN_SECONDS );
		return array( 'url' => add_query_arg( 's', $s, home_url( '/' . self::OPEN_PATH . '/' ) ) );
	}

	/**
	 * The page behind that link. It holds nothing and signs nobody in by itself: its script trades the link for a
	 * sign-in with a POST, so a stored copy of the page is harmless.
	 */
	public static function maybe_open(): void {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		if ( self::OPEN_PATH !== $path ) {
			return;
		}
		status_header( 200 );
		ATC_Book::no_store();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		header( 'Content-Type: text/html; charset=utf-8' );
		$home = wp_json_encode( home_url( '/' ) );
		$api  = wp_json_encode( rest_url( 'atc/api/v1/auth/traveler-open' ) );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Airport Transportation</title></head>'
			. '<body style="font-family:system-ui,sans-serif;text-align:center;padding:40px 16px;color:#333"><p>Opening…</p>'
			. "<script>(function(){var s=new URLSearchParams(location.search).get('s')||'';function go(){location.replace({$home});}" // phpcs:ignore -- JSON-encoded.
			. "fetch({$api},{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({s:s})}).then(go,go);})();</script>" // phpcs:ignore -- JSON-encoded.
			. '<noscript><p><a href="' . esc_url( home_url( '/' ) ) . '">Continue</a></p></noscript></body></html>';
		exit;
	}

	private static function open_link( string $s ) {
		$slot = 'atc_topen_' . hash( 'sha256', $s );
		$from = get_transient( $slot );
		if ( ! is_array( $from ) || ! self::by_email( $from['email'] ) ) { // used, too old, or the account was deleted
			return self::err( 'atc_link', 'This link has expired.', 401 );
		}
		delete_transient( $slot );
		$k = ATC_API::create( 0, 'traveler', self::from_app( (int) $from['key_id'] ), 0, $from['email'] );
		self::set_cookie( $k['key'] );
		return array( 'ok' => true );
	}

	/* ---------- API: /wp-json/atc/api/v1/traveler/… ---------- */

	public static function routes( string $ns ): void {
		$body = static function ( WP_REST_Request $r ): array {
			$j = $r->get_json_params();
			return is_array( $j ) ? $j : array();
		};
		$open = static function ( string $path, callable $cb ) use ( $ns, $body ) {
			register_rest_route( $ns, $path, array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => static fn( WP_REST_Request $r ) => self::out( $cb( $body( $r ) ) ) ) );
		};
		// Signed in: the callback gets the traveler, the request body and the id in the address.
		$mine = static function ( string $path, string $method, callable $cb ) use ( $ns, $body ) {
			register_rest_route(
				$ns,
				$path,
				array(
					'methods'             => $method,
					'permission_callback' => static fn() => self::current() ? true : self::err( 'atc_api_key', 'Sign in first.', 401 ),
					'callback'            => static fn( WP_REST_Request $r ) => self::out( $cb( (array) self::current(), $body( $r ), (int) $r['id'] ) ),
				)
			);
		};
		$open( '/auth/traveler-code', static fn( $b ) => self::send_code( (string) ( $b['email'] ?? '' ) ) );
		$open( '/auth/traveler', static fn( $b ) => self::sign_in( $b, ! empty( $b['web'] ) ) );
		$open( '/auth/traveler-open', static fn( $b ) => self::open_link( (string) ( $b['s'] ?? '' ) ) );
		$open( '/traveler/page', static fn( $b ) => self::page( (string) ( $b['t'] ?? '' ) ) );
		$mine( '/traveler/checkout', 'POST', static fn( $t ) => self::checkout( $t ) );
		$mine( '/traveler/me', 'GET', static fn( $t ) => self::view( $t ) );
		$mine( '/traveler/me', 'POST', static fn( $t, $b ) => self::save( $t, $b ) );
		$mine( '/traveler/me', 'DELETE', static fn( $t ) => self::delete( $t ) );
		$mine( '/traveler/my-bookings', 'GET', static fn( $t ) => array( 'email' => $t['email'], 'bookings' => ATC_Account::summaries( (string) $t['email'] ) ) );
		$mine( '/traveler/people', 'POST', static fn( $t, $b ) => self::save_person( $t, 0, $b ) );
		$mine( '/traveler/people/(?P<id>\d+)', 'POST', static fn( $t, $b, $id ) => self::save_person( $t, $id, $b ) );
		$mine( '/traveler/people/(?P<id>\d+)', 'DELETE', static fn( $t, $b, $id ) => self::delete_person( $t, $id ) );
		$mine( '/traveler/web-link', 'POST', static fn( $t ) => self::web_link( $t ) );
		$mine( '/traveler/sign-out', 'POST', static fn( $t ) => self::sign_out( $t ) );
	}

	private static function out( $r ) {
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$res = rest_ensure_response( $r );
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}
}
