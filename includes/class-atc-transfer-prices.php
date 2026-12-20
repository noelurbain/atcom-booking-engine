<?php
/**
 * Public data page /airport-transfer-prices/ (Noel, 20 Dec 2026: link building). What a private transfer costs
 * at every airport we sell: the price a traveler pays on our site, per vehicle, one way, to the airport's main
 * city or centre destination, plus each airport's main destinations, a CSV and schema.org Dataset.
 *
 * Data rules (dev request claude/dev-request-price-page-2026-12-20.md):
 * - Selling price only (prices.retail_cents, the number on the booking page, including any raised margin).
 *   Never provider net, never benchmark/competitor prices, never a company name.
 * - Destinations are our own (shared) zones. A provider's own zone ("Zona 1") prices the shared zone whose
 *   middle it covers, like the live prices in posts (ATC_Live_Prices::map).
 * - A destination priced by a real provider shows only real prices; otherwise the "Local partner" estimate,
 *   marked "estimated". No price, no row: an airport with nothing priced is left out.
 * - Round trip: the provider's round-trip price, or twice the one-way price (what the site sells).
 *
 * The numbers are a snapshot, rebuilt on the 1st of each month (atc_hourly), or now with
 * POST /atc/v1/control/transfer-prices/rebuild. The page also adds "Transfer prices" to the footer and
 * "See prices at all airports" to every booking page.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Transfer_Prices {

	const PATH = 'airport-transfer-prices';
	const OPT  = 'atc_tp_data';
	const TOP  = 8; // destinations per airport in the country sections (all of them in the CSV)

	const GROUPS = array(
		'sedan' => array( 'standard-sedan', 'executive-sedan', 'luxury-sedan' ),
		'suv'   => array( 'standard-suv', 'premium-suv', 'luxury-suv' ),
		'van'   => array( 'minivan' ),
	);

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'links' ), 1 ); // after ATC_I18n::start: the links get translated
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 2 );
		add_action( 'atc_hourly', array( __CLASS__, 'monthly' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'init', array( __CLASS__, 'sitemap' ), 20 );
	}

	/* ---------- Year, dates ---------- */

	/** The year in the title: next year from December on (people search "2027" in December 2026). */
	public static function year(): int {
		$y = (int) wp_date( 'Y' );
		return 12 === (int) wp_date( 'n' ) ? $y + 1 : $y;
	}

	public static function url( string $sub = '' ): string {
		return home_url( '/' . self::PATH . '/' . ( '' !== $sub ? trailingslashit( $sub ) : '' ) );
	}

	/* ---------- Snapshot ---------- */

	public static function data(): array {
		$d = get_option( self::OPT );
		if ( ! is_array( $d ) || empty( $d['airports'] ) ) {
			$d = self::rebuild();
		}
		return $d;
	}

	/** Rebuild on the first hourly run of each month. */
	public static function monthly(): void {
		$d = get_option( self::OPT );
		if ( ! is_array( $d ) || ( $d['month'] ?? '' ) !== wp_date( 'Y-m' ) ) {
			self::rebuild();
		}
	}

	public static function rebuild(): array {
		$d = self::build();
		update_option( self::OPT, $d, false );
		delete_transient( 'atc_tp_html' );
		if ( class_exists( 'CDN_Clear_Cache_Api' ) ) {
			CDN_Clear_Cache_Api::cache_api_call( array( self::url(), self::url( 'csv' ) ), 'purge' );
		}
		return $d;
	}

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	public static function build(): array {
		global $wpdb;
		$est = (int) ATC_Estimates::party_id();
		$ids = $wpdb->get_col(
			'SELECT DISTINCT s.airport_id FROM ' . self::t( 'services' ) . ' s
			JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' AND p.type = 'provider'
			JOIN " . self::t( 'prices' ) . " x ON x.service_id = s.id AND x.valid_from IS NULL AND x.retail_cents > 0
			WHERE s.status = 'live'"
		); // phpcs:ignore
		$pages = self::booking_pages();
		$hits  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT zone_id z, COUNT(*) n FROM ' . self::t( 'searches' ) . ' WHERE zone_id IS NOT NULL AND created_at > %s GROUP BY zone_id', gmdate( 'Y-m-d', time() - 365 * DAY_IN_SECONDS ) ), ARRAY_A ) as $r ) { // phpcs:ignore
			$hits[ (int) $r['z'] ] = (int) $r['n'];
		}
		$out = array();
		foreach ( array_map( 'intval', (array) $ids ) as $aid ) {
			$a = self::airport_row( $aid, $est, $hits, $pages );
			if ( $a ) {
				$out[] = $a;
			}
		}
		usort( $out, static fn( $x, $y ) => strcmp( $x['country_name'] . $x['city'] . $x['iata'], $y['country_name'] . $y['city'] . $y['iata'] ) );
		return array(
			'month'    => wp_date( 'Y-m' ),
			'updated'  => wp_date( 'Y-m-d' ),
			'built'    => time(),
			'airports' => $out,
		);
	}

	/** IATA => booking page URL (published booking pages only). */
	private static function booking_pages(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'atc_booking', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) {
			$m    = get_post_meta( $p->ID, '_atc', true );
			$iata = is_array( $m ) ? strtoupper( (string) ( $m['iata'] ?? '' ) ) : '';
			if ( preg_match( '/^[A-Z]{3}$/', $iata ) && ! isset( $out[ $iata ] ) ) {
				$out[ $iata ] = get_permalink( $p );
			}
		}
		return $out;
	}

	private static function airport_row( int $aid, int $est, array $hits, array $pages ): ?array {
		global $wpdb;
		$a = $wpdb->get_row( $wpdb->prepare( 'SELECT id, iata, name, city, country FROM ' . self::t( 'airports' ) . ' WHERE id = %d', $aid ), ARRAY_A ); // phpcs:ignore
		if ( ! $a || ! preg_match( '/^[A-Z]{3}$/', strtoupper( (string) $a['iata'] ) ) ) {
			return null;
		}
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id sid, s.party_id pid, pr.zone_id zid, v.slug, pr.direction dir, pr.retail_cents c
				FROM ' . self::t( 'prices' ) . ' pr
				JOIN ' . self::t( 'services' ) . " s ON s.id = pr.service_id AND s.status = 'live' AND s.airport_id = %d
				JOIN " . self::t( 'service_zones' ) . ' sz ON sz.service_id = s.id AND sz.zone_id = pr.zone_id
				JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' AND p.type = 'provider'
				JOIN " . self::t( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id
				WHERE pr.retail_cents > 0 AND pr.valid_from IS NULL',
				$aid
			),
			ARRAY_A
		); // phpcs:ignore
		$zones = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT z.id, z.name, z.polygon, z.party_id, z.sort FROM ' . self::t( 'zones' ) . ' z
				LEFT JOIN ' . self::t( 'parties' ) . " p ON p.id = z.party_id
				WHERE z.airport_id = %d AND z.status = 'active' AND ( z.party_id IS NULL OR p.status = 'live' )",
				$aid
			),
			ARRAY_A
		); // phpcs:ignore
		$real = array_values( array_filter( (array) $rows, static fn( $r ) => (int) $r['pid'] !== $est ) );
		$estr = array_values( array_filter( (array) $rows, static fn( $r ) => (int) $r['pid'] === $est ) );
		$pr   = self::resolve( $real, (array) $zones );
		$pe   = $est ? self::resolve( $estr, (array) $zones ) : array();

		$dests = array();
		$seen  = array();
		foreach ( (array) $zones as $z ) {
			if ( $z['party_id'] ) {
				continue; // a provider's own zone: not a public destination
			}
			$zid       = (int) $z['id'];
			$estimated = empty( self::groups( $pr[ $zid ] ?? array() ) );
			$g         = self::groups( $estimated ? ( $pe[ $zid ] ?? array() ) : $pr[ $zid ] );
			if ( ! $g ) {
				continue;
			}
			$name = trim( html_entity_decode( (string) $z['name'], ENT_QUOTES, 'UTF-8' ) );
			$key  = ATC_Live_Prices::norm( $name );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = 1;
			$dests[]      = array(
				'name' => $name,
				'p'    => $g,
				'est'  => $estimated,
				'hits' => (int) ( $hits[ $zid ] ?? 0 ),
				'sort' => (int) $z['sort'],
			);
		}
		if ( ! $dests ) {
			return null;
		}
		$main = self::main( $dests, (string) $a['city'] );
		// Most searched first, then our own order.
		usort( $dests, static fn( $x, $y ) => array( $y['hits'], $x['sort'] ) <=> array( $x['hits'], $y['sort'] ) );
		$iata = strtoupper( (string) $a['iata'] );
		$cc   = strtoupper( (string) $a['country'] );
		return array(
			'iata'         => $iata,
			'name'         => trim( html_entity_decode( (string) $a['name'], ENT_QUOTES, 'UTF-8' ) ),
			'city'         => trim( html_entity_decode( (string) $a['city'], ENT_QUOTES, 'UTF-8' ) ),
			'cc'           => $cc,
			'country_name' => self::country( $cc ),
			'region'       => self::region( $cc ),
			'url'          => (string) ( $pages[ $iata ] ?? '' ),
			'main'         => $main,
			'dests'        => array_map( static fn( $d ) => array( 'name' => $d['name'], 'p' => $d['p'], 'est' => $d['est'] ), $dests ),
		);
	}

	/**
	 * The airport's main city or centre destination: a destination named after the city or "downtown / centre",
	 * the most searched of those; otherwise the first in our own order.
	 */
	public static function main( array $dests, string $city ): array {
		$c    = ATC_Live_Prices::norm( $city );
		$best = null;
		$rank = null;
		foreach ( $dests as $d ) {
			$n     = ATC_Live_Prices::norm( $d['name'] );
			$named = '' !== $c && ( false !== strpos( ' ' . $n . ' ', ' ' . $c . ' ' ) || false !== strpos( ' ' . $c . ' ', ' ' . $n . ' ' ) );
			$down  = (bool) preg_match( '/\b(downtown|centre|center|centro|central|old town|old city|historic|medina|ville|stadt)\b/', $n );
			$air   = (bool) preg_match( '/\bairport\b/', $n ); // "Málaga Airport area", "Tocumen Airport (PTY)": never the city
			$r     = array( $air ? -1 : 0, $named || $down ? 1 : 0, $named && $down ? 1 : 0, (int) $d['hits'], -(int) $d['sort'] );
			if ( null === $rank || $r > $rank ) {
				$rank = $r;
				$best = $d;
			}
		}
		return array( 'name' => $best['name'], 'p' => $best['p'], 'est' => $best['est'] );
	}

	/**
	 * Lowest price per shared zone, vehicle slug and direction, as a traveler at the middle of the zone sees it:
	 * a provider's own zone there wins for that provider, else the shared zones around the point, smallest first.
	 * Same rule as ATC_Live_Prices::map(), kept by zone id.
	 *
	 * @return array<int, array<string, array<string,int>>> zone id => slug => dir => cents
	 */
	public static function resolve( array $rows, array $zones ): array {
		$by    = array();
		$party = array();
		foreach ( $rows as $r ) {
			$by[ (int) $r['sid'] ][ (int) $r['zid'] ][ $r['dir'] ] = array( $r['slug'], (int) $r['c'] );
			$party[ (int) $r['sid'] ]                             = (int) $r['pid'];
		}
		if ( ! $by ) {
			return array();
		}
		$poly = array();
		foreach ( $zones as $z ) {
			$pp                     = json_decode( (string) $z['polygon'], true );
			$poly[ (int) $z['id'] ] = ( is_array( $pp ) && count( $pp ) >= 3 ) ? $pp : null;
		}
		$box = static function ( $pp ) {
			$la = array_column( $pp, 0 );
			$ln = array_column( $pp, 1 );
			return ( max( $la ) - min( $la ) ) * ( max( $ln ) - min( $ln ) );
		};
		$out = array();
		foreach ( $zones as $z ) {
			if ( $z['party_id'] ) {
				continue;
			}
			$zid    = (int) $z['id'];
			$shared = array( $zid );
			$own    = array();
			if ( $poly[ $zid ] ) {
				$lat  = array_sum( array_column( $poly[ $zid ], 0 ) ) / count( $poly[ $zid ] );
				$lng  = array_sum( array_column( $poly[ $zid ], 1 ) ) / count( $poly[ $zid ] );
				$more = array();
				$owna = array();
				foreach ( $zones as $o ) {
					$oid = (int) $o['id'];
					if ( $oid === $zid || ! $poly[ $oid ] || ! ATC_Geo::point_in_polygon( $lat, $lng, $poly[ $oid ] ) ) {
						continue;
					}
					if ( $o['party_id'] ) {
						$pid = (int) $o['party_id'];
						$ar  = $box( $poly[ $oid ] );
						if ( ! isset( $own[ $pid ] ) || ( isset( $owna[ $pid ] ) && $ar < $owna[ $pid ] ) ) {
							$own[ $pid ]  = $oid;
							$owna[ $pid ] = $ar;
						}
					} else {
						$more[ $oid ] = $box( $poly[ $oid ] );
					}
				}
				asort( $more );
				$shared = array_merge( $shared, array_keys( $more ) );
			}
			$best = array();
			foreach ( $by as $sid => $zs ) {
				$pid = $party[ $sid ];
				$use = null;
				if ( isset( $own[ $pid ] ) ) {
					$use = isset( $zs[ $own[ $pid ] ] ) ? $own[ $pid ] : null;
				} else {
					foreach ( $shared as $sz ) {
						if ( isset( $zs[ $sz ] ) ) {
							$use = $sz;
							break;
						}
					}
				}
				if ( null === $use ) {
					continue;
				}
				// Round trip not priced by this provider: the site sells it at twice the one way.
				$dirs = $zs[ $use ];
				if ( isset( $dirs['one_way'] ) && ! isset( $dirs['round_trip'] ) ) {
					$dirs['round_trip'] = array( $dirs['one_way'][0], 2 * $dirs['one_way'][1] );
				}
				foreach ( $dirs as $dir => $sc ) {
					if ( ! isset( $best[ $sc[0] ][ $dir ] ) || $sc[1] < $best[ $sc[0] ][ $dir ] ) {
						$best[ $sc[0] ][ $dir ] = $sc[1];
					}
				}
			}
			if ( $best ) {
				$out[ $zid ] = $best;
			}
		}
		return $out;
	}

	/** slug => dir => cents  →  sedan|suv|van => [ow, rt] in whole dollars (rounded up, like the site). */
	public static function groups( array $slugs ): array {
		$out = array();
		foreach ( self::GROUPS as $g => $list ) {
			$ow = null;
			$rt = null;
			foreach ( $list as $s ) {
				if ( isset( $slugs[ $s ]['one_way'] ) && ( null === $ow || $slugs[ $s ]['one_way'] < $ow ) ) {
					$ow = $slugs[ $s ]['one_way'];
				}
				if ( isset( $slugs[ $s ]['round_trip'] ) && ( null === $rt || $slugs[ $s ]['round_trip'] < $rt ) ) {
					$rt = $slugs[ $s ]['round_trip'];
				}
			}
			if ( null !== $ow ) {
				$out[ $g ] = array( (int) ceil( $ow / 100 ), null !== $rt ? (int) ceil( $rt / 100 ) : 2 * (int) ceil( $ow / 100 ) );
			}
		}
		return $out;
	}

	/* ---------- Countries and regions ---------- */

	public static function country( string $cc ): string {
		$own = array( 'US' => 'United States', 'GB' => 'United Kingdom', 'AE' => 'United Arab Emirates', 'DO' => 'Dominican Republic', 'MX' => 'Mexico', 'CR' => 'Costa Rica', 'BQ' => 'Bonaire', 'KR' => 'South Korea', 'CZ' => 'Czechia', 'TR' => 'Türkiye', 'RU' => 'Russia', 'VN' => 'Vietnam', 'LA' => 'Laos' );
		if ( isset( $own[ $cc ] ) ) {
			return $own[ $cc ];
		}
		return class_exists( 'ATC_Directory' ) ? ATC_Directory::country_name( $cc ) : $cc;
	}

	public static function region( string $cc ): string {
		static $map = null;
		if ( null === $map ) {
			$map  = array();
			$sets = array(
				'North America'           => 'US CA BM PM GL',
				'Mexico & Central America' => 'MX GT BZ SV HN NI CR PA',
				'Caribbean'               => 'DO JM BS BB AG LC AW CW BQ SX MF TC KY VG VI PR TT GD VC KN DM GP MQ HT CU BL AI MS',
				'South America'           => 'CO VE EC PE BO CL AR UY PY BR GY SR GF FK',
				'Europe'                  => 'GB IE FR ES PT IT DE AT CH NL BE LU DK NO SE FI IS PL CZ SK HU SI HR BA RS ME MK AL GR CY MT BG RO MD UA BY LT LV EE TR GI MC AD SM VA LI FO IM JE GG XK RU GE AM AZ',
				'Middle East'             => 'AE SA QA BH KW OM JO IL LB IQ IR SY YE PS',
				'Africa'                  => 'EG MA TN DZ LY ZA NA BW ZW ZM MZ MW TZ KE UG RW ET SN GH NG CI CM GA AO MU SC MG RE CV GM TG BJ ML BF NE TD SD SS DJ ER SO LS SZ CD CG ST GQ GN SL LR GW MR YT',
				'Asia'                    => 'CN HK MO TW JP KR KP MN IN PK BD LK NP BT MV AF KZ UZ KG TJ TM TH VN LA KH MM MY SG ID PH BN TL',
				'Oceania'                 => 'AU NZ FJ PF NC PG VU WS TO CK GU MP PW FM MH KI NR TV SB NU WF AS',
			);
			foreach ( $sets as $r => $list ) {
				foreach ( explode( ' ', $list ) as $c ) {
					$map[ $c ] = $r;
				}
			}
		}
		return $map[ strtoupper( $cc ) ] ?? 'Other';
	}

	/* ---------- Headline facts ---------- */

	public static function facts( array $d ): array {
		$sed   = array();
		$save  = array();
		$cc    = array();
		$dests = 0;
		foreach ( $d['airports'] as $a ) {
			$cc[ $a['cc'] ] = 1;
			$dests         += count( $a['dests'] );
			$p              = $a['main']['p'];
			if ( isset( $p['sedan'] ) ) {
				$sed[] = array( $p['sedan'][0], $a );
				if ( isset( $p['van'] ) ) {
					// A group of 6: two sedans (3 seats each) or one van (8 seats).
					$save[] = array( 2 * $p['sedan'][0] - $p['van'][0], 2 * $p['sedan'][0] );
				}
			}
		}
		$out = array(
			'airports'  => count( $d['airports'] ),
			'countries' => count( $cc ),
			'dests'     => $dests,
			'avg'       => null,
			'low'       => null,
			'high'      => null,
			'save_pp'   => null,
			'save_pct'  => null,
			'save_n'    => count( $save ),
		);
		if ( $sed ) {
			$vals       = array_column( $sed, 0 );
			$out['avg'] = (int) round( array_sum( $vals ) / count( $vals ) );
			usort( $sed, static fn( $x, $y ) => $x[0] <=> $y[0] );
			$out['low']  = array( $sed[0][0], $sed[0][1] );
			$out['high'] = array( $sed[ count( $sed ) - 1 ][0], $sed[ count( $sed ) - 1 ][1] );
		}
		if ( $save ) {
			$out['save_pp']  = (int) round( array_sum( array_column( $save, 0 ) ) / count( $save ) / 6 );
			$out['save_pct'] = (int) round( 100 * array_sum( array_column( $save, 0 ) ) / max( 1, array_sum( array_column( $save, 1 ) ) ) );
		}
		return $out;
	}

	/* ---------- Footer and booking-page links ---------- */

	public static function links(): void {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { // phpcs:ignore
			return;
		}
		$booking = is_singular( 'atc_booking' );
		ob_start(
			static function ( $html ) use ( $booking ) {
				return self::add_links( (string) $html, $booking );
			}
		);
	}

	public static function add_links( string $html, bool $booking ): string {
		if ( false === strpos( $html, '</html>' ) ) {
			return $html;
		}
		$url = esc_url( self::url() );
		if ( false === strpos( $html, 'href="' . $url . '">Transfer prices' ) ) {
			$html = preg_replace( '#(<a href="[^"]*/events/">Events and groups</a>)#', '$1<a href="' . $url . '">Transfer prices</a>', $html, 1 );
		}
		if ( $booking && false === strpos( $html, 'atc-tp-xlink' ) ) {
			$box  = '<section class="atc-wrap atc-tp-xlink" style="padding-top:8px;padding-bottom:40px"><p style="margin:0;padding:18px 22px;border:1px solid var(--line,#ECE8E1);border-radius:16px;background:var(--ivory,#F7F5F1);font-weight:600">Comparing airports? <a href="' . $url . '" style="font-weight:800;color:var(--accent-ink,#9A5605)">See prices at all airports →</a></p></section>';
			$hook = strpos( $html, '<section class="atc-band is-alt atc-reviews"' );
			if ( false === $hook ) {
				$hook = strpos( $html, '<footer class="atc-footer"' );
			}
			if ( false !== $hook ) {
				$html = substr_replace( $html, $box, $hook, 0 );
			}
		}
		return $html;
	}

	/* ---------- REST and sitemap ---------- */

	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/control/transfer-prices/rebuild',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'atc_settings' ),
				'callback'            => static function () {
					$d = self::rebuild();
					$f = self::facts( $d );
					unset( $f['low'][1], $f['high'][1] );
					return rest_ensure_response( array( 'updated' => $d['updated'], 'facts' => $f, 'url' => self::url() ) );
				},
			)
		);
	}

	public static function sitemap(): void {
		if ( ! function_exists( 'wp_register_sitemap_provider' ) || ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		require_once __DIR__ . '/class-atc-transfer-prices-sitemap.php';
		wp_register_sitemap_provider( 'atcdata', new ATC_Transfer_Prices_Sitemap() );
	}

	/* ---------- The page ---------- */

	private static function here(): string {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		if ( self::PATH === $path ) {
			return 'page';
		}
		if ( self::PATH . '/csv' === $path ) {
			return 'csv';
		}
		return '';
	}

	public static function maybe_render(): void {
		$what = self::here();
		if ( '' === $what || ( class_exists( 'ATC_I18n' ) && '' !== ATC_I18n::lang() ) ) {
			return;
		}
		if ( '/' !== substr( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), -1 ) ) { // phpcs:ignore
			wp_safe_redirect( 'csv' === $what ? self::url( 'csv' ) : self::url(), 301 );
			exit;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		$d = self::data();
		if ( 'csv' === $what ) {
			self::csv( $d );
			exit;
		}
		$f     = self::facts( $d );
		$year  = self::year();
		$title = sprintf( 'Airport Transfer Prices %d: Private Transfer Costs at %d Airports', $year, $f['airports'] );
		$desc  = sprintf( 'What a private airport transfer costs at %d airports in %d countries: sedan, SUV and van prices per vehicle in USD. Updated %s. Free CSV.', $f['airports'], $f['countries'], wp_date( 'j F Y', strtotime( $d['updated'] . ' 12:00' ) ) );
		add_filter( 'pre_get_document_title', static fn() => $title, 99 );
		add_filter( 'body_class', static fn( $c ) => array_merge( $c, array( 'atc-tp-page' ) ) );
		add_filter( 'wp_robots', static fn( $r ) => array_merge( $r, array( 'index' => true, 'follow' => true, 'max-image-preview' => 'large' ) ) );
		add_action(
			'wp_head',
			static function () use ( $title, $desc, $d, $f, $year ) {
				$u = self::url();
				echo '<meta name="description" content="' . esc_attr( $desc ) . "\">\n";
				echo '<link rel="canonical" href="' . esc_url( $u ) . "\">\n";
				echo '<meta property="og:type" content="website"><meta property="og:title" content="' . esc_attr( $title ) . '"><meta property="og:description" content="' . esc_attr( $desc ) . '"><meta property="og:url" content="' . esc_url( $u ) . "\">\n";
				echo '<script type="application/ld+json">' . wp_json_encode( self::schema( $d, $f, $year, $desc ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
				echo '<style>' . self::css() . "</style>\n"; // phpcs:ignore
			},
			2
		);
		get_header();
		$key  = 'atc_tp_html';
		$body = get_transient( $key );
		if ( ! is_array( $body ) || ( $body['built'] ?? 0 ) !== $d['built'] || ( $body['year'] ?? 0 ) !== $year ) {
			$body = array( 'built' => $d['built'], 'year' => $year, 'html' => self::body( $d, $f, $year ) );
			set_transient( $key, $body, DAY_IN_SECONDS );
		}
		echo $body['html']; // phpcs:ignore
		echo '<script>' . self::js() . '</script>'; // phpcs:ignore
		get_footer();
		exit;
	}

	private static function money( ?int $usd ): string {
		return null === $usd ? '—' : 'USD ' . number_format( $usd );
	}

	private static function anchor( string $s ): string {
		return sanitize_title( remove_accents( $s ) );
	}

	public static function faqs(): array {
		return array(
			array( 'Are these prices per person or per vehicle?', 'Per vehicle. A sedan seats up to 3 travelers, an SUV up to 4 to 6 and a van up to 8, and the price is the same whether the vehicle carries one traveler or a full load.' ),
			array( 'Where do the prices come from?', 'They are the prices travelers pay on airporttransportation.com for a private transfer, one way, taken from our booking engine. “From” is the lowest live price for that vehicle and destination. Destinations marked “estimated” do not have a local company priced on our site yet.' ),
			array( 'How often is the data updated?', 'Every month, on the 1st. The date of the last update is at the top of this page and in the CSV. Live prices on each booking page can change between two updates.' ),
			array( 'Can I use this data in my article?', 'Yes. Please credit Airport Transportation and link to this page: the “Cite this data” box above has the text and the link ready to copy.' ),
		);
	}

	private static function schema( array $d, array $f, int $year, string $desc ): array {
		$home = home_url( '/' );
		$faq  = array();
		foreach ( self::faqs() as $q ) {
			$faq[] = array( '@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $q[1] ) );
		}
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				array(
					'@type'                 => 'Dataset',
					'@id'                   => self::url() . '#dataset',
					'name'                  => 'Airport transfer prices ' . $year,
					'description'           => $desc . ' Prices per vehicle (sedan, SUV, van), one way and round trip, to each airport\'s main destinations, as sold on airporttransportation.com.',
					'url'                   => self::url(),
					'dateModified'          => $d['updated'],
					'temporalCoverage'      => $d['updated'],
					'keywords'              => array( 'airport transfer prices', 'private transfer cost', 'airport taxi alternative', 'airport shuttle prices' ),
					'isAccessibleForFree'   => true,
					'license'               => 'https://creativecommons.org/licenses/by/4.0/',
					'creator'               => array( '@type' => 'Organization', '@id' => $home . '#organization', 'name' => 'Airport Transportation', 'url' => $home ),
					'variableMeasured'      => array( 'one-way price per vehicle (USD)', 'round-trip price per vehicle (USD)' ),
					'spatialCoverage'       => sprintf( '%d airports in %d countries', $f['airports'], $f['countries'] ),
					'distribution'          => array( '@type' => 'DataDownload', 'encodingFormat' => 'text/csv', 'contentUrl' => self::url( 'csv' ) ),
				),
				array( '@type' => 'FAQPage', 'mainEntity' => $faq ),
			),
		);
	}

	private static function body( array $d, array $f, int $year ): string {
		$up  = wp_date( 'j F Y', strtotime( $d['updated'] . ' 12:00' ) );
		$u   = self::url();
		$e   = static fn( $s ) => esc_html( (string) $s );
		$h   = '<section class="atc-tp"><div class="atc-wrap">';
		$h  .= '<nav class="tp-crumbs" aria-label="Breadcrumb"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a> › <span>Transfer prices</span></nav>';
		$h  .= '<h1 class="tp-h1">Airport transfer prices ' . $year . ': what a private transfer really costs</h1>';
		$h  .= '<p class="tp-lead">The price of a private airport transfer at <strong>' . $f['airports'] . ' airports in ' . $f['countries'] . ' countries</strong>, by vehicle, in US dollars: what travelers pay on Airport Transportation for a sedan, an SUV or a van to the city, one way, per vehicle (not per person). ' . number_format( $f['dests'] ) . ' destinations priced. <span class="tp-upd">Updated ' . $e( $up ) . '.</span></p>';

		// Facts.
		$h .= '<div class="tp-facts">';
		if ( null !== $f['avg'] ) {
			$h .= '<div class="tp-fact"><strong>' . self::money( $f['avg'] ) . '</strong><span>average one-way private transfer by sedan from the airport to the city centre</span></div>';
		}
		if ( $f['low'] ) {
			$a  = $f['low'][1];
			$h .= '<div class="tp-fact"><strong>' . self::money( $f['low'][0] ) . '</strong><span>cheapest: <a href="#' . esc_attr( strtolower( $a['iata'] ) ) . '" translate="no">' . $e( $a['city'] ) . ' (' . $e( $a['iata'] ) . ')</a> to ' . $e( $a['main']['name'] ) . ', sedan</span></div>';
		}
		if ( $f['high'] ) {
			$a  = $f['high'][1];
			$h .= '<div class="tp-fact"><strong>' . self::money( $f['high'][0] ) . '</strong><span>most expensive: <a href="#' . esc_attr( strtolower( $a['iata'] ) ) . '" translate="no">' . $e( $a['city'] ) . ' (' . $e( $a['iata'] ) . ')</a> to ' . $e( $a['main']['name'] ) . ', sedan</span></div>';
		}
		if ( null !== $f['save_pp'] ) {
			$h .= '<div class="tp-fact"><strong>' . self::money( $f['save_pp'] ) . '</strong><span>saved per person when a group of 6 takes one van instead of two sedans (' . (int) $f['save_pct'] . '% less, average of ' . (int) $f['save_n'] . ' airports)</span></div>';
		}
		$h .= '</div>';

		// Cite box.
		$cite = sprintf( 'Source: Airport Transportation, “Airport transfer prices %d” (updated %s), %s', $year, $up, $u );
		$link = '<a href="' . $u . '">Airport transfer prices ' . $year . '</a> (Airport Transportation)';
		$h   .= '<div class="tp-cite" id="cite"><div><strong>Cite this data</strong><p>Free to use in articles and guides. Please credit Airport Transportation and link to this page.</p></div>';
		$h   .= '<label>Text<input readonly value="' . esc_attr( $cite ) . '"></label><button type="button" class="atc-btn is-dark" data-copy="' . esc_attr( $cite ) . '">Copy text</button>';
		$h   .= '<label>Link (HTML)<input readonly value="' . esc_attr( $link ) . '"></label><button type="button" class="atc-btn is-ghost" data-copy="' . esc_attr( $link ) . '">Copy link</button></div>';

		// Main table.
		$regions   = array();
		$countries = array();
		foreach ( $d['airports'] as $a ) {
			$regions[ $a['region'] ]   = 1;
			$countries[ $a['cc'] ]     = array( $a['country_name'], $a['region'] );
		}
		ksort( $regions );
		uasort( $countries, static fn( $x, $y ) => strcmp( $x[0], $y[0] ) );
		$h .= '<h2 class="tp-h2" id="all-airports">Prices at all airports</h2>';
		$h .= '<p class="tp-muted">From the airport to its main city or centre destination, one way, per vehicle, USD. Tap a column to sort; on a phone, tap a row for SUV prices and the number of destinations.</p>';
		$h .= '<div class="tp-tools"><input type="search" id="tp-q" placeholder="Search an airport, city or code" aria-label="Search an airport, city or code"><select id="tp-r" aria-label="Region"><option value="">All regions</option>';
		foreach ( array_keys( $regions ) as $r ) {
			$h .= '<option>' . $e( $r ) . '</option>';
		}
		$h .= '</select><select id="tp-c" aria-label="Country"><option value="">All countries</option>';
		foreach ( $countries as $cc => $c ) {
			$h .= '<option value="' . esc_attr( $cc ) . '" data-r="' . esc_attr( $c[1] ) . '">' . $e( $c[0] ) . '</option>';
		}
		$h .= '</select><span class="tp-count" id="tp-n">' . $f['airports'] . ' airports</span></div>';
		$h .= '<div class="tp-tablewrap"><table class="tp-table" id="tp-t"><thead><tr><th data-k="a" scope="col">Airport</th><th data-k="c" class="tp-x" scope="col">City</th><th data-k="n" class="tp-x" scope="col">Country</th><th data-k="s" data-num scope="col">Sedan from</th><th data-k="u" data-num class="tp-x" scope="col">SUV from</th><th data-k="v" data-num scope="col">Van from</th><th data-k="d" data-num class="tp-x" scope="col">Destinations</th></tr></thead><tbody>';
		foreach ( $d['airports'] as $a ) {
			$p    = $a['main']['p'];
			$name = $e( $a['name'] ) . ' (' . $e( $a['iata'] ) . ')';
			$air  = $a['url'] ? '<a href="' . esc_url( $a['url'] ) . '">' . $name . '</a>' : $name;
			$star = $a['main']['est'] ? ' <abbr class="tp-est" title="Estimated price">est.</abbr>' : '';
			$h   .= '<tr data-r="' . esc_attr( $a['region'] ) . '" data-cc="' . esc_attr( $a['cc'] ) . '" data-q="' . esc_attr( strtolower( remove_accents( $a['name'] . ' ' . $a['iata'] . ' ' . $a['city'] . ' ' . $a['country_name'] ) ) ) . '">';
			$h   .= '<td data-v="' . esc_attr( $a['name'] ) . '"><span translate="no">' . $air . '</span><small>to <a href="#' . esc_attr( strtolower( $a['iata'] ) ) . '" translate="no">' . $e( $a['main']['name'] ) . '</a>' . $star . '</small></td>';
			$h   .= '<td class="tp-x" data-l="City" data-v="' . esc_attr( $a['city'] ) . '" translate="no">' . $e( $a['city'] ) . '</td>';
			$h   .= '<td class="tp-x" data-l="Country" data-v="' . esc_attr( $a['country_name'] ) . '"><a href="#' . esc_attr( self::anchor( $a['country_name'] ) ) . '">' . $e( $a['country_name'] ) . '</a></td>';
			foreach ( array( 'sedan' => '', 'suv' => 'tp-x', 'van' => '' ) as $g => $cls ) {
				$v  = $p[ $g ][0] ?? null;
				$h .= '<td class="tp-p ' . $cls . '"' . ( $cls ? ' data-l="SUV from"' : '' ) . ' data-v="' . ( null === $v ? '' : (int) $v ) . '">' . self::money( $v ) . '</td>';
			}
			$h .= '<td class="tp-x tp-p" data-l="Destinations" data-v="' . count( $a['dests'] ) . '">' . count( $a['dests'] ) . '</td></tr>';
		}
		$h .= '</tbody></table></div>';
		$h .= '<p class="tp-dl"><a class="atc-btn is-accent" href="' . esc_url( self::url( 'csv' ) ) . '" download>Download all prices (CSV)</a> <span class="tp-muted">Every airport, destination and vehicle, one way and round trip.</span></p>';

		// Country sections.
		$h      .= '<h2 class="tp-h2" id="by-country">Prices by country and airport</h2>';
		$by      = array();
		foreach ( $d['airports'] as $a ) {
			$by[ $a['country_name'] ][] = $a;
		}
		ksort( $by );
		$h    .= '<nav class="tp-jump" aria-label="Countries">';
		foreach ( array_keys( $by ) as $c ) {
			$h .= '<a href="#' . esc_attr( self::anchor( $c ) ) . '">' . $e( $c ) . '</a>';
		}
		$h    .= '</nav>';
		$used  = array();
		foreach ( array_keys( $by ) as $c ) {
			$used[ self::anchor( $c ) ] = 1;
		}
		foreach ( $by as $c => $list ) {
			$cid  = self::anchor( $c );
			$h   .= '<section class="tp-country" id="' . esc_attr( $cid ) . '"><h3>' . $e( $c ) . ' <small>' . count( $list ) . ' airport' . ( 1 === count( $list ) ? '' : 's' ) . '</small></h3>';
			foreach ( $list as $a ) {
				$city = self::anchor( $a['city'] );
				if ( $city && ! isset( $used[ $city ] ) && strlen( $city ) > 3 ) {
					$used[ $city ] = 1;
					$h            .= '<span class="tp-anchor" id="' . esc_attr( $city ) . '"></span>';
				}
				$from = $a['main']['p']['sedan'][0] ?? ( $a['main']['p']['van'][0] ?? ( $a['main']['p']['suv'][0] ?? null ) );
				$h   .= '<details class="tp-air" id="' . esc_attr( strtolower( $a['iata'] ) ) . '"><summary><span translate="no">' . $e( $a['name'] ) . ' (' . $e( $a['iata'] ) . ')</span><span class="tp-from">from ' . self::money( $from ) . '</span></summary>';
				$h   .= '<div class="tp-tablewrap"><table class="tp-dest"><thead><tr><th scope="col">Destination</th><th scope="col">Sedan one way</th><th scope="col">Sedan round trip</th><th scope="col">Van one way</th><th scope="col">Van round trip</th></tr></thead><tbody>';
				foreach ( array_slice( $a['dests'], 0, self::TOP ) as $x ) {
					$h .= '<tr><td translate="no">' . $e( $x['name'] ) . ( $x['est'] ? ' <abbr class="tp-est" title="Estimated price">est.</abbr>' : '' ) . '</td>';
					$h .= '<td data-l="Sedan one way">' . self::money( $x['p']['sedan'][0] ?? null ) . '</td><td data-l="Sedan round trip">' . self::money( $x['p']['sedan'][1] ?? null ) . '</td>';
					$h .= '<td data-l="Van one way">' . self::money( $x['p']['van'][0] ?? null ) . '</td><td data-l="Van round trip">' . self::money( $x['p']['van'][1] ?? null ) . '</td></tr>';
				}
				$h    .= '</tbody></table></div>';
				$more  = count( $a['dests'] ) - self::TOP;
				$h    .= '<p class="tp-book">';
				if ( $a['url'] ) {
					$h .= '<a class="atc-btn is-dark" href="' . esc_url( $a['url'] ) . '">Book a transfer from <span translate="no">' . $e( $a['iata'] ) . '</span></a> ';
				}
				if ( $more > 0 ) {
					$h .= '<span class="tp-muted">+' . $more . ' more destination' . ( 1 === $more ? '' : 's' ) . ( $a['url'] ? ' on the booking page' : ' in the CSV' ) . '.</span>';
				}
				$h .= '</p></details>';
			}
			$h .= '</section>';
		}

		// Method and FAQ.
		$h .= '<h2 class="tp-h2" id="method">How we measure these prices</h2><ul class="tp-method">';
		$h .= '<li>Prices are what a traveler pays on airporttransportation.com for a private transfer: per vehicle, not per person, one way unless it says round trip, in US dollars, as shown at checkout before optional extras.</li>';
		$h .= '<li>“From” is the lowest live price for that vehicle at that destination. Sedan includes standard, executive and luxury sedans; SUV includes standard, premium and luxury SUVs; van is a minivan for up to 8 travelers.</li>';
		$h .= '<li>“Main destination” is the airport\'s city or centre area. The country sections list each airport\'s most searched destinations.</li>';
		$h .= '<li>Round trip is the round-trip price where the local company sets one, otherwise twice the one-way price, as sold on the site.</li>';
		$h .= '<li>Destinations marked <abbr class="tp-est" title="Estimated price">est.</abbr> have an estimated price: we are still adding a local company there. Airports with no price at all are left out.</li>';
		$h .= '<li>Updated every month from our booking engine. Last update: ' . $e( $up ) . '.</li></ul>';
		$h .= '<h2 class="tp-h2" id="faq">Questions</h2><div class="tp-faq">';
		foreach ( self::faqs() as $q ) {
			$h .= '<details><summary>' . $e( $q[0] ) . '</summary><p>' . $e( $q[1] ) . '</p></details>';
		}
		$h .= '</div></div></section>';
		return $h;
	}

	private static function css(): string {
		return '.atc-tp{padding:28px 0 80px}.tp-crumbs{font-size:14px;color:var(--muted);margin-bottom:14px}.tp-crumbs a{color:var(--muted)}'
			. '.tp-h1{font-size:clamp(28px,5vw,46px);max-width:900px}.tp-lead{font-size:17px;max-width:860px;color:var(--body);margin:16px 0 24px}.tp-upd{font-weight:700;color:var(--text)}'
			. '.tp-h2{font-size:clamp(22px,3.4vw,30px);margin:48px 0 10px}.tp-muted{color:var(--muted);font-size:14px}'
			. '.tp-facts{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.tp-fact{background:var(--ivory);border-radius:16px;padding:18px}.tp-fact strong{display:block;font-size:28px;line-height:1.1;margin-bottom:6px}.tp-fact span{font-size:14px;color:var(--body)}.tp-fact a{text-decoration:underline}'
			. '.tp-cite{margin-top:16px;border:1px solid var(--line-3);border-radius:16px;padding:18px;display:grid;grid-template-columns:1fr auto;gap:10px;align-items:end}.tp-cite>div{grid-column:1/-1}.tp-cite p{margin:2px 0 0;font-size:14px;color:var(--muted)}.tp-cite label{font-size:12px;font-weight:700;color:var(--muted);display:block}.tp-cite input{display:block;width:100%;margin-top:4px;padding:10px 12px;border:1px solid var(--line-3);border-radius:10px;font-size:14px;background:#fff}'
			. '.tp-tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}.tp-tools input,.tp-tools select{padding:10px 12px;border:1px solid var(--line-3);border-radius:10px;background:#fff;font-size:15px}.tp-tools input{flex:1 1 240px}.tp-count{font-size:14px;color:var(--muted)}'
			. '.tp-tablewrap{overflow-x:auto}.tp-table,.tp-dest{width:100%;border-collapse:collapse;font-size:15px}.tp-table th,.tp-dest th{text-align:left;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:10px;border-bottom:2px solid var(--line-2);white-space:nowrap}.tp-table th{cursor:pointer}.tp-table th[aria-sort]{color:var(--text)}.tp-table td,.tp-dest td{padding:10px;border-bottom:1px solid var(--line)}.tp-table td small{display:block;color:var(--muted);font-size:13px}.tp-table td a{font-weight:700}.tp-p{white-space:nowrap;font-variant-numeric:tabular-nums}.tp-est{font-size:11px;font-weight:800;color:var(--accent-ink);text-decoration:none;background:var(--accent-tint);border-radius:5px;padding:1px 5px}'
			. '.tp-dl{margin:18px 0 0;display:flex;flex-wrap:wrap;gap:10px;align-items:center}'
			. '.tp-jump{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 18px}.tp-jump a{font-size:13px;font-weight:700;padding:5px 10px;border-radius:999px;background:var(--ivory-2)}'
			. '.tp-country{scroll-margin-top:80px}.tp-country h3{font-size:22px;margin:28px 0 8px}.tp-country h3 small{font-size:14px;color:var(--muted);font-weight:600}.tp-anchor{display:block;position:relative;top:-80px}'
			. '.tp-air{border:1px solid var(--line);border-radius:14px;margin:8px 0;background:#fff;scroll-margin-top:80px}.tp-air summary{cursor:pointer;padding:14px 16px;display:flex;justify-content:space-between;gap:10px;font-weight:700}.tp-air[open] summary{border-bottom:1px solid var(--line)}.tp-from{color:var(--accent-ink);white-space:nowrap}.tp-air .tp-tablewrap,.tp-book{padding:0 16px}.tp-book{margin:12px 0 16px;display:flex;flex-wrap:wrap;gap:10px;align-items:center}'
			. '.tp-method{color:var(--body);padding-left:20px}.tp-method li{margin:6px 0}.tp-faq details{border-bottom:1px solid var(--line);padding:12px 0}.tp-faq summary{cursor:pointer;font-weight:700}.tp-faq p{margin:8px 0 0;color:var(--body)}'
			. '@media(max-width:900px){.tp-facts{grid-template-columns:1fr 1fr}}'
			. '@media(max-width:720px){.tp-table thead .tp-x{display:none}.tp-table thead tr,.tp-table tbody tr{display:grid;grid-template-columns:1fr 84px 84px;align-items:center}.tp-table tbody tr{cursor:pointer;border-bottom:1px solid var(--line)}.tp-table td{border:0}.tp-table td.tp-x{display:none;grid-column:1/-1;padding:2px 10px}.tp-table tr.is-open td.tp-x{display:block}.tp-table td.tp-x::before{content:attr(data-l) ": ";color:var(--muted);font-size:13px}.tp-table th{padding:8px 10px}'
			. '.tp-dest thead{display:none}.tp-dest tr{display:grid;grid-template-columns:1fr 1fr;border-bottom:1px solid var(--line);padding:6px 0}.tp-dest td{border:0;padding:3px 0}.tp-dest td:first-child{grid-column:1/-1;font-weight:700}.tp-dest td[data-l]::before{content:attr(data-l);display:block;font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}'
			. '.tp-cite{grid-template-columns:1fr}.tp-fact strong{font-size:22px}}';
	}

	private static function js(): string {
		return <<<'JS'
(function(){
var t=document.getElementById('tp-t');if(!t)return;
var rows=[].slice.call(t.tBodies[0].rows),q=document.getElementById('tp-q'),r=document.getElementById('tp-r'),c=document.getElementById('tp-c'),n=document.getElementById('tp-n');
function filter(){var s=(q.value||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,''),rv=r.value,cv=c.value,k=0;
[].forEach.call(c.options,function(o){if(o.value)o.hidden=!!rv&&o.dataset.r!==rv;});
if(cv&&rv&&c.selectedOptions[0].dataset.r!==rv){c.value='';cv='';}
rows.forEach(function(tr){var ok=(!s||tr.dataset.q.indexOf(s)>-1)&&(!rv||tr.dataset.r===rv)&&(!cv||tr.dataset.cc===cv);tr.hidden=!ok;if(ok)k++;});
n.textContent=k+(k===1?' airport':' airports');}
q.addEventListener('input',filter);r.addEventListener('change',filter);c.addEventListener('change',filter);
[].forEach.call(t.tHead.rows[0].cells,function(th,i){th.tabIndex=0;function go(){var num=th.hasAttribute('data-num'),asc=th.getAttribute('aria-sort')!=='ascending';
[].forEach.call(t.tHead.rows[0].cells,function(h){h.removeAttribute('aria-sort');});th.setAttribute('aria-sort',asc?'ascending':'descending');
rows.sort(function(a,b){var x=a.cells[i].dataset.v,y=b.cells[i].dataset.v;if(num){x=x===''?Infinity:+x;y=y===''?Infinity:+y;if(x===y)return 0;if(x===Infinity)return 1;if(y===Infinity)return -1;return asc?x-y:y-x;}return asc?x.localeCompare(y):y.localeCompare(x);});
rows.forEach(function(tr){t.tBodies[0].appendChild(tr);});}
th.addEventListener('click',go);th.addEventListener('keydown',function(e){if(e.key==='Enter')go();});});
t.tBodies[0].addEventListener('click',function(e){if(e.target.closest('a'))return;var tr=e.target.closest('tr');if(tr)tr.classList.toggle('is-open');});
function openHash(){var id=decodeURIComponent(location.hash.slice(1));if(!id)return;var el=document.getElementById(id);if(!el)return;
if(el.classList.contains('tp-anchor')){var d=el.nextElementSibling;if(d&&d.tagName==='DETAILS')d.open=true;}else if(el.tagName==='DETAILS')el.open=true;}
window.addEventListener('hashchange',openHash);openHash();
document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){var v=b.getAttribute('data-copy'),l=b.textContent;
(navigator.clipboard?navigator.clipboard.writeText(v):Promise.reject()).catch(function(){var i=b.previousElementSibling.querySelector('input');i.select();document.execCommand('copy');}).finally(function(){b.textContent='Copied';setTimeout(function(){b.textContent=l;},1500);});});});
})();
JS;
	}

	/* ---------- CSV ---------- */

	public static function csv_rows( array $d ): array {
		$out   = array( array( 'airport', 'iata', 'city', 'country', 'region', 'destination', 'main_destination', 'vehicle', 'one_way_usd', 'round_trip_usd', 'price_type', 'updated' ) );
		$names = array( 'sedan' => 'Sedan', 'suv' => 'SUV', 'van' => 'Van' );
		foreach ( $d['airports'] as $a ) {
			foreach ( $a['dests'] as $x ) {
				foreach ( $names as $g => $label ) {
					if ( ! isset( $x['p'][ $g ] ) ) {
						continue;
					}
					$out[] = array( $a['name'], $a['iata'], $a['city'], $a['country_name'], $a['region'], $x['name'], $x['name'] === $a['main']['name'] ? 'yes' : 'no', $label, $x['p'][ $g ][0], $x['p'][ $g ][1], $x['est'] ? 'estimated' : 'live', $d['updated'] );
				}
			}
		}
		return $out;
	}

	private static function csv( array $d ): void {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="airport-transfer-prices-' . self::year() . '.csv"' );
		header( 'X-Robots-Tag: noindex', true );
		header( 'Link: <' . self::url() . '>; rel="canonical"', false );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" ); // Excel reads accents right
		foreach ( self::csv_rows( $d ) as $row ) {
			// A cell starting with = + - @ would run as a formula in a spreadsheet.
			fputcsv( $fh, array_map( static fn( $v ) => is_string( $v ) && preg_match( '/^[=+\-@]/', $v ) ? "'" . $v : $v, $row ), ',', '"', '\\' );
		}
		fclose( $fh );
	}
}
