<?php
/**
 * REST API: /wp-json/atc/v1. Every website, panel and the app talk to the engine through it.
 * Milestone 1 ships the health check; later milestones add search, bookings and the Crisp MCP tools.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_REST {

	const NS = 'atc/v1';

	public static function register_routes(): void {
		register_rest_route(
			self::NS,
			'/ping',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static fn() => rest_ensure_response( array( 'ok' => true, 'version' => ATC_VERSION ) ),
			)
		);

		// Airport search for the provider sign-up form: our airports first, Google for the rest.
		register_rest_route(
			self::NS,
			'/airports/search',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'airport_search' ),
			)
		);

		// Hotels we already know near an airport, for the booking form's "To" box (before asking Google).
		register_rest_route(
			self::NS,
			'/places/suggest',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'place_suggest' ),
			)
		);

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'atc_manage' ),
				'callback'            => array( __CLASS__, 'status' ),
			)
		);

		// Checkout, for travelers (no account): the booking number and its private key open it.
		register_rest_route(
			self::NS,
			'/checkout/start',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_REST_Request $r ) => self::out( ATC_Checkout::start( (array) $r->get_json_params() ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/checkout/details',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$p = (array) $r->get_json_params();
					if ( ! ATC_Partner::rate_ok( 'checkout_details', 60 ) ) {
						return new WP_Error( 'atc_slow', 'Too many attempts. Please wait a few minutes.', array( 'status' => 429 ) );
					}
					return self::out( ATC_Checkout::details_save( (string) ( $p['number'] ?? '' ), (string) ( $p['key'] ?? '' ), $p ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/checkout/send-link',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => static function ( WP_REST_Request $r ) {
					$p = (array) $r->get_json_params();
					return self::out( ATC_Affiliates::send_link( (string) ( $p['number'] ?? '' ), (string) ( $p['key'] ?? '' ) ) );
				},
			)
		);
		self::register_manage();
		ATC_REST_Affiliate::register_routes();
	}

	public static function register_manage(): void {
		register_rest_route(
			self::NS,
			'/stripe/webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_REST_Request $r ) => self::out( ATC_Checkout::webhook( (string) $r->get_body(), (string) $r->get_header( 'stripe-signature' ) ) ),
			)
		);
		$open = static function ( string $bucket, callable $fn ) {
			return static function ( WP_REST_Request $r ) use ( $bucket, $fn ) {
				if ( ! ATC_Partner::rate_ok( $bucket, 30 ) ) {
					return new WP_Error( 'atc_slow', 'Too many attempts. Please wait a few minutes.', array( 'status' => 429 ) );
				}
				$p = (array) $r->get_json_params();
				return self::out( $fn( $p, (string) ( $p['number'] ?? '' ), (string) ( $p['key'] ?? '' ) ) );
			};
		};
		$routes = array(
			'/booking/update' => $open( 'booking_update', static fn( $p, $n, $k ) => ATC_Manage::update( $n, $k, $p ) ),
			'/booking/rebook/quote' => $open( 'booking_rebook', static fn( $p, $n, $k ) => ATC_Rebook::quote( $n, $k, $p ) ),
			'/booking/rebook' => $open( 'booking_rebook', static fn( $p, $n, $k ) => ATC_Rebook::apply( $n, $k, $p ) ),
			'/booking/cancel' => $open( 'booking_cancel', static fn( $p, $n, $k ) => ATC_Manage::cancel( $n, $k, (string) ( $p['reason'] ?? '' ), (string) ( $p['note'] ?? '' ) ) ),
			'/booking/review' => $open( 'booking_review', static fn( $p, $n, $k ) => ATC_Manage::review( $n, $k, (int) ( $p['rating'] ?? 0 ), (string) ( $p['comment'] ?? '' ) ) ),
			'/account/link'   => $open( 'account_link', static fn( $p, $n, $k ) => ATC_Account::request( (string) ( $p['email'] ?? '' ) ) ),
			'/booking/find'   => $open( 'booking_find', static fn( $p, $n, $k ) => ATC_Manage::lookup( $n, (string) ( $p['email'] ?? '' ) ) ),
			'/checkout/cash' => $open(
				'checkout_cash',
				static function ( $p, $n, $k ) {
					$b = ATC_Checkout::load( $n, $k );
					return $b ? ATC_Cash::choose( $b, ! empty( $p['cash'] ) ) : new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
				}
			),
			'/checkout/attempt' => $open(
				'checkout_attempt',
				static function ( $p, $n, $k ) {
					$b = ATC_Checkout::load( $n, $k );
					return $b ? ATC_Insights::attempt( $b, (string) ( $p['error'] ?? '' ), (string) ( $p['code'] ?? '' ) ) : new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
				}
			),
			'/checkout/coupon' => $open( 'checkout_coupon', static fn( $p, $n, $k ) => ATC_Coupons::apply( $n, $k, (string) ( $p['code'] ?? '' ) ) ),
			'/booking/ticket' => $open( 'booking_ticket', static fn( $p, $n, $k ) => ATC_Manage::ticket( $n, $k, $p ) ),
		);
		foreach ( $routes as $path => $cb ) {
			register_rest_route( self::NS, $path, array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => $cb ) );
		}
	}

	private static function out( $res ) {
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Our own hotels matching what the traveler types, near the airport picked: name, address, location and Google id.
	 * Each word typed must appear in the name ("hilton rome" finds "Rome Cavalieri, a Waldorf Astoria… Hilton").
	 * Names that start with the text come first, then shorter names. The zone is not sent: the search works it
	 * out from the location, so a zone redrawn later still prices correctly. Cached 6 hours per airport and text.
	 */
	public static function place_suggest( WP_REST_Request $r ): WP_REST_Response {
		global $wpdb;
		$q    = mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $r['q'] ) ) ), 0, 80 );
		$resp = array( 'results' => array() );
		if ( mb_strlen( $q ) < 2 || '' === (string) $r['airport'] ) {
			return rest_ensure_response( $resp );
		}
		$airport = ATC_Search::find_airport( (string) $r['airport'] );
		if ( ! $airport ) {
			return rest_ensure_response( $resp );
		}
		$key = 'atc_psug_' . md5( (int) $airport['id'] . '|' . mb_strtolower( $q ) );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return rest_ensure_response( array( 'results' => $hit ) );
		}
		$words = array_slice( array_filter( explode( ' ', $q ), static fn( $w ) => mb_strlen( $w ) > 1 ), 0, 5 );
		if ( ! $words ) {
			return rest_ensure_response( $resp );
		}
		$where = array();
		$args  = array( (int) $airport['id'] );
		foreach ( $words as $w ) {
			$where[] = 'name LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $w ) . '%';
		}
		$args[] = $wpdb->esc_like( $q ) . '%';
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT name, address, lat, lng, google_place_id FROM ' . ATC_Schema::table( 'places' ) . "
				WHERE airport_id = %d AND status = 'active' AND lat IS NOT NULL AND lng IS NOT NULL AND " . implode( ' AND ', $where ) . '
				ORDER BY name LIKE %s DESC, CHAR_LENGTH(name), name LIMIT 6',
				...$args
			),
			ARRAY_A
		); // phpcs:ignore
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'name'    => $row['name'],
				'address' => (string) $row['address'],
				'lat'     => (float) $row['lat'],
				'lng'     => (float) $row['lng'],
				'pid'     => (string) $row['google_place_id'],
			);
		}
		set_transient( $key, $out, 6 * HOUR_IN_SECONDS );
		return rest_ensure_response( array( 'results' => $out ) );
	}

	public static function airport_search( WP_REST_Request $r ): WP_REST_Response {
		$q    = mb_substr( trim( sanitize_text_field( (string) $r['q'] ) ), 0, 80 );
		$out  = array();
		$seen = array();
		$resp = array( 'results' => array(), 'google' => 'no' );
		if ( mb_strlen( $q ) < 2 ) {
			return rest_ensure_response( $resp );
		}
		$local = static function ( array $a ) use ( &$out, &$seen ): void {
			if ( isset( $seen[ (int) $a['id'] ] ) ) {
				return;
			}
			$seen[ (int) $a['id'] ] = true;
			$out[]                  = array(
				'id'    => (int) $a['id'],
				'label' => ATC_Catalog::airport_label( $a ),
				'iata'  => $a['iata'] ?? null,
				'sub'   => ! empty( $a['iata'] ) ? $a['name'] : trim( $a['city'] . ', ' . $a['country'], ', ' ),
				'lat'   => isset( $a['lat'] ) && null !== $a['lat'] ? (float) $a['lat'] : null,
				'lng'   => isset( $a['lng'] ) && null !== $a['lng'] ? (float) $a['lng'] : null,
				'cc'    => strtolower( (string) ( $a['country'] ?? '' ) ),
			);
		};
		foreach ( ATC_Catalog::search_airports( $q ) as $a ) {
			$local( $a );
		}
		// Google only when we have nothing, or the visitor asks for more. Limited per visitor: each search costs money.
		// Travelers (local=1) see our airports first; an airport we don't have comes from Google (they can ask for a price).
		$traveler = ! empty( $r['local'] );
		if ( ( ! $out && mb_strlen( $q ) >= 3 ) || ( ! $traveler && ! empty( $r['more'] ) ) ) {
			$resp['google'] = 'failed';
			if ( ATC_Partner::rate_ok( 'airports', 40 ) && ( ! $traveler || ATC_Geo::lookup_budget_ok( 1 ) ) ) {
				[ $list, $err ] = ATC_Geo::search_airports( $q );
				if ( null === $err ) {
					$resp['google'] = 'yes';
					foreach ( $list as $g ) {
						$mine = ATC_Catalog::airport_matching( $g['google_place_id'], $g['lat'], $g['lng'] );
						if ( $mine ) {
							$local( $mine );
							continue;
						}
						$out[] = array(
							'place_id' => $g['google_place_id'],
							'label'    => $g['name'],
							'sub'      => trim( $g['city'] . ', ' . ( $g['country_name'] ?: $g['country'] ), ', ' ),
							'new'      => true,
							'lat'      => (float) $g['lat'],
							'lng'      => (float) $g['lng'],
						);
					}
				}
			}
		}
		$resp['results'] = $out;
		$res             = rest_ensure_response( $resp );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	public static function status(): WP_REST_Response {
		return rest_ensure_response( self::status_data() );
	}

	public static function status_data(): array {
		global $wpdb;
		$missing = ATC_Schema::missing();
		$mode    = ATC_Settings::get( 'stripe_mode' );
		return array(
			'version'        => ATC_VERSION,
			'db_version'     => get_option( 'atc_db_version' ),
			'tables_total'   => count( ATC_Schema::tables() ),
			'tables_missing' => $missing,
			'airports'       => $missing ? null : (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ATC_Schema::table( 'airports' ) ),
			'vehicle_types'  => $missing ? null : (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ATC_Schema::table( 'vehicle_types' ) ),
			'stripe'         => array(
				'mode'                => $mode,
				'test_secret_set'     => ATC_Settings::has_secret( 'test' ),
				'live_secret_set'     => ATC_Settings::has_secret( 'live' ),
				'publishable_set'     => '' !== (string) ATC_Settings::get( 'live' === $mode ? 'stripe_live_publishable' : 'stripe_test_publishable' ),
				'webhook_secret_set'  => '' !== ATC_Settings::webhook_secret(),
			),
			'maps'           => array(
				'browser_key_set' => '' !== ATC_Settings::maps_browser_key(),
				'server_key_set'  => '' !== ATC_Settings::maps_server_key(),
			),
			'rules'          => array(
				'provider_commission' => ATC_Settings::get( 'provider_commission_bp' ) / 100 . '%',
				'affiliate'           => ATC_Settings::get( 'affiliate_bp' ) / 100 . '%',
				'referral'            => ATC_Settings::get( 'referral_bp' ) / 100 . '%',
				'example_100_usd'     => ATC_Money::split( 10000, (int) ATC_Settings::get( 'provider_commission_bp' ) ),
			),
		);
	}
}
