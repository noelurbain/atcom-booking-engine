<?php
/**
 * Public API: /wp-json/atc/api/v1/… with a key (Authorization: Bearer atk_…).
 *
 * One API for everyone; the key says who is calling and what it may do (see claude/api-and-apps-plan.md):
 * - provider : a provider selling on Airport Transportation (its bookings, rides, drivers, vehicles, prices);
 * - operator : a transport company on a subscription running its business on our software (provider rights
 *              today; its own bookings and rates come in phase 2);
 * - channel  : our own destination sites and partners selling our inventory (search, book);
 * - app      : a person signed in to the mobile app: provider staff (POST /auth/login), or one of the company's
 *              drivers (POST /auth/driver-link, from the invitation email; api_keys.driver_id is set). Drivers
 *              only get the /driver/… routes. Travelers use the email link's token, not a key.
 *
 * Keys are shown once, stored as a SHA-256 hash, and can be revoked at any time. Each call stamps "last used".
 */

defined( 'ABSPATH' ) || exit;

final class ATC_API {

	const NS    = 'atc/api/v1';
	const KINDS = array( 'provider', 'operator', 'channel', 'app', 'traveler' );

	/** The key of the current request: row from the keys table, or null. */
	private static ?array $key = null;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Our API keys are not WordPress logins: keep the request anonymous to WordPress (no cookies needed).
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'auth_errors' ), 50 );
		// Webhooks: tell the company's own system when a booking arrives, changes, is cancelled or moved, or is completed.
		add_action( 'atc_provider_event', array( __CLASS__, 'webhook' ), 10, 3 );
		add_action(
			'atc_booking_completed',
			static function ( $booking_id ) {
				global $wpdb;
				$b = ATC_Checkout::find( '', (int) $booking_id );
				if ( ! $b ) {
					return;
				}
				$parties = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT party_id FROM ' . ATC_Schema::table( 'booking_legs' ) . ' WHERE booking_id = %d AND party_id IS NOT NULL', (int) $booking_id ) );
				foreach ( $parties as $pid ) {
					self::webhook( (int) $pid, 'booking.completed', (string) $b['number'] );
				}
			}
		);
	}

	/** POST the event to every webhook of this company (signed: X-ATC-Signature = sha256 HMAC of the body). */
	public static function webhook( int $party_id, string $event, string $number ): void {
		global $wpdb;
		$hooks = $wpdb->get_results( $wpdb->prepare( 'SELECT id, webhook_url, webhook_secret FROM ' . self::t() . " WHERE party_id = %d AND revoked_at IS NULL AND webhook_url IS NOT NULL AND webhook_url <> ''", $party_id ), ARRAY_A );
		if ( ! $hooks ) {
			return;
		}
		$detail = ATC_Trips::detail( $party_id, $number );
		$body   = wp_json_encode(
			array(
				'event'   => $event,
				'booking' => $number,
				'at'      => gmdate( 'c' ),
				'data'    => is_wp_error( $detail ) ? null : $detail,
			)
		);
		foreach ( $hooks as $h ) {
			wp_remote_post(
				(string) $h['webhook_url'],
				array(
					'timeout'  => 5,
					'blocking' => false,
					'headers'  => array(
						'Content-Type'    => 'application/json',
						'User-Agent'      => 'AirportTransportation-Webhook/1',
						'X-ATC-Event'     => $event,
						'X-ATC-Signature' => 'sha256=' . hash_hmac( 'sha256', (string) $body, (string) $h['webhook_secret'] ),
					),
					'body'     => $body,
				)
			);
		}
	}

	/** Set (or with '' remove) the webhook address of one of this company's keys. Returns the signing secret. */
	public static function set_webhook( int $id, int $party_id, string $url ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d AND party_id = %d AND revoked_at IS NULL', $id, $party_id ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'atc_not_found', 'Key not found.', array( 'status' => 404 ) );
		}
		$url = trim( $url );
		if ( '' !== $url && ( ! wp_http_validate_url( $url ) || 0 !== strpos( $url, 'https://' ) ) ) {
			return new WP_Error( 'atc_api_webhook', 'Give a full https:// address.', array( 'status' => 400 ) );
		}
		$secret = (string) ( $row['webhook_secret'] ?: wp_generate_password( 40, false, false ) );
		$wpdb->update( self::t(), array( 'webhook_url' => '' !== $url ? mb_substr( $url, 0, 255 ) : null, 'webhook_secret' => $secret ), array( 'id' => $id ) );
		return array( 'ok' => true, 'url' => $url, 'secret' => '' !== $url ? $secret : '' );
	}

	public static function t(): string {
		return ATC_Schema::table( 'api_keys' );
	}

	/* ---------- Keys ---------- */

	/**
	 * Make a key. Returns [ 'key' => the secret (only now), 'row' => public data ].
	 */
	public static function create( int $party_id, string $kind, string $name, int $user_id = 0, string $email = '' ): array {
		global $wpdb;
		$kind   = in_array( $kind, self::KINDS, true ) ? $kind : 'provider';
		$prefix = strtolower( wp_generate_password( 8, false, false ) );
		$secret = wp_generate_password( 32, false, false );
		$full   = 'atk_' . $prefix . '_' . $secret;
		$wpdb->insert(
			self::t(),
			array(
				'party_id'   => $party_id ?: null,
				'user_id'    => $user_id ?: null,
				'email'      => '' !== $email ? mb_substr( $email, 0, 190 ) : null,
				'kind'       => $kind,
				'name'       => mb_substr( sanitize_text_field( $name ) ?: ucfirst( $kind ) . ' key', 0, 100 ),
				'prefix'     => $prefix,
				'hash'       => hash( 'sha256', $full ),
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$id = (int) $wpdb->insert_id;
		ATC_Install::log( 'party', $party_id, 'api_key_created', array( 'key' => $id, 'kind' => $kind ) );
		return array( 'key' => $full, 'row' => self::public_row( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE id = %d', $id ), ARRAY_A ) ) );
	}

	public static function revoke( int $id, int $party_id = 0 ): bool {
		global $wpdb;
		$where = array( 'id' => $id );
		if ( $party_id ) {
			$where['party_id'] = $party_id;
		}
		return (bool) $wpdb->update( self::t(), array( 'revoked_at' => current_time( 'mysql', true ) ), $where );
	}

	public static function list_for( int $party_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . " WHERE party_id = %d AND revoked_at IS NULL AND kind NOT IN ('app','traveler') ORDER BY id DESC", $party_id ), ARRAY_A );
		return array_map( array( __CLASS__, 'public_row' ), (array) $rows );
	}

	private static function public_row( array $r ): array {
		return array(
			'id'        => (int) ( $r['id'] ?? 0 ),
			'name'      => (string) ( $r['name'] ?? '' ),
			'kind'      => (string) ( $r['kind'] ?? '' ),
			'hint'      => 'atk_' . ( $r['prefix'] ?? '' ) . '_…',
			'created'   => (string) ( $r['created_at'] ?? '' ),
			'last_used' => (string) ( $r['last_used_at'] ?? '' ),
			'webhook'   => (string) ( $r['webhook_url'] ?? '' ),
		);
	}

	/** The key in this request's Authorization header (or ?api_key= for quick tests), checked. */
	private static function find_key(): ?array {
		$h = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ); // phpcs:ignore
		if ( '' === $h && function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $k => $v ) {
				if ( 'authorization' === strtolower( (string) $k ) ) {
					$h = (string) $v;
				}
			}
		}
		$tok = preg_match( '/^Bearer\s+(atk_[a-z0-9]{8}_[A-Za-z0-9]{32})$/', trim( $h ), $m ) ? $m[1] : '';
		if ( '' === $tok ) {
			$x = (string) ( $_SERVER['HTTP_X_API_KEY'] ?? '' ); // phpcs:ignore
			$tok = preg_match( '/^atk_[a-z0-9]{8}_[A-Za-z0-9]{32}$/', $x ) ? $x : '';
		}
		return self::key_row( $tok );
	}

	/** The key sent with this request, for ATC_Traveler. */
	public static function request_key(): ?array {
		return self::find_key();
	}

	/** A key's row, checked against its hash and not revoked. */
	public static function key_row( string $tok ): ?array {
		if ( ! preg_match( '/^atk_[a-z0-9]{8}_[A-Za-z0-9]{32}$/', $tok ) ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE prefix = %s AND revoked_at IS NULL', substr( $tok, 4, 8 ) ), ARRAY_A );
		if ( ! $row || ! hash_equals( (string) $row['hash'], hash( 'sha256', $tok ) ) ) {
			return null;
		}
		if ( empty( $row['last_used_at'] ) || strtotime( $row['last_used_at'] . ' UTC' ) < time() - 300 ) {
			$wpdb->update( self::t(), array( 'last_used_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) );
		}
		return $row;
	}

	public static function auth_errors( $result ) {
		$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
		if ( false === strpos( $uri, '/' . self::NS . '/' ) && false === strpos( (string) ( $_GET['rest_route'] ?? '' ), '/' . self::NS . '/' ) ) { // phpcs:ignore
			return $result;
		}
		return null; // our routes check the key themselves; a stale cookie nonce must not block them
	}

	/** Permission callback factory: the request must carry a key of one of these kinds. */
	private static function need( array $kinds ): callable {
		return static function () use ( $kinds ) {
			$k = self::find_key();
			if ( ! $k ) {
				return new WP_Error( 'atc_api_key', 'Send your API key: Authorization: Bearer atk_…', array( 'status' => 401 ) );
			}
			if ( ! in_array( $k['kind'], $kinds, true ) ) {
				return new WP_Error( 'atc_api_scope', 'This key cannot do that.', array( 'status' => 403 ) );
			}
			if ( in_array( $k['kind'], array( 'provider', 'operator', 'app' ), true ) && $k['party_id'] ) {
				$p = ATC_Catalog::party( (int) $k['party_id'] );
				if ( ! $p || in_array( $p['status'], array( 'closed', 'archived' ), true ) ) {
					return new WP_Error( 'atc_api_closed', 'This account is closed.', array( 'status' => 403 ) );
				}
			}
			self::$key = $k;
			return true;
		};
	}

	private static function pid(): int {
		return (int) ( self::$key['party_id'] ?? 0 );
	}

	private static function out( $r ) {
		return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
	}

	private static function body( WP_REST_Request $r ): array {
		$j = $r->get_json_params();
		return is_array( $j ) ? $j : (array) $r->get_body_params();
	}

	private static function route( string $path, string $method, array $kinds, callable $cb ): void {
		register_rest_route( self::NS, $path, array( 'methods' => $method, 'permission_callback' => self::need( $kinds ), 'callback' => $cb ) );
	}

	/** A leg (ride) id must belong to the caller's company. */
	private static function own_leg( int $leg ): bool {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT party_id FROM ' . ATC_Schema::table( 'booking_legs' ) . ' WHERE id = %d', $leg ) ) === self::pid() && self::pid() > 0;
	}

	/* ---------- Routes ---------- */

	public static function routes(): void {
		$company = array( 'provider', 'operator', 'app' );

		// Who am I.
		self::route(
			'/me',
			'GET',
			self::KINDS,
			static function () {
				$k   = self::$key;
				$out = array( 'kind' => $k['kind'], 'role' => self::role(), 'key' => self::public_row( $k ) );
				if ( self::did() ) {
					global $wpdb;
					$out['driver'] = array( 'id' => self::did(), 'name' => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . ATC_Schema::table( 'drivers' ) . ' WHERE id = %d', self::did() ) ) );
				}
				if ( self::pid() ) {
					$p              = ATC_Catalog::party( self::pid() );
					$out['company'] = $p ? array( 'id' => (int) $p['id'], 'name' => $p['name'], 'status' => $p['status'], 'country' => $p['country'], 'email' => $p['email'] ) : null;
				}
				if ( ! empty( $k['email'] ) ) {
					$out['email'] = $k['email'];
				}
				return $out;
			}
		);

		/* --- Company (provider / operator / staff in the app) --- */

		self::route( '/bookings', 'GET', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? rest_ensure_response( ATC_Trips::list( self::pid(), (string) ( $r['filter'] ?: 'upcoming' ), max( 1, (int) $r['page'] ) ) ) );
		self::route( '/bookings/(?P<number>[A-Za-z0-9]+)', 'GET', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? self::out( ATC_Trips::detail( self::pid(), (string) $r['number'] ) ) );
		self::route( '/bookings/(?P<number>[A-Za-z0-9]+)/confirm', 'POST', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? self::out( ATC_Trips::acknowledge_booking( self::pid(), (string) $r['number'] ) ) );
		self::route( '/operations', 'GET', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? rest_ensure_response( ATC_Operations::provider_day( self::pid(), array( 'date' => (string) $r['date'] ) ) ) );

		$ride = static function ( string $action, callable $fn ) use ( $company ) {
			self::route(
				'/rides/(?P<id>\d+)/' . $action,
				'POST',
				$company,
				static function ( WP_REST_Request $r ) use ( $fn ) {
					if ( $e = self::company_only() ) {
						return $e;
					}
					if ( ! self::own_leg( (int) $r['id'] ) ) {
						return new WP_Error( 'atc_not_found', 'Ride not found.', array( 'status' => 404 ) );
					}
					return self::out( $fn( (int) $r['id'], self::body( $r ) ) );
				}
			);
		};
		$ride( 'confirm', static fn( $id, $b ) => ATC_Trips::acknowledge( self::pid(), $id ) );
		$ride( 'assign', static fn( $id, $b ) => ATC_Trips::assign( self::pid(), $id, $b ) );
		$ride( 'complete', static fn( $id, $b ) => '' !== (string) ( $b['code'] ?? '' ) ? ATC_Trips::complete_with_code( self::pid(), $id, (string) $b['code'] ) : ATC_Trips::complete_without_code( self::pid(), $id ) );
		$ride( 'no-show', static fn( $id, $b ) => ATC_Trips::no_show( self::pid(), $id, (string) ( $b['note'] ?? '' ) ) );
		$ride( 'hand-back', static fn( $id, $b ) => ATC_Trips::release( self::pid(), $id, (string) ( $b['reason'] ?? '' ) ) );
		$ride( 'decline', static fn( $id, $b ) => ATC_Trips::decline( self::pid(), $id, (string) ( $b['reason'] ?? '' ) ) );

		self::route( '/drivers', 'GET', $company, static fn() => self::company_only() ?? rest_ensure_response( array( 'drivers' => ATC_Trips::drivers( self::pid() ) ) ) );
		self::route( '/drivers', 'POST', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? self::out( ATC_Trips::add_driver( self::pid(), self::body( $r ) ) ) );
		self::route( '/drivers/(?P<id>\d+)', 'POST', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? self::out( ATC_Trips::update_driver( self::pid(), (int) $r['id'], self::body( $r ) ) ) );
		// Email the driver a sign-in link for the app. {email?} saves a new email first.
		self::route( '/drivers/(?P<id>\d+)/invite', 'POST', $company, static fn( WP_REST_Request $r ) => self::company_only() ?? self::out( ATC_Driver_App::invite( self::pid(), (int) $r['id'], (string) ( self::body( $r )['email'] ?? '' ) ) ) );
		self::route(
			'/vehicles',
			'GET',
			$company,
			static function () {
				if ( $e = self::company_only() ) {
					return $e;
				}
				$rows = array_map(
					static fn( $v ) => array( 'id' => (int) $v['id'], 'category' => $v['vehicle_type'], 'model' => $v['make_model'], 'year' => $v['year'], 'plate' => $v['plate'], 'seats' => $v['seats'], 'status' => $v['status'] ),
					ATC_Catalog::vehicles( self::pid() )
				);
				return array( 'vehicles' => $rows );
			}
		);
		self::route(
			'/airports',
			'GET',
			$company,
			static fn() => self::company_only() ?? rest_ensure_response( array( 'airports' => ATC_Prices::airports_for( self::pid() ) ) )
		);
		self::route(
			'/prices',
			'GET',
			$company,
			static function ( WP_REST_Request $r ) {
				if ( $e = self::company_only() ) {
					return $e;
				}
				$aid = (int) $r['airport_id'];
				if ( ! $aid ) {
					$a   = ATC_Prices::airports_for( self::pid() );
					$aid = (int) ( $a[0]['id'] ?? 0 );
				}
				// Each price: "provider" = what the company gets paid (net), "retail" = what travelers pay (public).
				return rest_ensure_response( ATC_Prices::grid( self::pid(), $aid, true ) );
			}
		);

		// Change prices: cells [{zone_id, vehicle_type_id, direction: one_way|round_trip, provider (net, cents) or retail (public, cents), clear?}].
		// Same checks as the portal; give either the net or the public price, the other follows from the commission.
		self::route(
			'/prices',
			'POST',
			array( 'provider', 'operator' ),
			static function ( WP_REST_Request $r ) {
				if ( $e = self::company_only() ) {
					return $e;
				}
				$b   = self::body( $r );
				$aid = (int) ( $b['airport_id'] ?? 0 );
				if ( ! in_array( $aid, array_map( static fn( $a ) => (int) $a['id'], ATC_Prices::airports_for( self::pid() ) ), true ) ) {
					return new WP_Error( 'atc_api_airport', 'Give airport_id of one of your airports (GET /airports).', array( 'status' => 400 ) );
				}
				$res = ATC_Prices::save( self::pid(), $aid, (array) ( $b['cells'] ?? array() ) );
				return is_wp_error( $res ) ? $res : rest_ensure_response( $res + array( 'grid' => ATC_Prices::grid( self::pid(), $aid, true ) ) );
			}
		);

		/* --- Driver (signed in to the app from the invitation) --- */

		self::route( '/driver/rides', 'GET', array( 'app' ), static fn( WP_REST_Request $r ) => self::driver_only() ?? rest_ensure_response( ATC_Driver_App::rides( self::pid(), self::did(), (string) $r['filter'] ) ) );
		self::route( '/driver/rides/(?P<id>\d+)', 'GET', array( 'app' ), static fn( WP_REST_Request $r ) => self::driver_only() ?? self::out( ATC_Driver_App::ride( self::pid(), self::did(), (int) $r['id'] ) ) );
		$drive = static function ( string $action, callable $fn ) {
			self::route( '/driver/rides/(?P<id>\d+)/' . $action, 'POST', array( 'app' ), static fn( WP_REST_Request $r ) => self::driver_only() ?? self::out( $fn( (int) $r['id'], self::body( $r ) ) ) );
		};
		$drive( 'on-my-way', static fn( $id, $b ) => ATC_Driver_App::mark( self::pid(), self::did(), $id, 'on_way' ) );
		$drive( 'arrived', static fn( $id, $b ) => ATC_Driver_App::mark( self::pid(), self::did(), $id, 'arrived' ) );
		$drive( 'complete', static fn( $id, $b ) => ATC_Driver_App::complete( self::pid(), self::did(), $id, (string) ( $b['code'] ?? '' ) ) );
		$drive( 'no-show', static fn( $id, $b ) => ATC_Driver_App::no_show( self::pid(), self::did(), $id, (string) ( $b['note'] ?? '' ) ) );

		/* --- Push notifications in the app (Expo) --- */

		// {token: "ExponentPushToken[…]", platform: ios|android}. Company and driver: with their app key.
		// Traveler: no key, send t (the token of the email link) instead.
		register_rest_route(
			self::NS,
			'/push/register',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					$k = self::find_key();
					if ( $k && 'traveler' === $k['kind'] ) {
						$who = array( 'role' => 'traveler', 'email' => (string) $k['email'], 'key_id' => (int) $k['id'] );
					} elseif ( $k ) {
						if ( 'app' !== $k['kind'] || ! $k['party_id'] ) {
							return new WP_Error( 'atc_api_scope', 'Only app keys get push notifications.', array( 'status' => 403 ) );
						}
						$p = ATC_Catalog::party( (int) $k['party_id'] );
						if ( ! $p || in_array( $p['status'], array( 'closed', 'archived' ), true ) ) {
							return new WP_Error( 'atc_api_closed', 'This account is closed.', array( 'status' => 403 ) );
						}
						$who = array( 'role' => (int) $k['driver_id'] ? 'driver' : 'company', 'party_id' => (int) $k['party_id'], 'driver_id' => (int) $k['driver_id'], 'key_id' => (int) $k['id'] );
					} else {
						$email = ATC_Account::email_of( (string) ( $b['t'] ?? '' ) );
						if ( '' === $email ) {
							return new WP_Error( 'atc_api_key', 'Sign in first.', array( 'status' => 401 ) );
						}
						$who = array( 'role' => 'traveler', 'email' => $email );
					}
					return self::out( ATC_App_Push::register( (string) ( $b['token'] ?? '' ), (string) ( $b['platform'] ?? '' ), $who ) );
				},
			)
		);
		// {token}: this phone stops getting alerts (sign out). The token itself is the proof.
		register_rest_route(
			self::NS,
			'/push/unregister',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					ATC_App_Push::unregister( (string) ( self::body( $r )['token'] ?? '' ) );
					return array( 'ok' => true );
				},
			)
		);

		/* --- Channel (our destination sites, partners) --- */

		self::route(
			'/search',
			'GET',
			array( 'channel' ),
			static function ( WP_REST_Request $r ) {
				$q   = ATC_Search::parse( $r->get_query_params() );
				$res = ATC_Search::run( $q );
				// Each offer also gets the link that opens our checkout with it, tagged with this channel.
				return rest_ensure_response( array( 'query' => $q, 'result' => $res, 'book_url' => add_query_arg( array( 'ch' => 'api' . (int) self::$key['id'] ), home_url( '/search/' ) ) ) );
			}
		);

		/*
		 * Book from the channel's own site (phase 2): the traveler never leaves it.
		 * POST /channel/bookings {search:{…as /search}, service, first_name, last_name, email, phone, phone_code,
		 * flight, airline, landing_date, landing_time, dropoff, suitcases, carry_ons, notes, return_* …}
		 * → number, total, Stripe client_secret + publishable key (pay with Stripe.js on their page) and pay_url
		 * (our hosted payment page, as a fallback). The booking is confirmed when the payment succeeds.
		 */
		self::route(
			'/channel/bookings',
			'POST',
			array( 'channel' ),
			static function ( WP_REST_Request $r ) {
				$b   = self::body( $r );
				$in  = $b + array( 'search' => array() );
				$in['_api'] = 1;
				$new = ATC_Checkout::start( $in );
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$saved = ATC_Checkout::details_save( $new['number'], $new['key'], $in );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				global $wpdb;
				$bk                          = ATC_Checkout::find( $new['number'] );
				$bk['snap']['api_key_id']    = (int) self::$key['id'];
				$bk['snap']['src']           = array( 'channel' => 'api: ' . (string) ( self::$key['name'] ?: self::$key['id'] ) );
				ATC_Checkout::snapshot( (int) $bk['id'], $bk['snap'] );
				$wpdb->update( ATC_Schema::table( 'bookings' ), array( 'channel' => 'api' ), array( 'id' => (int) $bk['id'] ) );
				$bk = ATC_Checkout::find( $new['number'] );
				$pi = ATC_Checkout::payment_intent( $bk );
				return rest_ensure_response(
					array(
						'number'          => $bk['number'],
						'status'          => $bk['status'],
						'total'           => (int) $bk['total_cents'],
						'currency'        => 'USD',
						'hold_expires_at' => (string) $bk['hold_expires_at'],
						'stripe'          => is_wp_error( $pi ) ? null : array( 'client_secret' => (string) $pi['client_secret'], 'publishable_key' => ATC_Settings::stripe_publishable() ),
						'pay_url'         => ATC_Checkout::pay_url( $bk['number'], $new['key'] ),
						'reservation_url' => ATC_Checkout::reservation_url( $bk['number'], $new['key'] ),
					)
				);
			}
		);
		// A booking this channel made: status and rides.
		self::route(
			'/channel/bookings/(?P<number>[A-Za-z0-9]+)',
			'GET',
			array( 'channel' ),
			static function ( WP_REST_Request $r ) {
				$bk = ATC_Checkout::find( strtoupper( (string) $r['number'] ) );
				if ( ! $bk || (int) ( $bk['snap']['api_key_id'] ?? 0 ) !== (int) self::$key['id'] ) {
					return new WP_Error( 'atc_api_not_found', 'No booking with that number for this key.', array( 'status' => 404 ) );
				}
				if ( 'held' === $bk['status'] && ! empty( $bk['stripe_payment_intent'] ) ) {
					ATC_Checkout::sync_payment( $bk );
					$bk = ATC_Checkout::find( $bk['number'] );
				}
				return rest_ensure_response(
					array(
						'number'   => $bk['number'],
						'status'   => $bk['status'],
						'total'    => (int) $bk['total_cents'],
						'currency' => 'USD',
						'traveler' => trim( $bk['first_name'] . ' ' . $bk['last_name'] ),
						'vehicle'  => (string) ( $bk['snap']['vehicle'] ?? '' ),
						'rides'    => array_map( static fn( $l ) => array( 'direction' => $l['direction'], 'pickup_at_utc' => $l['pickup_at'], 'status' => $l['status'], 'from' => (string) ( $l['from_place'] ?? '' ), 'to' => (string) ( $l['to_place'] ?? '' ) ), (array) $bk['legs'] ),
					)
				);
			}
		);

		/* --- App sign-in --- */

		// Provider staff: email + password → an app key for their company.
		register_rest_route(
			self::NS,
			'/auth/login',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					if ( ! ATC_Partner::rate_ok( 'api_login', 10 ) ) {
						return new WP_Error( 'atc_api_slow', 'Too many tries. Wait a few minutes.', array( 'status' => 429 ) );
					}
					$u = wp_authenticate( (string) ( $b['email'] ?? '' ), (string) ( $b['password'] ?? '' ) );
					if ( is_wp_error( $u ) ) {
						return new WP_Error( 'atc_api_login', 'Email or password not right.', array( 'status' => 401 ) );
					}
					$pid = ATC_Partner::party_id_for_user( (int) $u->ID );
					if ( ! $pid ) {
						return new WP_Error( 'atc_api_login', 'This account has no company in the app. Travelers sign in with the email link.', array( 'status' => 403 ) );
					}
					$k = self::create( (int) $pid, 'app', 'App · ' . sanitize_text_field( (string) ( $b['device'] ?? 'phone' ) ), (int) $u->ID, (string) $u->user_email );
					return array( 'key' => $k['key'], 'kind' => 'company', 'company' => ATC_Catalog::party( (int) $pid )['name'] ?? '' );
				},
			)
		);
		// Drivers: the code from the invitation link → an app key for that driver. The link works once.
		register_rest_route(
			self::NS,
			'/auth/driver-link',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Driver_App::sign_in( (string) ( $b['code'] ?? '' ), (string) ( $b['device'] ?? '' ) ) );
				},
			)
		);
		// Travelers: ask for the email link (same as My bookings); the link carries a token for /traveler/bookings.
		register_rest_route(
			self::NS,
			'/auth/traveler-link',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Account::request( (string) ( self::body( $r )['email'] ?? '' ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/traveler/bookings',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$email = ATC_Account::email_of( (string) $r['t'] );
					if ( '' === $email ) {
						return new WP_Error( 'atc_api_link', 'This link has expired. Ask for a new one.', array( 'status' => 401 ) );
					}
					return array( 'email' => $email, 'bookings' => ATC_Account::summaries( $email ) );
				},
			)
		);
		ATC_Traveler::routes( self::NS );
		// Sign out: the app key stops working.
		self::route(
			'/auth/logout',
			'POST',
			array( 'app' ),
			static function () {
				self::revoke( (int) self::$key['id'] );
				ATC_App_Push::forget_key( (int) self::$key['id'] );
				return array( 'ok' => true );
			}
		);

		/* --- Keys, from the provider portal and Control (cookie sign-in) --- */

		register_rest_route(
			'atc/v1',
			'/portal/api-keys',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( 'ATC_REST_Portal', 'can' ),
					'callback'            => static fn() => array( 'keys' => self::list_for( (int) ATC_Partner::current_party_id() ), 'base' => rest_url( self::NS . '/' ) ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( 'ATC_REST_Portal', 'can' ),
					'callback'            => static fn( WP_REST_Request $r ) => self::create( (int) ATC_Partner::current_party_id(), 'provider', (string) ( self::body( $r )['name'] ?? '' ) ),
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/portal/api-keys/(?P<id>\d+)/webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( 'ATC_REST_Portal', 'can' ),
				'callback'            => static fn( WP_REST_Request $r ) => self::out( self::set_webhook( (int) $r['id'], (int) ATC_Partner::current_party_id(), (string) ( self::body( $r )['url'] ?? '' ) ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/portal/api-keys/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => array( 'ATC_REST_Portal', 'can' ),
				'callback'            => static fn( WP_REST_Request $r ) => array( 'ok' => self::revoke( (int) $r['id'], (int) ATC_Partner::current_party_id() ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/api-keys',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => static fn() => current_user_can( 'atc_manage' ),
					'callback'            => static function () {
						global $wpdb;
						$rows = $wpdb->get_results( 'SELECT k.*, p.name AS company FROM ' . self::t() . ' k LEFT JOIN ' . ATC_Schema::table( 'parties' ) . " p ON p.id = k.party_id WHERE k.revoked_at IS NULL ORDER BY k.id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore
						return array( 'keys' => array_map( static fn( $r ) => self::public_row( $r ) + array( 'company' => (string) $r['company'], 'party_id' => (int) $r['party_id'] ), (array) $rows ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					// {party_id?, kind: provider|operator|channel, name}
					'callback'            => static function ( WP_REST_Request $r ) {
						$b    = self::body( $r );
						$kind = (string) ( $b['kind'] ?? 'channel' );
						if ( in_array( $kind, array( 'app', 'traveler' ), true ) ) {
							return new WP_Error( 'atc_api_kind', 'App keys are made by signing in to the app.', array( 'status' => 400 ) );
						}
						return self::create( (int) ( $b['party_id'] ?? 0 ), $kind, (string) ( $b['name'] ?? '' ) );
					},
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/api-keys/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static fn( WP_REST_Request $r ) => array( 'ok' => self::revoke( (int) $r['id'] ) ),
			)
		);
	}

	/** Company routes need a key tied to a company, and not a driver's key (drivers see no prices or other rides). */
	private static function company_only(): ?WP_Error {
		if ( self::did() ) {
			return new WP_Error( 'atc_api_scope', 'Drivers see their own rides only.', array( 'status' => 403 ) );
		}
		return self::pid() > 0 ? null : new WP_Error( 'atc_api_scope', 'This key is not tied to a company.', array( 'status' => 403 ) );
	}

	/** Driver routes need a driver's app key. */
	private static function driver_only(): ?WP_Error {
		return self::did() && self::pid() ? null : new WP_Error( 'atc_api_scope', 'This is for drivers signed in to the app.', array( 'status' => 403 ) );
	}

	/** The driver of this key, or 0. */
	private static function did(): int {
		return (int) ( self::$key['driver_id'] ?? 0 );
	}

	/** Who is signed in to the app: company | driver (other key kinds: their kind). */
	private static function role(): string {
		$k = (string) ( self::$key['kind'] ?? '' );
		return 'app' === $k ? ( self::did() ? 'driver' : 'company' ) : $k;
	}
}
