<?php
/**
 * The page translator: puts every English page into Spanish, German, French and Portuguese, one page at a time.
 *
 * For each language, it takes the next page that has no address in that language yet, gives it one
 * ("transporte-aeropuerto-londres") and keeps it "staged": the page works only for the translator, is
 * noindex, and nothing links to it. It opens the staged page (the normal English page with our translation
 * memory applied), reads which texts are still missing, has OpenAI translate them with our glossary, and
 * opens it again. When nothing (or almost nothing) is missing, the page is switched on: it joins the slug
 * map, hreflang, the language switch and the sitemap. Google never sees a half-English page.
 *
 * Runs from WP-Cron every few minutes (and from Control → "Run a step"), with a lock, a time limit per step,
 * and a spending cap in USD. Blog posts are left out until Noel says so (blog audit).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_I18n_Auto {

	const OPT   = 'atc_i18n_auto';        // settings + counters
	const STATE = 'atc_i18n_auto_state';  // lang => [ post id => 'staged' | 'live' | 'skip' ]
	const HOOK  = 'atc_i18n_auto_tick';
	/** Page types in the order we do them (booking pages bring the traffic). */
	const TYPES = array( 'page', 'atc_booking', 'atc_airport', 'atc_route', 'atc_airline' );
	/** USD per million tokens (input, output). */
	const PRICE = array(
		'gpt-4.1'      => array( 2.0, 8.0 ),
		'gpt-4.1-mini' => array( 0.4, 1.6 ),
		'gpt-4o'       => array( 2.5, 10.0 ),
		'claude-haiku-5-5'  => array( 0.10, 0.50 ),
		'claude-sonnet-5-5' => array( 2.0, 10.0 ),
	);
	const NAMES = array( 'es' => 'Spanish (neutral Latin American, informal "tú")', 'de' => 'German (formal "Sie")', 'fr' => 'French (formal "vous")', 'pt' => 'Brazilian Portuguese (friendly "você")' );
	const PREFIX = array(
		'atc_booking' => array( 'es' => 'transporte-aeropuerto-', 'de' => 'flughafentransfer-', 'fr' => 'transfert-aeroport-', 'pt' => 'transfer-aeroporto-' ),
		'atc_airport' => array( 'es' => 'aeropuertos/', 'de' => 'flughaefen/', 'fr' => 'aeroports/', 'pt' => 'aeroportos/' ),
		'atc_airline' => array( 'es' => 'aerolineas/', 'de' => 'fluggesellschaften/', 'fr' => 'compagnies-aeriennes/', 'pt' => 'companhias-aereas/' ),
	);

	public static function init(): void {
		add_filter( 'cron_schedules', static function ( $s ) {
			$s['atc_5min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes' );
			return $s;
		} );
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', static function () {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_event( time() + 60, 'atc_5min', self::HOOK );
			}
		} );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', static function () {
			add_management_page( 'Translation test', 'Translation test', 'manage_options', 'atc-translation-test', array( __CLASS__, 'compare_page' ) );
		} );
	}

	/**
	 * An option read straight from the database: steps run for minutes, and the reader of another request
	 * (Control, the address fixer) may have changed it meanwhile; a stale copy would undo their change.
	 */
	public static function fresh( string $name ): array {
		global $wpdb;
		wp_cache_delete( 'alloptions', 'options' ); // so the next update_option compares with the real value
		wp_cache_delete( $name, 'options' );
		$v = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
		return is_array( $v ) ? $v : array();
	}

	public static function opts(): array {
		// A step runs for minutes: read the setting fresh, so a switch-off or model change from Control isn't overwritten.
		wp_cache_delete( self::OPT, 'options' );
		$o = get_option( self::OPT, array() );
		return array_merge(
			array(
				'on'       => false,
				'langs'    => array( 'es', 'de', 'fr' ),
				'types'    => self::TYPES,
				'cap_usd'  => 50,
				'spent'    => 0.0,
				'model'    => 'gpt-4.1',       // booking pages and site pages
				'model_bulk' => 'gpt-4.1-mini', // airports, routes, airlines
				'flight'   => 10,              // pages in progress per language
				'strings'  => 0,
				'pages'    => 0,
				'turn'     => 0,
				'log'      => array(),
				'last_run' => '',
			),
			is_array( $o ) ? $o : array()
		);
	}

	private static function put( array $o ): void {
		update_option( self::OPT, $o, false );
	}

	private static function log( array &$o, string $msg ): void {
		array_unshift( $o['log'], gmdate( 'H:i' ) . ' ' . $msg );
		$o['log'] = array_slice( $o['log'], 0, 40 );
	}

	private static function state(): array {
		$s = self::fresh( self::STATE );
		return is_array( $s ) ? $s : array();
	}

	public static function key(): string {
		return defined( 'ATC_OPENAI_KEY' ) ? trim( (string) ATC_OPENAI_KEY ) : '';
	}

	/* ---------- Driver ---------- */

	public static function tick(): void {
		ATC_I18n::purge_ui_places(); // once (0.92.3)
		self::seed_portal(); // once per plugin version: new portal texts get queued
		if ( ! get_transient( 'atc_i18n_retire_check' ) ) { // hourly: ~1,500 address lookups
			set_transient( 'atc_i18n_retire_check', 1, HOUR_IN_SECONDS );
			self::retire_hidden();
		}
		$o = self::opts();
		if ( empty( $o['on'] ) ) {
			return;
		}
		self::step( 240 );
	}

	public static array $last_debug = array();

	/**
	 * Translated copies of pages hidden from Google in English (_atc_noindex, e.g. the 135 airline pages with no
	 * clicks) go offline: out of the language's page list (so out of sitemaps, hreflang and the switcher) and their
	 * localized address answers 301 to the English page (Noel, 8 Dec 2026). Runs on every tick; cheap.
	 */
	public static function retire_hidden( bool $dry = false ): array {
		$all  = self::fresh( ATC_I18n::SLUGS );
		$off  = get_option( ATC_I18n::OFF_OPT, array() );
		$off  = is_array( $off ) ? $off : array();
		$done = array();
		$memo = array();
		foreach ( $all as $l => $map ) {
			foreach ( (array) $map as $loc => $en ) {
				$en = trim( (string) $en, '/' );
				if ( ! isset( $memo[ $en ] ) ) {
					$id          = url_to_postid( home_url( '/' . $en . '/' ) );
					$memo[ $en ] = $id && ( get_post_meta( $id, '_atc_noindex', true ) || 'publish' !== get_post_status( $id ) ) ? $id : 0;
				}
				if ( ! $memo[ $en ] ) {
					continue;
				}
				$done[ $l ][] = $loc;
				if ( ! $dry ) {
					unset( $all[ $l ][ $loc ] );
					$off[ $l ][ $loc ] = $en;
					self::set_state( (string) $l, (int) $memo[ $en ], 'skip' );
				}
			}
		}
		if ( ! $dry && $done ) {
			update_option( ATC_I18n::SLUGS, $all, true );
			update_option( ATC_I18n::OFF_OPT, $off, false );
			delete_transient( 'atc_i18n_worth' );
		}
		return array_map( 'count', $done );
	}

	/** Pages in flight per language at once. */
	const FLIGHT = 6;

	/**
	 * One round, for every language at once: top up the staged pages, open them all (in parallel), switch on
	 * the finished ones, and translate what the others still miss (OpenAI calls in parallel, waves of 16).
	 */
	public static function step( int $secs = 60 ): array {
		if ( get_transient( 'atc_i18n_auto_lock' ) ) {
			return array( 'busy' => true, 'status' => self::status() );
		}
		set_transient( 'atc_i18n_auto_lock', 1, $secs + 90 );
		@set_time_limit( $secs + 120 ); // phpcs:ignore
		$t0   = time();
		$done = array();
		try {
			$o = self::opts();
			if ( (float) $o['spent'] >= (float) $o['cap_usd'] ) {
				if ( $o['on'] ) {
					$o['on'] = false;
					self::log( $o, 'Stopped: spending cap reached (USD ' . $o['cap_usd'] . ').' );
					self::put( $o );
				}
				return array( 'done' => array( 'cap reached' ), 'status' => self::status() );
			}
			if ( '' === self::key() ) {
				return array( 'done' => array( 'no OpenAI key' ), 'status' => self::status() );
			}
			$langs = array_values( array_intersect( (array) $o['langs'], array_keys( ATC_I18n::LANGS ) ) );

			// 1. Top up the staged pages.
			foreach ( $langs as $l ) {
				$have = count( array_keys( (array) ( self::state()[ $l ] ?? array() ), 'staged', true ) );
				$fl   = max( 1, min( 30, (int) ( $o['flight'] ?? self::FLIGHT ) ) );
				if ( $have < $fl ) {
					$n = self::stage_next( $l, $fl - $have );
					if ( $n ) {
						$done[] = $l . ': staged ' . $n;
					}
				}
			}

			// 2. Open every staged page as the translator.
			$jobs = array();
			foreach ( $langs as $l ) {
				$stg = (array) ( self::fresh( ATC_I18n::STAGED )[ $l ] ?? array() );
				foreach ( array_keys( (array) ( self::state()[ $l ] ?? array() ), 'staged', true ) as $post ) {
					$post = (int) $post;
					$en   = trim( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ), '/' );
					$loc  = array_search( $en, $stg, true );
					if ( 'publish' !== get_post_status( $post ) ) {
						self::set_state( $l, $post, 'skip' );
						continue;
					}
					if ( false === $loc ) {
						// Its address went missing (an interrupted step): give it a new one on the next round.
						self::clear_state( $l, $post );
						continue;
					}
					$jobs[] = array( 'l' => $l, 'post' => $post, 'loc' => (string) $loc, 'en' => $en );
				}
			}
			// Open at most 24 staged pages per step, so translating always gets its share of the time.
			if ( count( $jobs ) > 24 ) {
				shuffle( $jobs );
				$jobs = array_slice( $jobs, 0, 24 );
			}
			$reqs = array();
			foreach ( $jobs as $i => $j ) {
				$reqs[ $i ] = array(
					'url'     => add_query_arg( array( 'atc_stage' => ATC_I18n::stage_token(), 'nc' => wp_rand( 1, 999999 ) ), home_url( '/' . $j['l'] . '/' . $j['loc'] . '/' ) ),
					'type'    => 'GET',
					'headers' => array( 'Cache-Control' => 'no-cache' ),
					'options' => array( 'timeout' => 60, 'follow_redirects' => false ),
				);
			}
			$pages = self::multi( $reqs, 12 );

			// 3. Switch on the finished pages; collect what the others miss.
			$todo    = array(); // lang => [ key => [title, type] ]
			$pending = array(); // lang|title|type => [ [post, tries] ]
			foreach ( $jobs as $i => $j ) {
				$l     = $j['l'];
				$post  = $j['post'];
				$tries = (int) get_post_meta( $post, '_atc_i18n_try_' . $l, true );
				$r     = null;
				if ( isset( $pages[ $i ] ) && 200 === $pages[ $i ][0] && preg_match( '/<!--atc-stage:(\d+)\/(\d+)\/([^>]+?)-->/', $pages[ $i ][1], $m ) ) {
					$keys = get_transient( 'atc_stage_miss_' . $l . '_' . md5( $m[3] ) );
					$r    = array( (int) $m[1], (int) $m[2], is_array( $keys ) ? array_values( $keys ) : array() );
				}
				if ( null === $r ) {
					update_post_meta( $post, '_atc_i18n_try_' . $l, $tries + 1 );
					if ( $tries >= 4 ) {
						self::unstage( $l, $post, 'skip' );
						$o = self::opts();
						self::log( $o, strtoupper( $l ) . ' could not open /' . $j['en'] . '/ (' . ( $pages[ $i ][0] ?? 'no answer' ) . ') — skipped' );
						self::put( $o );
					}
					continue;
				}
				[ $miss, $total, $keys ] = $r;
				if ( 0 === $miss || ( $tries >= 3 && $miss <= max( 2, (int) ceil( $total * 0.02 ) ) ) ) {
					self::go_live( $l, $post, $j['loc'], $j['en'] );
					$done[] = $l . ': live /' . $j['loc'] . '/';
					continue;
				}
				if ( $tries >= 10 ) {
					self::unstage( $l, $post, 'skip' );
					$o = self::opts();
					self::log( $o, strtoupper( $l ) . ' gave up on /' . $j['en'] . '/ (' . $miss . ' of ' . $total . ' texts left)' );
					self::put( $o );
					continue;
				}
				$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
				$type  = (string) get_post_type( $post );
				foreach ( $keys as $k ) {
					$todo[ $l ][ (string) $k ] = array( $title, $type );
				}
				$pending[ $l . '|' . $title . '|' . $type ][] = array( $post, $tries );
			}

			// 4. Translate, in parallel, until time is up.
			$calls = array();
			foreach ( $todo as $l => $list ) {
				$by = array();
				foreach ( $list as $k => $meta ) {
					$by[ $meta[0] . '|' . $meta[1] ][] = $k;
				}
				foreach ( $by as $tk => $keys ) {
					[ $title, $type ] = explode( '|', $tk, 2 );
					foreach ( self::chunks( $keys ) as $chunk ) {
						$calls[] = array( 'l' => $l, 'keys' => $chunk, 'title' => $title, 'type' => $type, 'model' => in_array( $type, array( 'atc_booking', 'page' ), true ) ? (string) $o['model'] : (string) $o['model_bulk'] );
					}
				}
			}
			$saved = 0;
			$waves = 0;
			foreach ( array_chunk( $calls, 10 ) as $wave ) {
				if ( $waves >= 2 && time() - $t0 > $secs - 20 ) { // always at least two waves per step
					break;
				}
				++$waves;
				$saved += self::translate_many( $wave );
				// A try counts only for pages whose texts were really sent.
				foreach ( $wave as $c ) {
					foreach ( (array) ( $pending[ $c['l'] . '|' . $c['title'] . '|' . $c['type'] ] ?? array() ) as $pt ) {
						update_post_meta( (int) $pt[0], '_atc_i18n_try_' . $c['l'], (int) $pt[1] + 1 );
					}
					unset( $pending[ $c['l'] . '|' . $c['title'] . '|' . $c['type'] ] );
				}
			}
			if ( $calls ) {
				$done[] = 'translated ' . $saved . ' texts in ' . count( $calls ) . ' calls';
			}
			// Time left: finish texts still missing on pages already switched on.
			if ( time() - $t0 < $secs - 25 ) {
				$lc = array();
				foreach ( $langs as $l ) {
					foreach ( self::chunks( self::leftovers( $l, 80 ) ) as $chunk ) {
						$lc[] = array( 'l' => $l, 'keys' => $chunk, 'title' => 'Texts from several pages of the site', 'model' => (string) $o['model_bulk'] );
					}
				}
				if ( $lc ) {
					$done[] = 'leftovers: ' . self::translate_many( array_slice( $lc, 0, 12 ) ) . ' texts';
				}
			}
			// Time left: interface texts (search and checkout, the partner portals, emails), 7 Dec 2026.
			if ( time() - $t0 < $secs - 25 ) {
				$ic = array();
				foreach ( $langs as $l ) {
					foreach ( self::chunks( self::interface_missing( $l, 140 ) ) as $chunk ) {
						$ic[] = array( 'l' => $l, 'keys' => $chunk, 'title' => 'Interface of a booking website for airport transfers, its partner portal for transport companies and affiliates, and its emails', 'model' => (string) $o['model_bulk'] );
					}
				}
				if ( $ic ) {
					$done[] = 'interface: ' . self::translate_many( array_slice( $ic, 0, 12 ) ) . ' texts';
				}
			}
			$o             = self::opts();
			$o['last_run'] = current_time( 'mysql' );
			self::put( $o );
		} finally {
			delete_transient( 'atc_i18n_auto_lock' );
		}
		return array( 'done' => $done, 'secs' => time() - $t0, 'status' => self::status() );
	}

	/** Interface texts still missing: search and checkout ('ui'), the partner portals ('portal'), emails ('mail'). */
	private static function interface_missing( string $l, int $limit ): array {
		global $wpdb;
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT src FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'missing' AND scope IN ('portal','mail','ui') AND CHAR_LENGTH(src) <= 1500 ORDER BY FIELD(scope,'portal','mail','ui'), id LIMIT %d", $l, $limit ) ); // phpcs:ignore
	}

	/** Texts still missing on pages already switched on in this language. */
	private static function leftovers( string $l, int $limit ): array {
		global $wpdb;
		$live = array();
		foreach ( (array) ( self::state()[ $l ] ?? array() ) as $pid => $st ) {
			if ( 'live' === $st ) {
				$live[] = 'post:' . (int) $pid;
			}
		}
		if ( ! $live ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $live ), '%s' ) );
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT src FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'missing' AND scope IN ($in) ORDER BY id LIMIT %d", array_merge( array( $l ), $live, array( $limit ) ) ) ); // phpcs:ignore
	}

	/** Groups of texts small enough for one call (about 70 texts or 7,000 characters). */
	private static function chunks( array $keys ): array {
		$out = array();
		$cur = array();
		$len = 0;
		foreach ( $keys as $k ) {
			$n = mb_strlen( (string) $k );
			if ( $cur && ( count( $cur ) >= 40 || $len + $n > 5000 ) ) {
				$out[] = $cur;
				$cur   = array();
				$len   = 0;
			}
			$cur[] = (string) $k;
			$len  += $n;
		}
		if ( $cur ) {
			$out[] = $cur;
		}
		return $out;
	}

	/**
	 * Several HTTP requests at once. Returns index => [status, body].
	 */
	private static function multi( array $reqs, int $at_once = 16 ): array {
		$cls = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : '' );
		$out = array();
		foreach ( array_chunk( $reqs, max( 1, $at_once ), true ) as $group ) {
			if ( '' === $cls ) {
				foreach ( $group as $i => $r ) {
					$resp      = 'GET' === $r['type'] ? wp_remote_get( $r['url'], array( 'timeout' => $r['options']['timeout'] ?? 60, 'headers' => $r['headers'], 'redirection' => 0 ) ) : wp_remote_post( $r['url'], array( 'timeout' => $r['options']['timeout'] ?? 60, 'headers' => $r['headers'], 'body' => $r['data'] ?? '' ) );
					$out[ $i ] = is_wp_error( $resp ) ? array( 0, '' ) : array( (int) wp_remote_retrieve_response_code( $resp ), (string) wp_remote_retrieve_body( $resp ) );
				}
				continue;
			}
			foreach ( $group as $i => $r ) {
				$group[ $i ]['options'] = array_merge( array( 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt', 'connect_timeout' => 15 ), $r['options'] ?? array() );
			}
			try {
				$res = $cls::request_multiple( $group );
			} catch ( \Throwable $e ) {
				$res = array();
			}
			foreach ( $group as $i => $r ) {
				$x         = $res[ $i ] ?? null;
				$out[ $i ] = ( is_object( $x ) && isset( $x->status_code ) ) ? array( (int) $x->status_code, (string) $x->body ) : array( 0, $x instanceof \Throwable ? '{"error":{"message":' . wp_json_encode( $x->getMessage() ) . '}}' : '' );
			}
		}
		return $out;
	}

	private static function set_state( string $l, int $post, string $st ): void {
		$state                  = self::state();
		$state[ $l ][ $post ]   = $st;
		update_option( self::STATE, $state, false );
	}

	private static function clear_state( string $l, int $post ): void {
		$state = self::state();
		unset( $state[ $l ][ $post ] );
		update_option( self::STATE, $state, false );
	}

	private static function unstage( string $l, int $post, string $st ): void {
		$en  = trim( (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH ), '/' );
		$all = self::fresh( ATC_I18n::STAGED );
		foreach ( (array) ( $all[ $l ] ?? array() ) as $k => $v ) {
			if ( $v === $en ) {
				unset( $all[ $l ][ $k ] );
			}
		}
		update_option( ATC_I18n::STAGED, $all, true );
		self::set_state( $l, $post, $st );
	}

	private static function go_live( string $l, int $post, string $loc, string $en ): void {
		$all = self::fresh( ATC_I18n::SLUGS );
		$map = is_array( $all[ $l ] ?? null ) ? $all[ $l ] : array();
		foreach ( $map as $k => $v ) {
			if ( $v === $en ) {
				unset( $map[ $k ] );
			}
		}
		$map[ $loc ] = $en;
		$all[ $l ]   = $map;
		update_option( ATC_I18n::SLUGS, $all, true );
		self::unstage( $l, $post, 'live' );
		delete_post_meta( $post, '_atc_i18n_try_' . $l );
		$o          = self::opts();
		$o['pages'] = (int) $o['pages'] + 1;
		self::log( $o, strtoupper( $l ) . ' live: /' . $l . '/' . $loc . '/' );
		self::put( $o );
	}

	/* ---------- Choosing the next pages and their addresses ---------- */

	private static function stage_next( string $l, int $n ): int {
		global $wpdb;
		$o     = self::opts();
		$types = array_values( array_intersect( (array) $o['types'], array( 'page', 'atc_booking', 'atc_airport', 'atc_route', 'atc_airline', 'post' ) ) );
		if ( ! $types ) {
			return 0;
		}
		$state = self::state();
		$seen  = array_map( 'intval', array_keys( (array) ( $state[ $l ] ?? array() ) ) );
		$live  = array_flip( array_values( (array) ( self::fresh( ATC_I18n::SLUGS )[ $l ] ?? array() ) ) );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_title, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) ORDER BY FIELD(post_type, $in), menu_order, ID LIMIT 4000", array_merge( $types, $types ) ), ARRAY_A ); // phpcs:ignore
		$pick  = array();
		foreach ( $rows as $r ) {
			$id = (int) $r['ID'];
			if ( in_array( $id, $seen, true ) ) {
				continue;
			}
			$en = trim( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ), '/' );
			if ( '' === $en || isset( $live[ $en ] ) ) {
				self::set_state( $l, $id, 'live' );
				continue;
			}
			if ( (int) get_option( 'page_on_front' ) === $id ) {
				continue;
			}
			if ( get_post_meta( $id, '_atc_noindex', true ) || get_post_meta( $id, '_atc_redirect_to', true ) ) {
				self::set_state( $l, $id, 'skip' );
				continue;
			}
			$r['en'] = $en;
			$pick[]  = $r;
			if ( count( $pick ) >= $n ) {
				break;
			}
		}
		if ( ! $pick ) {
			return 0;
		}
		$slugs = self::slugs_for( $l, $pick );
		$all   = self::fresh( ATC_I18n::STAGED );
		$taken = array_merge( (array) ( self::fresh( ATC_I18n::SLUGS )[ $l ] ?? array() ), (array) ( $all[ $l ] ?? array() ) );
		$c     = 0;
		foreach ( $pick as $r ) {
			$loc = $slugs[ (int) $r['ID'] ] ?? '';
			if ( '' === $loc ) {
				continue;
			}
			$base = $loc;
			$i    = 2;
			while ( isset( $taken[ $loc ] ) ) {
				$loc = $base . '-' . $i++;
			}
			$taken[ $loc ]       = $r['en'];
			$all[ $l ][ $loc ]   = $r['en'];
			self::set_state( $l, (int) $r['ID'], 'staged' );
			++$c;
		}
		update_option( ATC_I18n::STAGED, $all, true );
		return $c;
	}

	/** Localized addresses: fixed patterns where we have them, the model for place names and the rest. */
	private static function slugs_for( string $l, array $pick ): array {
		$out = array();
		$ask = array();
		foreach ( $pick as $r ) {
			$id = (int) $r['ID'];
			$t  = $r['post_type'];
			$en = $r['en'];
			if ( 'atc_airport' === $t && preg_match( '#^airports/([a-z0-9-]+)$#', $en, $m ) ) {
				$out[ $id ] = self::PREFIX['atc_airport'][ $l ] . $m[1];
			} elseif ( 'atc_airline' === $t && preg_match( '#^airlines/([a-z0-9-]+)$#', $en, $m ) ) {
				$out[ $id ] = self::PREFIX['atc_airline'][ $l ] . $m[1];
			} else {
				$ask[ $id ] = array( 'type' => $t, 'path' => $en, 'title' => html_entity_decode( (string) $r['post_title'], ENT_QUOTES, 'UTF-8' ) );
			}
		}
		if ( ! $ask ) {
			return $out;
		}
		$rules = 'Rules: lowercase ASCII, words joined by hyphens, no accents, no stop-word clutter, short. '
			. 'Booking pages ("{place}-airport-transportation") become "' . self::PREFIX['atc_booking'][ $l ] . '{place}" with the place name as people write it in that language (London → ' . ( 'de' === $l ? 'london' : 'londres' ) . ', Rome → ' . ( 'de' === $l ? 'rom' : 'roma' ) . ', Cancún → cancun). '
			. 'Route pages ("{airport}-airport-to-{place}") become ' . array( 'es' => '"aeropuerto-{airport}-a-{place}"', 'de' => '"flughafen-{airport}-nach-{place}"', 'fr' => '"aeroport-{airport}-a-{place}"', 'pt' => '"aeroporto-{airport}-para-{place}"' )[ $l ] . '. '
			. 'Other pages: a natural translation of the English address; keep any "/" path segments, translating each segment.';
		$items = array();
		foreach ( $ask as $id => $a ) {
			$items[] = array( 'id' => $id, 'type' => $a['type'], 'english_address' => $a['path'], 'title' => $a['title'] );
		}
		$res = self::call_model(
			'gpt-4.1',
			'You write web addresses (URL slugs) in ' . self::NAMES[ $l ] . ' for an airport transfer website. ' . $rules . ' Answer JSON {"slugs":[{"id":…,"slug":"…"}]} with one entry per input id.',
			wp_json_encode( array( 'pages' => $items ) )
		);
		foreach ( (array) ( $res['slugs'] ?? array() ) as $s ) {
			$id   = (int) ( $s['id'] ?? 0 );
			$slug = strtolower( (string) ( $s['slug'] ?? '' ) );
			$slug = implode( '/', array_filter( array_map( static fn( $seg ) => sanitize_title( remove_accents( $seg ) ), explode( '/', $slug ) ) ) );
			if ( $id && isset( $ask[ $id ] ) && '' !== $slug ) {
				$out[ $id ] = $slug;
			}
		}
		return $out;
	}

	/** Better localized addresses for booking pages already live. */
	public static function reslug( string $l, int $limit, bool $dry ): array {
		if ( ! isset( self::PREFIX['atc_booking'][ $l ] ) ) {
			return array( 'error' => 'language' );
		}
		$pre  = self::PREFIX['atc_booking'][ $l ];
		$map  = (array) ( self::fresh( ATC_I18n::SLUGS )[ $l ] ?? array() );
		$todo = array();
		$done = get_option( 'atc_i18n_reslugged', array() );
		foreach ( $map as $loc => $en ) {
			if ( preg_match( '/^([a-z0-9-]+)-airport-transportation$/', $en, $m ) && 0 === strpos( $loc, $pre ) && empty( $done[ $l ][ $en ] ) ) {
				$id     = url_to_postid( home_url( '/' . $en . '/' ) );
				$todo[] = array( 'en' => $en, 'current' => $loc, 'title' => $id ? html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) : $m[1] );
				if ( count( $todo ) >= $limit ) {
					break;
				}
			}
		}
		$changes = array();
		$raw     = null;
		foreach ( array_chunk( $todo, 40 ) as $chunk ) {
			$o   = self::opts();
			$res = self::call_model(
				'gpt-4.1',
				'You check web addresses of an airport transfer website in ' . self::NAMES[ $l ] . '. Each address is "' . $pre . '{place}". The place must be written the way people write it in that language (exonym), as lowercase ASCII with hyphens: for Spanish Mexico City → ciudad-de-mexico, New York → nueva-york, Munich → munich, Brussels → bruselas, Geneva → ginebra, Cape Town → ciudad-del-cabo, Seoul → seul; for German Munich → muenchen, Rome → rom, Brussels → bruessel, Geneva → genf, Venice → venedig; for French London → londres, Geneva → geneve, Venice → venise, Cape Town → le-cap, Seville → seville. Airport names and codes (Heathrow, JFK, Gatwick, CDG, Orly) and places with no usual exonym stay as they are. Answer JSON {"slugs":[{"en":"<the en value>","slug":"<best address>"}]} with one entry for every input.',
				wp_json_encode( array( 'pages' => $chunk ) )
			);
			$pairs = array();
			foreach ( (array) ( $res['slugs'] ?? array() ) as $k => $v ) {
				if ( is_array( $v ) ) {
					$pairs[ (string) ( $v['en'] ?? '' ) ] = (string) ( $v['slug'] ?? '' );
				} else {
					$pairs[ (string) $k ] = (string) $v;
				}
			}
			$raw = $raw ?? array_slice( $pairs, 0, 5, true );
			foreach ( $pairs as $en => $new ) {
				$en = trim( $en, '/' );
				$new = implode( '/', array_filter( array_map( static fn( $seg ) => sanitize_title( remove_accents( $seg ) ), explode( '/', strtolower( (string) $new ) ) ) ) );
				$cur = array_search( $en, $map, true );
				if ( false === $cur || '' === $new || 0 !== strpos( $new, $pre ) || $new === $cur || isset( $map[ $new ] ) ) {
					$done[ $l ][ $en ] = 1;
					continue;
				}
				$changes[ $cur ] = $new;
				$done[ $l ][ $en ] = 1;
			}
			unset( $o );
		}
		if ( ! $dry && $changes ) {
			$all   = self::fresh( ATC_I18n::SLUGS );
			$moved = get_option( 'atc_i18n_moved', array() );
			foreach ( $changes as $old => $new ) {
				$en = $all[ $l ][ $old ] ?? null;
				if ( null === $en ) {
					continue;
				}
				unset( $all[ $l ][ $old ] );
				$all[ $l ][ $new ]   = $en;
				$moved[ $l ][ $old ] = $new;
			}
			update_option( ATC_I18n::SLUGS, $all, true );
			update_option( 'atc_i18n_moved', $moved, false );
			update_option( 'atc_i18n_reslugged', $done, false );
		}
		return array( 'checked' => count( $todo ), 'changed' => $changes, 'dry' => $dry, 'sample' => $raw ?? null );
	}

	/** One JSON call with a given model (for small jobs). */
	private static function call_model( string $model, string $system, string $user ): array {
		$o           = self::opts();
		$keep        = $o['model'];
		$o['model']  = $model;
		update_option( self::OPT, $o, false );
		$res         = self::call( $system, $user );
		$o           = self::opts();
		$o['model']  = $keep;
		update_option( self::OPT, $o, false );
		return $res;
	}

	/* ---------- Translating ---------- */

	/** Glossary: our own short translations, so the same words come out the same everywhere. */
	private static function glossary( string $l ): array {
		$g = get_transient( 'atc_i18n_gloss_' . $l );
		if ( is_array( $g ) ) {
			return $g;
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT src, dst FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND scope = 'ui' AND CHAR_LENGTH(src) BETWEEN 4 AND 60 ORDER BY id LIMIT 220", $l ), ARRAY_A ); // phpcs:ignore
		$g    = array();
		foreach ( (array) $rows as $r ) {
			$g[ $r['src'] ] = $r['dst'];
		}
		set_transient( 'atc_i18n_gloss_' . $l, $g, HOUR_IN_SECONDS );
		return $g;
	}

	private static function system_prompt( string $l ): string {
		return 'You translate the website of Airport Transportation (airporttransportation.com): private, pre-booked airport transfers worldwide, priced per vehicle. '
			. 'Translate from English into ' . self::NAMES[ $l ] . '. The texts come from one web page, in page order; a sentence can be split into several texts around a link or bold words, so translate each piece so that the pieces read naturally when put back together in the same order. '
			. 'Keep exactly: placeholders like {1} {2} (each one, same number of times), the brand "Airport Transportation", IATA codes (CUN, JFK), flight numbers, company, hotel and product names, vehicle model names, currency codes, emoji, arrows and symbols. '
			. 'Money: ' . ( 'fr' === $l ? '"USD {1}" becomes "{1} USD".' : 'keep "USD {1}".' ) . ' Use the usual name of cities and countries in the target language (London → ' . ( 'de' === $l ? 'London' : 'Londres' ) . '), but keep official airport names. '
			. 'Important: "Airport Transportation" alone is our brand and stays in English, but "{Place} Airport Transportation" (a page name, title or heading) is a description and must be translated as ' . array( 'es' => '"Transporte Aeropuerto {Place}"', 'de' => '"Flughafentransfer {Place}"', 'fr' => '"Transfert Aéroport {Place}"', 'pt' => '"Transfer Aeroporto {Place}"' )[ $l ] . ', with the place name as written in that language; a page title like "London Airport Transportation | LHR Private Transfers" becomes ' . array( 'es' => '"Transporte Aeropuerto Londres | Traslados Privados LHR"', 'de' => '"Flughafentransfer London | LHR Privattransfers"', 'fr' => '"Transfert Aéroport Londres | Transferts privés LHR"', 'pt' => '"Transfer Aeroporto Londres | Transfers Privados LHR"' )[ $l ] . '. '
			. 'That rule is only for texts containing the words "Airport Transportation". "{Place} Airport" alone is the airport itself: ' . array( 'es' => '"Aeropuerto de {Place}"', 'de' => '"Flughafen {Place}"', 'fr' => '"Aéroport de {Place}"', 'pt' => '"Aeroporto de {Place}"' )[ $l ] . ' (e.g. "Antalya Airport (AYT): Terminals, Transport and Tips" → ' . array( 'es' => '"Aeropuerto de Antalya (AYT): terminales, transporte y consejos"', 'de' => '"Flughafen Antalya (AYT): Terminals, Transport und Tipps"', 'fr' => '"Aéroport d’Antalya (AYT) : terminaux, transports et conseils"', 'pt' => '"Aeroporto de Antalya (AYT): terminais, transporte e dicas"' )[ $l ] . '). '
			. 'A text that is only a proper name, a code or a number stays as it is. Do not add or drop information, no quotation marks around texts. Clear, warm, simple travel copy; follow the glossary. '
			. 'The texts come as an object of numbered texts {"1": "…", "2": "…"}. Answer JSON {"t": {"1": "…", "2": "…"}} with the translation of each text under the same number; never merge or split texts.';
	}

	/** Translate several groups of texts at once (one OpenAI call each) and save them. Returns how many were saved. */
	private static function translate_many( array $calls ): int {
		$reqs = array();
		foreach ( $calls as $i => $c ) {
			// OpenAI or Claude (claude-… models), same prompt and glossary.
			$reqs[ $i ] = self::request_for( (string) $c['model'], (string) $c['l'], (string) $c['title'], (array) $c['keys'] );
		}
		$res   = self::multi( $reqs, 16 );
		$saved = 0;
		$cost  = 0.0;
		$errs  = array();
		$items = array();
		$rejected = 0;
		foreach ( $calls as $i => $c ) {
			[ $code, $body ] = $res[ $i ] ?? array( 0, '' );
			[ $t, $in, $out, $err ] = self::read_answer( (string) $c['model'], (int) $code, (string) $body );
			$p    = self::PRICE[ $c['model'] ] ?? array( 2.5, 10.0 );
			$cost += ( $in * $p[0] + $out * $p[1] ) / 1e6;
			if ( 200 !== (int) $code ) {
				$errs[] = $err;
				continue;
			}
			self::$last_debug = array( 'code' => $code, 'n' => count( $c['keys'] ), 'answer' => mb_substr( wp_json_encode( $t, JSON_UNESCAPED_UNICODE ), 0, 1500 ) );
			if ( is_array( $t ) && ! isset( $t['1'] ) && array_keys( $t ) !== range( 0, count( $t ) - 1 ) ) {
				foreach ( $t as $v ) { // some models name the list differently
					if ( is_array( $v ) ) {
						$t = $v;
						break;
					}
				}
			}
			$t = is_array( $t ) ? $t : array();
			$keyed = $t && array_keys( $t ) !== range( 0, count( $t ) - 1 );
			if ( ! $keyed && count( $t ) !== count( $c['keys'] ) ) {
				$errs[] = 'count ' . count( $c['keys'] ) . '→' . count( $t ) . ' (' . $c['model'] . ')';
				continue;
			}
			foreach ( array_values( $c['keys'] ) as $k => $src ) {
				$dst = trim( (string) ( $keyed ? ( $t[ (string) ( $k + 1 ) ] ?? '' ) : ( $t[ $k ] ?? '' ) ) );
				if ( '' === $dst ) {
					continue;
				}
				preg_match_all( '/\{\d+\}/', $src, $a );
				preg_match_all( '/\{\d+\}/', $dst, $b );
				$a = $a[0];
				$b = $b[0];
				sort( $a );
				sort( $b );
				if ( $a !== $b || mb_strlen( $dst ) > 3 * mb_strlen( $src ) + 40 ) {
					++$rejected;
					continue;
				}
				$items[ $c['l'] ][] = array( 'src' => $src, 'dst' => $dst );
			}
		}
		foreach ( $items as $l => $list ) {
			$saved += (int) ATC_I18n::save( $l, $list )['saved'];
		}
		$o            = self::opts();
		if ( $rejected > 20 ) {
			self::log( $o, $rejected . ' translations refused (placeholders changed)' );
		}
		$o['spent']   = round( (float) $o['spent'] + $cost, 4 );
		$o['strings'] = (int) $o['strings'] + $saved;
		if ( $errs ) {
			self::log( $o, 'Translator: ' . count( $errs ) . ' of ' . count( $calls ) . ' calls failed (' . $errs[0] . ')' );
			if ( 0 === strpos( $errs[0], '401' ) ) {
				$o['on'] = false;
			}
		}
		self::put( $o );
		return $saved;
	}

	/** ["a","b"] → {"1":"a","2":"b"} */
	private static function numbered( array $keys ): array {
		$out = array();
		foreach ( array_values( $keys ) as $i => $k ) {
			$out[ (string) ( $i + 1 ) ] = $k;
		}
		return $out;
	}

	private static function output_json( array $data ): array {
		$text = (string) ( $data['output_text'] ?? '' );
		if ( '' === $text ) {
			foreach ( (array) ( $data['output'] ?? array() ) as $item ) {
				foreach ( (array) ( $item['content'] ?? array() ) as $c ) {
					if ( 'output_text' === ( $c['type'] ?? '' ) ) {
						$text .= (string) $c['text'];
					}
				}
			}
		}
		$j = json_decode( $text, true );
		return is_array( $j ) ? $j : array();
	}

	/** One OpenAI call that answers JSON; adds the cost to the counter. */
	private static function call( string $system, string $user ): array {
		$o     = self::opts();
		$model = (string) $o['model'];
		$resp  = wp_remote_post(
			'https://api.openai.com/v1/responses',
			array(
				'timeout' => 120,
				'headers' => array( 'Authorization' => 'Bearer ' . self::key(), 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'model'        => $model,
						'instructions' => $system,
						'input'        => "Answer in JSON.\n" . $user,
						'text'         => array( 'format' => array( 'type' => 'json_object' ) ),
						'temperature'  => 0.2,
					)
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			self::log( $o, 'OpenAI did not answer: ' . $resp->get_error_message() );
			self::put( $o );
			return array();
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$in   = (int) ( $data['usage']['input_tokens'] ?? 0 );
		$out  = (int) ( $data['usage']['output_tokens'] ?? 0 );
		$p    = self::PRICE[ $model ] ?? array( 2.5, 10.0 );
		$o    = self::opts();
		$o['spent'] = round( (float) $o['spent'] + ( $in * $p[0] + $out * $p[1] ) / 1e6, 4 );
		if ( 200 !== $code ) {
			self::log( $o, 'OpenAI error ' . $code . ': ' . mb_substr( (string) ( $data['error']['message'] ?? '' ), 0, 160 ) );
			if ( 429 === $code || 401 === $code ) {
				$o['on'] = 401 === $code ? false : $o['on'];
			}
		}
		self::put( $o );
		return self::output_json( is_array( $data ) ? $data : array() );
	}

	/* ---------- Model test (Noel, 3 Dec 2026): same texts, several models, nothing saved ---------- */

	public static function anthropic_key(): string {
		return defined( 'ATC_ANTHROPIC_KEY' ) ? trim( (string) ATC_ANTHROPIC_KEY ) : '';
	}

	/** One request (for multi) to OpenAI or Anthropic, same prompt as the live translator. */
	private static function request_for( string $model, string $l, string $title, array $keys ): array {
		$gl   = self::glossary( $l );
		$user = "Answer in JSON.\n" . wp_json_encode( array( 'page' => $title, 'glossary' => $gl ? $gl : new stdClass(), 'texts' => self::numbered( $keys ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( 0 === strpos( $model, 'claude-' ) ) {
			return array(
				'url'     => 'https://api.anthropic.com/v1/messages',
				'type'    => 'POST',
				'headers' => array( 'x-api-key' => self::anthropic_key(), 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json' ),
				'data'    => wp_json_encode(
					array(
						'model'       => $model,
						'max_tokens'  => 8000, // no temperature: the 5.x Claude models refuse it
						'system'      => self::system_prompt( $l ) . ' Answer with the JSON object only, no other text.',
						'messages'    => array( array( 'role' => 'user', 'content' => $user ) ),
					)
				),
				'options' => array( 'timeout' => 150 ),
			);
		}
		return array(
			'url'     => 'https://api.openai.com/v1/responses',
			'type'    => 'POST',
			'headers' => array( 'Authorization' => 'Bearer ' . self::key(), 'Content-Type' => 'application/json' ),
			'data'    => wp_json_encode( array( 'model' => $model, 'instructions' => self::system_prompt( $l ), 'input' => $user, 'text' => array( 'format' => array( 'type' => 'json_object' ) ), 'temperature' => 0.2 ) ),
			'options' => array( 'timeout' => 150 ),
		);
	}

	/** Reads an answer from either provider: [texts by number, input tokens, output tokens, error]. */
	private static function read_answer( string $model, int $code, string $body ): array {
		$data = json_decode( $body, true );
		$data = is_array( $data ) ? $data : array();
		if ( 200 !== $code ) {
			return array( array(), 0, 0, $code . ' ' . mb_substr( (string) ( $data['error']['message'] ?? $body ), 0, 160 ) );
		}
		if ( 0 === strpos( $model, 'claude-' ) ) {
			$text = '';
			foreach ( (array) ( $data['content'] ?? array() ) as $c ) {
				if ( 'text' === ( $c['type'] ?? '' ) ) {
					$text .= (string) $c['text'];
				}
			}
			$a = strpos( $text, '{' );
			$b = strrpos( $text, '}' );
			$j = ( false !== $a && false !== $b ) ? json_decode( substr( $text, $a, $b - $a + 1 ), true ) : null;
			$in  = (int) ( $data['usage']['input_tokens'] ?? 0 );
			$out = (int) ( $data['usage']['output_tokens'] ?? 0 );
		} else {
			$j   = self::output_json( $data );
			$in  = (int) ( $data['usage']['input_tokens'] ?? 0 );
			$out = (int) ( $data['usage']['output_tokens'] ?? 0 );
		}
		$j = is_array( $j ) ? $j : array();
		$t = isset( $j['t'] ) && is_array( $j['t'] ) ? $j['t'] : $j;
		return array( $t, $in, $out, $t ? '' : 'no JSON in the answer' );
	}

	/**
	 * POST /control/i18n/compare {post, lang, models:[], limit?}: translates the English texts of one page
	 * with each model (nothing is saved) and returns them next to the live translation, with cost and time.
	 */
	public static function compare( int $post, string $l, array $models, int $limit = 80 ): array {
		global $wpdb;
		if ( ! isset( self::NAMES[ $l ] ) || ! get_post( $post ) ) {
			return array( 'error' => 'bad post or language' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 170 ); // phpcs:ignore
		}
		$tbl  = ATC_Schema::table( 'i18n' );
		// The English texts of the page (the Spanish scope holds the fullest list), skipping code fragments.
		$srcs = (array) $wpdb->get_col( $wpdb->prepare( "SELECT src FROM $tbl WHERE lang = 'es' AND scope = %s AND CHAR_LENGTH(src) > 2 AND src NOT LIKE %s AND src NOT LIKE %s ORDER BY id LIMIT %d", 'post:' . $post, '%getBoundingClientRect%', '%addEventListener%', max( 5, min( 200, $limit ) ) ) ); // phpcs:ignore
		if ( ! $srcs ) {
			return array( 'error' => 'no texts stored for this page' );
		}
		$rows = array();
		foreach ( $srcs as $src ) {
			$rows[] = array( 'src' => $src, 'dst' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT dst FROM $tbl WHERE lang = %s AND src = %s AND status = 'done' ORDER BY id LIMIT 1", $l, $src ) ) ); // phpcs:ignore
		}
		$keys  = array_column( $rows, 'src' );
		$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$out   = array( 'post' => $post, 'title' => $title, 'lang' => $l, 'texts' => array(), 'models' => array() );
		foreach ( $rows as $r ) {
			$out['texts'][] = array( 'src' => $r['src'], 'live' => $r['dst'] );
		}
		$models = array_values( array_filter( array_map( static fn( $m ) => sanitize_text_field( (string) $m ), $models ), static fn( $m ) => isset( self::PRICE[ $m ] ) ) );
		$parts  = self::chunks( $keys );
		$reqs   = array();
		foreach ( $models as $mi => $m ) {
			foreach ( $parts as $i => $chunk ) {
				$reqs[ $mi . ':' . $i ] = self::request_for( $m, $l, $title, $chunk );
			}
		}
		$t0  = microtime( true );
		$res = self::multi( $reqs, 24 ); // every model and chunk at once
		$secs = round( microtime( true ) - $t0, 1 );
		foreach ( $models as $mi => $m ) {
			$in   = 0;
			$outt = 0;
			$errs = array();
			$done = array();
			foreach ( $parts as $i => $chunk ) {
				[ $code, $body ]       = $res[ $mi . ':' . $i ] ?? array( 0, '' );
				[ $t, $ti, $to, $err ] = self::read_answer( $m, (int) $code, (string) $body );
				$in                   += $ti;
				$outt                 += $to;
				if ( $err ) {
					$errs[] = $err;
				}
				$keyed = $t && array_keys( $t ) !== range( 0, count( $t ) - 1 );
				foreach ( array_values( $chunk ) as $k => $src ) {
					$done[] = trim( (string) ( $keyed ? ( $t[ (string) ( $k + 1 ) ] ?? '' ) : ( $t[ $k ] ?? '' ) ) );
				}
			}
			$p = self::PRICE[ $m ];
			foreach ( $done as $i => $d ) {
				$out['texts'][ $i ][ $m ] = $d;
			}
			$out['models'][ $m ] = array(
				'usd'     => round( ( $in * $p[0] + $outt * $p[1] ) / 1e6, 5 ),
				'tokens'  => array( $in, $outt ),
				'secs'    => $secs,
				'missing' => count( array_filter( $done, static fn( $d ) => '' === $d ) ),
				'errors'  => array_slice( $errs, 0, 3 ),
			);
		}
		$all                    = get_option( 'atc_i18n_compare', array() );
		$all                    = is_array( $all ) ? $all : array();
		$all[ $post . '|' . $l ] = $out;
		update_option( 'atc_i18n_compare', $all, false );
		return $out;
	}

	/** Tools → Translation test: every saved comparison, side by side. */
	public static function compare_page(): void {
		$all = get_option( 'atc_i18n_compare', array() );
		echo '<div class="wrap"><h1>Translation test</h1><p>Same English texts, translated by each model with the same instructions and glossary. Nothing here is published. "Live" is what the site shows today (GPT-4.1 on booking pages, GPT-4.1 mini on the rest). Cells that differ from Live are shaded.</p>';
		echo '<style>.atc-cmp td,.atc-cmp th{vertical-align:top;padding:6px 8px;font-size:13px;line-height:1.4}.atc-cmp td.diff{background:#fff8e1}.atc-cmp th{background:#f3f4f6}.atc-cmp td:first-child{color:#555;width:22%}</style>';
		foreach ( (array) $all as $res ) {
			$models = array_keys( (array) ( $res['models'] ?? array() ) );
			echo '<h2>' . esc_html( $res['title'] . ' — ' . strtoupper( $res['lang'] ) ) . '</h2><p>';
			foreach ( $models as $m ) {
				$x = $res['models'][ $m ];
				echo '<strong>' . esc_html( $m ) . '</strong>: USD ' . esc_html( number_format( (float) $x['usd'], 4 ) ) . ', ' . esc_html( $x['secs'] ) . ' s, missing ' . (int) $x['missing'] . ( $x['errors'] ? ' — ' . esc_html( implode( '; ', $x['errors'] ) ) : '' ) . ' &nbsp;·&nbsp; ';
			}
			echo '</p><table class="widefat striped atc-cmp"><thead><tr><th>English</th><th>Live</th>';
			foreach ( $models as $m ) {
				echo '<th>' . esc_html( $m ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( (array) $res['texts'] as $t ) {
				echo '<tr><td>' . esc_html( $t['src'] ) . '</td><td>' . esc_html( $t['live'] ) . '</td>';
				foreach ( $models as $m ) {
					$v = (string) ( $t[ $m ] ?? '' );
					echo '<td class="' . ( $v !== $t['live'] ? 'diff' : '' ) . '">' . esc_html( $v ) . '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ---------- Status and Control ---------- */

	public static function status(): array {
		$o     = self::opts();
		$state = self::state();
		$count = array();
		foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
			$c = array( 'live' => count( ATC_I18n::slugs( $l ) ), 'staged' => count( ATC_I18n::staged( $l ) ), 'skip' => 0 );
			foreach ( (array) ( $state[ $l ] ?? array() ) as $st ) {
				if ( 'skip' === $st ) {
					++$c['skip'];
				}
			}
			$count[ $l ] = $c;
		}
		return array(
			'on'       => (bool) $o['on'],
			'spent'    => (float) $o['spent'],
			'cap_usd'  => (float) $o['cap_usd'],
			'model'    => $o['model'],
			'model_bulk' => $o['model_bulk'],
			'types'    => $o['types'],
			'langs'    => $o['langs'],
			'strings'  => (int) $o['strings'],
			'pages'    => (int) $o['pages'],
			'last_run' => $o['last_run'],
			'count'    => $count,
			'log'      => array_slice( (array) $o['log'], 0, 20 ),
		);
	}

	/**
	 * The partner portals' texts, read from their scripts, so the translator has them before any partner opens a
	 * page (texts built from pieces at run time are reported by the browser later). Queued once per version.
	 */
	public static function portal_texts(): array {
		$out = array();
		foreach ( array( 'portal.js', 'affiliate.js', 'meeting.js', 'prices.js' ) as $f ) {
			$src = (string) @file_get_contents( ATC_DIR . 'assets/' . $f ); // phpcs:ignore
			if ( ! preg_match_all( "/'((?:[^'\\\\\n]|\\\\.)*)'|\"((?:[^\"\\\\\n]|\\\\.)*)\"|`((?:[^`\\\\]|\\\\.)*)`/s", $src, $m, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $m as $x ) {
				$v = ( $x[1] ?? '' ) !== '' ? $x[1] : ( ( ( $x[2] ?? '' ) !== '' ) ? $x[2] : ( $x[3] ?? '' ) );
				$v = preg_replace( '/\$\{[^}]*\}/', '{x}', stripcslashes( $v ) );
				foreach ( preg_split( '/<[^>]*>|\{x\}/', (string) $v ) as $seg ) {
					$t = ATC_I18n::norm( html_entity_decode( $seg, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					if ( mb_strlen( $t ) < 2 || mb_strlen( $t ) > 300 || ! preg_match( '/^[A-Z¿¡"“(]/u', $t ) || ! preg_match( '/\p{Ll}/u', $t )
						|| preg_match( '/[=_{}<>\\\\|]|^\w+\.\w+|https?:|\/\w/', $t ) || ( false === strpos( $t, ' ' ) && false !== strpos( $t, '-' ) ) ) {
						continue;
					}
					$out[ ATC_I18n::shape( $t )[0] ] = true;
				}
			}
		}
		return array_keys( $out );
	}

	public static function seed_portal( bool $force = false ): array {
		if ( ! $force && get_option( 'atc_i18n_portal_seeded' ) === ATC_VERSION ) {
			return array( 'skipped' => true );
		}
		$texts = self::portal_texts();
		$added = array();
		foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
			$added[ $l ] = 0;
			foreach ( array_chunk( $texts, 800 ) as $chunk ) {
				$added[ $l ] += ATC_I18n::add_missing( $chunk, $l, 'portal', '/portal/' );
			}
		}
		// Partner emails with fixed wording (the claim invitation): run one through each language so every
		// sentence is queued before the next invitation goes out.
		$ids = get_posts( array( 'post_type' => 'atc_provider', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_atc_airport' ) ); // phpcs:ignore
		$pid = (int) ( $ids[0] ?? 0 );
		if ( $pid && class_exists( 'ATC_Directory' ) ) {
			$m = ATC_Directory::claim_mail( $pid );
			foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
				ATC_I18n::mail( (string) $m['subject'], (string) $m['html'], $l );
			}
		}
		update_option( 'atc_i18n_portal_seeded', ATC_VERSION, false );
		return array( 'texts' => count( $texts ), 'queued' => $added );
	}

	public static function routes(): void {
		$team = static fn() => current_user_can( 'edit_others_posts' );
		register_rest_route(
			'atc/v1',
			'/control/i18n/seed-portal',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static fn( WP_REST_Request $r ) => self::seed_portal( ! empty( $r->get_json_params()['force'] ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/compare',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $r ) {
					$b = (array) $r->get_json_params();
					$res = self::compare( (int) ( $b['post'] ?? 0 ), sanitize_key( (string) ( $b['lang'] ?? 'es' ) ), (array) ( $b['models'] ?? array( 'gpt-4.1-mini', 'claude-haiku-5-5', 'claude-sonnet-5-5' ) ), (int) ( $b['limit'] ?? 80 ) );
					if ( ! empty( $b['summary'] ) && isset( $res['texts'] ) ) {
						$res['n'] = count( $res['texts'] );
						$res['sample'] = array_slice( $res['texts'], 0, 6 );
						unset( $res['texts'] );
					}
					return rest_ensure_response( $res );
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $team,
					'callback'            => static fn() => self::status(),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					// {on?, cap_usd?, model?, types?, langs?}
					'callback'            => static function ( WP_REST_Request $r ) {
						$b = (array) $r->get_json_params();
						$o = self::opts();
						if ( isset( $b['on'] ) ) {
							$o['on'] = (bool) $b['on'];
							self::log( $o, $o['on'] ? 'Switched on.' : 'Switched off.' );
						}
						if ( isset( $b['flight'] ) ) {
							$o['flight'] = max( 1, min( 30, (int) $b['flight'] ) );
						}
						if ( isset( $b['cap_usd'] ) ) {
							$o['cap_usd'] = max( 0, min( 1000, (float) $b['cap_usd'] ) );
						}
						if ( isset( $b['model'] ) && isset( self::PRICE[ (string) $b['model'] ] ) ) {
							$o['model'] = (string) $b['model'];
						}
						if ( isset( $b['model_bulk'] ) && isset( self::PRICE[ (string) $b['model_bulk'] ] ) ) {
							$o['model_bulk'] = (string) $b['model_bulk'];
						}
						if ( isset( $b['types'] ) ) {
							$o['types'] = array_values( array_intersect( (array) $b['types'], array_merge( self::TYPES, array( 'post' ) ) ) );
						}
						if ( ! empty( $b['retry_skipped'] ) ) {
							$state = self::state();
							foreach ( $state as $l => $list ) {
								foreach ( (array) $list as $pid => $st ) {
									if ( 'skip' === $st ) {
										unset( $state[ $l ][ $pid ] );
										delete_post_meta( (int) $pid, '_atc_i18n_try_' . $l );
									}
								}
							}
							// Pages marked live whose address is not in the map (lost in a write race): do them again.
							$maps = self::fresh( ATC_I18n::SLUGS );
							foreach ( $state as $l => $list ) {
								$have = array_flip( array_values( (array) ( $maps[ $l ] ?? array() ) ) );
								foreach ( (array) $list as $pid => $st ) {
									$en = trim( (string) wp_parse_url( (string) get_permalink( (int) $pid ), PHP_URL_PATH ), '/' );
									if ( 'live' === $st && '' !== $en && ! isset( $have[ $en ] ) ) {
										unset( $state[ $l ][ $pid ] );
									}
								}
							}
							update_option( self::STATE, $state, false );
							self::log( $o, 'Skipped pages queued again.' );
						}
						if ( isset( $b['langs'] ) ) {
							$o['langs'] = array_values( array_intersect( (array) $b['langs'], array_keys( ATC_I18n::LANGS ) ) );
						}
						self::put( $o );
						return self::status();
					},
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto/redo',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// {lang, src_like, dst_like, limit}: translate again texts already done (e.g. titles that kept English).
				'callback'            => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$b     = (array) $r->get_json_params();
					$o     = self::opts();
					$langs = isset( $b['lang'] ) ? array( (string) $b['lang'] ) : array_keys( ATC_I18n::LANGS );
					$calls = array();
					$found = 0;
					foreach ( $langs as $l ) {
						if ( ! isset( ATC_I18n::LANGS[ $l ] ) ) {
							continue;
						}
						if ( ! empty( $b['missing'] ) ) {
							// Texts still missing on pages already switched on in this language (pages that went live with a few left).
							$live = array();
							foreach ( (array) ( self::state()[ $l ] ?? array() ) as $pid => $st ) {
								if ( 'live' === $st ) {
									$live[] = 'post:' . (int) $pid;
								}
							}
							if ( ! $live ) {
								continue;
							}
							$in   = implode( ',', array_fill( 0, count( $live ), '%s' ) );
							$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT src FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'missing' AND scope IN ($in) LIMIT %d", array_merge( array( $l ), $live, array( max( 1, min( 2000, (int) ( $b['limit'] ?? 500 ) ) ) ) ) ) ); // phpcs:ignore
						} else {
							$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT src FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND src LIKE %s AND dst LIKE %s LIMIT %d", $l, (string) ( $b['src_like'] ?? '%' ), (string) ( $b['dst_like'] ?? '%' ), max( 1, min( 2000, (int) ( $b['limit'] ?? 500 ) ) ) ) ); // phpcs:ignore
						}
						$found += count( $rows );
						foreach ( self::chunks( $rows ) as $chunk ) {
							$calls[] = array( 'l' => $l, 'keys' => $chunk, 'title' => 'Page titles and headings', 'model' => (string) $o['model'] );
						}
					}
					$saved = 0;
					foreach ( array_chunk( $calls, 16 ) as $wave ) {
						$saved += self::translate_many( $wave );
					}
					return array( 'found' => $found, 'saved' => $saved );
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/worth',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// Which translated pages Google may index (ATC_I18n::worth). ?fresh=1 rebuilds the list.
				'callback'            => static function ( WP_REST_Request $r ) {
					if ( ! empty( $r['fresh'] ) ) {
						delete_transient( 'atc_i18n_worth' );
					}
					$map = ATC_I18n::worth_map();
					$yes = array_keys( array_filter( $map ) );
					$no  = array_keys( array_filter( $map, static fn( $v ) => ! $v ) );
					$out = array( 'indexed' => count( $yes ), 'noindex' => count( $no ), 'sample_indexed' => array_slice( $yes, 0, 25 ), 'sample_noindex' => array_slice( $no, 0, 25 ), 'by_lang' => array(), 'plan' => ATC_I18n::open_plan(), 'kinds' => array_count_values( ATC_I18n::kind_map() ) );
					foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
						$out['open'][ $l ] = ATC_I18n::open_kinds( $l );
					}
					foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
						$n = 0;
						foreach ( ATC_I18n::slugs( $l ) as $en ) {
							$n += ATC_I18n::worth( (string) $en, $l ) ? 1 : 0;
						}
						$out['by_lang'][ $l ] = array( 'live' => count( ATC_I18n::slugs( $l ) ), 'in_google' => $n );
					}
					return $out;
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/retire-hidden',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'retired' => self::retire_hidden( ! empty( $r->get_json_params()['dry'] ) ) ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/open',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// {plan:[{date:"2026-12-08",langs:["es","fr"],kinds:["post"]},…]}: batches that open more pages to Google.
				'callback'            => static function ( WP_REST_Request $r ) {
					$ok    = array( 'post', 'atc_route', 'atc_airline', 'noprice' );
					$plan  = array();
					foreach ( (array) ( $r->get_json_params()['plan'] ?? array() ) as $b ) {
						$b = (array) $b;
						if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $b['date'] ?? '' ) ) ) {
							continue;
						}
						$plan[] = array(
							'date'  => (string) $b['date'],
							'langs' => array_values( array_intersect( (array) ( $b['langs'] ?? array() ), array_keys( ATC_I18n::LANGS ) ) ),
							'kinds' => array_values( array_intersect( (array) ( $b['kinds'] ?? array() ), $ok ) ),
						);
					}
					update_option( ATC_I18n::OPEN_OPT, $plan, false );
					return rest_ensure_response( array( 'plan' => $plan ) );
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto/reslug',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// {lang, limit, dry}: booking page addresses with the place name as written in that language
				// (transporte-aeropuerto-ciudad-de-mexico, not …-mexico-city). Old address → 301 to the new one.
				'callback'            => static fn( WP_REST_Request $r ) => self::reslug( (string) ( $r->get_json_params()['lang'] ?? 'es' ), (int) ( $r->get_json_params()['limit'] ?? 200 ), ! empty( $r->get_json_params()['dry'] ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto/try',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// {lang, post}: translate that page's missing texts now and show what came back.
				'callback'            => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$b    = (array) $r->get_json_params();
					$l    = (string) ( $b['lang'] ?? 'fr' );
					$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT src FROM ' . ATC_Schema::table( 'i18n' ) . " WHERE lang = %s AND status = 'missing' AND scope = %s LIMIT 40", $l, 'post:' . (int) ( $b['post'] ?? 0 ) ) ); // phpcs:ignore
					$o    = self::opts();
					$n    = $rows ? self::translate_many( array( array( 'l' => $l, 'keys' => $rows, 'title' => get_the_title( (int) $b['post'] ), 'model' => (string) $o['model_bulk'] ) ) ) : 0;
					return array( 'missing' => count( $rows ), 'saved' => $n, 'debug' => self::$last_debug, 'log' => array_slice( self::opts()['log'], 0, 3 ) );
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto/test',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				// Opens the first staged page of each language as the translator and shows what came back.
				'callback'            => static function () {
					$out = array();
					foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
						$stg = ATC_I18n::staged( $l );
						if ( ! $stg ) {
							continue;
						}
						$loc  = (string) array_key_first( $stg );
						$url  = add_query_arg( array( 'atc_stage' => ATC_I18n::stage_token(), 'nc' => wp_rand( 1, 999999 ) ), home_url( '/' . $l . '/' . $loc . '/' ) );
						$res  = self::multi( array( array( 'url' => $url, 'type' => 'GET', 'headers' => array(), 'options' => array( 'timeout' => 60, 'follow_redirects' => false ) ) ) );
						$resp = wp_remote_get( $url, array( 'timeout' => 60, 'redirection' => 0 ) );
						preg_match( '/<!--atc-stage:[^>]*-->/', (string) $res[0][1], $m );
						$out[ $l ] = array(
							'page'   => $loc,
							'multi'  => array( $res[0][0], $m[0] ?? '', strlen( (string) $res[0][1] ) ),
							'remote' => is_wp_error( $resp ) ? $resp->get_error_message() : array( wp_remote_retrieve_response_code( $resp ), (string) wp_remote_retrieve_header( $resp, 'location' ), strlen( (string) wp_remote_retrieve_body( $resp ) ) ),
						);
					}
					return $out;
				},
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/auto/step',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $r ) {
					$secs = max( 5, min( 85, (int) ( ( (array) $r->get_json_params() )['secs'] ?? 40 ) ) );
					return self::step( $secs );
				},
			)
		);
	}
}
