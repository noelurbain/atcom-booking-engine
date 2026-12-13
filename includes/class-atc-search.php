<?php
/**
 * Traveler search: airport + drop-off + date and time + passengers → vehicles with prices.
 *
 * Pricing rule (requirements): a hand-placed hotel wins; otherwise the zone shape that contains
 * the address; otherwise nothing to sell (we say so and show the nearest places we serve).
 * Providers can also draw zones of their own: where the address sits inside one, that provider is priced
 * by its own zone (the smallest one, if several), and by ours otherwise.
 * Only live providers with live services that serve the zone and have a price for the direction.
 * Every provider's offer is shown (two providers with a Minivan = two cards), with the provider's
 * name and stars (from 3 traveler reviews). Sorted by price, or by stars when the traveler asks.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Search {

	const DEFAULT_TIME = '12:00';
	const MIN_REVIEWS  = 3;

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/** Our airport from an id, an IATA code, or the text of the theme's "Pickup" box ("CUN · Cancún"). */
	public static function find_airport( $value ): ?array {
		global $wpdb;
		$value = trim( (string) $value );
		if ( '' === $value || 0 === strpos( $value, 'g:' ) ) {
			return null; // g:… is a Google airport we don't have yet (quote request)
		}
		if ( ctype_digit( $value ) ) {
			return ATC_Catalog::airport( (int) $value );
		}
		if ( preg_match_all( '/\b([A-Z]{3})\b/', strtoupper( $value ), $m ) ) {
			foreach ( $m[1] as $code ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'airports' ) . " WHERE iata = %s AND status = 'active'", $code ) );
				if ( $id ) {
					return ATC_Catalog::airport( $id );
				}
			}
		}
		$list = ATC_Catalog::search_airports( $value, 1 );
		return $list ? ATC_Catalog::airport( (int) $list[0]['id'] ) : null;
	}

	/** One of our hotels at this airport by its exact name (or "name, address"), as find_place() returns it; false if none. */
	public static function our_place( int $airport_id, string $to ) {
		global $wpdb;
		$name = trim( (string) strtok( $to, ',' ) );
		if ( '' === $name ) {
			return false;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT name, address, lat, lng, google_place_id FROM ' . self::t( 'places' ) . " WHERE airport_id = %d AND status = 'active' AND lat IS NOT NULL AND (name = %s OR name = %s) ORDER BY name = %s DESC LIMIT 1",
				$airport_id,
				trim( $to ),
				$name,
				trim( $to )
			),
			ARRAY_A
		);
		return $row ? array( 'name' => $row['name'], 'address' => (string) $row['address'], 'lat' => (float) $row['lat'], 'lng' => (float) $row['lng'], 'google_place_id' => (string) $row['google_place_id'] ) : false;
	}

	/** Read and clean a search from a query string (ours or the theme's older one). */
	public static function parse( array $in ): array {
		$s = static fn( $k ) => isset( $in[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $in[ $k ] ) ) : '';
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'date' ) ) ? $s( 'date' ) : '';
		$time = preg_match( '/^\d{1,2}:\d{2}$/', $s( 'time' ) ) ? $s( 'time' ) : '';
		$ret  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'return_date' ) ) ? $s( 'return_date' ) : '';
		$adults   = '' !== $s( 'adults' ) ? (int) $s( 'adults' ) : ( '' !== $s( 'pax' ) ? (int) $s( 'pax' ) : 2 );
		$children = (int) $s( 'children' );
		// to_airport: from a hotel or address to the airport (one way); the place stays in 'to'.
		$dir = 'to_airport' === $s( 'dir' ) || 'p2p' === $s( 'mode' ) ? 'to_airport' : 'from_airport'; // hotel to hotel: a one-way pickup ride too
		return array(
			'dir'         => $dir,
			'airport'     => $s( 'airport' ) ?: $s( 'pickup' ),
			'to'          => $s( 'to' ) ?: $s( 'dropoff' ),
			'lat'         => is_numeric( $s( 'lat' ) ) ? (float) $s( 'lat' ) : null,
			'lng'         => is_numeric( $s( 'lng' ) ) ? (float) $s( 'lng' ) : null,
			'pid'         => preg_replace( '/[^A-Za-z0-9_-]/', '', $s( 'pid' ) ),
			'date'        => $date,
			'time'        => $time,
			'trip'        => 'from_airport' === $dir && ( 'round_trip' === $s( 'trip' ) || '' !== $ret ) ? 'round_trip' : 'one_way',
			'return_date' => 'from_airport' === $dir ? $ret : '',
			'adults'      => max( 1, min( 60, $adults ) ),
			'children'    => max( 0, min( 40, $children ) ),
			'sort'        => 'rating' === $s( 'sort' ) ? 'rating' : 'price',
			// The results page this came from (Control → Searches follows it to checkout and payment).
			'sid'         => (int) $s( 'sid' ),
			// Several vehicles from one provider for a big group: "serviceId x count", comma separated.
			'combo'       => preg_replace( '/[^0-9x,]/', '', $s( 'combo' ) ),
			// Hotel to hotel (point to point): from 'to' (lat/lng) to 'b_to' (blat/blng), both served from the airport.
			'mode'        => 'p2p' === $s( 'mode' ) ? 'p2p' : '',
			'b_to'        => $s( 'b_to' ),
			'blat'        => is_numeric( $s( 'blat' ) ) ? (float) $s( 'blat' ) : null,
			'blng'        => is_numeric( $s( 'blng' ) ) ? (float) $s( 'blng' ) : null,
		);
	}

	/** The same search as a query string, for links between steps. */
	public static function query( array $q, array $extra = array() ): string {
		$keep = array_filter(
			array(
				'dir'         => 'to_airport' === ( $q['dir'] ?? '' ) ? 'to_airport' : '',
				'airport'     => $q['airport_code'] ?? $q['airport'],
				'to'          => $q['to'],
				'lat'         => null === $q['lat'] ? '' : $q['lat'],
				'lng'         => null === $q['lng'] ? '' : $q['lng'],
				'pid'         => $q['pid'],
				'date'        => $q['date'],
				'time'        => $q['time'],
				'trip'        => 'round_trip' === $q['trip'] ? 'round_trip' : '',
				'return_date' => $q['return_date'],
				'adults'      => $q['adults'],
				'children'    => $q['children'] ?: '',
				'sort'        => 'rating' === ( $q['sort'] ?? '' ) ? 'rating' : '',
				'sid'         => ! empty( $q['sid'] ) ? (int) $q['sid'] : '',
				'combo'       => (string) ( $q['combo'] ?? '' ),
				'mode'        => 'p2p' === ( $q['mode'] ?? '' ) ? 'p2p' : '',
				'b_to'        => 'p2p' === ( $q['mode'] ?? '' ) ? (string) ( $q['b_to'] ?? '' ) : '',
				'blat'        => 'p2p' === ( $q['mode'] ?? '' ) && null !== ( $q['blat'] ?? null ) ? $q['blat'] : '',
				'blng'        => 'p2p' === ( $q['mode'] ?? '' ) && null !== ( $q['blng'] ?? null ) ? $q['blng'] : '',
			),
			static fn( $v ) => '' !== $v && null !== $v
		);
		return http_build_query( $keep + $extra );
	}

	/** Pickup in the airport's local time → UTC "Y-m-d H:i:s", or null without a date. */
	public static function pickup_utc( array $q, array $airport ): ?string {
		if ( '' === $q['date'] ) {
			return null;
		}
		try {
			$d = new DateTime( $q['date'] . ' ' . ( $q['time'] ?: self::DEFAULT_TIME ), new DateTimeZone( $airport['timezone'] ?: 'UTC' ) );
			$d->setTimezone( new DateTimeZone( 'UTC' ) );
			return $d->format( 'Y-m-d H:i:s' );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/** Live offers for a zone and direction, before the passenger and notice checks. */
	private static function raw_offers( int $airport_id, int $zone_id, string $direction ): array {
		global $wpdb;
		// A round trip uses the round-trip price, or twice the one-way price when the provider set none (5 Dec 2026).
		$rt = 'round_trip' === $direction;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id service_id, s.party_id, s.max_passengers, s.max_bags, COALESCE(s.max_carry_ons, s.max_passengers) max_carry_ons, s.free_wait_minutes,
					COALESCE(s.min_notice_minutes, p.min_notice_minutes, 1440) min_notice, p.name provider, p.rating_avg, p.rating_count, v.id vehicle_type_id, v.slug, v.name, v.sort, '
					. ( $rt ? 'COALESCE(rt.retail_cents, 2 * pr.retail_cents) retail_cents, COALESCE(rt.provider_cents, 2 * pr.provider_cents) provider_cents' : 'pr.retail_cents, pr.provider_cents' ) . '
				FROM ' . self::t( 'services' ) . ' s
				JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' AND p.type = 'provider'
				JOIN " . self::t( 'service_zones' ) . ' sz ON sz.service_id = s.id AND sz.zone_id = %d
				' . ( $rt ? 'LEFT ' : '' ) . 'JOIN ' . self::t( 'prices' ) . ' pr ON pr.service_id = s.id AND pr.zone_id = %d AND pr.direction = %s AND pr.valid_from IS NULL'
				. ( $rt ? ' LEFT JOIN ' . self::t( 'prices' ) . " rt ON rt.service_id = s.id AND rt.zone_id = sz.zone_id AND rt.direction = 'round_trip' AND rt.valid_from IS NULL AND rt.retail_cents > 0" : '' ) . '
				JOIN ' . self::t( 'vehicle_types' ) . " v ON v.id = s.vehicle_type_id
				WHERE s.status = 'live' AND s.airport_id = %d AND " . ( $rt ? '(rt.retail_cents > 0 OR pr.retail_cents > 0)' : 'pr.retail_cents > 0' ) . '
				ORDER BY v.sort, retail_cents',
				$zone_id,
				$zone_id,
				$rt ? 'one_way' : $direction,
				$airport_id
			),
			ARRAY_A
		);
	}

	/**
	 * Zones that providers drew for themselves and that contain the point: party id => zone (id, name),
	 * the smallest one per provider. Live providers only.
	 */
	private static function own_zones_at( int $airport_id, float $lat, float $lng ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT z.id, z.name, z.polygon, z.party_id FROM ' . self::t( 'zones' ) . ' z
				JOIN ' . self::t( 'parties' ) . " p ON p.id = z.party_id AND p.status = 'live'
				WHERE z.airport_id = %d AND z.status = 'active' AND z.party_id IS NOT NULL",
				$airport_id
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $r ) {
			$poly = json_decode( (string) $r['polygon'], true );
			if ( ! is_array( $poly ) || ! ATC_Geo::point_in_polygon( $lat, $lng, $poly ) ) {
				continue;
			}
			$area = ATC_Geo::area_km2( $poly );
			$pid  = (int) $r['party_id'];
			if ( ! isset( $out[ $pid ] ) || $area < $out[ $pid ]['area'] ) {
				$out[ $pid ] = array( 'id' => (int) $r['id'], 'name' => $r['name'], 'area' => $area );
			}
		}
		return $out;
	}

	/** Offers at the address: providers' own zones first, then ours for everyone else. Each offer keeps its zone. */
	/**
	 * Every shared zone containing the address: the destination's zone first, then the others from the smallest.
	 * Zones overlap (one provider draws the city, another the whole region): each provider is priced by
	 * the first of these it prices, so nobody's prices disappear behind someone else's zone.
	 */
	private static function shared_zones_at( int $airport_id, float $lat, float $lng, int $main ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, polygon FROM ' . self::t( 'zones' ) . " WHERE airport_id = %d AND status = 'active' AND party_id IS NULL AND id <> %d", $airport_id, $main ), ARRAY_A );
		$more = array();
		foreach ( $rows as $z ) {
			$poly = json_decode( (string) $z['polygon'], true );
			if ( ! is_array( $poly ) || count( $poly ) < 3 || ! ATC_Geo::point_in_polygon( $lat, $lng, $poly ) ) {
				continue;
			}
			$la = array_column( $poly, 0 );
			$ln = array_column( $poly, 1 );
			$more[ (int) $z['id'] ] = ( max( $la ) - min( $la ) ) * ( max( $ln ) - min( $ln ) );
		}
		asort( $more );
		return array_merge( array( $main ), array_keys( $more ) );
	}

	private static function offers_at( int $airport_id, array $shared_zones, array $own, string $direction ): array {
		$out  = array();
		$seen = array();
		foreach ( $own as $pid => $z ) {
			foreach ( self::raw_offers( $airport_id, (int) $z['id'], $direction ) as $o ) {
				if ( (int) $o['party_id'] === (int) $pid ) {
					$o['zone_id']                    = (int) $z['id'];
					$out[]                           = $o;
					$seen[ (int) $o['service_id'] ] = true;
				}
			}
		}
		foreach ( $shared_zones as $shared_zone ) {
			foreach ( self::raw_offers( $airport_id, (int) $shared_zone, $direction ) as $o ) {
				// A provider with its own zone here prices this address by that zone only.
				if ( ! isset( $seen[ (int) $o['service_id'] ] ) && ! isset( $own[ (int) $o['party_id'] ] ) ) {
					$o['zone_id']                    = (int) $shared_zone;
					$out[]                           = $o;
					$seen[ (int) $o['service_id'] ] = true;
				}
			}
		}
		usort( $out, static fn( $a, $b ) => (int) $a['sort'] <=> (int) $b['sort'] ?: (int) $a['retail_cents'] <=> (int) $b['retail_cents'] );
		return $out;
	}

	/** Zone polygon center, for "nearest places we serve". */
	private static function center( array $poly ): ?array {
		if ( ! $poly ) {
			return null;
		}
		$lat = 0;
		$lng = 0;
		foreach ( $poly as $p ) {
			$lat += (float) $p[0];
			$lng += (float) $p[1];
		}
		return array( $lat / count( $poly ), $lng / count( $poly ) );
	}

	/** Up to three zones of the airport that have prices, nearest to the address first. */
	private static function nearest_served( array $airport, ?float $lat, ?float $lng, string $direction ): array {
		$out = array();
		foreach ( ATC_Catalog::zones( (int) $airport['id'] ) as $z ) {
			$offers = self::raw_offers( (int) $airport['id'], (int) $z['id'], $direction );
			if ( ! $offers ) {
				continue;
			}
			$c     = self::center( $z['polygon'] );
			$out[] = array(
				'zone_id' => (int) $z['id'],
				'name'    => $z['name'],
				'from'    => min( array_map( static fn( $o ) => (int) $o['retail_cents'], $offers ) ),
				'km'      => ( $c && null !== $lat ) ? round( ATC_Geo::km( $lat, $lng, $c[0], $c[1] ) ) : null,
				'lat'     => $c ? $c[0] : null,
				'lng'     => $c ? $c[1] : null,
			);
		}
		usort( $out, static fn( $a, $b ) => ( $a['km'] ?? 9999 ) <=> ( $b['km'] ?? 9999 ) );
		return array_slice( $out, 0, 3 );
	}

	/**
	 * Run a parsed search. Returns: ok, airport, destination, pickup (local + utc), offers,
	 * and when nothing can be sold a reason (no_airport | no_destination | coverage | notice | party | none).
	 */
	const MAX_UNITS = 8; // most vehicles in one group booking

	/**
	 * Vehicle combinations for a group too big for one vehicle (Noel, 30 Nov 2026): only from one provider,
	 * one or two vehicle categories, at most MAX_UNITS vehicles, enough seats for everyone. Each provider's
	 * cheapest ways, then the 3 cheapest overall (fewer vehicles first on a tie). The combination the
	 * traveler already picked ($want) is always kept, so checkout finds it again.
	 */
	public static function combos( array $pool, int $pax, string $want = '' ): array {
		$by = array();
		foreach ( $pool as $o ) {
			$k = $o['party_id'] . ':' . $o['vehicle_type_id'];
			if ( ! isset( $by[ $o['party_id'] ][ $k ] ) || $o['retail'] < $by[ $o['party_id'] ][ $k ]['retail'] ) {
				$by[ $o['party_id'] ][ $k ] = $o;
			}
		}
		$all = array();
		foreach ( $by as $types ) {
			$types = array_values( $types );
			$n     = count( $types );
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = $i; $j < $n; $j++ ) {
					$a = $types[ $i ];
					$b = $types[ $j ];
					for ( $x = 1; $x <= self::MAX_UNITS; $x++ ) {
						for ( $y = $i === $j ? 0 : 1; $x + $y <= self::MAX_UNITS && ( $i !== $j || 0 === $y ); $y++ ) {
							$seats = $x * $a['max_passengers'] + $y * $b['max_passengers'];
							if ( $x + $y < 2 || $seats < $pax ) {
								continue;
							}
							$parts = array( array( $a, $x ) );
							if ( $y ) {
								$parts[] = array( $b, $y );
							}
							$all[] = self::combo_offer( $parts );
							break; // more of $b only costs more
						}
					}
				}
			}
		}
		// Real providers before estimated prices, as with single vehicles.
		if ( array_filter( $all, static fn( $o ) => ! $o['estimate'] ) ) {
			$all = array_values( array_filter( $all, static fn( $o ) => ! $o['estimate'] ) );
		}
		usort( $all, static fn( $p, $q ) => $p['retail'] <=> $q['retail'] ?: $p['units_total'] <=> $q['units_total'] );
		$out  = array();
		$seen = array();
		foreach ( $all as $o ) {
			if ( isset( $seen[ $o['combo'] ] ) ) {
				continue;
			}
			$seen[ $o['combo'] ] = true;
			if ( count( $out ) < 3 || $o['combo'] === $want ) {
				$out[] = $o;
			}
		}
		return $out;
	}

	/** One combination as an offer card: "3 × Minibus", or "2 × Minibus + 1 × Minivan". */
	private static function combo_offer( array $parts ): array {
		$first = $parts[0][0];
		$o     = $first;
		$names = array();
		$codes = array();
		$units = array();
		$o['retail']         = 0;
		$o['max_passengers'] = 0;
		$o['max_bags']       = 0;
		$o['max_carry_ons']  = 0;
		$total               = 0;
		foreach ( $parts as [ $p, $qty ] ) {
			$names[]               = $qty . ' × ' . $p['name'];
			$codes[]               = $p['service_id'] . 'x' . $qty;
			$o['retail']          += $qty * $p['retail'];
			$o['max_passengers']  += $qty * $p['max_passengers'];
			$o['max_bags']        += $qty * $p['max_bags'];
			$o['max_carry_ons']   += $qty * (int) ( $p['max_carry_ons'] ?? $p['max_passengers'] );
			$total                += $qty;
			$units[]               = array( 'service_id' => $p['service_id'], 'vehicle_type_id' => $p['vehicle_type_id'], 'name' => $p['name'], 'slug' => $p['slug'], 'qty' => $qty, 'retail' => $p['retail'], 'zone_id' => $p['zone_id'] );
		}
		$o['name']        = implode( ' + ', $names );
		$o['combo']       = implode( ',', $codes );
		$o['units']       = $units;
		$o['units_total'] = $total;
		return $o;
	}

	public static function run( array $q ): array {
		if ( 'p2p' === ( $q['mode'] ?? '' ) ) {
			return ATC_P2P::as_search( $q );
		}
		$airport = self::find_airport( $q['airport'] );
		$res     = array( 'query' => $q, 'airport' => null, 'destination' => null, 'offers' => array(), 'reason' => null );
		if ( ! $airport ) {
			$res['reason'] = 'no_airport';
			return $res;
		}
		$res['airport']        = array(
			'id'       => (int) $airport['id'],
			'iata'     => $airport['iata'],
			'name'     => $airport['name'],
			'label'    => ATC_Catalog::airport_label( $airport ),
			'city'     => $airport['city'],
			'country'  => $airport['country'],
			'lat'      => null === $airport['lat'] ? null : (float) $airport['lat'],
			'lng'      => null === $airport['lng'] ? null : (float) $airport['lng'],
			'timezone' => $airport['timezone'],
		);
		$res['query']['airport_code'] = $airport['iata'] ?: (string) $airport['id'];

		// Where to: the place picked from Google, or the typed text looked up near the airport.
		$lat = $q['lat'];
		$lng = $q['lng'];
		$pid = $q['pid'];
		$to  = $q['to'];
		if ( ( null === $lat || null === $lng ) && '' !== $to && null !== $airport['lat'] ) {
			$key   = 'atc_dest_' . md5( $airport['id'] . '|' . strtolower( $to ) );
			$found = get_transient( $key );
			if ( false === $found ) {
				// A hotel we already know at this airport (the hotel links on our pages): its location, no Google call.
				$found = self::our_place( (int) $airport['id'], $to );
			}
			if ( false === $found ) {
				[ $found ] = ( ATC_Partner::rate_ok( 'search_place', 20 ) && ATC_Geo::lookup_budget_ok() ) ? ATC_Geo::find_place( $to . ', ' . $airport['city'], (float) $airport['lat'], (float) $airport['lng'] ) : array( null );
				set_transient( $key, $found ?: array(), DAY_IN_SECONDS );
			}
			if ( $found ) {
				$lat = (float) $found['lat'];
				$lng = (float) $found['lng'];
				$pid = (string) $found['google_place_id'];
				$to  = $found['name'] . ( $found['address'] && false === strpos( $found['address'], $found['name'] ) ? ', ' . $found['address'] : '' );
				$res['query']['lat'] = $lat;
				$res['query']['lng'] = $lng;
				$res['query']['pid'] = $pid;
				$res['query']['to']  = $to;
			}
		}
		if ( null === $lat || null === $lng ) {
			$res['reason'] = 'no_destination';
			return $res;
		}
		$at  = ATC_Catalog::zone_at( (int) $airport['id'], $lat, $lng, $pid );
		$own = self::own_zones_at( (int) $airport['id'], $lat, $lng );
		if ( ! $at['zone_id'] && $own ) {
			// Outside our zones but inside a provider's: name the place by that zone.
			$first        = reset( $own );
			$at['zone_id'] = null;
			$at['zone']    = $first['name'];
		}
		$res['destination'] = array( 'label' => $to, 'lat' => $lat, 'lng' => $lng, 'pid' => $pid, 'zone_id' => $at['zone_id'], 'zone' => $at['zone'] );

		$utc              = self::pickup_utc( $q, $airport );
		$res['pickup']    = array( 'utc' => $utc, 'date' => $q['date'], 'time' => $q['time'] );
		$direction        = 'round_trip' === $q['trip'] ? 'round_trip' : 'one_way';
		if ( ! $at['zone_id'] && ! $own ) {
			$res['reason']  = 'coverage';
			$res['nearest'] = self::nearest_served( $airport, $lat, $lng, $direction );
			return $res;
		}

		$pax       = (int) $q['adults'] + (int) $q['children'];
		$now       = time();
		$lead      = null === $utc ? null : ( strtotime( $utc . ' UTC' ) - $now ) / 60;
		$raw       = self::offers_at( (int) $airport['id'], $at['zone_id'] ? self::shared_zones_at( (int) $airport['id'], $lat, $lng, (int) $at['zone_id'] ) : array(), $own, $direction );
		$offers    = array();
		$blocked   = null === $utc ? array() : ATC_Blocks::covering( array_column( $raw, 'party_id' ), (string) $utc );
		$too_small = 0;
		$too_soon  = array();
		$n_blocked = 0;
		$largest   = 0;
		$pool      = array(); // every offer that could go, whatever its size: for groups bigger than one vehicle
		$rules     = class_exists( 'ATC_Surcharges' ) ? ATC_Surcharges::for_parties( array_column( $raw, 'party_id' ) ) : array();
		$local     = $rules ? ATC_Surcharges::local( $utc, (string) $airport['timezone'] ) : '';
		foreach ( $raw as $o ) {
			$largest = max( $largest, (int) $o['max_passengers'] );
			$small   = (int) $o['max_passengers'] < $pax;
			if ( $small ) {
				++$too_small;
			}
			// The provider blocked this time (days off, cars committed elsewhere).
			if ( $blocked && ATC_Blocks::is_blocked( $blocked, (int) $o['party_id'], (int) $o['vehicle_type_id'] ) ) {
				if ( ! $small ) {
					++$n_blocked;
				}
				continue;
			}
			if ( null !== $lead && $lead < (int) $o['min_notice'] ) {
				if ( ! $small ) {
					$too_soon[] = (int) $o['min_notice'];
				}
				continue;
			}
			$rated    = (int) $o['rating_count'] >= self::MIN_REVIEWS && null !== $o['rating_avg'];
			// Night, holiday or season rules of this provider: a higher price for this pickup.
			[ $sx ] = isset( $rules[ (int) $o['party_id'] ] ) ? ATC_Surcharges::extra( $rules[ (int) $o['party_id'] ], (int) $o['vehicle_type_id'], $local, (int) $o['retail_cents'], (int) ( $o['provider_cents'] ?? 0 ), 'round_trip' === $direction ) : array( 0 );
			$sl     = $sx ? ATC_Surcharges::extra( $rules[ (int) $o['party_id'] ], (int) $o['vehicle_type_id'], $local, (int) $o['retail_cents'], (int) ( $o['provider_cents'] ?? 0 ), 'round_trip' === $direction )[2] : array();
			$one      = array(
					'service_id'      => (int) $o['service_id'],
					'party_id'        => (int) $o['party_id'],
					'zone_id'         => (int) $o['zone_id'],
					'vehicle_type_id' => (int) $o['vehicle_type_id'],
					'provider'        => $o['provider'],
					'rating'          => $rated ? round( (float) $o['rating_avg'], 1 ) : null,
					'reviews'         => $rated ? (int) $o['rating_count'] : 0,
					'slug'            => $o['slug'],
					'name'            => $o['name'],
					'max_passengers'  => (int) $o['max_passengers'],
					'max_bags'        => (int) $o['max_bags'],
					'max_carry_ons'   => (int) ( $o['max_carry_ons'] ?? $o['max_passengers'] ),
					'free_wait'       => (int) $o['free_wait_minutes'],
					'retail'          => (int) $o['retail_cents'] + $sx,
					'surcharge'       => $sx ? array( 'cents' => $sx, 'labels' => $sl ) : null,
					'sort'            => (int) $o['sort'],
					'estimate'        => ATC_Estimates::is( (int) $o['party_id'] ),
			);
			$pool[] = $one;
			if ( ! $small ) {
				$offers[] = $one;
			}
		}
		// A group bigger than any single vehicle: two or more vehicles from the same provider, one booking.
		if ( ! $offers && $too_small && $pool ) {
			$offers = self::combos( $pool, $pax, (string) ( $q['combo'] ?? '' ) );
		}
		// Estimated prices (market + 25%) only where no real provider sells this trip.
		if ( array_filter( $offers, static fn( $o ) => ! $o['estimate'] ) ) {
			$offers = array_values( array_filter( $offers, static fn( $o ) => ! $o['estimate'] ) );
		}
		$by_rating = 'rating' === ( $q['sort'] ?? '' );
		usort(
			$offers,
			static function ( $a, $b ) use ( $by_rating ) {
				if ( $by_rating ) {
					$c = ( $b['rating'] ?? -1 ) <=> ( $a['rating'] ?? -1 ) ?: $b['reviews'] <=> $a['reviews'];
					if ( $c ) {
						return $c;
					}
				}
				return $a['retail'] <=> $b['retail'] ?: $a['sort'] <=> $b['sort'];
			}
		);
		$res['offers'] = $offers;
		$res['rated']  = (bool) array_filter( $offers, static fn( $o ) => null !== $o['rating'] );
		if ( ! $offers ) {
			if ( $too_soon ) {
				$res['reason']   = 'notice';
				$res['earliest'] = self::local( gmdate( 'Y-m-d H:i:s', $now + 60 * min( $too_soon ) + 600 ), $airport['timezone'] );
				$res['hours']    = (int) ceil( min( $too_soon ) / 60 );
			} elseif ( $too_small ) {
				$res['reason']  = 'party';
				$res['largest'] = $largest;
			} elseif ( $n_blocked ) {
				$res['reason'] = 'blocked';
			} else {
				$res['reason']  = 'none';
				$res['nearest'] = self::nearest_served( $airport, $lat, $lng, $direction );
			}
		}
		return $res;
	}

	/**
	 * Remember a search we could not sell, so our team sees the demand: an airport we don't have
	 * ('airport'), an address outside every zone ('address'), or a zone nobody has priced ('unpriced').
	 */
	public static function log_miss( string $kind, string $term, int $airport_id = 0, ?float $lat = null, ?float $lng = null ): void {
		global $wpdb;
		$term = mb_substr( trim( preg_replace( '/\s+/', ' ', $term ) ), 0, 190 );
		if ( mb_strlen( $term ) < 2 || ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) && preg_match( '/bot|crawl|spider|slurp|preview/i', (string) $_SERVER['HTTP_USER_AGENT'] ) ) ) { // phpcs:ignore
			return;
		}
		if ( ! ATC_Partner::rate_ok( 'demand', 30 ) ) {
			return;
		}
		$now  = current_time( 'mysql', true );
		$geo  = null === $lat || null === $lng ? 'NULL, NULL' : sprintf( '%.7F, %.7F', $lat, $lng );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . self::t( 'demand' ) . " (kind, airport_id, term, lat, lng, hits, first_at, last_at, status) VALUES (%s, %d, %s, {$geo}, 1, %s, %s, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_at = VALUES(last_at), status = IF(status = %s, status, %s)",
				$kind,
				$airport_id,
				$term,
				$now,
				$now,
				'open',
				'ignored',
				'open'
			)
		); // phpcs:ignore
	}

	public static function local( string $utc, string $tz, string $fmt = 'D j M, H:i' ): string {
		try {
			$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
			return $d->format( $fmt );
		} catch ( Exception $e ) {
			return $utc;
		}
	}
}
