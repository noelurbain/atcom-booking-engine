<?php
/**
 * Other languages (Spanish first), without a second copy of every page.
 *
 * - URLs: /es/… The prefix is taken off before WordPress reads the address, so /es/manage-booking/ runs the
 *   normal Manage booking page. Pages with a Spanish address of their own ("transporte-aeropuerto-cancun")
 *   are mapped to their English page in the slug map (option atc_i18n_slugs). While a visitor is on /es/,
 *   home_url() hands out /es/ links for every page that has a Spanish version, so the site stays in Spanish.
 * - Text: the English page is built as usual, then every piece of visible text (and alt, title, placeholder,
 *   aria-label, meta descriptions, Alpine x-text strings) is looked up in the translation memory (table
 *   atc_i18n) and swapped. Numbers are placeholders ({1}, {2}…), so "from USD 60" and "from USD 85" share one
 *   entry. Anything not translated yet stays in English and is logged as "missing" for the next batch.
 * - Text the browser draws later (search results, checkout) is translated in the page by assets/i18n.js
 *   with the same memory.
 * - Google: hreflang between the English and Spanish addresses; /es/ pages stay noindex until
 *   Settings → "Spanish pages in Google" is on, and always for pages whose translation isn't switched on.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_I18n {

	const LANGS   = array( 'es' => 'Español', 'de' => 'Deutsch', 'fr' => 'Français', 'pt' => 'Português' );
	const SLUGS   = 'atc_i18n_slugs';   // lang => [ localized path => English path ]
	const PREFIX  = 'atc_i18n_prefix';  // lang => [ English first segment, … ] engine pages served under /es/ with their English path
	const CACHE   = 'atc_i18n_mem_';
	/** Names that never get a translation of their own (providers, zones): only the words around them change. */
	const RULES = array(
		'es' => array(
			'/^by (.+)$/u'   => 'por $1',
			'/^Zone: (.+)$/u' => 'Zona: $1',
			'/^Popular routes from ([A-Z]{3})$/u' => 'Rutas populares desde $1',
			'/^(.+) · ([A-Z]{3}) · book online$/u' => '$1 · $2 · reserva en línea',
		),
		'de' => array(
			'/^by (.+)$/u'   => 'von $1',
			'/^Zone: (.+)$/u' => 'Zone: $1',
			'/^Popular routes from ([A-Z]{3})$/u' => 'Beliebte Strecken ab $1',
			'/^(.+) · ([A-Z]{3}) · book online$/u' => '$1 · $2 · online buchen',
		),
		'fr' => array(
			'/^by (.+)$/u'   => 'par $1',
			'/^Zone: (.+)$/u' => 'Zone : $1',
			'/^Popular routes from ([A-Z]{3})$/u' => 'Trajets populaires depuis $1',
			'/^(.+) · ([A-Z]{3}) · book online$/u' => '$1 · $2 · réservation en ligne',
		),
		'pt' => array(
			'/^by (.+)$/u'   => 'por $1',
			'/^Zone: (.+)$/u' => 'Zona: $1',
			'/^Popular routes from ([A-Z]{3})$/u' => 'Rotas populares a partir de $1',
			'/^(.+) · ([A-Z]{3}) · book online$/u' => '$1 · $2 · reserve online',
		),
	);

	/** Is this language open to Google (Settings → "… pages in Google")? */
	public static function indexed( string $l ): bool {
		return '' !== $l && (bool) ATC_Settings::get( $l . '_index' );
	}
	const ENGINE  = array( 'search', 'checkout', 'manage-booking', 'reservation', 'quote', 'widget', 'my-bookings' );

	const STAGED = 'atc_i18n_staged';  // lang => [ localized path => English path ] being translated, not public yet
	/** This request is a staged page rendered by the translator (ATC_I18n_Auto). */
	private static bool $stage = false;

	public static function staged( string $l ): array {
		$all = get_option( self::STAGED, array() );
		return is_array( $all[ $l ] ?? null ) ? $all[ $l ] : array();
	}

	/** Secret that lets the translator open a staged page. */
	public static function stage_token(): string {
		// A random secret of our own: boot() runs before wp_salt() (pluggable) exists.
		$s = (string) get_option( 'atc_i18n_stage_secret', '' );
		if ( '' === $s ) {
			$s = bin2hex( random_bytes( 12 ) );
			update_option( 'atc_i18n_stage_secret', $s, true );
		}
		return $s;
	}

	/** '' for English. */
	private static string $lang = '';
	private static string $orig = '';
	private static ?array $mem  = null;
	private static array $missing = array();
	private static int $seen = 0;
	private static bool $preloaded = false;

	public static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/* ---------- Which language ---------- */

	public static function lang(): string {
		return self::$lang;
	}

	public static function is( string $l ): bool {
		return self::$lang === $l;
	}

	/** Run before WordPress reads the address. */
	public static function boot(): void {
		$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$q    = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		foreach ( array_keys( self::LANGS ) as $l ) {
			if ( preg_match( '#^/' . $l . '(/|$)#', $path ) ) {
				self::$lang = $l;
				self::$orig = $uri;
				$rest       = trim( substr( $path, strlen( $l ) + 1 ), '/' );
				$map        = self::slugs( $l );
				$en         = $rest;
				$stg        = self::staged( $l );
				if ( '' !== $rest && isset( $map[ $rest ] ) ) {
					$en = $map[ $rest ];
				} elseif ( '' !== $rest && isset( $stg[ $rest ] ) && hash_equals( self::stage_token(), (string) ( $_GET['atc_stage'] ?? '' ) ) ) { // phpcs:ignore
					$en          = $stg[ $rest ];
					self::$stage = true;
				} elseif ( '' !== $rest ) {
					// Engine pages with a local first segment: /es/gestionar-reserva/AT123/ → /manage-booking/AT123/.
					$seg = explode( '/', $rest, 2 );
					if ( isset( $map[ $seg[0] ] ) && in_array( $map[ $seg[0] ], self::ENGINE, true ) ) {
						$en = $map[ $seg[0] ] . ( isset( $seg[1] ) ? '/' . $seg[1] : '' );
					}
				}
				$_SERVER['REQUEST_URI'] = '/' . ( '' !== $en ? trailingslashit( $en ) : '' ) . ( '' !== $q ? '?' . $q : '' );
				break;
			}
		}
		// REST calls and form posts from a Spanish page carry the language in a cookie (set by the page itself).
		if ( '' === self::$lang && isset( $_COOKIE['atc_lang'] ) && isset( self::LANGS[ $_COOKIE['atc_lang'] ] ) && self::is_rest_uri( $path ) ) {
			self::$lang = (string) $_COOKIE['atc_lang'];
		}
		if ( '' !== self::$lang ) {
			add_filter( 'home_url', array( __CLASS__, 'home_url' ), 20, 2 );
			// WordPress strips home_url()'s path from the request while parsing it; with "/de" as home path,
			// "/destinations/" became "stinations/". Parse the request against the real home.
			add_filter( 'do_parse_request', static function ( $go ) { remove_filter( 'home_url', array( __CLASS__, 'home_url' ), 20 ); return $go; }, 0 );
			add_action( 'parse_request', static function () { add_filter( 'home_url', array( __CLASS__, 'home_url' ), 20, 2 ); }, 0 );
			add_filter( 'redirect_canonical', '__return_false' );
			add_filter( 'language_attributes', static fn( $s ) => preg_replace( '/lang="[^"]*"/', 'lang="' . self::$lang . '"', $s ) );
		}
	}

	/** Traveler-side REST calls only (not Control, the portal or the affiliate panel). */
	private static function is_rest_uri( string $path ): bool {
		$route = 0 === strpos( $path, '/wp-json/' ) ? $path : (string) ( $_GET['rest_route'] ?? '' ); // phpcs:ignore
		if ( '' === $route ) {
			return false;
		}
		return ! preg_match( '#/atc/v1/(control|portal|affiliate)\b#', $route );
	}

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 99 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 100 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'init', array( __CLASS__, 'sitemaps' ), 20 );
	}

	/** One sitemap per language switched on in Google: /wp-sitemap-atclang-es-1.xml, … (listed in /wp-sitemap.xml). */
	public static function sitemaps(): void {
		if ( ! function_exists( 'wp_register_sitemap_provider' ) || ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		require_once __DIR__ . '/class-atc-i18n-sitemap.php';
		wp_register_sitemap_provider( 'atclang', new ATC_I18n_Sitemap() );
	}

	/** The localized addresses of one language for its sitemap (only languages switched on). */
	public static function sitemap_urls( string $l ): array {
		if ( ! isset( self::LANGS[ $l ] ) || ! self::indexed( $l ) ) {
			return array();
		}
		$base = untrailingslashit( get_option( 'home' ) );
		$out  = array( array( 'loc' => $base . '/' . $l . '/' ) );
		foreach ( array_keys( self::slugs( $l ) ) as $loc ) {
			$en = self::slugs( $l )[ $loc ];
			if ( in_array( explode( '/', (string) $en )[0], self::ENGINE, true ) ) {
				continue; // search, checkout, manage booking: not for Google
			}
			if ( ! self::worth( (string) $en, $l ) ) {
				continue; // thin in translation (routes, airlines, no live price): not for Google
			}
			$out[] = array( 'loc' => $base . '/' . $l . '/' . trailingslashit( $loc ) );
		}
		return $out;
	}

	/* ---------- Addresses ---------- */

	/** lang => [ localized path => English path ] */
	public static function slugs( string $l ): array {
		$all = get_option( self::SLUGS, array() );
		return is_array( $all[ $l ] ?? null ) ? $all[ $l ] : array();
	}

	/** English path (no slashes) → localized path, for this language. */
	public static function local_path( string $en, string $l ): ?string {
		static $rev = array();
		if ( ! isset( $rev[ $l ] ) ) {
			$rev[ $l ] = array_flip( self::slugs( $l ) );
		}
		$en = trim( $en, '/' );
		if ( '' === $en ) {
			return '';
		}
		if ( isset( $rev[ $l ][ $en ] ) ) {
			return $rev[ $l ][ $en ];
		}
		$parts = explode( '/', $en, 2 );
		$first = $parts[0];
		if ( in_array( $first, self::ENGINE, true ) ) {
			return isset( $rev[ $l ][ $first ] ) ? $rev[ $l ][ $first ] . ( isset( $parts[1] ) ? '/' . $parts[1] : '' ) : $en;
		}
		return null;
	}

	/** The same page in another language ('' = English), or null if it has none. */
	public static function url_in( string $en_url, string $l ): ?string {
		$base = untrailingslashit( get_option( 'home' ) );
		$p    = wp_parse_url( $en_url );
		$path = trim( (string) ( $p['path'] ?? '' ), '/' );
		if ( '' === $l ) {
			return $base . '/' . ( '' !== $path ? trailingslashit( $path ) : '' );
		}
		$loc = self::local_path( $path, $l );
		if ( null === $loc ) {
			return null;
		}
		return $base . '/' . $l . '/' . ( '' !== $loc ? trailingslashit( $loc ) : '' );
	}

	/** While on /es/, links to pages that have a Spanish version stay in Spanish. */
	public static function home_url( $url, $path ) {
		$path = (string) $path;
		if ( '' === self::$lang || 0 === strpos( ltrim( $path, '/' ), 'wp-' ) ) {
			return $url;
		}
		$p    = wp_parse_url( '/' . ltrim( $path, '/' ) );
		$bare = trim( (string) ( $p['path'] ?? '' ), '/' );
		$loc  = self::local_path( $bare, self::$lang );
		if ( null === $loc ) {
			return $url;
		}
		$base = untrailingslashit( get_option( 'home' ) );
		$out  = $base . '/' . self::$lang . '/' . ( '' !== $loc ? trailingslashit( $loc ) : '' );
		if ( '' !== $bare && '/' !== substr( (string) ( $p['path'] ?? '' ), -1 ) && false !== strpos( basename( $bare ), '.' ) ) {
			return $url; // a file
		}
		if ( ! empty( $p['query'] ) ) {
			$out .= '?' . $p['query'];
		}
		if ( ! empty( $p['fragment'] ) ) {
			$out .= '#' . $p['fragment'];
		}
		return $out;
	}

	/** The English address of the page being shown. */
	private static function current_en(): string {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
		return untrailingslashit( get_option( 'home' ) ) . '/' . ltrim( $path, '/' );
	}

	/* ---------- Page output ---------- */

	public static function start(): void {
		if ( is_admin() || wp_doing_ajax() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( '' !== self::$lang ) {
			// Pages not switched on in this language yet go to their English address.
			$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
			$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
			if ( self::$stage ) {
				nocache_headers();
				ob_start( array( __CLASS__, 'translate_html' ) );
				return;
			}
			// A translated page taken offline (hidden from Google in English): 301 to the English page.
			$off = get_option( self::OFF_OPT, array() );
			if ( null === self::local_path( $path, self::$lang ) && isset( $off[ self::$lang ][ $path ] ) ) {
				wp_safe_redirect( untrailingslashit( get_option( 'home' ) ) . '/' . trailingslashit( (string) $off[ self::$lang ][ $path ] ), 301 );
				exit;
			}
			// A localized address we renamed (better place name): 301 to the new one.
			$moved = get_option( 'atc_i18n_moved', array() );
			if ( null === self::local_path( $path, self::$lang ) && isset( $moved[ self::$lang ][ $path ] ) ) {
				wp_safe_redirect( untrailingslashit( get_option( 'home' ) ) . '/' . self::$lang . '/' . trailingslashit( (string) $moved[ self::$lang ][ $path ] ), 301 );
				exit;
			}
			if ( null === self::local_path( $path, self::$lang ) ) {
				$q = (string) wp_parse_url( $uri, PHP_URL_QUERY );
				$q = trim( preg_replace( '/(^|&)lang=[^&]*/', '', $q ), '&' );
				wp_safe_redirect( untrailingslashit( get_option( 'home' ) ) . '/' . ( '' !== $path ? trailingslashit( $path ) : '' ) . ( '' !== $q ? '?' . $q : '' ), 302 );
				exit;
			}
			self::one_address();
			ob_start( array( __CLASS__, 'translate_html' ) );
		}
	}

	/**
	 * One address per translated page (Noel, 5 Dec 2026: "Let's fix it"). WordPress's own canonical redirect is
	 * off on language addresses, so /es/airports/stl, /es/airports/stl/ and /es/aeropuertos/stl all answered 200
	 * next to the real /es/aeropuertos/stl/, and Google listed several of them. A content page (singular) opened at
	 * any other address now answers 301 to the address its canonical tag already names. Engine pages (search,
	 * checkout, manage-booking…), form posts and staging previews are left alone.
	 */
	private static function one_address(): void {
		if ( 'GET' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) || ! is_singular() || is_preview() ) {
			return;
		}
		$en = trim( (string) wp_parse_url( self::current_en(), PHP_URL_PATH ), '/' );
		if ( in_array( explode( '/', $en, 2 )[0], self::ENGINE, true ) ) {
			return;
		}
		$want = self::url_in( self::current_en(), self::$lang );
		if ( ! $want ) {
			return;
		}
		$got_path  = rawurldecode( (string) wp_parse_url( (string) self::$orig, PHP_URL_PATH ) );
		$want_path = rawurldecode( (string) wp_parse_url( $want, PHP_URL_PATH ) );
		if ( $got_path === $want_path ) {
			return;
		}
		$q = (string) wp_parse_url( (string) self::$orig, PHP_URL_QUERY );
		wp_safe_redirect( $want . ( '' !== $q ? '?' . $q : '' ), 301, 'Airport Transportation' );
		exit;
	}

	/**
	 * Is the translated version of this English page worth showing to Google (Noel, 3 Dec 2026)?
	 * Yes: home and site pages, city hub pages, booking pages and airport pages whose airport has a bookable
	 * price (a provider's or an estimated one).
	 * No: route and airline pages, and booking or airport pages with nothing bookable yet. They stay
	 * open to travelers, only noindex, out of hreflang and out of the language sitemaps. A page turns
	 * on by itself once a provider sells at its airport. The English pages are not affected.
	 */
	public static function worth( string $en_path, string $lang = '' ): bool {
		$en_path = trim( $en_path, '/' );
		if ( '' === $en_path ) {
			return true;
		}
		$map = self::worth_map();
		$yes = $map[ $en_path ] ?? true; // pages that are not posts (hubs, lists): keep
		if ( $yes || '' === $lang ) {
			return $yes;
		}
		$kind = self::kind_map()[ $en_path ] ?? '';
		return '' !== $kind && in_array( $kind, self::open_kinds( $lang ), true );
	}

	/**
	 * Opening the rest of a language to Google in batches (Noel, 8 Dec 2026: Spanish and French fully open by
	 * Friday 11 Dec). Option atc_i18n_open = list of {date, langs, kinds}; a batch counts from its date (site
	 * time). Kinds: post (blog), atc_route, atc_airline, noprice (booking and airport pages with nothing
	 * bookable yet).
	 */
	const OPEN_OPT = 'atc_i18n_open';
	const OFF_OPT  = 'atc_i18n_off'; // lang => [ localized path => English path ]: taken offline, 301 to English

	public static function open_plan(): array {
		$p = get_option( self::OPEN_OPT, array() );
		return is_array( $p ) ? array_values( $p ) : array();
	}

	public static function open_kinds( string $lang ): array {
		static $memo = array();
		if ( isset( $memo[ $lang ] ) ) {
			return $memo[ $lang ];
		}
		$today = wp_date( 'Y-m-d' );
		$out   = array();
		foreach ( self::open_plan() as $b ) {
			if ( (string) ( $b['date'] ?? '9999' ) <= $today && in_array( $lang, (array) ( $b['langs'] ?? array() ), true ) ) {
				$out = array_merge( $out, (array) ( $b['kinds'] ?? array() ) );
			}
		}
		return $memo[ $lang ] = array_values( array_unique( $out ) );
	}

	/** English path => kind (post, atc_route, atc_airline, noprice) for the pages worth_map keeps out. */
	public static function kind_map(): array {
		self::worth_map();
		$k = get_transient( 'atc_i18n_kind' );
		return is_array( $k ) ? $k : array();
	}

	/** English path => worth, for every page switched on in any language. Cached 30 minutes. */
	public static function worth_map(): array {
		static $memo = null;
		if ( null !== $memo ) {
			return $memo;
		}
		$hit = get_transient( 'atc_i18n_worth' );
		if ( is_array( $hit ) ) {
			return $memo = $hit;
		}
		global $wpdb;
		$live = array_flip( array_map( 'strtoupper', (array) $wpdb->get_col(
			'SELECT DISTINCT a.iata FROM ' . ATC_Schema::table( 'services' ) . ' s
			JOIN ' . ATC_Schema::table( 'airports' ) . ' a ON a.id = s.airport_id AND a.iata IS NOT NULL
			JOIN ' . ATC_Schema::table( 'parties' ) . ' p ON p.id = s.party_id
			JOIN ' . ATC_Schema::table( 'prices' ) . " x ON x.service_id = s.id AND x.valid_from IS NULL AND x.retail_cents > 0
			WHERE s.status = 'live' AND ( p.status = 'live' OR s.party_id = " . (int) ATC_Estimates::party_id() . ' )'
		) ) ); // phpcs:ignore — estimated prices count: the page shows a bookable price
		$paths = array();
		foreach ( array_keys( self::LANGS ) as $l ) {
			foreach ( self::slugs( $l ) as $en ) {
				$paths[ trim( (string) $en, '/' ) ] = true;
			}
		}
		$out   = array();
		$kinds = array();
		foreach ( array_keys( $paths ) as $path ) {
			$id = url_to_postid( home_url( '/' . $path . '/' ) );
			if ( ! $id ) {
				$types = array( 'page', 'atc_booking', 'atc_route', 'atc_airport', 'atc_airline' );
				$hit   = get_page_by_path( $path, OBJECT, $types ) ?: get_page_by_path( basename( $path ), OBJECT, $types );
				$id    = $hit ? (int) $hit->ID : 0;
			}
			if ( ! $id ) {
				continue;
			}
			$type = get_post_type( $id );
			if ( get_post_meta( $id, '_atc_noindex', true ) ) {
				$out[ $path ] = false; // hidden from Google in English (e.g. the 135 airline pages with no clicks): never opened in any language
				continue;
			}
			$m    = get_post_meta( $id, '_atc', true );
			$iata = strtoupper( is_array( $m ) ? (string) ( $m['iata'] ?? '' ) : '' );
			if ( 'atc_airport' === $type && ! preg_match( '/^[A-Z]{3}$/', $iata ) ) {
				$iata = strtoupper( (string) get_post_field( 'post_name', $id ) );
			}
			if ( 'atc_booking' === $type && ! preg_match( '/^[A-Z]{3}$/', $iata ) ) {
				$out[ $path ] = true; // hub page of a city with several airports (London, Paris…)
			} elseif ( 'atc_booking' === $type || 'atc_airport' === $type ) {
				$out[ $path ] = isset( $live[ $iata ] );
				if ( ! $out[ $path ] ) {
					$kinds[ $path ] = 'noprice';
				}
			} elseif ( 'atc_route' === $type || 'atc_airline' === $type || 'post' === $type ) {
				$out[ $path ]   = false;
				$kinds[ $path ] = $type;
			} else {
				$out[ $path ] = true;
			}
		}
		set_transient( 'atc_i18n_kind', $kinds, 35 * MINUTE_IN_SECONDS );
		set_transient( 'atc_i18n_worth', $out, 30 * MINUTE_IN_SECONDS );
		return $memo = $out;
	}

	public static function robots( $r ) {
		if ( '' === self::$lang ) {
			return $r;
		}
		if ( ! self::indexed( self::$lang ) || ! self::page_on() || ! self::worth( trim( (string) wp_parse_url( self::current_en(), PHP_URL_PATH ), '/' ), self::$lang ) ) {
			$r['noindex'] = true;
			unset( $r['max-image-preview'] );
		}
		return $r;
	}

	/** Is the page being shown switched on in this language (its own localized address)? */
	private static function page_on(): bool {
		$path = trim( (string) wp_parse_url( self::current_en(), PHP_URL_PATH ), '/' );
		if ( '' === $path ) {
			return true;
		}
		return in_array( $path, self::slugs( self::$lang ), true );
	}

	public static function head(): void {
		if ( is_admin() ) {
			return;
		}
		$en  = self::current_en();
		$alt = array( 'en' => self::url_in( $en, '' ) );
		foreach ( array_keys( self::LANGS ) as $l ) {
			$path = trim( (string) wp_parse_url( $en, PHP_URL_PATH ), '/' );
			if ( ( self::indexed( $l ) || $l === self::$lang ) && ( '' === $path || in_array( $path, self::slugs( $l ), true ) ) && ( $l === self::$lang || self::worth( $path, $l ) ) ) {
				$alt[ $l ] = self::url_in( $en, $l );
			}
		}
		if ( count( $alt ) > 1 && ( '' === self::$lang || ( self::indexed( self::$lang ) && self::worth( trim( (string) wp_parse_url( $en, PHP_URL_PATH ), '/' ), self::$lang ) ) ) ) {
			foreach ( $alt as $l => $u ) {
				echo '<link rel="alternate" hreflang="' . esc_attr( $l ) . '" href="' . esc_url( $u ) . "\">\n";
			}
			echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $alt['en'] ) . "\">\n";
		}
		$l = '' === self::$lang ? 'en' : self::$lang;
		echo '<script>document.cookie="atc_lang=' . esc_js( $l ) . ';path=/;max-age=31536000;SameSite=Lax";</script>' . "\n";
		if ( '' !== self::$lang ) {
			echo '<script>window.ATC_I18N=' . wp_json_encode( array( 'lang' => self::$lang, 'mem' => self::memory( self::$lang, true ), 'rules' => self::js_rules( self::$lang ), 'seen' => rest_url( 'atc/v1/i18n/seen' ) ) ) . ';</script>' . "\n";
		}
	}

	public static function footer(): void {
		if ( is_admin() ) {
			return;
		}
		if ( '' !== self::$lang ) {
			echo '<script src="' . esc_url( ATC_URL . 'assets/i18n.js?ver=' . ATC_VERSION ) . '" defer></script>' . "\n";
		}
		// Language switch in the top bar: EN · ES · DE · FR, each to this page in that language (or that language's home).
		$cur   = '' === self::$lang ? 'en' : self::$lang;
		$links = array( 'en' => self::url_in( self::current_en(), '' ) );
		foreach ( array_keys( self::LANGS ) as $l ) {
			if ( ! self::slugs( $l ) && $l !== self::$lang ) {
				continue; // Not switched on yet (no translated pages registered).
			}
			$links[ $l ] = self::url_in( self::current_en(), $l ) ?: untrailingslashit( get_option( 'home' ) ) . '/' . $l . '/';
		}
		// A drop-down like the currency one (Noel, 7 Dec): "EN ▾" → English, Español, Deutsch, Français, Português.
		$names = array( 'en' => 'English', 'es' => 'Español', 'de' => 'Deutsch', 'fr' => 'Français', 'pt' => 'Português' );
		echo '<script data-no-i18n>(function(){var L=' . wp_json_encode( $links ) . ',N=' . wp_json_encode( $names ) . ',c=' . wp_json_encode( $cur ) . ';document.querySelectorAll(".atc-topbar span").forEach(function(s){if(!/^\\s*EN\\b/.test(s.textContent))return;var x=document.createElement("select");x.id="atc-lang";x.className="atc-pick";x.setAttribute("aria-label","Language");x.setAttribute("data-no-i18n","");Object.keys(L).forEach(function(k){var o=document.createElement("option");o.value=L[k];o.textContent=k.toUpperCase()+" · "+(N[k]||k);if(k===c)o.selected=true;x.appendChild(o);});x.onchange=function(){location.href=x.value;};s.textContent="";s.appendChild(x);});})();</script><style>.atc-pick{background:transparent;border:0;color:inherit;font:inherit;cursor:pointer;padding:0 2px}.atc-pick option{color:#111}</style>' . "\n";
	}

	/* ---------- Translation memory ---------- */

	/** "from USD 60, 2 bags" → ["from USD {1}, {2} bags", ["60","2"]] */
	public static function shape( string $s ): array {
		$nums = array();
		$key  = preg_replace_callback(
			'/\d+(?:[.,:]\d+)*/',
			static function ( $m ) use ( &$nums ) {
				$nums[] = $m[0];
				return '{' . count( $nums ) . '}';
			},
			$s
		);
		return array( $key, $nums );
	}

	public static function norm( string $s ): string {
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * src => [translation, is_ui], for one language. Starts with the short interface strings ("ui", also sent
	 * to the browser); a page's own texts are added by preload() in one query, so a language with 100,000
	 * translated texts doesn't load them all on every page.
	 */
	public static function memory( string $l, bool $ui_only = false ): array {
		if ( null === self::$mem ) {
			$key = self::CACHE . $l . '_ui_' . (int) get_option( 'atc_i18n_ver', 1 );
			$m   = wp_cache_get( $key, 'atc' );
			if ( ! is_array( $m ) ) {
				global $wpdb;
				$m = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT src, dst FROM ' . self::t( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND scope = 'ui'", $l ), ARRAY_A ) as $r ) { // phpcs:ignore
					$m[ $r['src'] ] = array( $r['dst'], true );
				}
				wp_cache_set( $key, $m, 'atc', DAY_IN_SECONDS );
			}
			self::$mem = $m;
		}
		if ( ! $ui_only ) {
			return self::$mem;
		}
		$out = array();
		foreach ( self::$mem as $src => $v ) {
			if ( $v[1] ) {
				$out[ $src ] = $v[0];
			}
		}
		return $out;
	}

	/** Load the translations of these texts (and their number-free shapes) in one go. */
	public static function preload( array $texts, string $l ): void {
		self::memory( $l );
		$want = array();
		foreach ( $texts as $t ) {
			$n = self::norm( (string) $t );
			if ( '' === $n || mb_strlen( $n ) > 2000 || ! preg_match( '/\p{L}/u', $n ) ) {
				continue;
			}
			if ( ! isset( self::$mem[ $n ] ) ) {
				$want[ sha1( $n ) ] = true;
			}
			[ $key, $nums ] = self::shape( $n );
			if ( $nums && ! isset( self::$mem[ $key ] ) ) {
				$want[ sha1( $key ) ] = true;
			}
		}
		global $wpdb;
		foreach ( array_chunk( array_keys( $want ), 400 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT src, dst, scope FROM ' . self::t( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND hash IN ($in)", array_merge( array( $l ), $chunk ) ), ARRAY_A ) as $r ) { // phpcs:ignore
				self::$mem[ $r['src'] ] = array( $r['dst'], 'ui' === $r['scope'] );
			}
		}
		self::$preloaded = true;
	}

	/** One text not in memory yet (emails and other places that didn't preload). */
	private static function lookup( string $src, string $l ): ?string {
		global $wpdb;
		$dst = $wpdb->get_var( $wpdb->prepare( 'SELECT dst FROM ' . self::t( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND hash = %s", $l, sha1( $src ) ) ); // phpcs:ignore
		if ( null === $dst ) {
			return null;
		}
		self::$mem[ $src ] = array( (string) $dst, false );
		return (string) $dst;
	}

	/** Translate one piece of plain text; null when there is no translation yet. */
	/** The same rules for the browser: [ pattern, replacement ] with JavaScript's $1. */
	private static function js_rules( string $l ): array {
		$out = array();
		foreach ( self::RULES[ $l ] ?? array() as $re => $to ) {
			$out[] = array( substr( $re, 1, strrpos( $re, '/' ) - 1 ), $to );
		}
		return $out;
	}

	public static function tr( string $text, string $l = '' ): ?string {
		$l = '' !== $l ? $l : self::$lang;
		if ( '' === $l ) {
			return $text;
		}
		$n = self::norm( $text );
		if ( '' === $n || ! preg_match( '/\p{L}/u', $n ) ) {
			return $text;
		}
		++self::$seen;
		$mem = self::memory( $l );
		if ( isset( $mem[ $n ] ) ) {
			return $mem[ $n ][0];
		}
		if ( ! self::$preloaded && null !== self::lookup( $n, $l ) ) {
			return self::$mem[ $n ][0];
		}
		[ $key, $nums ] = self::shape( $n );
		if ( $nums && ! isset( $mem[ $key ] ) && ! self::$preloaded ) {
			self::lookup( $key, $l );
			$mem = self::$mem;
		}
		if ( $nums && isset( $mem[ $key ] ) ) {
			$out = $mem[ $key ][0];
			foreach ( $nums as $i => $v ) {
				$out = str_replace( '{' . ( $i + 1 ) . '}', $v, $out );
			}
			return $out;
		}
		foreach ( self::RULES[ $l ] ?? array() as $re => $to ) {
			if ( preg_match( $re, $n ) ) {
				return preg_replace( $re, $to, $n );
			}
		}
		self::$missing[ $nums ? $key : $n ] = true;
		return null;
	}

	/**
	 * Point a link to our site at the same page in language $l, when that page exists there. Full links and
	 * links written as /path/ inside page text (7 Dec: the new route sections linked
	 * /cancun-airport-to-puerto-morelos/ and stayed English on /es/ pages). Used for pages and emails.
	 */
	public static function local_href( string $tag, string $l ): string {
		if ( ! preg_match( '/^<a\b/i', $tag ) || ! isset( self::LANGS[ $l ] ) ) {
			return $tag;
		}
		$home = untrailingslashit( get_option( 'home' ) );
		return (string) preg_replace_callback(
			'/\bhref=(["\'])(' . preg_quote( $home, '/' ) . '[^"\']*|\/(?!\/)[^"\']*)\1/i',
			static function ( $m ) use ( $l, $home ) {
				$url  = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$path = '/' === $url[0] ? $url : (string) substr( $url, strlen( $home ) );
				if ( '' === $path || preg_match( '#^/(' . implode( '|', array_keys( self::LANGS ) ) . ')(/|$)#', $path ) || 0 === strpos( $path, '/wp-' ) ) {
					return $m[0]; // home, already in a language, or not a page
				}
				$url = $home . $path;
				$loc = self::url_in( $url, $l );
				if ( null === $loc ) {
					return $m[0];
				}
				$q    = (string) wp_parse_url( $url, PHP_URL_QUERY );
				$f    = (string) wp_parse_url( $url, PHP_URL_FRAGMENT );
				$loc .= ( '' !== $q ? '?' . $q : '' ) . ( '' !== $f ? '#' . $f : '' );
				return 'href=' . $m[1] . esc_url( $loc ) . $m[1];
			},
			$tag
		);
	}

	/** Translate a whole HTML page: text between tags, and the attributes people read. */
	public static function translate_html( string $html ): string {
		if ( '' === self::$lang || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		$parts = preg_split( '/(<!--.*?-->|<script\b.*?<\/script>|<style\b.*?<\/style>|<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		// Every text and attribute value on the page, to fetch their translations in one query.
		$cand = array();
		foreach ( $parts as $i => $p ) {
			if ( 1 === $i % 2 ) {
				if ( '<!--' === substr( $p, 0, 4 ) || preg_match( '/^<(script|style)\b/i', $p ) ) {
					continue;
				}
				if ( preg_match_all( '/=(?:"([^"]*)"|\'([^\']*)\')/', $p, $mm, PREG_SET_ORDER ) ) {
					foreach ( $mm as $x ) {
						$v = html_entity_decode( '' !== ( $x[1] ?? '' ) ? $x[1] : ( $x[2] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						$cand[] = $v;
						if ( preg_match_all( "/'([^'\\\\]{2,200})'/", $v, $q ) ) {
							foreach ( $q[1] as $qq ) {
								$cand[] = $qq;
							}
						}
					}
				}
			} elseif ( '' !== trim( $p ) ) {
				$cand[] = html_entity_decode( $p, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		self::preload( $cand, self::$lang );
		$out   = '';
		$in_title = false;
		foreach ( $parts as $i => $p ) {
			if ( 1 === $i % 2 ) {
				if ( '<!--' === substr( $p, 0, 4 ) || preg_match( '/^<(script|style)\b/i', $p ) ) {
					$out .= $p;
					continue;
				}
				$out .= self::tag( self::local_href( $p, self::$lang ) );
				continue;
			}
			if ( '' === trim( $p ) ) {
				$out .= $p;
				continue;
			}
			$dec = html_entity_decode( $p, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$t   = self::tr( $dec );
			if ( null === $t || $t === $dec ) {
				$out .= $p;
				continue;
			}
			preg_match( '/^\s*/u', $p, $a );
			preg_match( '/\s*$/u', $p, $b );
			$out .= $a[0] . esc_html( $t ) . $b[0];
		}
		// Canonical and og:url point at the Spanish address.
		$here = self::url_in( self::current_en(), self::$lang );
		if ( $here ) {
			$out = preg_replace( '/(<link rel=["\']canonical["\'] href=["\'])[^"\']*/i', '$1' . esc_url( $here ), $out, 1 );
			$out = preg_replace( '/(<meta property=["\']og:url["\'] content=["\'])[^"\']*/i', '$1' . esc_url( $here ), $out, 1 );
		}
		if ( self::$stage ) {
			// The translator reads exactly which texts this page still needs, and how many texts it has.
			$scope = is_singular() ? 'post:' . get_queried_object_id() : ( is_front_page() ? 'post:' . (int) get_option( 'page_on_front' ) : 'ui' );
			set_transient( 'atc_stage_miss_' . self::$lang . '_' . md5( $scope ), array_keys( self::$missing ), HOUR_IN_SECONDS );
			$out .= '<!--atc-stage:' . count( self::$missing ) . '/' . self::$seen . '/' . $scope . '-->';
		}
		self::log_missing();
		return $out;
	}

	/**
	 * A traveler email in their booking language: subject and HTML body translated with the same memory as
	 * the pages, links to our pages moved to that language. Text inside translate="no" (names, addresses,
	 * codes) is left alone. Strings with no translation yet stay in English and are logged as "missing"
	 * with scope "mail", so the next batch picks them up.
	 *
	 * @return array{0:string,1:string} [ subject, html ]
	 */
	public static function mail( string $subject, string $html, string $l, array $keep = array() ): array {
		if ( ! isset( self::LANGS[ $l ] ) ) {
			return array( $subject, $html );
		}
		$keep_lang = self::$lang;
		$keep_mem  = self::$mem;
		$keep_miss = self::$missing;
		$keep_pre  = self::$preloaded;
		self::$preloaded = false;
		self::$lang    = $l;
		self::$mem     = null;
		self::$missing = array();

		// Subject: "Booking confirmed: AT123 · CUN Fri 4 Dec". Dates localized; each part between ": " and " · "
		// translated on its own; parts with no lowercase word (codes, "CUN") left as they are.
		$subject = html_entity_decode( $subject, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$subject = preg_replace_callback( self::DATE_RE, static fn( $m ) => self::date_in( $m[0], $l ), $subject );
		$sub     = '';
		foreach ( preg_split( '/(: | · )/u', $subject, -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $seg ) {
			$sub .= ( 1 === $i % 2 || ! preg_match( '/\p{Ll}{2}/u', $seg ) || preg_match( self::DATE_RE_LOCAL, $seg ) ) ? $seg : self::tr_keep( $seg, $keep );
		}

		$parts = preg_split( '/(<!--.*?-->|<style\b.*?<\/style>|<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		$skip  = 0; // depth inside translate="no"
		$home  = untrailingslashit( get_option( 'home' ) );
		foreach ( $parts as $i => $p ) {
			if ( 1 === $i % 2 ) {
				if ( preg_match( '/^<(\w+)[^>]*\btranslate=["\']no["\']/i', $p ) ) {
					$skip++;
				} elseif ( $skip && preg_match( '/^<\/(span|td|div|strong|b|a)\b/i', $p ) ) {
					$skip--;
				}
				$p = self::local_href( $p, $l );
				$out .= ( '<!--' === substr( $p, 0, 4 ) || preg_match( '/^<style\b/i', $p ) ) ? $p : self::tag( $p );
				continue;
			}
			if ( $skip || '' === trim( $p ) ) {
				$out .= $p;
				continue;
			}
			// Dates ("Fri 4 Dec 2026, 14:30") in the traveler's language; the words around them translated on their own.
			foreach ( preg_split( self::DATE_RE, $p, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $piece ) {
				if ( preg_match( self::DATE_RE, $piece ) ) {
					$out .= esc_html( self::date_in( $piece, $l ) );
					continue;
				}
				if ( '' === trim( $piece ) || ! preg_match( '/\p{L}/u', $piece ) ) {
					$out .= $piece;
					continue;
				}
				$dec = html_entity_decode( $piece, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$t   = self::tr_keep( $dec, $keep );
				if ( null === $t || $t === $dec ) {
					$out .= $piece;
					continue;
				}
				preg_match( '/^\s*/u', $piece, $a );
				preg_match( '/\s*$/u', $piece, $b );
				$out .= $a[0] . esc_html( $t ) . $b[0];
			}
		}
		$out = preg_replace( '/<html lang="en"/i', '<html lang="' . $l . '"', $out, 1 );
		// Sentences still in English (not names, addresses or codes, which stay as they are anyway).
		self::$mail_missing = count( array_filter( array_keys( self::$missing ), static fn( $x ) => ! self::looks_like_place( (string) $x ) && str_word_count( (string) $x ) >= 3 && (bool) preg_match( '/(^|\s)\p{Ll}{3,}/u', (string) $x ) ) );
		if ( self::$missing ) {
			self::add_missing( array_keys( self::$missing ), $l, 'mail', 'mail' );
		}
		self::$lang    = $keep_lang;
		self::$mem     = $keep_mem;
		self::$missing = $keep_miss;
		self::$preloaded = $keep_pre;
		return array( $sub, $out );
	}

	const DATE_RE = '/((?:Mon|Tue|Wed|Thu|Fri|Sat|Sun) \d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)(?: \d{4})?(?:,? \d{1,2}:\d{2})?)/';

	/** "Fri 4 Dec 2026, 14:30" → "Fr., 4. Dez. 2026, 14:30" / "ven. 4 déc. 2026, 14:30" / "vie 4 dic 2026, 14:30". */
	public static function date_in( string $d, string $l ): string {
		if ( ! preg_match( '/^(\w{3}) (\d{1,2}) (\w{3})( \d{4})?(?:,? (\d{1,2}:\d{2}))?$/', $d, $m ) ) {
			return $d;
		}
		$days = array( 'Mon' => 0, 'Tue' => 1, 'Wed' => 2, 'Thu' => 3, 'Fri' => 4, 'Sat' => 5, 'Sun' => 6 );
		$mons = array( 'Jan' => 0, 'Feb' => 1, 'Mar' => 2, 'Apr' => 3, 'May' => 4, 'Jun' => 5, 'Jul' => 6, 'Aug' => 7, 'Sep' => 8, 'Oct' => 9, 'Nov' => 10, 'Dec' => 11 );
		$D = array(
			'es' => array( 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom' ),
			'de' => array( 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.', 'So.' ),
			'fr' => array( 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.' ),
			'pt' => array( 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.', 'dom.' ),
		);
		$M = array(
			'es' => array( 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' ),
			'de' => array( 'Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.' ),
			'fr' => array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' ),
			'pt' => array( 'jan.', 'fev.', 'mar.', 'abr.', 'mai.', 'jun.', 'jul.', 'ago.', 'set.', 'out.', 'nov.', 'dez.' ),
		);
		if ( ! isset( $D[ $l ], $days[ $m[1] ], $mons[ $m[3] ] ) ) {
			return $d;
		}
		$day  = $D[ $l ][ $days[ $m[1] ] ];
		$mon  = $M[ $l ][ $mons[ $m[3] ] ];
		$year = $m[4] ?? '';
		$time = isset( $m[5] ) ? ', ' . $m[5] : '';
		if ( 'de' === $l ) {
			return $day . ', ' . $m[2] . '. ' . $mon . $year . $time;
		}
		return $day . ' ' . $m[2] . ' ' . $mon . $year . $time;
	}

	/** Localized dates already in place (subject parts) are left alone. */
	const DATE_RE_LOCAL = '/\d{1,2}\.? \p{L}+\.?( \d{4})?/u';

	/** tr() with values that never translate (a booking number) stood in for by "#": "Your booking #". */
	private static function tr_keep( string $text, array $keep ): string {
		$used = array();
		foreach ( $keep as $k ) {
			if ( '' !== (string) $k && false !== strpos( $text, (string) $k ) ) {
				$text   = str_replace( (string) $k, '#', $text );
				$used[] = (string) $k;
			}
		}
		$t = self::tr( $text );
		$t = null === $t ? $text : $t;
		foreach ( $used as $k ) {
			$t = preg_replace( '/#/', $k, $t, 1 );
		}
		return $t;
	}

	/** Translate the readable attributes of one tag. */
	private static function tag( string $tag ): string {
		if ( ! preg_match( '/^<[a-z]/i', $tag ) ) {
			return $tag;
		}
		$is_meta = (bool) preg_match( '/^<meta\b/i', $tag );
		return preg_replace_callback(
			'/(\s)([:@a-z\-]+)=("([^"]*)"|\'([^\']*)\')/i',
			static function ( $m ) use ( $is_meta, $tag ) {
				$name = strtolower( $m[2] );
				$q    = '"' === $m[3][0] ? '"' : "'";
				$val  = '"' === $q ? $m[4] : ( $m[5] ?? '' );
				$plain = array( 'alt', 'title', 'placeholder', 'aria-label', 'data-tip' );
				if ( in_array( $name, $plain, true ) || ( $is_meta && 'content' === $name && preg_match( '/(name|property)=["\'](description|og:title|og:description|twitter:title|twitter:description)["\']/i', $tag ) ) || ( 'value' === $name && preg_match( '/^<(button|input[^>]*type=["\'](submit|button)["\'])/i', $tag ) ) ) {
					$dec = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$t   = self::tr( $dec );
					return null === $t ? $m[0] : $m[1] . $m[2] . '=' . $q . esc_attr( $t ) . $q;
				}
				// Alpine strings: x-text="all ? 'Show fewer' : 'Show all 12'"
				if ( 0 === strpos( $name, 'x-text' ) || 0 === strpos( $name, ':aria-label' ) || 0 === strpos( $name, ':placeholder' ) ) {
					$new = preg_replace_callback(
						"/'([^'\\\\]{2,200})'/",
						static function ( $s ) {
							$t = self::tr( html_entity_decode( $s[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
							return null === $t ? $s[0] : "'" . esc_attr( str_replace( "'", '’', $t ) ) . "'";
						},
						$val
					);
					return $m[1] . $m[2] . '=' . $q . $new . $q;
				}
				return $m[0];
			},
			$tag
		);
	}

	private static function log_missing(): void {
		if ( ! self::$missing ) {
			return;
		}
		$url = (string) self::$orig;
		$scope = is_singular() ? 'post:' . get_queried_object_id() : ( is_front_page() ? 'post:' . (int) get_option( 'page_on_front' ) : 'ui' );
		self::add_missing( array_keys( self::$missing ), self::$lang, $scope, $url );
		self::$missing = array();
	}

	public static function add_missing( array $srcs, string $l, string $scope, string $url ): int {
		global $wpdb;
		$t = self::t( 'i18n' );
		$n = 0;
		// Separate caps per kind: texts the browser saw on search and checkout ('ui') or in the partner portals
		// ('portal') can never block page texts again. Until 7 Dec one cap of 30,000 for all filled up with hotel
		// addresses and froze page translation from 3 Dec.
		$iface = in_array( $scope, array( 'ui', 'portal' ), true );
		$kind  = 0 === strpos( $scope, 'post:' ) ? "LIKE 'post:%'" : "= '" . esc_sql( $scope ) . "'";
		if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status = 'missing' AND scope {$kind}" ) > ( $iface ? 5000 : 30000 ) ) { // phpcs:ignore
			return 0;
		}
		$promoted = 0;
		foreach ( array_slice( $srcs, 0, 800 ) as $s ) {
			$s = mb_substr( (string) $s, 0, 2000 );
			if ( '' === $s || ( ( $iface || 'mail' === $scope ) && self::looks_like_place( $s ) ) ) {
				continue;
			}
			$add = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (lang, hash, src, dst, scope, url, status, updated_at) VALUES (%s, %s, %s, NULL, %s, %s, 'missing', %s)", $l, sha1( $s ), $s, $scope, mb_substr( $url, 0, 255 ), current_time( 'mysql', true ) ) ); // phpcs:ignore
			$n  += $add;
			if ( ! $add && $iface ) {
				// Already translated for a page or an email: make it part of the interface the browser loads.
				// ('ui' is loaded by the portals too, so a 'ui' text stays 'ui'.)
				$promoted += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET scope = %s WHERE lang = %s AND hash = %s AND status = 'done' AND scope NOT IN ('ui', %s)", $scope, $l, sha1( $s ), $scope ) ); // phpcs:ignore
				if ( 'ui' === $scope ) {
					$promoted += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET scope = 'ui' WHERE lang = %s AND hash = %s AND status = 'done' AND scope = 'portal'", $l, sha1( $s ) ) ); // phpcs:ignore
				}
			}
		}
		if ( $promoted ) {
			update_option( 'atc_i18n_ver', (int) get_option( 'atc_i18n_ver', 1 ) + 1, true );
		}
		return $n;
	}

	/**
	 * A hotel name or address a traveler typed or Google returned ("→ Lloyd's Inn Bali, Jl. Double Six, …"):
	 * never translated, so never queued.
	 */
	public static function looks_like_place( string $s ): bool {
		// Two commas = an address ("Calle 5, Centro, Cancún") only in short texts: a sentence like "Joining is
		// free. You set your prices, and …, so you keep …" is prose and must be translated (7 Dec 2026).
		return 0 === strpos( $s, '→' ) || ( substr_count( $s, ',' ) >= 2 && str_word_count( $s ) <= 10 ) || (bool) preg_match( '/[€£]|CA\$/u', $s ) || (bool) preg_match( '/\p{Han}|\p{Thai}|\p{Arabic}|\p{Myanmar}|\p{Hangul}|\p{Cyrillic}/u', $s );
	}

	/** One-off (0.92.3): drop the queued search/checkout addresses that filled the list on 3 Dec. */
	public static function purge_ui_places(): int {
		global $wpdb;
		if ( get_option( 'atc_i18n_ui_purged' ) ) {
			return 0;
		}
		$t = self::t( 'i18n' );
		$n = (int) $wpdb->query( "DELETE FROM {$t} WHERE status = 'missing' AND scope = 'ui' AND (url LIKE '%/search/%' OR url LIKE '%/checkout/%' OR url LIKE '%/search?%')" ); // phpcs:ignore
		update_option( 'atc_i18n_ui_purged', time(), false );
		return $n;
	}

	/* ---------- Partner portals and partner emails (7 Dec 2026) ---------- */

	/** How many texts of the last translated email had no translation yet. */
	public static int $mail_missing = 0;

	const PARTY_LANG = 'atc_party_lang'; // party id => es|de|fr|pt|en, chosen in the portal

	/** The language a country's companies most likely read, or '' for English. */
	public static function country_lang( string $cc ): string {
		$cc = strtoupper( $cc );
		if ( in_array( $cc, array( 'MX', 'ES', 'AR', 'CO', 'CL', 'PE', 'CR', 'DO', 'GT', 'PA', 'EC', 'UY', 'PY', 'BO', 'VE', 'HN', 'SV', 'NI', 'CU', 'PR' ), true ) ) {
			return 'es';
		}
		if ( in_array( $cc, array( 'BR', 'PT', 'AO', 'MZ', 'CV' ), true ) ) {
			return 'pt';
		}
		if ( in_array( $cc, array( 'FR', 'MC', 'SN', 'CI', 'MA', 'TN', 'DZ', 'HT', 'GP', 'MQ', 'RE', 'PF', 'NC' ), true ) ) {
			return 'fr';
		}
		if ( in_array( $cc, array( 'DE', 'AT', 'LI' ), true ) ) {
			return 'de';
		}
		return '';
	}

	/** A partner's language: what they picked in the portal, else their country's, else English (''). */
	public static function party_lang( int $party_id ): string {
		if ( $party_id <= 0 ) {
			return '';
		}
		$map = (array) get_option( self::PARTY_LANG, array() );
		if ( isset( $map[ $party_id ] ) ) {
			return 'en' === $map[ $party_id ] ? '' : (string) $map[ $party_id ];
		}
		$p = class_exists( 'ATC_Catalog' ) ? ATC_Catalog::party( $party_id ) : null;
		return $p ? self::country_lang( (string) ( $p['country'] ?? '' ) ) : '';
	}

	public static function set_party_lang( int $party_id, string $l ): void {
		if ( $party_id <= 0 || ( 'en' !== $l && ! isset( self::LANGS[ $l ] ) ) ) {
			return;
		}
		$map              = (array) get_option( self::PARTY_LANG, array() );
		$map[ $party_id ] = $l;
		update_option( self::PARTY_LANG, $map, false );
	}

	/** The partner (provider or affiliate) an email address belongs to, or 0. */
	public static function party_by_email( string $email ): int {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( '' === $email ) {
			return 0;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'parties' ) . ' WHERE LOWER(email) = %s OR LOWER(booking_email) = %s ORDER BY id LIMIT 1', $email, $email ) ); // phpcs:ignore
		if ( ! $id ) {
			$u = get_user_by( 'email', $email );
			if ( $u ) {
				$id = (int) ( class_exists( 'ATC_Partner' ) ? ATC_Partner::party_id_for_user( (int) $u->ID ) : 0 );
				if ( ! $id && class_exists( 'ATC_Affiliates' ) ) {
					$id = (int) ATC_Affiliates::party_id_for_user( (int) $u->ID );
				}
			}
		}
		return $id;
	}

	/** Interface texts for the portals: the traveler interface ('ui') plus the portals' own ('portal'). */
	public static function portal_memory( string $l ): array {
		$key = self::CACHE . $l . '_portal_' . (int) get_option( 'atc_i18n_ver', 1 );
		$m   = wp_cache_get( $key, 'atc' );
		if ( ! is_array( $m ) ) {
			global $wpdb;
			$m = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT src, dst FROM ' . self::t( 'i18n' ) . " WHERE lang = %s AND status = 'done' AND scope IN ('ui','portal')", $l ), ARRAY_A ) as $r ) { // phpcs:ignore
				$m[ $r['src'] ] = $r['dst'];
			}
			wp_cache_set( $key, $m, 'atc', DAY_IN_SECONDS );
		}
		return $m;
	}

	/** Script tags that translate a portal page in the browser (same engine as search and checkout). */
	public static function portal_scripts( string $l ): string {
		if ( ! isset( self::LANGS[ $l ] ) ) {
			return '';
		}
		$cfg = array( 'lang' => $l, 'mem' => self::portal_memory( $l ), 'rules' => self::js_rules( $l ), 'seen' => rest_url( 'atc/v1/i18n/seen' ), 'scope' => 'portal' );
		return '<script>window.ATC_I18N=' . str_replace( '</', '<\/', (string) wp_json_encode( $cfg ) ) . ';</script><script src="' . esc_url( ATC_URL . 'assets/i18n.js?v=' . rawurlencode( ATC_VERSION ) ) . '"></script>';
	}

	/* ---------- REST ---------- */

	public static function routes(): void {
		// Strings the browser drew that have no translation yet (search results, checkout). Public, capped.
		register_rest_route(
			'atc/v1',
			'/i18n/seen',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					$b = (array) $r->get_json_params();
					$l = (string) ( $b['lang'] ?? '' );
					if ( ! isset( self::LANGS[ $l ] ) ) {
						return array( 'ok' => false );
					}
					$list = array();
					foreach ( array_slice( (array) ( $b['strings'] ?? array() ), 0, 40 ) as $s ) {
						$s = self::norm( wp_strip_all_tags( (string) $s ) );
						if ( '' !== $s && mb_strlen( $s ) <= 300 && preg_match( '/\p{L}{2}/u', $s ) ) {
							$list[] = self::shape( $s )[0];
						}
					}
					// The partner portals report their own texts (signed-in partners only).
					$scope = 'portal' === ( $b['scope'] ?? '' ) && is_user_logged_in() ? 'portal' : 'ui';
					return array( 'ok' => true, 'added' => self::add_missing( $list, $l, $scope, mb_substr( (string) ( $b['url'] ?? '' ), 0, 255 ) ) );
				},
			)
		);
		$team = static fn() => current_user_can( 'manage_options' ) || current_user_can( 'atc_manage' );
		register_rest_route(
			'atc/v1',
			'/control/i18n',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $team,
					'callback'            => static function ( WP_REST_Request $r ) {
						global $wpdb;
						$l      = (string) ( $r['lang'] ?: 'es' );
						$status = 'done' === $r['status'] ? 'done' : 'missing';
						$where  = $wpdb->prepare( 'lang = %s AND status = %s', $l, $status );
						if ( $r['scope'] ) {
							$where .= $wpdb->prepare( ' AND scope = %s', (string) $r['scope'] );
						}
						if ( $r['q'] ) {
							$where .= $wpdb->prepare( ' AND src LIKE %s', '%' . $wpdb->esc_like( (string) $r['q'] ) . '%' );
						}
						$limit = max( 1, min( 1000, (int) ( $r['limit'] ?: 300 ) ) );
						$rows  = $wpdb->get_results( 'SELECT id, src, dst, scope, url FROM ' . self::t( 'i18n' ) . " WHERE {$where} ORDER BY id LIMIT {$limit}", ARRAY_A ); // phpcs:ignore
						$count = array();
						foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n FROM ' . self::t( 'i18n' ) . ' WHERE lang = %s GROUP BY status', $l ), ARRAY_A ) as $c ) { // phpcs:ignore
							$count[ $c['status'] ] = (int) $c['n'];
						}
						return array( 'count' => $count, 'rows' => $rows, 'pages' => self::slugs( $l ) );
					},
				),
				array(
					// items: [{src, dst, ui?}] — saves translations (src as shown in "missing", numbers as {1}).
					'methods'             => 'POST',
					'permission_callback' => $team,
					'callback'            => static function ( WP_REST_Request $r ) {
						$b = (array) $r->get_json_params();
						return self::save( (string) ( $b['lang'] ?? 'es' ), (array) ( $b['items'] ?? array() ) );
					},
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/i18n/pages',
			array(
				'methods'             => 'POST',
				'permission_callback' => $team,
				// pages: [{en: "cancun-airport-transportation", local: "transporte-aeropuerto-cancun"}] ; local '' removes
				'callback'            => static function ( WP_REST_Request $r ) {
					$b   = (array) $r->get_json_params();
					$l   = (string) ( $b['lang'] ?? 'es' );
					if ( ! isset( self::LANGS[ $l ] ) ) {
						return new WP_Error( 'atc_lang', 'Unknown language.', array( 'status' => 400 ) );
					}
					$all = get_option( self::SLUGS, array() );
					$map = is_array( $all[ $l ] ?? null ) ? $all[ $l ] : array();
					foreach ( (array) ( $b['pages'] ?? array() ) as $p ) {
						$en    = trim( (string) ( $p['en'] ?? '' ), '/' );
						$local = trim( sanitize_title_with_dashes( (string) ( $p['local'] ?? '' ) ), '/' );
						if ( '' === $en ) {
							continue;
						}
						foreach ( $map as $k => $v ) {
							if ( $v === $en ) {
								unset( $map[ $k ] );
							}
						}
						if ( '' !== $local ) {
							$map[ $local ] = $en;
						}
					}
					$all[ $l ] = $map;
					update_option( self::SLUGS, $all, true );
					return array( 'pages' => $map );
				},
			)
		);
	}

	public static function save( string $l, array $items ): array {
		global $wpdb;
		if ( ! isset( self::LANGS[ $l ] ) ) {
			return array( 'saved' => 0 );
		}
		$t = self::t( 'i18n' );
		$n = 0;
		foreach ( $items as $it ) {
			$src = self::norm( (string) ( $it['src'] ?? '' ) );
			$dst = trim( (string) ( $it['dst'] ?? '' ) );
			if ( '' === $src || '' === $dst ) {
				continue;
			}
			$scope = ! empty( $it['ui'] ) ? 'ui' : null;
			$have  = $wpdb->get_row( $wpdb->prepare( "SELECT id, scope FROM {$t} WHERE lang = %s AND hash = %s", $l, sha1( $src ) ), ARRAY_A ); // phpcs:ignore
			if ( $have ) {
				$wpdb->update( $t, array( 'dst' => $dst, 'status' => 'done', 'scope' => $scope ?? $have['scope'], 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $have['id'] ) );
			} else {
				$wpdb->insert( $t, array( 'lang' => $l, 'hash' => sha1( $src ), 'src' => $src, 'dst' => $dst, 'scope' => $scope ?? 'post', 'url' => '', 'status' => 'done', 'updated_at' => current_time( 'mysql', true ) ) );
			}
			++$n;
		}
		update_option( 'atc_i18n_ver', (int) get_option( 'atc_i18n_ver', 1 ) + 1, true );
		return array( 'saved' => $n );
	}
}
