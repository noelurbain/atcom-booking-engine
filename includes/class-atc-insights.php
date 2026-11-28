<?php
/**
 * Where travelers are searching: every results page is logged (airport, destination, how many offers came
 * back), with no personal data. Control → Insights turns it into the recruitment list: airports and areas
 * with demand and nobody to sell. Also the public traveler count.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Insights {

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	public static function init(): void {
		// Search, checkout and booking pages are not for robots (they also cost us a lookup each).
		add_filter(
			'robots_txt',
			static function ( $out ) {
				return rtrim( (string) $out ) . "\nDisallow: /search/\nDisallow: /checkout/\n";
			},
			20
		);
		add_action( 'atc_booking_confirmed', array( __CLASS__, 'paid' ), 30 );
		add_action(
			'rest_api_init',
			static function () {
				// The results page tells us a person is there (a scroll, a tap, a key): robots never do.
				register_rest_route(
					'atc/v1',
					'/insights/seen',
					array(
						'methods'             => 'POST',
						'permission_callback' => '__return_true',
						'callback'            => static function ( WP_REST_Request $r ) {
							$p = (array) $r->get_json_params();
							self::seen( (int) ( $p['sid'] ?? $r['sid'] ?? 0 ) );
							return rest_ensure_response( array( 'ok' => true ) );
						},
					)
				);
			}
		);
	}

	/** Funnel steps a search can reach: 1 chose a vehicle, 2 filled in the details (booking started), 3 paid. */
	const STAGES = array( 1 => 'selected', 2 => 'started', 3 => 'paid' );

	public static function seen( int $sid ): void {
		global $wpdb;
		if ( $sid < 1 || ! ATC_Partner::rate_ok( 'insights_seen', 120 ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'searches' ) . ' SET human = 1 WHERE id = %d AND created_at >= %s', $sid, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	/** A search moved on: reaching checkout also proves a person. */
	public static function stage( int $sid, int $stage ): void {
		global $wpdb;
		if ( $sid < 1 || ! isset( self::STAGES[ $stage ] ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'searches' ) . ' SET stage = GREATEST(stage, %d), human = 1 WHERE id = %d', $stage, $sid ) ); // phpcs:ignore
	}

	public static function paid( int $booking_id ): void {
		global $wpdb;
		$snap = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM ' . self::t( 'bookings' ) . ' WHERE id = %d', $booking_id ) );
		$snap = json_decode( $snap, true );
		self::stage( (int) ( $snap['search']['sid'] ?? 0 ), 3 );
	}

	/** Same person, same month: same id. Rotates monthly and can't be turned back into an IP. */
	public static function visitor(): string {
		$ip = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? (string) $_SERVER['HTTP_CF_CONNECTING_IP'] : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore
		return substr( hash_hmac( 'sha256', $ip . '|' . $ua . '|' . gmdate( 'Y-m' ), wp_salt( 'nonce' ) ), 0, 16 );
	}

	private static function is_bot(): bool {
		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless|lighthouse|pingdom|monitor/i', $ua );
	}

	/** A results page was shown. Our team and robots don't count; a reload within 30 minutes doesn't either. */
	public static function log( array $res ): int {
		global $wpdb;
		if ( self::is_bot() || ( is_user_logged_in() && current_user_can( 'atc_manage' ) ) ) {
			return 0;
		}
		$q    = (array) $res['query'];
		$vis  = self::visitor();
		$dest = mb_substr( trim( (string) ( $res['destination']['label'] ?? $q['to'] ?? '' ) ), 0, 190 );
		$air  = (int) ( $res['airport']['id'] ?? 0 );
		$key  = 'atc_s_' . md5( $vis . '|' . $air . '|' . $q['airport'] . '|' . $dest . '|' . $q['date'] );
		$again = (int) get_transient( $key );
		if ( $again ) {
			return $again; // the same search reloaded: keep following the first one
		}
		$lead = null;
		if ( ! empty( $q['date'] ) ) {
			$lead = (int) floor( ( strtotime( $q['date'] . ' 12:00 UTC' ) - time() ) / DAY_IN_SECONDS );
		}
		$aff = null;
		if ( ! empty( $_COOKIE[ ATC_Affiliates::COOKIE ] ) ) {
			$a   = ATC_Affiliates::by_code( sanitize_text_field( wp_unslash( $_COOKIE[ ATC_Affiliates::COOKIE ] ) ) );
			$aff = $a ? (int) $a['id'] : null;
		}
		$wpdb->insert(
			self::t( 'searches' ),
			array(
				'created_at'   => current_time( 'mysql', true ),
				'site'         => mb_substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 0, 60 ),
				'airport_id'   => $air,
				'airport_text' => $air ? '' : mb_substr( trim( (string) $q['airport'] ), 0, 120 ),
				'dest'         => $dest,
				'zone_id'      => ! empty( $res['destination']['zone_id'] ) ? (int) $res['destination']['zone_id'] : null,
				'results'      => count( (array) $res['offers'] ),
				'reason'       => $res['reason'] ? mb_substr( (string) $res['reason'], 0, 20 ) : null,
				'trip'         => 'round_trip' === $q['trip'] ? 'round_trip' : ( 'to_airport' === ( $q['dir'] ?? '' ) ? 'to_airport' : 'one_way' ),
				'pax'          => (int) $q['adults'] + (int) $q['children'],
				'lead_days'    => $lead,
				'visitor'      => $vis,
				'affiliate_id' => $aff,
				'lat'          => isset( $res['destination']['lat'] ) ? (float) $res['destination']['lat'] : null,
				'lng'          => isset( $res['destination']['lng'] ) ? (float) $res['destination']['lng'] : null,
			)
		);
		$id = (int) $wpdb->insert_id;
		set_transient( $key, $id ?: 1, 30 * MINUTE_IN_SECONDS );
		if ( class_exists( 'ATC_Analytics' ) ) {
			ATC_Analytics::server_event( 'atcom_transfer_searched', $vis, array( 'airport' => (string) ( $res['airport']['iata'] ?? $q['airport'] ), 'zone' => (string) ( $res['destination']['zone'] ?? '' ), 'direction' => (string) ( $q['dir'] ?? 'from_airport' ), 'trip' => (string) $q['trip'], 'passengers' => (int) $q['adults'] + (int) $q['children'], 'days_before_trip' => $lead, 'results_count' => count( (array) $res['offers'] ), 'no_result_reason' => (string) $res['reason'] ) );
		}
		return $id;
	}

	/** The range from the screen: 7, 30, 90 or 365 days, or two dates. */
	public static function range( array $in ): array {
		$from = isset( $in['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in['from'] ) ? $in['from'] : '';
		$to   = isset( $in['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in['to'] ) ? $in['to'] : '';
		if ( ! $from || ! $to ) {
			$days = in_array( (int) ( $in['days'] ?? 30 ), array( 1, 7, 30, 90, 365 ), true ) ? (int) $in['days'] : 30;
			$to   = gmdate( 'Y-m-d' );
			$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		}
		if ( $from > $to ) {
			[ $from, $to ] = array( $to, $from );
		}
		return array( $from, $to, $from . ' 00:00:00', $to . ' 23:59:59' );
	}

	public static function report( array $in ): array {
		global $wpdb;
		[ $from, $to, $a, $b ] = self::range( $in );
		$s  = self::t( 'searches' );
		$ap = self::t( 'airports' );
		// People only (a scroll, tap or key on the results page, or reaching checkout), or everything logged.
		$who = 'all' === ( $in['who'] ?? '' ) ? 'all' : 'people';
		$hw  = 'people' === $who ? ' AND human = 1' : '';
		$hx  = 'people' === $who ? ' AND x.human = 1' : '';

		$tot = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COUNT(DISTINCT visitor) v, SUM(results = 0) none FROM {$s} WHERE created_at BETWEEN %s AND %s{$hw}", $a, $b ), ARRAY_A ); // phpcs:ignore
		$robots = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$s} WHERE created_at BETWEEN %s AND %s AND human = 0", $a, $b ) ); // phpcs:ignore
		$since  = (string) $wpdb->get_var( "SELECT DATE(MIN(created_at)) FROM {$s} WHERE human = 1" ); // phpcs:ignore
		$steps  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(stage >= 1) sel, SUM(stage >= 2) st, SUM(stage >= 3) paid FROM {$s} WHERE created_at BETWEEN %s AND %s{$hw}", $a, $b ), ARRAY_A ); // phpcs:ignore

		// Providers that can quote at each airport: a live service of a live provider with at least one price.
		$ready = $wpdb->get_results(
			'SELECT s.airport_id, COUNT(DISTINCT s.party_id) n FROM ' . self::t( 'services' ) . ' s JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' WHERE s.status = 'live' AND EXISTS (SELECT 1 FROM " . self::t( 'prices' ) . ' x WHERE x.service_id = s.id) GROUP BY s.airport_id',
			OBJECT_K
		); // phpcs:ignore

		$airports = $wpdb->get_results( $wpdb->prepare( "SELECT x.airport_id, a.iata, a.name, a.city, COUNT(*) n, SUM(x.results = 0) none, COUNT(DISTINCT x.visitor) v, SUM(x.stage >= 1) sel, SUM(x.stage >= 2) st, SUM(x.stage >= 3) paid FROM {$s} x JOIN {$ap} a ON a.id = x.airport_id WHERE x.created_at BETWEEN %s AND %s AND x.airport_id > 0{$hx} GROUP BY x.airport_id ORDER BY n DESC LIMIT 60", $a, $b ), ARRAY_A ); // phpcs:ignore
		$no_prov  = 0;
		foreach ( $airports as &$r ) {
			$r['ready'] = isset( $ready[ $r['airport_id'] ] ) ? (int) $ready[ $r['airport_id'] ]->n : 0;
			if ( ! $r['ready'] ) {
				++$no_prov;
			}
			$r = array( 'id' => (int) $r['airport_id'], 'iata' => (string) $r['iata'], 'name' => $r['name'], 'searches' => (int) $r['n'], 'none' => (int) $r['none'], 'visitors' => (int) $r['v'], 'ready' => $r['ready'], 'selected' => (int) $r['sel'], 'started' => (int) $r['st'], 'paid' => (int) $r['paid'] );
		}
		unset( $r );

		$dests = $wpdb->get_results( $wpdb->prepare( "SELECT x.dest, a.iata, COUNT(*) n, SUM(x.results = 0) none FROM {$s} x LEFT JOIN {$ap} a ON a.id = x.airport_id WHERE x.created_at BETWEEN %s AND %s AND x.dest <> ''{$hx} GROUP BY x.dest, a.iata ORDER BY n DESC LIMIT 25", $a, $b ), ARRAY_A ); // phpcs:ignore
		$unserved = $wpdb->get_results( $wpdb->prepare( "SELECT airport_text t, COUNT(*) n FROM {$s} WHERE created_at BETWEEN %s AND %s AND airport_id = 0 AND airport_text <> ''{$hw} GROUP BY airport_text ORDER BY n DESC LIMIT 25", $a, $b ), ARRAY_A ); // phpcs:ignore
		$reasons  = $wpdb->get_results( $wpdb->prepare( "SELECT COALESCE(reason, 'ok') r, COUNT(*) n FROM {$s} WHERE created_at BETWEEN %s AND %s{$hw} GROUP BY r ORDER BY n DESC", $a, $b ), OBJECT_K ); // phpcs:ignore
		$per_day  = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) d, COUNT(*) n, COUNT(DISTINCT visitor) v FROM {$s} WHERE created_at BETWEEN %s AND %s{$hw} GROUP BY d ORDER BY d", $a, $b ), ARRAY_A ); // phpcs:ignore

		// By zone: what each destination area gets, and how far its searches go.
		$zones = $wpdb->get_results( $wpdb->prepare( "SELECT x.zone_id, a.iata, z.name, COUNT(*) n, SUM(x.results = 0) none, SUM(x.stage >= 1) sel, SUM(x.stage >= 2) st, SUM(x.stage >= 3) paid FROM {$s} x JOIN " . self::t( 'zones' ) . " z ON z.id = x.zone_id JOIN {$ap} a ON a.id = x.airport_id WHERE x.created_at BETWEEN %s AND %s AND x.zone_id IS NOT NULL{$hx} GROUP BY x.zone_id ORDER BY n DESC LIMIT 40", $a, $b ), ARRAY_A ); // phpcs:ignore

		// Searches with nothing to sell: why, and whether the same search would sell now.
		$fails = $wpdb->get_results( $wpdb->prepare( "SELECT x.airport_id, a.iata, x.airport_text, x.dest, COALESCE(x.reason, 'none') reason, MAX(x.lat) lat, MAX(x.lng) lng, COUNT(*) n, MAX(x.created_at) last FROM {$s} x LEFT JOIN {$ap} a ON a.id = x.airport_id WHERE x.created_at BETWEEN %s AND %s AND x.results = 0{$hx} GROUP BY x.airport_id, x.airport_text, x.dest, reason ORDER BY n DESC, last DESC LIMIT 30", $a, $b ), ARRAY_A ); // phpcs:ignore
		$fails = array_map( array( __CLASS__, 'fail_now' ), $fails );

		// Bookings in the same range (paid ones), for the top lists and the funnel.
		$bk  = self::t( 'bookings' );
		$lg  = self::t( 'booking_legs' );
		$pt  = self::t( 'parties' );
		$top_air = $wpdb->get_results( $wpdb->prepare( "SELECT a.iata, a.name, COUNT(DISTINCT b.id) n FROM {$bk} b JOIN {$lg} l ON l.booking_id = b.id JOIN " . self::t( 'services' ) . " sv ON sv.id = l.service_id JOIN {$ap} a ON a.id = sv.airport_id WHERE b.status IN ('confirmed','completed') AND b.snapshot NOT LIKE %s AND b.created_at BETWEEN %s AND %s GROUP BY a.id ORDER BY n DESC LIMIT 8", '%"legacy":true%', $a, $b ), ARRAY_A ); // phpcs:ignore
		$top_prov = $wpdb->get_results( $wpdb->prepare( "SELECT p.id, p.name, COUNT(DISTINCT l.id) n FROM {$lg} l JOIN {$bk} b ON b.id = l.booking_id JOIN {$pt} p ON p.id = l.party_id WHERE b.status IN ('confirmed','completed') AND b.snapshot NOT LIKE %s AND b.created_at BETWEEN %s AND %s GROUP BY p.id ORDER BY n DESC LIMIT 8", '%"legacy":true%', $a, $b ), ARRAY_A ); // phpcs:ignore
		$top_aff  = $wpdb->get_results( $wpdb->prepare( "SELECT p.id, p.name, COUNT(*) n, SUM(b.total_cents) sales FROM {$bk} b JOIN {$pt} p ON p.id = b.affiliate_id WHERE b.status IN ('confirmed','completed') AND b.created_at BETWEEN %s AND %s GROUP BY p.id ORDER BY n DESC LIMIT 8", $a, $b ), ARRAY_A ); // phpcs:ignore
		$funnel   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) started, SUM(snapshot LIKE %s) details, SUM(status IN ('confirmed','completed')) paid, SUM(CASE WHEN status IN ('confirmed','completed') THEN total_cents ELSE 0 END) sales FROM {$bk} WHERE created_at BETWEEN %s AND %s AND snapshot NOT LIKE %s", '%"details"%', $a, $b, '%"legacy":true%' ), ARRAY_A ); // phpcs:ignore

		return array(
			'from'      => $from,
			'to'        => $to,
			'searches'  => (int) $tot['n'],
			'visitors'  => (int) $tot['v'],
			'none'      => (int) $tot['none'],
			'no_provider_airports' => $no_prov,
			'airports'  => $airports,
			'destinations' => array_map( static fn( $r ) => array( 'dest' => $r['dest'], 'iata' => (string) $r['iata'], 'searches' => (int) $r['n'], 'none' => (int) $r['none'] ), $dests ),
			'unserved'  => array_map( static fn( $r ) => array( 'airport' => $r['t'], 'searches' => (int) $r['n'] ), $unserved ),
			'reasons'   => array_map( static fn( $r ) => (int) $r->n, $reasons ),
			'per_day'   => array_map( static fn( $r ) => array( 'day' => $r['d'], 'searches' => (int) $r['n'], 'visitors' => (int) $r['v'] ), $per_day ),
			'top_airports'   => array_map( static fn( $r ) => array( 'iata' => (string) $r['iata'], 'name' => $r['name'], 'bookings' => (int) $r['n'] ), $top_air ),
			'top_providers'  => array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'name' => $r['name'], 'transfers' => (int) $r['n'] ), $top_prov ),
			'top_affiliates' => array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'name' => $r['name'], 'bookings' => (int) $r['n'], 'sales' => (int) $r['sales'] ), $top_aff ),
			'funnel'    => array( 'searches' => (int) $tot['n'], 'started' => (int) $funnel['started'], 'details' => (int) $funnel['details'], 'paid' => (int) $funnel['paid'], 'sales' => (int) $funnel['sales'] ),
			'travelers' => self::traveler_numbers(),
			'who'       => $who,
			'robots'    => $robots,
			'people_since' => $since,
			'steps'     => array( 'searches' => (int) $steps['n'], 'selected' => (int) $steps['sel'], 'started' => (int) $steps['st'], 'paid' => (int) $steps['paid'] ),
			'zones'     => array_map( static fn( $r ) => array( 'id' => (int) $r['zone_id'], 'iata' => (string) $r['iata'], 'name' => $r['name'], 'searches' => (int) $r['n'], 'none' => (int) $r['none'], 'selected' => (int) $r['sel'], 'started' => (int) $r['st'], 'paid' => (int) $r['paid'] ), $zones ),
			'fails'     => $fails,
		);
	}

	const REASONS = array(
		'coverage'       => 'Outside every zone',
		'none'           => 'Nobody prices this zone',
		'no_airport'     => 'Airport we don’t have',
		'no_destination' => 'Address not found',
		'notice'         => 'Too close to pickup time',
	);

	/** One group of failed searches, with the same search run again today (2 adults, in two weeks). Cached 1 hour. */
	public static function fail_now( array $r ): array {
		$aid    = (int) $r['airport_id'];
		$reason = (string) $r['reason'];
		$out    = array(
			'airport'  => $aid ? (string) $r['iata'] : (string) $r['airport_text'],
			'dest'     => (string) $r['dest'],
			'reason'   => self::REASONS[ $reason ] ?? $reason,
			'searches' => (int) $r['n'],
			'last'     => substr( (string) $r['last'], 0, 10 ),
			'now'      => '',
			'sells'    => false,
		);
		$key = 'atc_failnow_' . md5( wp_json_encode( array( $aid, $r['airport_text'], $r['dest'], $r['lat'], $r['lng'] ) ) );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return array_merge( $out, $hit );
		}
		$now = array( 'now' => '', 'sells' => false );
		if ( ! $aid ) {
			$ap         = ATC_Search::find_airport( (string) $r['airport_text'] );
			$now['now'] = $ap ? 'We have this airport now: ' . $ap['iata'] . ' (search again)' : 'Still an airport we don’t have';
		} elseif ( 'notice' === $reason ) {
			$now['now'] = 'Booked too close to pickup: not a coverage problem';
		} else {
			$lat = null === $r['lat'] ? null : (float) $r['lat'];
			$lng = null === $r['lng'] ? null : (float) $r['lng'];
			if ( null === $lat && '' !== $r['dest'] ) {
				$p = ATC_Search::our_place( $aid, (string) $r['dest'] );
				if ( $p ) {
					$lat = $p['lat'];
					$lng = $p['lng'];
				} else {
					// Older searches: the address misses kept their location.
					global $wpdb;
					$d = $wpdb->get_row( $wpdb->prepare( 'SELECT lat, lng FROM ' . self::t( 'demand' ) . " WHERE kind = 'address' AND airport_id = %d AND term = %s AND lat IS NOT NULL LIMIT 1", $aid, mb_substr( (string) $r['dest'], 0, 190 ) ), ARRAY_A ); // phpcs:ignore
					if ( $d ) {
						$lat = (float) $d['lat'];
						$lng = (float) $d['lng'];
					}
				}
			}
			if ( null === $lat ) {
				$now['now'] = 'Can’t check: no location saved for this search';
			} else {
				$q   = ATC_Search::parse(
					array(
						'airport' => (string) $aid,
						'to'      => (string) $r['dest'],
						'lat'     => (string) $lat,
						'lng'     => (string) $lng,
						'date'    => gmdate( 'Y-m-d', time() + 14 * DAY_IN_SECONDS ),
						'time'    => '12:00',
						'adults'  => '2',
					)
				);
				$res = ATC_Search::run( $q );
				if ( ! empty( $res['offers'] ) ) {
					$min = min( array_map( static fn( $o ) => (int) $o['retail'], $res['offers'] ) );
					$now = array( 'now' => 'Sells now: ' . count( $res['offers'] ) . ' vehicle' . ( count( $res['offers'] ) > 1 ? 's' : '' ) . ' from USD ' . number_format( $min / 100, 0 ) . ( ! empty( $res['destination']['zone'] ) ? ' (' . $res['destination']['zone'] . ')' : '' ), 'sells' => true );
				} elseif ( ! empty( $res['destination']['zone_id'] ) ) {
					$now['now'] = 'Still no: zone “' . $res['destination']['zone'] . '” has no price';
				} else {
					$now['now'] = 'Still no: outside every zone';
				}
			}
		}
		set_transient( $key, $now, HOUR_IN_SECONDS );
		return array_merge( $out, $now );
	}

	/* ---------- The public traveler count ---------- */

	/** Searchers in the last 30 days (distinct visitors, all sites). Cached for an hour. */
	public static function searchers_30d(): int {
		$n = get_transient( 'atc_searchers_30d' );
		if ( false === $n ) {
			global $wpdb;
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT visitor) FROM ' . self::t( 'searches' ) . ' WHERE created_at >= %s', gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
			set_transient( 'atc_searchers_30d', $n, HOUR_IN_SECONDS );
		}
		return (int) $n;
	}

	/**
	 * The figure shown on the homepage and checkout: the base, moving toward the real 30-day searchers as that
	 * grows (never below the base). $span: '30d' (default), '7d' (a quarter) or '24h' (a 30th), for the pop-up.
	 */
	public static function traveler_count( string $span = '30d' ): int {
		$base = (int) ATC_Settings::get( 'traveler_base' );
		$real = self::searchers_30d();
		$n    = max( $base, $real );
		if ( '7d' === $span ) {
			return max( 1, (int) round( $n / 4 ) );
		}
		if ( '24h' === $span ) {
			return max( 1, (int) round( $n / 30 ) );
		}
		return $n;
	}

	public static function traveler_numbers(): array {
		return array( 'base' => (int) ATC_Settings::get( 'traveler_base' ), 'searchers' => self::searchers_30d(), 'public' => self::traveler_count() );
	}

	public static function save_base( int $base ) {
		$all                  = ATC_Settings::all();
		$all['traveler_base'] = max( 0, min( 10000000, $base ) );
		update_option( ATC_Settings::OPTION, $all );
		delete_transient( 'atc_searchers_30d' );
		return self::traveler_numbers();
	}
}
