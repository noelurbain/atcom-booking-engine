<?php
/**
 * Live prices in content.
 *
 * Shortcode: [atc_price iata="SJD" zone="Cabo San Lucas" vehicle="minivan" dir="one_way"]USD 83[/atc_price]
 * prints today's lowest live traveler price for that airport, zone (name; several names with |) and vehicle
 * (slug like premium-suv, or a group: sedan, suv, minivan, minibus, any), one way or round trip. When no live
 * price is found it prints what is inside the shortcode, so a post never shows an empty price.
 *
 * Control: POST /atc/v1/control/blog/live-prices {posts: {id: "CUN" | "JFK,LGA,EWR"}, apply: bool}
 * finds "USD N" in those posts, works out the zone and vehicle from the table row or sentence around it,
 * and (with apply) wraps it in the shortcode. Returns what it wrapped and what it left alone, and why.
 *
 * @package ATCOM
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Live_Prices {

	const VER = 'atc_lp_ver';

	/** Airports where a price in a post may differ from today's (known price changes); elsewhere only exact matches are wrapped. */
	private static $allow = array();

	public static function init(): void {
		add_shortcode( 'atc_price', array( __CLASS__, 'shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'atc_lp_purge', array( __CLASS__, 'purge' ) );
	}

	/** Called after prices change: the next page view reads fresh prices. */
	public static function flush(): void {
		update_option( self::VER, (int) get_option( self::VER, 0 ) + 1, false );
		// Posts showing live prices are cached by the CDN for weeks: purge them a few minutes after the change
		// (one purge for many saves in a row).
		if ( ! wp_next_scheduled( 'atc_lp_purge' ) ) {
			wp_schedule_single_event( time() + 180, 'atc_lp_purge' );
		}
	}

	/** Purge the CDN copies of every post that shows a live price (Rocket.net CDN plugin). */
	public static function purge(): void {
		global $wpdb;
		if ( ! class_exists( 'CDN_Clear_Cache_Api' ) ) {
			return;
		}
		$ids  = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[atc\\_price %'" ); // phpcs:ignore
		$urls = array_values( array_filter( array_map( 'get_permalink', array_map( 'intval', (array) $ids ) ) ) );
		foreach ( array_chunk( $urls, 30 ) as $chunk ) {
			CDN_Clear_Cache_Api::cache_api_call( $chunk, 'purge' );
		}
	}

	private static function t( string $n ): string {
		global $wpdb;
		return $wpdb->prefix . 'atc_' . $n;
	}

	public static function norm( string $s ): string {
		$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES, 'UTF-8' );
		$s = str_replace( '&', ' and ', $s );
		$s = remove_accents( $s );
		$s = strtolower( $s );
		$s = preg_replace( '/[^a-z0-9]+/', ' ', $s );
		return trim( (string) $s );
	}

	/**
	 * Lowest live traveler price (whole dollars) per zone, vehicle slug and direction for one airport.
	 * @return array{zones: array<string,string>, p: array<string, array<string, array<string,int>>>}
	 */
	public static function map( string $iata ): array {
		global $wpdb;
		$iata = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $iata ), 0, 3 ) );
		$key  = 'atc_lp_' . $iata . '_' . (int) get_option( self::VER, 0 );
		$hit  = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		// Every live price at this airport, by service and zone.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id sid, s.party_id pid, pr.zone_id zid, v.slug, pr.direction dir, pr.retail_cents c
				FROM ' . self::t( 'prices' ) . ' pr
				JOIN ' . self::t( 'services' ) . " s ON s.id = pr.service_id AND s.status = 'live'
				JOIN " . self::t( 'service_zones' ) . ' sz ON sz.service_id = s.id AND sz.zone_id = pr.zone_id
				JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' AND p.type = 'provider'
				JOIN " . self::t( 'airports' ) . ' a ON a.id = s.airport_id AND a.iata = %s
				JOIN ' . self::t( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id
				WHERE pr.retail_cents > 0 AND pr.valid_from IS NULL',
				$iata
			),
			ARRAY_A
		);
		$zones = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT z.id, z.name, z.polygon, z.party_id FROM ' . self::t( 'zones' ) . ' z
				JOIN ' . self::t( 'airports' ) . " a ON a.id = z.airport_id AND a.iata = %s
				LEFT JOIN " . self::t( 'parties' ) . " p ON p.id = z.party_id
				WHERE z.status = 'active' AND ( z.party_id IS NULL OR p.status = 'live' )",
				$iata
			),
			ARRAY_A
		);
		$by = array(); // service => zone => dir => [slug, cents]; service => party
		$party = array();
		foreach ( (array) $rows as $r ) {
			$by[ (int) $r['sid'] ][ (int) $r['zid'] ][ $r['dir'] ] = array( $r['slug'], (int) $r['c'] );
			$party[ (int) $r['sid'] ] = (int) $r['pid'];
		}
		$poly = array();
		foreach ( (array) $zones as $z ) {
			$pp                    = json_decode( (string) $z['polygon'], true );
			$poly[ (int) $z['id'] ] = ( is_array( $pp ) && count( $pp ) >= 3 ) ? $pp : null;
		}
		$box = static function ( $pp ) {
			$la = array_column( $pp, 0 );
			$ln = array_column( $pp, 1 );
			return ( max( $la ) - min( $la ) ) * ( max( $ln ) - min( $ln ) );
		};
		$out = array( 'zones' => array(), 'p' => array() );
		foreach ( (array) $zones as $z ) {
			$zid = (int) $z['id'];
			// The prices a traveler sees for an address in the middle of this zone, as the search works them out:
			// a provider's own zone there wins for that provider; otherwise the first shared zone it prices,
			// this zone first, then the other shared zones around the point from the smallest.
			$shared = $z['party_id'] ? array() : array( $zid );
			$own    = $z['party_id'] ? array( (int) $z['party_id'] => $zid ) : array();
			if ( $poly[ $zid ] ) {
				$lat  = array_sum( array_column( $poly[ $zid ], 0 ) ) / count( $poly[ $zid ] );
				$lng  = array_sum( array_column( $poly[ $zid ], 1 ) ) / count( $poly[ $zid ] );
				$more = array();
				$owna = array();
				foreach ( (array) $zones as $o ) {
					$oid = (int) $o['id'];
					if ( $oid === $zid || ! $poly[ $oid ] || ! ATC_Geo::point_in_polygon( $lat, $lng, $poly[ $oid ] ) ) {
						continue;
					}
					if ( $o['party_id'] ) {
						$pid = (int) $o['party_id'];
						$a   = $box( $poly[ $oid ] );
						if ( ! isset( $own[ $pid ] ) || ( isset( $owna[ $pid ] ) && $a < $owna[ $pid ] ) ) {
							$own[ $pid ]  = $oid;
							$owna[ $pid ] = $a;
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
				foreach ( $zs[ $use ] as $dir => $sc ) {
					$c = (int) ceil( $sc[1] / 100 );
					if ( ! isset( $best[ $sc[0] ][ $dir ] ) || $c < $best[ $sc[0] ][ $dir ] ) {
						$best[ $sc[0] ][ $dir ] = $c;
					}
				}
			}
			if ( ! $best ) {
				continue;
			}
			$nz = self::norm( $z['name'] );
			// Two zones with one name (ours and a provider's): keep the lower price of each.
			$out['zones'][ $nz ] = $out['zones'][ $nz ] ?? $z['name'];
			foreach ( $best as $slug => $dirs ) {
				foreach ( $dirs as $dir => $c ) {
					if ( ! isset( $out['p'][ $nz ][ $slug ][ $dir ] ) || $c < $out['p'][ $nz ][ $slug ][ $dir ] ) {
						$out['p'][ $nz ][ $slug ][ $dir ] = $c;
					}
				}
			}
		}
		set_transient( $key, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/** Vehicle slugs a word stands for. */
	public static function group( string $v, array $slugs ): array {
		$v = strtolower( trim( $v ) );
		if ( '' === $v || 'any' === $v ) {
			return $slugs;
		}
		if ( in_array( $v, $slugs, true ) ) {
			return array( $v );
		}
		$want = array(
			'sedan'   => '/sedan/',
			'suv'     => '/suv/',
			'minivan' => '/^minivan$/',
			'van'     => '/^minivan$/',
			'minibus' => '/minibus|sprinter|coach/',
		);
		if ( ! isset( $want[ $v ] ) ) {
			return array();
		}
		return array_values( array_filter( $slugs, static fn( $s ) => (bool) preg_match( $want[ $v ], $s ) ) );
	}

	/** Lowest price for zone names (| separated), vehicle and direction, or null. */
	public static function price( string $iata, string $zone, string $vehicle = 'any', string $dir = 'one_way' ): ?int {
		$m    = self::map( $iata );
		$dir  = 'round_trip' === $dir ? 'round_trip' : 'one_way';
		$best = null;
		foreach ( explode( '|', $zone ) as $zn ) {
			$z = self::norm( $zn );
			if ( empty( $m['p'][ $z ] ) ) {
				continue;
			}
			foreach ( self::group( $vehicle, array_keys( $m['p'][ $z ] ) ) as $slug ) {
				$c = $m['p'][ $z ][ $slug ][ $dir ] ?? null;
				if ( null !== $c && ( null === $best || $c < $best ) ) {
					$best = $c;
				}
			}
		}
		return $best;
	}

	public static function shortcode( $atts, $content = '' ): string {
		$a = shortcode_atts( array( 'iata' => '', 'zone' => '', 'vehicle' => 'any', 'dir' => 'one_way' ), (array) $atts, 'atc_price' );
		$p = ( $a['iata'] && $a['zone'] ) ? self::price( (string) $a['iata'], (string) $a['zone'], (string) $a['vehicle'], (string) $a['dir'] ) : null;
		if ( null === $p ) {
			return (string) $content;
		}
		return 'USD ' . number_format_i18n( $p );
	}

	/* ---------- Putting the shortcode into posts ---------- */

	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/control/blog/live-prices',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_convert' ),
				'permission_callback' => static fn() => current_user_can( 'atc_settings' ),
			)
		);
	}

	public static function rest_convert( WP_REST_Request $r ) {
		$b     = (array) $r->get_json_params();
		$apply = ! empty( $b['apply'] );
		self::$allow = array_map( 'strtoupper', (array) ( $b['allow_changes'] ?? array() ) );
		$out   = array();
		foreach ( (array) ( $b['posts'] ?? array() ) as $id => $iatas ) {
			$out[ (int) $id ] = self::convert( (int) $id, array_filter( array_map( 'trim', explode( ',', (string) $iatas ) ) ), $apply );
		}
		return rest_ensure_response( $out );
	}

	/** Vehicle word in a piece of text: the last one before $pos, else the first one after it. */
	private static function vehicle_in( string $text, int $pos = -1 ): string {
		$words = '/\b(premium suv|luxury suv|standard suv|suv|standard sedan|executive sedan|sedan|minivan|van|minibus|sprinter)\b/i';
		if ( ! preg_match_all( $words, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		$before = '';
		$after  = '';
		foreach ( $m[1] as $hit ) {
			if ( $pos < 0 || $hit[1] < $pos ) {
				$before = $hit[0];
			} elseif ( '' === $after ) {
				$after = $hit[0];
			}
		}
		$w = strtolower( '' !== $before && $pos >= 0 ? $before : ( '' !== $after ? $after : $before ) );
		$w = str_replace( array( 'standard ', 'executive ', 'sprinter', 'van' ), array( '', '', 'minibus', 'minivan' ), $w );
		$w = 'miniminivan' === $w ? 'minivan' : $w;
		return str_replace( ' ', '-', $w );
	}

	/** Zones of the given airports named in a piece of text: [[iata, zone name, offset], ...], longest names first. */
	private static function zones_in( string $text, array $maps ): array {
		$t    = ' ' . self::norm( $text ) . ' ';
		$hits = array();
		$used = array();
		$all  = array();
		foreach ( $maps as $iata => $m ) {
			foreach ( $m['zones'] as $nz => $name ) {
				if ( strlen( $nz ) >= 4 ) {
					$all[] = array( $iata, $nz, $name );
				}
			}
		}
		usort( $all, static fn( $a, $b ) => strlen( $b[1] ) <=> strlen( $a[1] ) );
		foreach ( $all as $z ) {
			$at = strpos( $t, ' ' . $z[1] . ' ' );
			if ( false === $at ) {
				continue;
			}
			foreach ( $used as $u ) {
				if ( $at < $u[1] && $at + strlen( $z[1] ) > $u[0] ) {
					continue 2; // inside a longer name already found
				}
			}
			$used[] = array( $at, $at + strlen( $z[1] ) + 1 );
			$hits[] = array( $z[0], $z[2], $at );
		}
		return $hits;
	}

	private static function convert( int $id, array $iatas, bool $apply ): array {
		$post = get_post( $id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return array( 'error' => 'not a post' );
		}
		$maps = array();
		foreach ( $iatas as $i ) {
			$maps[ strtoupper( $i ) ] = self::map( $i );
		}
		$html    = (string) $post->post_content;
		$done    = array();
		$left    = array();
		$changed = 0;

		// Units: table rows (with the header of their table), list items, paragraphs, table cells outside rows.
		$new = preg_replace_callback(
			'#<table\b.*?</table>|<h3\b[^>]*>.*?</h3>\s*<p\b.*?</p>|<li\b.*?</li>|<p\b.*?</p>|<h[2-4]\b.*?</h[2-4]>#is',
			static function ( $u ) use ( $maps, &$done, &$left, &$changed ) {
				$unit = $u[0];
				if ( false !== stripos( $unit, '[atc_price' ) || false === stripos( $unit, 'USD ' ) ) {
					return $unit;
				}
				if ( 0 === stripos( $unit, '<table' ) ) {
					$head = array();
					if ( preg_match( '#<thead\b.*?</thead>#is', $unit, $th ) && preg_match_all( '#<th\b[^>]*>(.*?)</th>#is', $th[0], $hc ) ) {
						$head = array_map( 'wp_strip_all_tags', $hc[1] );
					}
					return preg_replace_callback(
						'#<tr\b.*?</tr>#is',
						static function ( $tr ) use ( $maps, $head, &$done, &$left, &$changed ) {
							if ( ! preg_match_all( '#(<t[hd]\b[^>]*>)(.*?)(</t[hd]>)#is', $tr[0], $cells, PREG_SET_ORDER ) ) {
								return $tr[0];
							}
							$first = wp_strip_all_tags( $cells[0][2] );
							$row   = $tr[0];
							foreach ( $cells as $k => $c ) {
								if ( 0 === $k || false === stripos( $c[2], 'USD ' ) ) {
									continue;
								}
								$hd  = $head[ $k ] ?? '';
								$ctx = $first . ' | ' . $hd;
								$veh = self::vehicle_in( $hd );
								$dir = preg_match( '/round|return/i', $hd ) ? 'round_trip' : 'one_way';
								// No place in the first cell (a glance table like "From SJD | San José USD 72"): read the cell itself.
								$zt   = self::zones_in( $first, $maps ) ? $first : '';
								$cell = self::wrap_text( $c[2], $zt, $veh, $dir, $maps, $ctx . ' | ' . wp_strip_all_tags( $c[2] ), $done, $left, $changed );
								$row  = str_replace( $c[0], $c[1] . $cell . $c[3], $row );
							}
							return $row;
						},
						$unit
					);
				}
				return self::wrap_text( $unit, '', '', '', $maps, wp_strip_all_tags( $unit ), $done, $left, $changed );
			},
			$html
		);

		if ( $apply && $new !== $html ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => $new ) );
		}
		return array( 'wrapped' => count( $done ), 'price_changes' => $changed, 'left' => count( $left ), 'done' => $done, 'left_alone' => $left, 'applied' => $apply && $new !== $html );
	}

	/**
	 * Wrap each "USD N" in a piece of HTML. $zone_text: where to look for the zone (a table's first cell), else the
	 * text itself (the zone named closest before the price, or the only one named). $veh/$dir: from a table header.
	 */
	private static function wrap_text( string $html, string $zone_text, string $veh, string $dir, array $maps, string $ctx, array &$done, array &$left, int &$changed ): string {
		$plain = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$seen  = array();
		return preg_replace_callback(
			'/(?<![\d.,])USD\s?(\d{1,3}(?:,\d{3})*|\d+)(?![\d.,]*\d)(?:\.\d\d)?/',
			static function ( $m ) use ( $html, $plain, $zone_text, $veh, $dir, $maps, $ctx, &$done, &$left, &$changed, &$seen ) {
				$n   = (int) str_replace( ',', '', $m[1] );
				$k   = $seen[ $m[0] ] = ( $seen[ $m[0] ] ?? -1 ) + 1;
				$pos = -1;
				for ( $i = 0; $i <= $k; $i++ ) {
					$pos = strpos( $plain, $m[0], $pos + 1 );
					if ( false === $pos ) {
						break;
					}
				}
				$why = '';
				// The clause the price sits in: the zone and vehicle named there win.
				$clause = $plain;
				if ( '' === $zone_text && false !== $pos ) {
					$parts = preg_split( '/(?<=[,;:()])\s|\s(?:or|and)\s|\.\s/u', $plain, -1, PREG_SPLIT_OFFSET_CAPTURE );
					foreach ( (array) $parts as $pt ) {
						if ( $pt[1] <= $pos && $pos < $pt[1] + strlen( $pt[0] ) ) {
							$clause = $pt[0];
						}
					}
				}
				$zone = null;
				if ( '' !== $zone_text ) {
					$zones = self::zones_in( $zone_text, $maps );
					if ( $zones ) {
						// A row naming several places at one price: the shortcode takes the lowest of them, all from one airport.
						$air  = array_unique( array_column( $zones, 0 ) );
						$zone = 1 === count( $air ) ? array( $zones[0][0], implode( '|', array_column( $zones, 1 ) ), 0 ) : null;
						$why  = $zone ? '' : 'zones of several airports in the row';
					} else {
						$why = 'no zone in the row';
					}
				} else {
					$zones = self::zones_in( $clause, $maps );
					if ( 1 === count( $zones ) ) {
						$zone = $zones[0];
					} elseif ( ! $zones ) {
						// Only when this is the one price in the block (a FAQ answer under its question, say).
						$all  = self::zones_in( $plain, $maps );
						$one  = 1 === preg_match_all( '/USD\s?\d/', $plain );
						$zone = ( 1 === count( $all ) && $one ) ? $all[0] : null;
						$why  = $zone ? '' : ( $all ? 'zone unclear' : 'no zone named' );
					} else {
						$why = 'several zones in the clause';
					}
				}
				// Vehicle and direction.
				$v = '' !== $veh ? $veh : self::vehicle_in( $clause );
				if ( '' === $v && '' === $veh ) {
					$v = self::vehicle_in( $plain, false === $pos ? -1 : $pos );
				}
				$d = '' !== $dir ? $dir : ( preg_match( '/round[- ]trip|return/i', $clause ) ? 'round_trip' : 'one_way' );
				if ( '' === $v ) {
					$v = 'any';
				}
				if ( $zone ) {
					$now = self::price( $zone[0], $zone[1], $v, $d );
					if ( preg_match( '/\b(taxis?|cabs?|bus(es)?|uber|lyft|didi|rideshare|shuttles?|trains?|metro|rail|tram|ado|fares?|tickets?)\b/i', $clause ) ) {
						$why = 'taxi, bus or ticket price';
					} elseif ( null === $now ) {
						$why = 'no live price for ' . $zone[1] . ' / ' . $v . ' / ' . $d;
					} elseif ( $now !== $n && ( count( $maps ) > 1 || false !== strpos( $zone[1], '|' ) || ! in_array( $zone[0], self::$allow, true ) ) ) {
						$why = 'live price is ' . $now . ', not ' . $n . ' (' . $zone[1] . ' / ' . $v . ')';
					} elseif ( $now < $n * 0.6 || $now > $n * 1.67 ) {
						$why = 'live price ' . $now . ' too far from ' . $n . ' (' . $zone[1] . ' / ' . $v . ')';
					} else {
						if ( $now !== $n ) {
							++$changed;
						}
						$done[] = $n . ' → ' . $now . ' · ' . $zone[0] . ' ' . $zone[1] . ' · ' . $v . ' · ' . $d;
						return sprintf( '[atc_price iata="%s" zone="%s" vehicle="%s" dir="%s"]USD %d[/atc_price]', $zone[0], esc_attr( $zone[1] ), $v, $d, $n );
					}
				}
				$left[] = $m[0] . ' · ' . $why . ' · ' . mb_substr( preg_replace( '/\s+/', ' ', $ctx ), 0, 90 );
				return $m[0];
			},
			$html
		);
	}
}
