<?php
/**
 * Quote requests: where nothing can be booked online (an airport we don't have yet, an address no
 * provider covers, a zone nobody priced, a group too big for one vehicle), the traveler asks for a
 * price. Providers at that airport and the directory companies in that city get the trip by email
 * with a private link to send their price; our team sends the traveler that price plus our share.
 *
 * @package ATCOM_Booking_Engine
 */

defined( 'ABSPATH' ) || exit;

class ATC_Quotes {

	const NS        = 'atc/v1';
	const MAX_ASKED = 8;

	public static function init(): void {
		add_action( 'init', static fn() => add_rewrite_rule( '^quote/([A-Za-z0-9]+)/?$', 'index.php?atc_quote=$matches[1]', 'top' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'atc_quote' ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	private static function t(): string {
		return ATC_Schema::table( 'quotes' );
	}

	private static function now(): string {
		return current_time( 'mysql', true );
	}

	/* ---------- Routes ---------- */

	public static function routes(): void {
		register_rest_route( self::NS, '/quote', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_create' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::NS, '/quote/(?P<number>[A-Za-z0-9]+)/offer', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_offer' ), 'permission_callback' => '__return_true' ) );
		$team = array( 'ATC_Rest_Control', 'can' );
		register_rest_route( self::NS, '/control/quotes', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_list' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/send', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_send' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/find', array( 'methods' => 'POST', 'callback' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Finder::run( (int) $r['id'] ) ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/ask', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_ask' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/price', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_price' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/book', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_book' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/retime', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_retime' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)', array( 'methods' => 'PUT', 'callback' => array( __CLASS__, 'rest_update' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/quotes/(?P<id>\d+)/status', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_status' ), 'permission_callback' => $team ) );
	}

	/**
	 * Control: correct a request's trip details (PUT /control/quotes/{id}). Only the fields sent change.
	 * place, dir (from_airport|to_airport|round_trip), pickup_date, pickup_time, return_date, adults, children,
	 * bags, flight, name, email, phone, notes. A booking already made from it is not changed (use book with redo).
	 */
	public static function rest_update( WP_REST_Request $r ) {
		global $wpdb;
		$id = (int) $r['id'];
		$q  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in  = self::body( $r );
		$set = array();
		$txt = array( 'place' => 255, 'flight' => 60, 'name' => 120, 'phone' => 40 );
		foreach ( $txt as $k => $max ) {
			if ( array_key_exists( $k, $in ) ) {
				$set[ $k ] = mb_substr( sanitize_text_field( (string) $in[ $k ] ), 0, $max );
			}
		}
		if ( array_key_exists( 'notes', $in ) ) {
			$set['notes'] = sanitize_textarea_field( (string) $in['notes'] );
		}
		if ( array_key_exists( 'email', $in ) ) {
			$e = sanitize_email( (string) $in['email'] );
			if ( ! is_email( $e ) ) {
				return self::err( 'That email is not valid.' );
			}
			$set['email'] = $e;
		}
		if ( array_key_exists( 'dir', $in ) ) {
			if ( ! in_array( (string) $in['dir'], array( 'from_airport', 'to_airport', 'round_trip' ), true ) ) {
				return self::err( 'dir must be from_airport, to_airport or round_trip.' );
			}
			$set['dir'] = (string) $in['dir'];
		}
		foreach ( array( 'pickup_date', 'return_date' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$v = (string) $in[ $k ];
				if ( '' === $v && 'return_date' === $k ) {
					$set[ $k ] = null;
				} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) {
					$set[ $k ] = $v;
				} else {
					return self::err( $k . ' must be YYYY-MM-DD.' );
				}
			}
		}
		if ( array_key_exists( 'pickup_time', $in ) ) {
			if ( ! preg_match( '/^\d{2}:\d{2}$/', (string) $in['pickup_time'] ) ) {
				return self::err( 'pickup_time must be HH:MM.' );
			}
			$set['pickup_time'] = (string) $in['pickup_time'];
		}
		foreach ( array( 'adults' => array( 1, 99 ), 'children' => array( 0, 99 ), 'bags' => array( 0, 99 ) ) as $k => $lim ) {
			if ( array_key_exists( $k, $in ) ) {
				$v = (int) $in[ $k ];
				if ( $v < $lim[0] || $v > $lim[1] ) {
					return self::err( $k . ' must be between ' . $lim[0] . ' and ' . $lim[1] . '.' );
				}
				$set[ $k ] = $v;
			}
		}
		if ( ! $set ) {
			return self::err( 'Nothing to change. Send one or more of: place, dir, pickup_date, pickup_time, return_date, adults, children, bags, flight, name, email, phone, notes.' );
		}
		$before = array_intersect_key( $q, $set );
		$set['updated_at'] = self::now();
		$wpdb->update( self::t(), $set, array( 'id' => $id ) );
		ATC_Install::log( 'quote', $id, 'edited', array( 'before' => $before, 'after' => $set ) );
		return rest_ensure_response( self::get( $id ) );
	}

	private static function body( WP_REST_Request $r ): array {
		$b = $r->get_json_params();
		return is_array( $b ) ? $b : (array) $r->get_body_params();
	}

	private static function err( string $msg, int $code = 400 ): WP_Error {
		return new WP_Error( 'atc_quote', $msg, array( 'status' => $code ) );
	}

	/* ---------- The traveler asks ---------- */

	public static function rest_create( WP_REST_Request $r ) {
		$in = self::body( $r );
		if ( ! empty( $in['website'] ) ) { // honeypot: people never fill it
			return rest_ensure_response( array( 'ok' => true ) );
		}
		if ( ! ATC_Partner::rate_ok( 'quote', 6 ) ) {
			return self::err( 'Too many requests. Please try again later or write to us.', 429 );
		}
		$s     = static fn( $k, $max = 190 ) => mb_substr( trim( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) ), 0, $max );
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return self::err( 'Enter a valid email so we can send you the price.' );
		}
		$name = $s( 'name', 120 );
		if ( '' === $name ) {
			return self::err( 'Enter your name.' );
		}
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'date' ) ) ? $s( 'date' ) : '';
		if ( '' === $date || $date < gmdate( 'Y-m-d' ) ) {
			return self::err( 'Enter the date of your transfer.' );
		}
		$place = $s( 'place', 255 );
		if ( '' === $place ) {
			return self::err( 'Enter your hotel or address.' );
		}
		// The airport: one of ours, or a Google airport we add now (checked with Google, never trusted from the browser).
		$airport = null;
		$code    = $s( 'airport' );
		if ( 0 === strpos( $code, 'g:' ) ) {
			$pid = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) strtok( substr( $code, 2 ), '~' ) );
			if ( ! ATC_Partner::rate_ok( 'add_airport', 10 ) ) {
				return self::err( 'Too many requests. Please try again later.', 429 );
			}
			$a = ATC_Catalog::airport_from_google( $pid );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			$airport = ATC_Catalog::airport( (int) $a['id'] );
		} elseif ( '' !== $code ) {
			$airport = ATC_Search::find_airport( $code );
		}
		$label = $airport ? ATC_Catalog::airport_label( $airport ) : $s( 'airport_label' );
		if ( '' === $label ) {
			return self::err( 'Choose your airport.' );
		}
		$ret = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'return_date' ) ) ? $s( 'return_date' ) : null;
		global $wpdb;
		// The same traveler sending the same trip again within 2 hours (double click, or the form sent twice):
		// keep the first request, so companies don't get two price requests for one ride (Noel, 16 Dec 2026).
		$dupe = $wpdb->get_var( $wpdb->prepare( 'SELECT number FROM ' . self::t() . ' WHERE email = %s AND pickup_date = %s AND place = %s AND airport_label = %s AND created_at >= %s ORDER BY id DESC LIMIT 1', $email, $date, $place, mb_substr( $label, 0, 190 ), gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ) ) ); // phpcs:ignore
		if ( $dupe ) {
			return rest_ensure_response( array( 'ok' => true, 'number' => (string) $dupe, 'repeat' => true ) );
		}
		$number = self::new_number();
		$row    = array(
			'number'        => $number,
			'status'        => 'new',
			'airport_id'    => $airport ? (int) $airport['id'] : null,
			'airport_label' => mb_substr( $label, 0, 190 ),
			'reason'        => sanitize_key( (string) ( $in['reason'] ?? '' ) ),
			'dir'           => 'to_airport' === ( $in['dir'] ?? '' ) ? 'to_airport' : 'from_airport',
			'place'         => $place,
			'lat'           => is_numeric( $in['lat'] ?? null ) ? (float) $in['lat'] : null,
			'lng'           => is_numeric( $in['lng'] ?? null ) ? (float) $in['lng'] : null,
			'pickup_date'   => $date,
			'pickup_time'   => preg_match( '/^\d{1,2}:\d{2}$/', $s( 'time' ) ) ? $s( 'time' ) : '',
			'return_date'   => $ret,
			'adults'        => max( 1, min( 99, (int) ( $in['adults'] ?? 1 ) ) ),
			'children'      => max( 0, min( 60, (int) ( $in['children'] ?? 0 ) ) ),
			'bags'          => max( 0, min( 200, (int) ( $in['bags'] ?? 0 ) ) ),
			'flight'        => $s( 'flight', 60 ),
			'name'          => $name,
			'email'         => $email,
			'phone'         => $s( 'phone', 40 ),
			'notes'         => mb_substr( sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ), 0, 1500 ),
			'snapshot'      => wp_json_encode( array( 'asked' => array(), 'offers' => array(), 'lang' => class_exists( 'ATC_I18n' ) ? ATC_I18n::lang() : '', 'src' => ATC_Analytics::source() ) ),
			'created_at'    => self::now(),
			'updated_at'    => self::now(),
		);
		if ( ! $wpdb->insert( self::t(), $row ) ) {
			return self::err( 'We could not save your request. Please write to us.', 500 );
		}
		$q     = self::get_by_number( $number );
		$asked = self::ask_providers( $q );
		self::mail_traveler_received( $q );
		self::mail_team_new( $q, $asked );
		if ( ! $asked && ! empty( $q['airport_id'] ) ) {
			ATC_Finder::schedule( (int) $q['id'] ); // nobody to ask: look for local companies in the background
		}
		ATC_Install::log( 'quote', (int) $q['id'], 'created', array( 'asked' => count( $asked ) ) );
		return rest_ensure_response( array( 'ok' => true, 'number' => $number ) );
	}

	/**
	 * A booking made at an estimated price becomes a price request to the companies at that airport
	 * (no email to the traveler: they already booked). Returns the request number, or ''.
	 */
	public static function from_booking( array $b ): string {
		global $wpdb;
		$s    = $b['snap'];
		$q    = (array) ( $s['search'] ?? array() );
		$d    = (array) ( $s['details'] ?? array() );
		$arr  = ATC_Checkout::leg( $b, 'arrival' );
		$ret  = ATC_Checkout::leg( $b, 'departure' );
		$tz   = (string) ( $s['timezone'] ?? 'UTC' );
		$first = $arr ?: $ret;
		$date = $first && $first['pickup_at'] ? ATC_Search::local( $first['pickup_at'], $tz, 'Y-m-d' ) : (string) ( $q['date'] ?? '' );
		$time = $first && $first['pickup_at'] ? ATC_Search::local( $first['pickup_at'], $tz, 'H:i' ) : (string) ( $q['time'] ?? '' );
		$pay  = (int) round( (int) $b['total_cents'] * ATC_Estimates::SHARE );
		$number = self::new_number();
		$ok     = $wpdb->insert(
			self::t(),
			array(
				'number'        => $number,
				'status'        => 'new',
				'airport_id'    => (int) ( $s['airport_id'] ?? 0 ) ?: null,
				'airport_label' => mb_substr( (string) ( $s['airport'] ?? '' ), 0, 190 ),
				'reason'        => 'estimate',
				'dir'           => 'to_airport' === ( $q['dir'] ?? '' ) ? 'to_airport' : 'from_airport',
				'place'         => mb_substr( (string) ( $s['to'] ?? '' ), 0, 255 ),
				'lat'           => isset( $q['lat'] ) && is_numeric( $q['lat'] ) ? (float) $q['lat'] : null,
				'lng'           => isset( $q['lng'] ) && is_numeric( $q['lng'] ) ? (float) $q['lng'] : null,
				'pickup_date'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : null,
				'pickup_time'   => preg_match( '/^\d{1,2}:\d{2}$/', $time ) ? $time : '',
				'return_date'   => $arr && $ret && $ret['pickup_at'] ? ATC_Search::local( $ret['pickup_at'], $tz, 'Y-m-d' ) : null,
				'adults'        => (int) $b['adults'],
				'children'      => (int) $b['children'],
				'bags'          => (int) ( $d['suitcases'] ?? 0 ),
				'flight'        => mb_substr( trim( (string) ( $first['flight_airline'] ?? '' ) . ' ' . (string) ( $first['flight_number'] ?? '' ) ), 0, 60 ),
				'name'          => trim( $b['first_name'] . ' ' . $b['last_name'] ),
				'email'         => (string) $b['email'],
				'phone'         => (string) $b['phone'],
				'notes'         => mb_substr( trim( 'Vehicle: ' . ( $s['vehicle'] ?? '' ) . '. ' . self::estimate_for_text( $s ) . (string) ( $first['notes'] ?? '' ) ), 0, 1500 ),
				'snapshot'      => wp_json_encode( array( 'asked' => array(), 'offers' => array(), 'booking' => $b['number'], 'pay_up_to' => $pay, 'lang' => (string) ( $s['lang'] ?? '' ) ) ),
				'created_at'    => self::now(),
				'updated_at'    => self::now(),
			)
		);
		if ( ! $ok ) {
			return '';
		}
		$quote = self::get_by_number( $number );
		$asked = self::ask_providers( $quote );
		self::mail_team_new( $quote, $asked );
		ATC_Install::log( 'quote', (int) $quote['id'], 'created', array( 'asked' => count( $asked ), 'booking' => $b['number'] ) );
		return $number;
	}

	/** "Sold at the price of: Company (USD x)." for an estimated-price booking, from its snapshot. */
	public static function estimate_for_text( array $snap ): string {
		$names = array();
		foreach ( (array) ( $snap['estimate_for'] ?? array() ) as $e ) {
			if ( ! empty( $e['company'] ) ) {
				$names[ $e['company'] ] = $e['company'] . ' (their price ' . ATC_Book::money( (int) $e['market'] ) . ( ! empty( $e['email'] ) ? ', ' . $e['email'] : ( ! empty( $e['phone'] ) ? ', ' . $e['phone'] : '' ) ) . ')';
			}
		}
		return $names ? 'Sold at the price of: ' . implode( '; ', $names ) . '. ' : '';
	}

	/** The estimated-price booking was released or cancelled: its request is closed. */
	public static function close_for_booking( string $booking, string $status = 'closed' ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET status = %s, updated_at = %s WHERE reason = \'estimate\' AND snapshot LIKE %s', 'won' === $status ? 'won' : 'closed', self::now(), '%"booking":"' . $wpdb->esc_like( $booking ) . '"%' ) ); // phpcs:ignore
	}

	private static function new_number(): string {
		global $wpdb;
		do {
			$n = 'Q' . strtoupper( wp_generate_password( 7, false, false ) );
		} while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE number = %s', $n ) ) ); // phpcs:ignore
		return $n;
	}

	public static function get_by_number( string $number ): ?array {
		global $wpdb;
		$q = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE number = %s', $number ), ARRAY_A ); // phpcs:ignore
		return $q ? self::decode( $q ) : null;
	}

	public static function get_by_id( int $id ): ?array {
		return self::get( $id );
	}

	/** Ask whoever we can now (after new companies were found). */
	public static function ask_again( int $id ): array {
		$q = self::get( $id );
		return $q ? self::ask_providers( $q ) : array();
	}

	private static function get( int $id ): ?array {
		global $wpdb;
		$q = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $q ? self::decode( $q ) : null;
	}

	private static function decode( array $q ): array {
		$q['snap'] = json_decode( (string) $q['snapshot'], true ) ?: array();
		$q['snap'] += array( 'asked' => array(), 'offers' => array() );
		return $q;
	}

	private static function save_snap( array $q ): void {
		global $wpdb;
		$wpdb->update( self::t(), array( 'snapshot' => wp_json_encode( $q['snap'] ), 'updated_at' => self::now() ), array( 'id' => (int) $q['id'] ) );
	}

	/* ---------- Who we ask ---------- */

	/**
	 * Providers with services at that airport, then unclaimed directory companies in that city
	 * (with an email we found). All of them; ask_providers() caps each batch.
	 */
	private static function candidates( array $q ): array {
		global $wpdb;
		$out = array();
		if ( $q['airport_id'] ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT DISTINCT p.id, p.name, p.email FROM ' . ATC_Schema::table( 'parties' ) . ' p JOIN ' . ATC_Schema::table( 'services' ) . " s ON s.party_id = p.id AND s.airport_id = %d AND s.status IN ('live','draft')
					WHERE p.type = 'provider' AND p.status IN ('live','approved','pending') AND p.id <> %d LIMIT 20",
					(int) $q['airport_id'],
					ATC_Estimates::party_id()
				),
				ARRAY_A
			); // phpcs:ignore
			foreach ( $rows as $p ) {
				if ( is_email( (string) $p['email'] ) ) {
					$out[ strtolower( $p['email'] ) ] = array( 'email' => $p['email'], 'name' => $p['name'], 'party_id' => (int) $p['id'] );
				}
			}
		}
		// Local companies at this airport (directory profiles nobody claimed yet, with an email we found).
		foreach ( $q['airport_id'] ? ATC_Companies::ids_for( (int) $q['airport_id'] ) : array() as $pid ) {
			if ( (int) get_post_meta( $pid, '_atc_party_id', true ) ) {
				continue; // owned profiles: their provider is asked above when they serve this airport
			}
			$c = (array) get_post_meta( $pid, '_atc_claim_contact', true );
			foreach ( preg_split( '/[\s,;]+/', (string) ( $c['email'] ?? '' ) ) as $e ) {
				$e = sanitize_email( $e );
				if ( is_email( $e ) && ! isset( $out[ strtolower( $e ) ] ) ) {
					$out[ strtolower( $e ) ] = array( 'email' => $e, 'name' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES ), 'post_id' => (int) $pid );
					break;
				}
			}
		}
		return array_values( $out ); // the cap is applied after removing companies already asked (18 Dec 2026)
	}

	/** Email the companies not asked yet, at most $limit per batch (MAX_ASKED by default; Control can ask up to 20). */
	private static function ask_providers( array $q, int $limit = 0 ): array {
		$limit  = $limit > 0 ? min( 20, $limit ) : self::MAX_ASKED;
		$before = (array) ( $q['snap']['asked'] ?? array() );
		$done   = array();
		foreach ( $before as $a ) {
			$done[ strtolower( (string) ( $a['email'] ?? '' ) ) ] = true;
		}
		$asked = array();
		foreach ( self::candidates( $q ) as $c ) {
			if ( isset( $done[ strtolower( $c['email'] ) ] ) ) {
				continue; // asked already: never email the same company twice
			}
			if ( count( $asked ) >= $limit ) {
				break;
			}
			if ( self::mail_provider_request( $q, $c ) ) {
				$asked[] = $c + array( 'at' => self::now() );
			}
		}
		$q['snap']['asked'] = array_merge( $before, $asked );
		self::save_snap( $q );
		if ( $asked ) {
			global $wpdb;
			$wpdb->update( self::t(), array( 'status' => 'asked' ), array( 'id' => (int) $q['id'] ) );
		}
		return $asked;
	}

	/** The provider's private link: only someone who got the email can send a price. */
	private static function key( string $number, string $email ): string {
		return substr( hash_hmac( 'sha256', $number . '|' . strtolower( $email ), wp_salt( 'auth' ) ), 0, 24 );
	}

	private static function offer_url( array $q, string $email ): string {
		return add_query_arg( array( 'e' => rawurlencode( base64_encode( strtolower( $email ) ) ), 'k' => self::key( $q['number'], $email ) ), home_url( '/quote/' . $q['number'] . '/' ) );
	}

	private static function email_from_link( array $q, string $e, string $k ): string {
		$email = sanitize_email( (string) base64_decode( rawurldecode( $e ), true ) );
		return is_email( $email ) && hash_equals( self::key( $q['number'], $email ), $k ) ? $email : '';
	}

	/* ---------- Emails ---------- */

	private static function trip_rows( array $q, bool $for_traveler ): array {
		$to_airport = 'to_airport' === $q['dir'];
		return array(
			array( 'Request', self::nt( $q['number'] ), true ),
			array( 'Date', date_i18n( 'D j M Y', strtotime( $q['pickup_date'] ) ) . ( $q['pickup_time'] ? ', ' . $q['pickup_time'] : '' ) ),
			array( 'From', self::nt( $to_airport ? $q['place'] : $q['airport_label'] ), true ),
			array( 'To', self::nt( $to_airport ? $q['airport_label'] : $q['place'] ), true ),
			array( 'Return', $q['return_date'] ? date_i18n( 'D j M Y', strtotime( $q['return_date'] ) ) : '' ),
			array( 'Passengers', (int) $q['adults'] + (int) $q['children'] . ( (int) $q['children'] ? ' (' . (int) $q['children'] . ' children)' : '' ) ),
			array( 'Luggage', (int) $q['bags'] ? (int) $q['bags'] . ' bags' : '' ),
			array( 'Flight', '' !== (string) $q['flight'] ? self::nt( $q['flight'] ) : '', true ),
			array( 'Notes', '' !== (string) $q['notes'] ? self::nt( $q['notes'] ) : '', true ),
			$for_traveler ? null : array( 'Traveler', '' ),
		);
	}

	/** A value never translated in the traveler's language (names, places, codes). */
	private static function nt( $t ): string {
		return '<span translate="no">' . esc_html( (string) $t ) . '</span>';
	}

	private static function mail_traveler_received( array $q ): void {
		$body = ATC_Mail::p( 'Hi ' . self::nt( $q['name'] ) . ', thank you for your request. We are asking the local transport companies we work with and will email you a price within 24 hours, usually sooner. You don’t pay anything now.' )
			. ATC_Mail::table( self::trip_rows( $q, true ) )
			. ATC_Mail::p( 'If something is wrong or you want to add details, just reply to this email.' )
			. ATC_Mail::p( '<span translate="no">Cristian Flores</span><br>Customer Service, Airport Transportation' );
		ATC_Mail::send( $q['email'], 'We’re finding you a price: ' . $q['airport_label'] . ' (' . $q['number'] . ')', ATC_Mail::wrap( 'We’re finding you a price', $body ), array( 'kind' => 'quote_received', 'lang' => (string) ( $q['snap']['lang'] ?? '' ), 'keep' => array( $q['number'], $q['airport_label'] ) ) );
	}

	private static function mail_team_new( array $q, array $asked ): void {
		$who  = $asked ? implode( ', ', array_map( static fn( $a ) => $a['name'] . ' <' . $a['email'] . '>', $asked ) ) : 'Nobody yet: no provider or directory company with an email at this airport. We are looking for local companies on Google Maps now; a "COMPANIES FOUND" email follows.';
		$rows = array_merge( self::trip_rows( $q, true ), array( array( 'Traveler', $q['name'] . ' · ' . $q['email'] . ( $q['phone'] ? ' · ' . $q['phone'] : '' ) ), array( 'Why', $q['reason'] ?: 'quote' ), array( 'Asked', $who ) ) );
		$body = ATC_Mail::table( $rows );
		ATC_Mail::send( (string) ATC_Settings::get( 'from_email' ), '💬 QUOTE REQUEST · ' . $q['airport_label'] . ' · ' . $q['pickup_date'] . ' · ' . ( count( $asked ) ? count( $asked ) . ' asked' : 'NOBODY TO ASK' ) . ' · ' . $q['number'], ATC_Mail::wrap( 'Quote request ' . $q['number'], $body, 'Open in Control', home_url( '/control/quotes/' ) ), array( 'kind' => 'team' ) );
	}

	private static function mail_provider_request( array $q, array $c ): bool {
		$body = ATC_Mail::p( 'Hello ' . esc_html( $c['name'] ) . ',' )
			. ( 'estimate' === $q['reason'] && ! empty( $q['snap']['pay_up_to'] )
				? ATC_Mail::p( 'A traveler has <strong>already booked</strong> a private transfer at <strong>' . esc_html( $q['airport_label'] ) . '</strong> and we need a company to do it. We can pay up to <strong>' . esc_html( ATC_Book::money( (int) $q['snap']['pay_up_to'] ) ) . '</strong>. Can you do it, and at what price?' )
				: ATC_Mail::p( 'A traveler asked us for a private transfer at <strong>' . esc_html( $q['airport_label'] ) . '</strong>. Can you do it, and at what price?' ) )
			. ATC_Mail::table( self::trip_rows( $q, true ) )
			. ATC_Mail::p( 'Send your price (the amount you receive, in USD) with the button below. It takes one minute. If you can’t do it, just ignore this email.' )
			. ATC_Mail::p( empty( $c['party_id'] ) ? 'Joining Airport Transportation is free: once you sign up and add your prices, travelers book you directly.' : 'Tip: add prices for this area in your portal so travelers can book you directly next time.' )
			. ATC_Mail::p( 'If you really can’t find the answer you are looking for, you can send a WhatsApp message to +1 786 943 8732.' )
			. ATC_Mail::p( 'Noel<br>Airport Transportation' );
		return ATC_Mail::send( $c['email'], 'Price request: ' . $q['airport_label'] . ' · ' . date_i18n( 'D j M', strtotime( $q['pickup_date'] ) ) . ' · ' . ( (int) $q['adults'] + (int) $q['children'] ) . ' passengers · ' . $q['number'], ATC_Mail::wrap( 'Price request ' . $q['number'], $body, 'Send my price', self::offer_url( $q, $c['email'] ) ), array( 'kind' => 'quote_request' ) );
	}

	/* ---------- The provider answers ---------- */

	public static function rest_offer( WP_REST_Request $r ) {
		$q = self::get_by_number( (string) $r['number'] );
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in    = self::body( $r );
		$email = self::email_from_link( $q, (string) ( $in['e'] ?? '' ), (string) ( $in['k'] ?? '' ) );
		if ( '' === $email ) {
			return self::err( 'This link is not valid. Use the button in our email.', 403 );
		}
		if ( in_array( $q['status'], array( 'closed', 'won' ), true ) ) {
			return self::err( 'This request is closed. Thank you anyway.', 409 );
		}
		$amount = round( (float) ( $in['amount'] ?? 0 ), 2 );
		if ( $amount <= 0 || $amount > 20000 ) {
			return self::err( 'Enter your price in USD.' );
		}
		$offer = array(
			'email'   => $email,
			'company' => mb_substr( sanitize_text_field( (string) ( $in['company'] ?? '' ) ), 0, 120 ),
			'vehicle' => mb_substr( sanitize_text_field( (string) ( $in['vehicle'] ?? '' ) ), 0, 80 ),
			'amount'  => $amount,
			'notes'   => mb_substr( sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ), 0, 800 ),
			'at'      => self::now(),
		);
		// Same price sent again (double clicks, Noel 16 Dec 2026): keep it, but don't email the team twice.
		$prev   = $q['snap']['offers'][ strtolower( $email ) ] ?? null;
		$repeat = is_array( $prev ) && abs( (float) ( $prev['amount'] ?? 0 ) - $amount ) < 0.01 && (string) ( $prev['vehicle'] ?? '' ) === $offer['vehicle'] && (string) ( $prev['notes'] ?? '' ) === $offer['notes'];
		$q['snap']['offers'][ strtolower( $email ) ] = $offer;
		self::save_snap( $q );
		if ( $repeat ) {
			return rest_ensure_response( array( 'ok' => true, 'repeat' => true ) );
		}
		global $wpdb;
		$wpdb->update( self::t(), array( 'status' => 'priced' ), array( 'id' => (int) $q['id'], 'status' => 'asked' ) );
		$wpdb->update( self::t(), array( 'status' => 'priced' ), array( 'id' => (int) $q['id'], 'status' => 'new' ) );
		$body = ATC_Mail::table(
			array(
				array( 'Request', $q['number'] . ' · ' . $q['airport_label'] . ' → ' . $q['place'] ),
				array( 'Company', $offer['company'] . ' <' . $email . '>' ),
				array( 'Vehicle', $offer['vehicle'] ),
				array( 'They get', 'USD ' . number_format( $amount, 2 ) ),
				array( 'Traveler pays', 'USD ' . number_format( self::retail( $amount ), 2 ) ),
				array( 'Notes', $offer['notes'] ),
			)
		);
		ATC_Mail::send( (string) ATC_Settings::get( 'from_email' ), '💵 PRICE IN · ' . $q['number'] . ' · ' . ( $offer['company'] ?: $email ) . ' · USD ' . number_format( $amount, 2 ), ATC_Mail::wrap( 'New price for ' . $q['number'], $body, 'Send it to the traveler', home_url( '/control/quotes/' ) ), array( 'kind' => 'team' ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/** What the traveler pays for a provider price: our 25% on top, rounded up to the dollar. */
	public static function retail( float $amount ): float {
		return (float) ceil( $amount / 0.75 );
	}

	/* ---------- Control ---------- */

	/** Requests waiting on us: new, or a price came in that we haven't sent. */
	public static function count_open(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t() . " WHERE status IN ('new','priced')" ); // phpcs:ignore
	}

	public static function rest_list( WP_REST_Request $r ) {
		global $wpdb;
		$status = sanitize_key( (string) $r['status'] );
		$where  = 'open' === $status || '' === $status ? "WHERE status IN ('new','asked','priced','quoted')" : ( 'all' === $status ? '' : $wpdb->prepare( 'WHERE status = %s', $status ) );
		$rows   = $wpdb->get_results( 'SELECT * FROM ' . self::t() . " {$where} ORDER BY id DESC LIMIT 100", ARRAY_A ); // phpcs:ignore
		$out    = array();
		foreach ( $rows as $q ) {
			$q     = self::decode( $q );
			$out[] = array(
				'id'       => (int) $q['id'],
				'number'   => $q['number'],
				'status'   => $q['status'],
				'created'  => get_date_from_gmt( $q['created_at'], 'j M, H:i' ),
				'airport'  => $q['airport_label'],
				'new_airport' => $q['airport_id'] && ! ( ATC_Catalog::airport( (int) $q['airport_id'] )['iata'] ?? '' ),
				'trip'     => array_values( array_filter( array_map( static fn( $x ) => $x && '' !== (string) $x[1] ? $x[0] . ': ' . html_entity_decode( wp_strip_all_tags( (string) $x[1] ), ENT_QUOTES, 'UTF-8' ) : null, self::trip_rows( $q, true ) ) ) ),
				'traveler' => $q['name'] . ' · ' . $q['email'] . ( $q['phone'] ? ' · ' . $q['phone'] : '' ),
				'reason'   => $q['reason'],
				'asked'    => array_map( static fn( $a ) => $a['name'] . ' <' . $a['email'] . '>', (array) $q['snap']['asked'] ),
				'offers'   => array_values( array_map( static fn( $o ) => $o + array( 'retail' => self::retail( (float) $o['amount'] ) ), (array) $q['snap']['offers'] ) ),
				'sent'     => $q['snap']['sent'] ?? null,
				'booking'  => (string) ( $q['snap']['booking'] ?? '' ),
				'pay_up_to' => (int) ( $q['snap']['pay_up_to'] ?? 0 ),
				'came_from' => (string) ( $q['snap']['src']['channel'] ?? '' ),
			);
		}
		return rest_ensure_response( array( 'quotes' => $out ) );
	}

	/** POST: ask the companies added since the request came in (new providers or directory companies with an email). */
	public static function rest_ask( WP_REST_Request $r ) {
		$q = self::get( (int) $r['id'] );
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in  = self::body( $r );
		$new = self::ask_providers( $q, (int) ( $in['limit'] ?? 0 ) );
		ATC_Install::log( 'quote', (int) $q['id'], 'asked', array( 'count' => count( $new ) ) );
		$q    = self::get( (int) $q['id'] );
		$done = array();
		foreach ( (array) ( $q['snap']['asked'] ?? array() ) as $a ) {
			$done[ strtolower( (string) ( $a['email'] ?? '' ) ) ] = true;
		}
		$left = count( array_filter( self::candidates( $q ), static fn( $c ) => ! isset( $done[ strtolower( $c['email'] ) ] ) ) );
		return rest_ensure_response( array( 'number' => $q['number'], 'asked_now' => array_map( static fn( $a ) => $a['name'] . ' <' . $a['email'] . '>', $new ), 'asked_total' => count( $done ), 'not_asked_yet' => $left ) );
	}

	public static function rest_send( WP_REST_Request $r ) {
		$q = self::get( (int) $r['id'] );
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in    = self::body( $r );
		$offer = $q['snap']['offers'][ strtolower( (string) ( $in['email'] ?? '' ) ) ] ?? null;
		if ( ! $offer ) {
			return self::err( 'Pick one of the prices.' );
		}
		$price = isset( $in['price'] ) && (float) $in['price'] > 0 ? round( (float) $in['price'], 2 ) : self::retail( (float) $offer['amount'] );
		$body  = ATC_Mail::p( 'Hi ' . self::nt( $q['name'] ) . ', good news: we found a local provider for your transfer.' )
			. ATC_Mail::table( array_merge( self::trip_rows( $q, true ), array( array( 'Vehicle', $offer['vehicle'] ), array( 'Price', 'USD ' . number_format( $price, 2 ) . ' in total, for the vehicle' . ( $q['return_date'] ? ', both ways' : '' ) ) ) ) )
			. ATC_Mail::p( 'The price includes the private vehicle and driver, meeting you at arrivals, and flight tracking. To book it, just reply to this email and we will send you the confirmation and a secure payment link.' )
			. ATC_Mail::p( '<span translate="no">Cristian Flores</span><br>Customer Service, Airport Transportation' );
		if ( ! ATC_Mail::send( $q['email'], 'Your transfer price: ' . $q['airport_label'] . ' (' . $q['number'] . ')', ATC_Mail::wrap( 'Your transfer price', $body ), array( 'kind' => 'quote_sent', 'lang' => (string) ( $q['snap']['lang'] ?? '' ), 'keep' => array( $q['number'], $q['airport_label'] ) ) ) ) {
			return self::err( 'The email could not be sent.', 500 );
		}
		$q['snap']['sent'] = array( 'email' => $offer['email'], 'company' => $offer['company'], 'amount' => (float) $offer['amount'], 'price' => $price, 'at' => self::now() );
		self::save_snap( $q );
		global $wpdb;
		$wpdb->update( self::t(), array( 'status' => 'quoted' ), array( 'id' => (int) $q['id'] ) );
		ATC_Install::log( 'quote', (int) $q['id'], 'sent', array( 'price' => $price ) );
		return self::rest_list( new WP_REST_Request( 'GET' ) );
	}

	/**
	 * Our team records a price a company sent by email (or WhatsApp), so it can be sent to the traveler
	 * and booked like a price entered through the "Send my price" link.
	 * in: {company, email?, vehicle, amount (what the company gets, USD), notes?}
	 */
	public static function rest_price( WP_REST_Request $r ) {
		$q = self::get( (int) $r['id'] );
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in      = self::body( $r );
		$company = mb_substr( sanitize_text_field( (string) ( $in['company'] ?? '' ) ), 0, 120 );
		$amount  = round( (float) ( $in['amount'] ?? 0 ), 2 );
		if ( '' === $company || $amount <= 0 || $amount > 20000 ) {
			return self::err( 'Give the company name and its price in USD (what the company gets).' );
		}
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$key   = '' !== $email && is_email( $email ) ? strtolower( $email ) : 'manual:' . sanitize_title( $company );
		$q['snap']['offers'][ $key ] = array(
			'email'   => '' !== $email && is_email( $email ) ? $email : $key,
			'company' => $company,
			'vehicle' => mb_substr( sanitize_text_field( (string) ( $in['vehicle'] ?? '' ) ), 0, 80 ),
			'amount'  => $amount,
			'notes'   => mb_substr( sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ), 0, 800 ),
			'at'      => self::now(),
			'by'      => 'team',
		);
		self::save_snap( $q );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . " SET status = 'priced', updated_at = %s WHERE id = %d AND status IN ('new','asked')", self::now(), (int) $q['id'] ) ); // phpcs:ignore
		ATC_Install::log( 'quote', (int) $q['id'], 'price_recorded', array( 'company' => $company, 'amount' => $amount ) );
		return rest_ensure_response( array( 'offer' => $key, 'traveler_price' => self::retail( $amount ), 'quote' => self::get( (int) $q['id'] ) ) );
	}

	/**
	 * Make the booking for a quote at an agreed price and send the traveler the link to add flight details
	 * and pay (normal card payment, not a hold). The rides sit with our "Local partner" placeholder until
	 * our team gives them to the company (Control → the booking → give to another provider), or pays an
	 * off-platform company by hand.
	 * in: {offer? (key of a recorded price), price? (USD the traveler pays; default the offer's price + 25%),
	 *      amount? (USD the company gets; default the offer's amount, or 75% of price), vehicle?, send? (default true)}
	 */
	public static function rest_book( WP_REST_Request $r ) {
		global $wpdb;
		$q = self::get( (int) $r['id'] );
		if ( ! $q ) {
			return self::err( 'Request not found.', 404 );
		}
		$in = self::body( $r );
		// Corrections from our team (the traveler's email said otherwise): direction, place, date, time.
		if ( isset( $in['dir'] ) && in_array( $in['dir'], array( 'to_airport', 'from_airport' ), true ) ) {
			$q['dir'] = $in['dir'];
		}
		if ( ! empty( $in['place'] ) ) {
			$q['place'] = sanitize_text_field( (string) $in['place'] );
		}
		if ( ! empty( $in['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in['date'] ) ) {
			$q['pickup_date'] = (string) $in['date'];
		}
		if ( ! empty( $in['time'] ) && preg_match( '/^\d{2}:\d{2}$/', (string) $in['time'] ) ) {
			$q['pickup_time'] = (string) $in['time'];
		}
		// The return pickup is often a different hour (ATPR4PUJ: 15:00 landing, 11:30 hotel pickup, 7 Dec).
		$ret_time = ! empty( $in['return_time'] ) && preg_match( '/^\d{2}:\d{2}$/', (string) $in['return_time'] ) ? (string) $in['return_time'] : '';
		// "redo": the booking made from this request is still unpaid and wrong: cancel it and make it again.
		if ( ! empty( $in['redo'] ) && ! empty( $q['snap']['booking'] ) ) {
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM ' . ATC_Schema::table( 'bookings' ) . ' WHERE number = %s', (string) $q['snap']['booking'] ), ARRAY_A ); // phpcs:ignore
			if ( $old && 'held' !== $old['status'] ) {
				return self::err( 'Booking ' . $q['snap']['booking'] . ' is already ' . $old['status'] . ': it can only be made again while unpaid.' );
			}
			if ( $old ) {
				$wpdb->update( ATC_Schema::table( 'bookings' ), array( 'status' => 'cancelled', 'updated_at' => self::now() ), array( 'id' => (int) $old['id'] ) );
				$wpdb->update( ATC_Schema::table( 'booking_legs' ), array( 'status' => 'cancelled' ), array( 'booking_id' => (int) $old['id'] ) );
				ATC_Bookings::add_note( (string) $q['snap']['booking'], 'Made again from quote ' . $q['number'] . ' with corrected trip details; this unpaid booking is cancelled (no email sent).' );
			}
			$in['price']  = $in['price'] ?? (float) ( $q['snap']['booked']['price'] ?? 0 );
			$in['amount'] = $in['amount'] ?? (float) ( $q['snap']['booked']['amount'] ?? 0 );
			$in['company'] = $in['company'] ?? (string) ( $q['snap']['booked']['company'] ?? '' );
			unset( $q['snap']['booking'], $q['snap']['booked'] );
		}
		if ( ! empty( $q['snap']['booking'] ) ) {
			// Already booked: give the same payment link again, and email it only when asked ("send": true).
			$num = (string) $q['snap']['booking'];
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ATC_Schema::table( 'bookings' ) . ' WHERE number = %s', $num ), ARRAY_A ); // phpcs:ignore
			if ( ! $row ) {
				return self::err( 'Booking ' . $num . ' is gone.', 404 );
			}
			$row['snap'] = json_decode( (string) $row['snapshot'], true ) ?: array();
			$link        = add_query_arg( array( 'b' => $num, 'k' => ATC_Checkout::key_of( $row ) ), home_url( '/checkout/' ) );
			$price       = round( (int) $row['total_cents'] / 100, 2 );
			$vname       = (string) ( $row['snap']['vehicle'] ?? '' );
			$sent        = false;
			if ( ! empty( $in['send'] ) && 'held' === $row['status'] ) {
				$sent = self::mail_book_link( $q, $num, $vname, $price, $link );
			}
			return rest_ensure_response( array( 'booking' => $num, 'status' => $row['status'], 'link' => $link, 'emailed' => $sent, 'price' => $price, 'company_gets' => (float) ( $q['snap']['booked']['amount'] ?? 0 ), 'vehicle' => $vname, 'existing' => true ) );
		}
		$airport = $q['airport_id'] ? ATC_Catalog::airport( (int) $q['airport_id'] ) : null;
		if ( ! $airport || empty( $airport['iata'] ) ) {
			return self::err( 'This request has no airport in our list: add the airport first (Coverage).' );
		}
		$offer = null;
		if ( ! empty( $in['offer'] ) ) {
			$offer = $q['snap']['offers'][ strtolower( (string) $in['offer'] ) ] ?? null;
			if ( ! $offer ) {
				return self::err( 'That price is not on this request.' );
			}
		}
		$price  = isset( $in['price'] ) && (float) $in['price'] > 0 ? round( (float) $in['price'], 2 ) : ( $offer ? self::retail( (float) $offer['amount'] ) : 0 );
		$amount = isset( $in['amount'] ) && (float) $in['amount'] > 0 ? round( (float) $in['amount'], 2 ) : ( $offer ? (float) $offer['amount'] : round( $price * 0.75, 2 ) );
		if ( $price <= 0 || $price > 50000 || $amount <= 0 || $amount > $price ) {
			return self::err( 'Give the price the traveler pays (and what the company gets, lower than that).' );
		}
		$vehicle = trim( sanitize_text_field( (string) ( $in['vehicle'] ?? ( $offer['vehicle'] ?? '' ) ) ) );
		$company = (string) ( $offer['company'] ?? ( $in['company'] ?? '' ) );
		$pax     = (int) $q['adults'] + (int) $q['children'];

		// Vehicle type: by name, else the smallest that seats everyone.
		$types   = ATC_Catalog::vehicle_types();
		$vt      = 0;
		$special = static fn( $n ) => (bool) preg_match( '/motor|water|boat|sea\s*plane|helicopter|air\s*taxi|jet|plane/i', (string) $n );
		foreach ( $types as $t ) {
			if ( $special( $t['name'] ) && ! $special( $vehicle ) ) {
				continue; // "Taxi" must not match "Motorcycle Taxi" or "Water Taxi".
			}
			if ( '' !== $vehicle && (int) $t['max_passengers'] >= $pax && ( false !== stripos( $vehicle, (string) $t['name'] ) || false !== stripos( (string) $t['name'], $vehicle ) ) ) {
				$vt = (int) $t['id'];
				break;
			}
		}
		// Generic words ("car", "private car", "taxi", "sedan") → Standard Sedan when it seats everyone.
		if ( ! $vt && ( '' === $vehicle || preg_match( '/\b(car|private|taxi|sedan|auto|coche|voiture)\b/i', $vehicle ) ) && ! $special( $vehicle ) ) {
			foreach ( $types as $t ) {
				if ( 0 === strcasecmp( (string) $t['name'], 'Standard Sedan' ) && (int) $t['max_passengers'] >= $pax ) {
					$vt = (int) $t['id'];
				}
			}
		}
		if ( ! $vt ) {
			usort( $types, static fn( $a, $b ) => (int) $a['max_passengers'] <=> (int) $b['max_passengers'] );
			foreach ( $types as $t ) {
				// Smallest plain vehicle: no motorbike/boat/aircraft, and no limousine or luxury class unless the offer says so.
				if ( ( $special( $t['name'] ) && ! $special( $vehicle ) ) || ( preg_match( '/limousine|luxury|executive|premium/i', (string) $t['name'] ) && ! preg_match( '/limo|luxury|executive|premium|vip/i', $vehicle ) ) ) {
					continue;
				}
				if ( (int) $t['max_passengers'] >= $pax ) {
					$vt = (int) $t['id'];
					break;
				}
			}
			$vt = $vt ?: (int) end( $types )['id'];
		}
		$vname = '';
		foreach ( ATC_Catalog::vehicle_types() as $t ) {
			if ( (int) $t['id'] === $vt ) {
				$vname = (string) $t['name'];
			}
		}

		// The placeholder service: the Local partner at this airport, this vehicle type (not searchable: no zones).
		$pid = ATC_Estimates::party_id( true );
		$st  = ATC_Schema::table( 'services' );
		$sid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$st} WHERE party_id = %d AND airport_id = %d AND vehicle_type_id = %d", $pid, (int) $airport['id'], $vt ) ); // phpcs:ignore
		if ( ! $sid ) {
			$v = $wpdb->get_row( $wpdb->prepare( 'SELECT max_passengers, max_bags FROM ' . ATC_Schema::table( 'vehicle_types' ) . ' WHERE id = %d', $vt ), ARRAY_A );
			$wpdb->insert( $st, array( 'party_id' => $pid, 'airport_id' => (int) $airport['id'], 'vehicle_type_id' => $vt, 'max_passengers' => (int) ( $v['max_passengers'] ?? 3 ), 'max_bags' => (int) ( $v['max_bags'] ?? 3 ), 'free_wait_minutes' => 60, 'min_notice_minutes' => 0, 'status' => 'live', 'created_at' => self::now(), 'updated_at' => self::now() ) );
			$sid = (int) $wpdb->insert_id;
		}

		$search = ATC_Search::parse(
			array(
				'airport'     => $airport['iata'],
				'to'          => $q['place'],
				'lat'         => $q['lat'],
				'lng'         => $q['lng'],
				'date'        => $q['pickup_date'],
				'time'        => $q['pickup_time'],
				'dir'         => $q['dir'],
				'return_date' => (string) $q['return_date'],
				'adults'      => (int) $q['adults'],
				'children'    => (int) $q['children'],
			)
		);
		$fixed_offer  = array(
			'service_id'      => $sid,
			'party_id'        => $pid,
			'zone_id'         => 0,
			'vehicle_type_id' => $vt,
			'retail'          => (int) round( 100 * $price ),
			'provider_cents'  => (int) round( 100 * $amount ),
			'name'            => $vname ?: ( $vehicle ?: 'Private vehicle' ),
			'slug'            => '',
			'provider'        => 'Local partner',
			'units'           => null,
		);
		$fixed_search = array(
			'airport'     => array( 'id' => (int) $airport['id'], 'name' => (string) $airport['name'], 'timezone' => (string) $airport['timezone'], 'iata' => (string) $airport['iata'] ),
			'destination' => array( 'label' => (string) $q['place'], 'zone' => '', 'zone_id' => 0 ),
		);

		// The traveler, from the request.
		$parts = preg_split( '/\s+/', trim( (string) $q['name'] ), 2 );
		$key   = wp_generate_password( 24, false );
		$num   = ATC_Codes::booking_number();
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'bookings' ) . ' WHERE number = %s', $num ) ) ) {
			$num = ATC_Codes::booking_number();
		}
		$snap = array(
			'key_hash'      => ATC_Checkout::key_hash_public( $key ),
			'key_enc'       => ATC_Checkout::seal( $key ),
			'search'        => $search,
			'site'          => wp_parse_url( home_url(), PHP_URL_HOST ),
			'iata'          => $airport['iata'],
			'airport_id'    => (int) $airport['id'],
			'timezone'      => $airport['timezone'],
			'airport'       => $airport['name'],
			'to'            => $q['place'],
			'zone'          => '',
			'vehicle'       => $fixed_offer['name'],
			'slug'          => '',
			'units'         => null,
			'provider'      => 'Local partner',
			'whatsapp'      => false,
			'phone_country' => '',
			'step'          => 'contact',
			'lang'          => (string) ( $q['snap']['lang'] ?? '' ),
			'quote_booking' => $q['number'],
			'quote_company' => $company,
			'src'           => (array) ( $q['snap']['src'] ?? array() ), // where the traveler first came from, for ads
			'fixed'         => array( 'offer' => $fixed_offer, 'search' => $fixed_search ),
		);
		if ( '' !== $ret_time && $q['return_date'] ) {
			$snap['details'] = array( 'return_date' => (string) $q['return_date'], 'return_pickup' => $ret_time ); // checkout form starts with it
		}
		$wpdb->insert(
			ATC_Schema::table( 'bookings' ),
			array(
				'number'       => $num,
				'status'       => 'held',
				'channel'      => 'quote',
				'trip_type'    => 'round_trip' === $search['trip'] ? 'round_trip' : 'one_way',
				'first_name'   => mb_substr( (string) ( $parts[0] ?? '' ), 0, 80 ),
				'last_name'    => mb_substr( (string) ( $parts[1] ?? '' ), 0, 80 ),
				'email'        => (string) $q['email'],
				'phone'        => (string) $q['phone'],
				'adults'       => (int) $search['adults'],
				'children'     => (int) $search['children'],
				'lang'         => 'en',
				'currency'     => 'USD',
				'retail_cents' => $fixed_offer['retail'],
				'total_cents'  => $fixed_offer['retail'],
				'snapshot'     => wp_json_encode( $snap ),
				'service_code' => ATC_Codes::service_code( (int) ATC_Settings::get( 'service_code_length' ) ),
				'created_at'   => self::now(),
				'updated_at'   => self::now(),
			)
		);
		$bid = (int) $wpdb->insert_id;
		if ( ! $bid ) {
			return self::err( 'The booking could not be saved.', 500 );
		}
		$details = array( 'airline' => null, 'flight' => (string) $q['flight'] ?: null, 'landing_date' => $q['pickup_date'], 'landing_time' => $q['pickup_time'], 'suitcases' => (int) $q['bags'] );
		if ( '' !== $ret_time && $q['return_date'] ) {
			$details['return_date']   = (string) $q['return_date'];
			$details['return_pickup'] = $ret_time;
		}
		ATC_Checkout::write_legs( $bid, $fixed_offer, $fixed_search, $search, $details );
		ATC_Bookings::add_note( $num, 'Made by our team from quote ' . $q['number'] . ': USD ' . number_format( $price, 2 ) . ' for the traveler, USD ' . number_format( $amount, 2 ) . ' for ' . ( $company ?: 'the company' ) . '. Give the rides to that provider in Control, or pay them by hand if they are not on the platform.' );
		ATC_Install::log( 'booking', $bid, 'made_from_quote', array( 'quote' => $q['number'], 'price' => $price, 'amount' => $amount ) );

		$link = add_query_arg( array( 'b' => $num, 'k' => $key ), home_url( '/checkout/' ) );
		$q['snap']['booking'] = $num;
		$q['snap']['booked']  = array( 'price' => $price, 'amount' => $amount, 'company' => $company, 'at' => self::now() );
		self::save_snap( $q );
		$wpdb->update( self::t(), array( 'status' => 'won', 'updated_at' => self::now() ), array( 'id' => (int) $q['id'] ) );

		$sent = false;
		if ( ! isset( $in['send'] ) || ! empty( $in['send'] ) ) {
			$sent = self::mail_book_link( $q, $num, $fixed_offer['name'], $price, $link );
		}
		return rest_ensure_response( array( 'booking' => $num, 'link' => $link, 'emailed' => $sent, 'price' => $price, 'company_gets' => $amount, 'vehicle' => $fixed_offer['name'] ) );
	}

	/** Emails the traveler the payment link of a booking made from their request (signed Cristian Flores). */
	private static function mail_book_link( array $q, string $num, string $vehicle, float $price, string $link ): bool {
		$parts = preg_split( '/\s+/', trim( (string) $q['name'] ), 2 );
		$body  = ATC_Mail::p( 'Hi ' . self::nt( $parts[0] ?? $q['name'] ) . ', your private transfer is ready to book.' )
			. ATC_Mail::table( array_merge( self::trip_rows( $q, true ), array( array( 'Vehicle', self::nt( $vehicle ) ), array( 'Price', 'USD ' . number_format( $price, 2 ) . ' in total, for the vehicle' . ( $q['return_date'] ? ', both ways' : '' ) ) ) ) )
			. ATC_Mail::p( 'Check your flight details, then pay securely by card. Your booking is confirmed as soon as the payment goes through, and you get your driver’s meeting point by email.' )
			. ATC_Mail::p( '<span translate="no">Cristian Flores</span><br>Customer Service, Airport Transportation' );
		$sent  = ATC_Mail::send( (string) $q['email'], 'Book your transfer: ' . $q['airport_label'] . ' (' . $num . ')', ATC_Mail::wrap( 'Your transfer is ready to book', $body, 'Check details and pay', $link ), array( 'kind' => 'quote_book', 'lang' => (string) ( $q['snap']['lang'] ?? '' ), 'keep' => array( $q['number'], $num, $q['airport_label'] ) ) );
		ATC_Bookings::add_note( $num, $sent ? 'Payment link emailed to ' . $q['email'] . '.' : 'The payment link email could not be sent.' );
		return (bool) $sent;
	}

	/**
	 * Fix the pickup time of the booking made from this request while it is still unpaid (no provider has it yet):
	 * {time: "HH:MM"} for the first ride, {return_time: "HH:MM"} for the return, local airport time. The
	 * checkout form starts with the new times, so the traveler sees them before paying.
	 */
	public static function rest_retime( WP_REST_Request $r ) {
		global $wpdb;
		$q  = self::get_by_id( (int) $r['id'] );
		$in = self::body( $r );
		if ( ! $q || empty( $q['snap']['booking'] ) ) {
			return self::err( 'No booking was made from this request.', 404 );
		}
		$b = ATC_Checkout::find( (string) $q['snap']['booking'] );
		if ( ! $b ) {
			return self::err( 'Booking not found.', 404 );
		}
		if ( 'held' !== $b['status'] ) {
			return self::err( 'Booking ' . $b['number'] . ' is ' . $b['status'] . ': change it in Control > Bookings instead.' );
		}
		$tz   = (string) ( $b['snap']['timezone'] ?? 'UTC' );
		$d    = (array) ( $b['snap']['details'] ?? array() );
		$done = array();
		$hhmm = static fn( $k ) => ! empty( $in[ $k ] ) && preg_match( '/^\d{2}:\d{2}$/', (string) $in[ $k ] ) ? (string) $in[ $k ] : '';
		foreach ( (array) $b['legs'] as $i => $l ) {
			$is_ret = 'departure' === $l['direction'] && count( $b['legs'] ) > 1;
			$t      = $hhmm( $is_ret ? 'return_time' : 'time' );
			if ( '' === $t ) {
				continue;
			}
			try {
				$day = ( new DateTimeImmutable( $l['pickup_at'], new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( $tz ) )->format( 'Y-m-d' );
				$utc = ( new DateTimeImmutable( $day . ' ' . $t, new DateTimeZone( $tz ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			} catch ( Exception $e ) {
				return self::err( 'Bad time.' );
			}
			$wpdb->update( ATC_Schema::table( 'booking_legs' ), array( 'pickup_at' => $utc ), array( 'id' => (int) $l['id'] ) );
			if ( $is_ret ) {
				$d['return_date']   = $day;
				$d['return_pickup'] = $t;
			} elseif ( 'arrival' === $l['direction'] ) {
				$d['landing_date'] = $day;
				$d['landing_time'] = $t;
			}
			$done[] = array( 'leg' => (int) $l['id'], 'local' => $day . ' ' . $t, 'utc' => $utc );
		}
		if ( ! $done ) {
			return self::err( 'Send time and/or return_time as HH:MM.' );
		}
		$b['snap']['details'] = $d;
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		ATC_Bookings::add_note( (string) $b['number'], 'Pickup time corrected by our team: ' . implode( ', ', array_map( static fn( $x ) => $x['local'], $done ) ) . ' (' . $tz . ').' );
		return rest_ensure_response( array( 'booking' => $b['number'], 'changed' => $done ) );
	}

	public static function rest_status( WP_REST_Request $r ) {
		$status = sanitize_key( (string) ( self::body( $r )['status'] ?? '' ) );
		if ( ! in_array( $status, array( 'won', 'closed', 'asked' ), true ) ) {
			return self::err( 'Unknown status.' );
		}
		global $wpdb;
		$wpdb->update( self::t(), array( 'status' => $status, 'updated_at' => self::now() ), array( 'id' => (int) $r['id'] ) );
		return self::rest_list( new WP_REST_Request( 'GET' ) );
	}

	/* ---------- The quote form on the results page ---------- */

	/** The "Get a price" form, shown when nothing can be booked online. */
	public static function form( array $res ): string {
		$q       = $res['query'];
		$code    = (string) $q['airport'];
		$label   = $res['airport']['label'] ?? ( 0 === strpos( $code, 'g:' ) ? (string) substr( (string) strstr( $code, '~' ), 1 ) : $code );
		$code    = $res['airport'] ? (string) ( $res['airport']['iata'] ?: $res['airport']['id'] ) : $code;
		$new     = 0 === strpos( $code, 'g:' );
		$rest    = esc_url_raw( rest_url( self::NS . '/quote' ) );
		$hidden  = array(
			'airport'       => $code,
			'airport_label' => $label,
			'reason'        => (string) ( $res['reason'] ?? '' ),
			'dir'           => $q['dir'],
			'lat'           => null === $q['lat'] ? '' : $q['lat'],
			'lng'           => null === $q['lng'] ? '' : $q['lng'],
			'return_date'   => $q['return_date'],
		);
		ob_start();
		?>
		<form class="ab-quote" data-ab-quote data-rest="<?php echo esc_attr( $rest ); ?>" novalidate style="margin-top:22px;padding:22px;border:1px solid var(--line,#E5E1D8);border-radius:18px;background:#fff">
			<h2 class="ab-h3" style="margin-top:0"><?php echo esc_html( $res['prefill']['title'] ?? ( $new ? 'New airport: we’ll find you a driver' : 'Get a price by email' ) ); ?></h2>
			<p class="ab-muted" style="margin:0 0 14px"><?php echo esc_html( $res['prefill']['intro'] ?? ( 'Tell us your trip' . ( '' !== $label ? ' from ' . $label : '' ) . ' and we’ll ask the local transport companies we work with. You get a price by email within 24 hours, and you don’t pay anything now.' ) ); ?></p>
			<?php foreach ( $hidden as $k => $v ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( (string) $v ); ?>">
			<?php endforeach; ?>
			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
				<label class="ab-field"><span><?php echo 'p2p' === ( $res['reason'] ?? '' ) ? 'From → to' : 'Hotel or address'; ?></span><input name="place" required value="<?php echo esc_attr( $res['prefill']['place'] ?? $q['to'] ); ?>"></label>
				<label class="ab-field"><span>Date</span><input type="date" name="date" required value="<?php echo esc_attr( $q['date'] ); ?>"></label>
				<label class="ab-field"><span>Time (landing or pickup)</span><input type="time" name="time" value="<?php echo esc_attr( $q['time'] ); ?>"></label>
				<label class="ab-field"><span>Flight number</span><input name="flight" placeholder="e.g. UA 57"></label>
				<label class="ab-field"><span>Adults</span><input type="number" name="adults" min="1" max="99" value="<?php echo (int) $q['adults']; ?>"></label>
				<label class="ab-field"><span>Children</span><input type="number" name="children" min="0" max="60" value="<?php echo (int) $q['children']; ?>"></label>
				<label class="ab-field"><span>Suitcases</span><input type="number" name="bags" min="0" max="200" value="<?php echo (int) $q['adults']; ?>"></label>
				<label class="ab-field"><span>Your name</span><input name="name" required autocomplete="name"></label>
				<label class="ab-field"><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
				<label class="ab-field"><span>Phone or WhatsApp (optional)</span><input name="phone" autocomplete="tel"></label>
			</div>
			<label class="ab-field" style="margin-top:12px;display:block"><span>Anything else (return trip, child seats, surfboards…)</span><textarea name="notes" rows="3" style="width:100%"><?php echo esc_textarea( (string) ( $res['prefill']['notes'] ?? '' ) ); ?></textarea></label>
			<input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">
			<p class="ab-quote-msg" role="status" style="margin:12px 0 0;font-weight:700"></p>
			<div class="ab-actions" style="margin-top:12px"><button type="submit" class="ab-btn is-accent">Get my price</button></div>
		</form>
		<script>
		(function () {
			var f = document.querySelector('[data-ab-quote]'); if (!f || f.dataset.on) return; f.dataset.on = 1;
			f.addEventListener('submit', function (e) {
				e.preventDefault();
				var msg = f.querySelector('.ab-quote-msg'), btn = f.querySelector('button[type=submit]'), data = {};
				new FormData(f).forEach(function (v, k) { data[k] = v; });
				if (!data.name || !data.email || !data.date || !data.place) { msg.textContent = 'Please fill in your name, email, date and hotel or address.'; return; }
				btn.disabled = true; msg.textContent = 'Sending…';
				fetch(f.getAttribute('data-rest'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
					.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
					.then(function (x) {
						if (!x.ok) { btn.disabled = false; msg.textContent = (x.j && x.j.message) || 'Something went wrong. Please write to us.'; return; }
						if (window.atcTrack && window.gtag) atcTrack.push(function () { gtag('event', 'generate_lead', { currency: 'USD', value: 0, lead_source: 'quote request', quote: x.j.number }); });
						f.innerHTML = '<h2 class="ab-h3" style="margin-top:0">Thank you! We’re on it.</h2><p>We’ve emailed you a copy of your request (' + x.j.number + '). You’ll get a price by email within 24 hours.</p>';
					}).catch(function () { btn.disabled = false; msg.textContent = 'Something went wrong. Please try again.'; });
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/* ---------- The provider's page: /quote/{number}/?e=…&k=… ---------- */

	public static function maybe_render(): void {
		$number = (string) get_query_var( 'atc_quote' );
		if ( '' === $number ) {
			return;
		}
		$q     = self::get_by_number( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $number ) ) );
		$e     = isset( $_GET['e'] ) ? sanitize_text_field( wp_unslash( $_GET['e'] ) ) : ''; // phpcs:ignore
		$k     = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore
		$email = $q ? self::email_from_link( $q, $e, $k ) : '';
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'pre_get_document_title', static fn() => 'Send your price · Airport Transportation' );
		get_header();
		echo '<main class="atc-wrap" style="max-width:760px;margin:40px auto;padding:0 16px">';
		if ( ! $q || '' === $email ) {
			echo '<h1>This link is not valid</h1><p>Please use the button in the email we sent you, or reply to that email.</p>';
		} elseif ( in_array( $q['status'], array( 'closed', 'won' ), true ) ) {
			echo '<h1>This request is closed</h1><p>Thank you anyway. We will send you the next one.</p>';
		} else {
			$mine    = $q['snap']['offers'][ strtolower( $email ) ] ?? null;
			$company = '';
			foreach ( (array) $q['snap']['asked'] as $a ) {
				if ( strtolower( $a['email'] ) === strtolower( $email ) ) {
					$company = (string) $a['name'];
				}
			}
			$types = array_map( static fn( $v ) => $v['name'], ATC_Catalog::vehicle_types() );
			echo '<h1 style="margin-bottom:6px">Price request ' . esc_html( $q['number'] ) . '</h1>';
			echo '<p class="atc-muted" style="margin-top:0">A traveler is looking for a private transfer. Send us your price for the whole vehicle, in USD: the amount you receive.</p>';
			echo ATC_Mail::table( self::trip_rows( $q, true ) ); // phpcs:ignore -- escaped inside.
			?>
			<form data-atc-offer style="display:grid;gap:12px;margin-top:18px">
				<label><strong>Your company</strong><br><input name="company" value="<?php echo esc_attr( $mine['company'] ?? $company ); ?>" style="width:100%;padding:10px"></label>
				<label><strong>Vehicle</strong><br><select name="vehicle" style="width:100%;padding:10px"><?php foreach ( $types as $t ) : ?><option<?php selected( $mine['vehicle'] ?? '', $t ); ?>><?php echo esc_html( $t ); ?></option><?php endforeach; ?></select></label>
				<label><strong>Your price in USD (what you receive<?php echo $q['return_date'] ? ', both ways' : ''; ?>)</strong><br><input name="amount" type="number" min="1" step="0.01" required value="<?php echo esc_attr( (string) ( $mine['amount'] ?? '' ) ); ?>" style="width:100%;padding:10px"></label>
				<label><strong>Notes (optional)</strong><br><textarea name="notes" rows="3" style="width:100%;padding:10px"><?php echo esc_textarea( $mine['notes'] ?? '' ); ?></textarea></label>
				<input type="hidden" name="e" value="<?php echo esc_attr( $e ); ?>"><input type="hidden" name="k" value="<?php echo esc_attr( $k ); ?>">
				<p data-msg role="status" style="font-weight:700;margin:0"><?php echo $mine ? 'We have your price. You can change it here.' : ''; ?></p>
				<button type="submit" style="padding:14px 24px;border:0;border-radius:999px;background:#FBA53E;font-weight:800;cursor:pointer">Send my price</button>
			</form>
			<p class="atc-muted" style="margin-top:22px">Not a partner yet? <a href="<?php echo esc_url( home_url( '/partners/provider/' ) ); ?>">Join Airport Transportation for free</a>, add your prices, and travelers can book you directly.</p>
			<script>
			(function () {
				var f = document.querySelector('[data-atc-offer]'), m = f.querySelector('[data-msg]');
				f.addEventListener('submit', function (ev) {
					ev.preventDefault(); var d = {}; new FormData(f).forEach(function (v, k) { d[k] = v; });
					var b = f.querySelector('button[type=submit]'); if (b.disabled) return; b.disabled = true;
					m.textContent = 'Sending…';
					fetch(<?php echo wp_json_encode( esc_url_raw( rest_url( self::NS . '/quote/' . $q['number'] . '/offer' ) ) ); ?>, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
						.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
						.then(function (x) { if (x.ok) { m.textContent = 'Thank you! We received your price and will tell you if the traveler books. No need to send it again.'; b.textContent = 'Price sent ✓'; setTimeout(function () { b.disabled = false; b.textContent = 'Send my price'; }, 15000); } else { b.disabled = false; m.textContent = (x.j && x.j.message) || 'Something went wrong.'; } })
						.catch(function () { b.disabled = false; m.textContent = 'Something went wrong. Please reply to our email instead.'; });
				});
			})();
			</script>
			<?php
		}
		echo '</main>';
		get_footer();
		exit;
	}
}
