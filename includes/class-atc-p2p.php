<?php
/**
 * Point to point (travelers see "Private transfer"; the form says "Transfers between hotels"): rides between
 * two places served from the same airport, with no airport in the trip. First version, agreed 29 Nov 2026:
 *
 * - Only providers who turned point to point on, and who price both places from their airport.
 * - No new price list: the price comes from the provider's own one-way airport prices.
 *     price = the farther place's airport price
 *           + USD 1.20 per extra km, scaled by vehicle (this vehicle's price ÷ the provider's cheapest vehicle there)
 *     extra km = (airport → A) + (A → B) + (B → airport) − 2 × (airport → farther place), minus the first 10 km.
 *     Both places in the same zone = that zone's airport price.
 *   Distances are straight lines × 1.3 (road factor); good enough for zones, no Google call.
 * - What the provider gets keeps the same share as in the farther zone's price.
 * - Places outside every zone: no price (a quote request instead).
 *
 * Bookable since 0.83.0 (4 Dec 2026): the offers go through the normal checkout (as_search) with one ride A → B.
 * Switch: Control setting "on for all live providers" (atc_p2p_all) plus each provider's own choice (Control or portal).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_P2P {

	const OPTION = 'atc_p2p_parties'; // party_id => 1
	const ROAD   = 1.3;

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	const RULES = 'atc_p2p_rules';

	/** Formula inputs, editable in Control → Point to point. */
	public static function rules(): array {
		$saved = (array) get_option( self::RULES, array() );
		return (array) apply_filters(
			'atc_p2p_rules',
			array(
				'per_km_cents' => (int) ( $saved['per_km_cents'] ?? 120 ),
				'free_km'      => (float) ( $saved['free_km'] ?? 10 ),
				'round_to'     => (int) ( $saved['round_to'] ?? 100 ), // whole dollars
			)
		);
	}

	public static function save_rules( array $in ) {
		$per  = (int) round( (float) ( $in['per_km'] ?? 1.2 ) * 100 );
		$free = (float) ( $in['free_km'] ?? 10 );
		if ( $per < 0 || $per > 2000 || $free < 0 || $free > 200 ) {
			return new WP_Error( 'atc_p2p', 'Per km must be between 0 and 20 USD, free km between 0 and 200.', array( 'status' => 400 ) );
		}
		update_option( self::RULES, array( 'per_km_cents' => $per, 'free_km' => $free, 'round_to' => 100 ), false );
		ATC_Install::log( 'settings', 0, 'p2p_rules', array( 'per_km_cents' => $per, 'free_km' => $free ) );
		return array( 'rules' => self::rules() );
	}

	/** Control setting: hotel to hotel is on for every live provider unless the provider switched it off. */
	const ALL = 'atc_p2p_all';

	public static function all_on(): bool {
		return (bool) get_option( self::ALL, false );
	}

	public static function set_all( bool $on ): array {
		update_option( self::ALL, $on ? 1 : 0, false );
		ATC_Install::log( 'settings', 0, $on ? 'p2p_all_on' : 'p2p_all_off', array() );
		return array( 'ok' => true, 'all' => $on );
	}

	/** Control → Point to point: the setting and how many providers chose on or off themselves. */
	public static function counts(): array {
		$all = (array) get_option( self::OPTION, array() );
		return array( 'all' => self::all_on(), 'on' => count( array_filter( $all ) ), 'off' => count( $all ) - count( array_filter( $all ) ) );
	}

	/** A provider's own choice (1 on, 0 off) wins; with no choice, the Control setting decides. */
	public static function on( int $party_id ): bool {
		$all = (array) get_option( self::OPTION, array() );
		return array_key_exists( $party_id, $all ) ? ! empty( $all[ $party_id ] ) : self::all_on();
	}

	/** null when the provider never chose (follows the Control setting). */
	public static function choice( int $party_id ): ?bool {
		$all = (array) get_option( self::OPTION, array() );
		return array_key_exists( $party_id, $all ) ? ! empty( $all[ $party_id ] ) : null;
	}

	public static function set( int $party_id, bool $on ) {
		if ( ! ATC_Catalog::party( $party_id ) ) {
			return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
		}
		$all              = (array) get_option( self::OPTION, array() );
		$all[ $party_id ] = $on ? 1 : 0; // an explicit choice, kept even when the Control setting changes
		update_option( self::OPTION, $all, false );
		ATC_Install::log( 'party', $party_id, $on ? 'p2p_on' : 'p2p_off', array() );
		return array( 'ok' => true, 'on' => $on );
	}

	private static function road( float $a, float $b, float $c, float $d ): float {
		return ATC_Geo::km( $a, $b, $c, $d ) * self::ROAD;
	}

	/**
	 * Zones of the airport that contain the point, smallest first: [zone_id => area]. Shared zones, plus
	 * every provider's own zones (each provider only uses its own and the shared ones).
	 */
	private static function zones_at( array $zones, float $lat, float $lng ): array {
		$out = array();
		foreach ( $zones as $z ) {
			if ( count( (array) $z['polygon'] ) >= 3 && ATC_Geo::point_in_polygon( $lat, $lng, $z['polygon'] ) ) {
				$out[ (int) $z['id'] ] = array( 'area' => ATC_Geo::area_km2( $z['polygon'] ), 'party_id' => $z['party_id'], 'name' => $z['provider_name'] ?: $z['name'] );
			}
		}
		uasort( $out, static fn( $x, $y ) => $x['area'] <=> $y['area'] );
		return $out;
	}

	/** Every zone of the airport, shared and providers' own. */
	private static function all_zones( int $airport_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, party_id, name, provider_name, polygon FROM ' . self::t( 'zones' ) . " WHERE airport_id = %d AND status = 'active'", $airport_id ), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['polygon']  = json_decode( (string) $r['polygon'], true ) ?: array();
			$r['party_id'] = null === $r['party_id'] ? null : (int) $r['party_id'];
		}
		return $rows;
	}

	/**
	 * Offers for a ride from A to B served from an airport.
	 *
	 * @param array $q airport (id or IATA), alat, alng, blat, blng, pax, include_off (Control: providers not switched on too).
	 */
	public static function quote( array $q ): array {
		global $wpdb;
		$airport = ATC_Search::find_airport( $q['airport'] ?? '' );
		if ( ! $airport ) {
			return array( 'reason' => 'no_airport', 'offers' => array() );
		}
		foreach ( array( 'alat', 'alng', 'blat', 'blng' ) as $k ) {
			if ( ! isset( $q[ $k ] ) || ! is_numeric( $q[ $k ] ) ) {
				return array( 'reason' => 'no_places', 'offers' => array() );
			}
		}
		$alat = (float) $q['alat'];
		$alng = (float) $q['alng'];
		$blat = (float) $q['blat'];
		$blng = (float) $q['blng'];
		$pax  = max( 1, (int) ( $q['pax'] ?? 1 ) );
		$off  = ! empty( $q['include_off'] );
		$r    = self::rules();

		$zones = self::all_zones( (int) $airport['id'] );
		$za    = self::zones_at( $zones, $alat, $alng );
		$zb    = self::zones_at( $zones, $blat, $blng );
		$base  = array(
			'airport' => array( 'id' => (int) $airport['id'], 'iata' => $airport['iata'], 'name' => $airport['name'] ),
			'a_zones' => array_values( array_map( static fn( $z ) => $z['name'], $za ) ),
			'b_zones' => array_values( array_map( static fn( $z ) => $z['name'], $zb ) ),
			'rules'   => $r,
		);
		if ( ! $za || ! $zb ) {
			return $base + array( 'reason' => 'outside', 'offers' => array() );
		}
		$lat = (float) $airport['lat'];
		$lng = (float) $airport['lng'];
		$dA  = self::road( $lat, $lng, $alat, $alng );
		$dB  = self::road( $lat, $lng, $blat, $blng );
		$dAB = self::road( $alat, $alng, $blat, $blng );
		$far = $dA >= $dB ? 'a' : 'b';
		$dF  = max( $dA, $dB );
		$loop = $dA + $dAB + $dB;
		$extra_raw = max( 0, $loop - 2 * $dF );
		$extra     = max( 0, $extra_raw - (float) $r['free_km'] );
		$base['km'] = array( 'airport_a' => round( $dA, 1 ), 'airport_b' => round( $dB, 1 ), 'a_b' => round( $dAB, 1 ), 'loop' => round( $loop, 1 ), 'extra' => round( $extra_raw, 1 ), 'charged' => round( $extra, 1 ) );

		// One-way prices of every live service at the airport in the zones touching A or B.
		$ids = array_unique( array_merge( array_keys( $za ), array_keys( $zb ) ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id service_id, s.party_id, s.max_passengers, s.max_bags, COALESCE(s.min_notice_minutes, p.min_notice_minutes, 1440) min_notice_minutes, p.name provider, v.id vehicle_type_id, v.name vehicle, v.slug, v.sort, pr.zone_id, pr.retail_cents, pr.provider_cents
				FROM ' . self::t( 'services' ) . ' s
				JOIN ' . self::t( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live' AND p.type = 'provider'
				JOIN " . self::t( 'service_zones' ) . ' sz ON sz.service_id = s.id
				JOIN ' . self::t( 'prices' ) . " pr ON pr.service_id = s.id AND pr.zone_id = sz.zone_id AND pr.direction = 'one_way' AND pr.valid_from IS NULL
				JOIN " . self::t( 'vehicle_types' ) . " v ON v.id = s.vehicle_type_id
				WHERE s.status = 'live' AND s.airport_id = %d AND pr.retail_cents > 0 AND sz.zone_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')',
				(int) $airport['id']
			),
			ARRAY_A
		);
		$by = array(); // service_id => [ info, prices by zone ]
		foreach ( $rows as $x ) {
			$sid = (int) $x['service_id'];
			if ( ! isset( $by[ $sid ] ) ) {
				$by[ $sid ] = array( 'info' => $x, 'z' => array() );
			}
			$by[ $sid ]['z'][ (int) $x['zone_id'] ] = array( (int) $x['retail_cents'], (int) $x['provider_cents'] );
		}
		// The zone a provider prices a point by: its own smallest zone there, else the smallest shared zone it prices.
		$pick = static function ( array $zs, array $prices, int $pid ): ?int {
			foreach ( $zs as $zid => $z ) {
				if ( $z['party_id'] === $pid && isset( $prices[ $zid ] ) ) {
					return $zid;
				}
			}
			$has_own = (bool) array_filter( $zs, static fn( $z ) => $z['party_id'] === $pid );
			if ( $has_own ) {
				return null;
			}
			foreach ( $zs as $zid => $z ) {
				if ( null === $z['party_id'] && isset( $prices[ $zid ] ) ) {
					return $zid;
				}
			}
			return null;
		};

		$cands = array();
		$skipped_off = 0;
		foreach ( $by as $sid => $s ) {
			$pid = (int) $s['info']['party_id'];
			$a   = $pick( $za, $s['z'], $pid );
			$b   = $pick( $zb, $s['z'], $pid );
			if ( ! $a || ! $b ) {
				continue;
			}
			$is_on = self::on( $pid );
			if ( ! $is_on && ! $off ) {
				++$skipped_off;
				continue;
			}
			$fz = 'a' === $far ? $a : $b;
			$cands[] = array( 'sid' => $sid, 'pid' => $pid, 'a' => $a, 'b' => $b, 'fz' => $fz, 'on' => $is_on, 'info' => $s['info'], 'far' => $s['z'][ $fz ] );
		}
		// Vehicle scale: this vehicle's far-zone price over the provider's cheapest vehicle there.
		$cheapest = array();
		foreach ( $cands as $c ) {
			$k              = $c['pid'] . '|' . $c['fz'];
			$cheapest[ $k ] = min( $cheapest[ $k ] ?? PHP_INT_MAX, $c['far'][0] );
		}
		$offers = array();
		foreach ( $cands as $c ) {
			[ $fr, $fp ] = $c['far'];
			$same  = $c['a'] === $c['b'];
			$scale = $fr / max( 1, $cheapest[ $c['pid'] . '|' . $c['fz'] ] );
			$add   = $same ? 0 : (int) round( $extra * (int) $r['per_km_cents'] * $scale );
			$retail = $fr + $add;
			$round  = max( 1, (int) $r['round_to'] );
			$retail = (int) ( ceil( $retail / $round ) * $round );
			$prov   = (int) round( $retail * ( $fr ? $fp / $fr : 0 ) );
			$offers[] = array(
				'service_id'     => $c['sid'],
				'party_id'       => $c['pid'],
				'vehicle_type_id' => (int) $c['info']['vehicle_type_id'],
				'slug'           => (string) $c['info']['slug'],
				'max_bags'       => (int) $c['info']['max_bags'],
				'min_notice'     => null === $c['info']['min_notice_minutes'] ? 1440 : (int) $c['info']['min_notice_minutes'],
				'zone_id'        => (int) $c['fz'],
				'provider'       => $c['info']['provider'],
				'vehicle'        => $c['info']['vehicle'],
				'vehicle_sort'   => (int) $c['info']['sort'],
				'max_passengers' => (int) $c['info']['max_passengers'],
				'fits'           => (int) $c['info']['max_passengers'] >= $pax,
				'switched_on'    => $c['on'],
				'zone_a'         => $za[ $c['a'] ]['name'],
				'zone_b'         => $zb[ $c['b'] ]['name'],
				'same_zone'      => $same,
				'far_zone'       => ( 'a' === $far ? $za : $zb )[ $c['fz'] ]['name'],
				'far_retail'     => $fr,
				'extra_cents'    => $add,
				'scale'          => round( $scale, 2 ),
				'retail'         => $retail,
				'provider_cents' => $prov,
			);
		}
		usort( $offers, static fn( $x, $y ) => $x['vehicle_sort'] <=> $y['vehicle_sort'] ?: $x['retail'] <=> $y['retail'] );
		return $base + array(
			'reason'      => $offers ? null : ( $skipped_off ? 'not_switched_on' : 'no_provider' ),
			'skipped_off' => $skipped_off,
			'offers'      => $offers,
		);
	}

	/**
	 * Hotel to hotel in the shape of ATC_Search::run(), so the normal checkout, payment, emails and portal work:
	 * the "destination" is the drop-off (B), the pickup (A) stays in query.to. Offers: providers switched on,
	 * vehicles that fit, the minimum notice respected.
	 */
	public static function as_search( array $q ): array {
		$airport = ATC_Search::find_airport( $q['airport'] );
		$res     = array( 'query' => $q, 'airport' => null, 'destination' => null, 'offers' => array(), 'reason' => null, 'p2p' => true );
		if ( ! $airport ) {
			$res['reason'] = 'no_airport';
			return $res;
		}
		$res['airport'] = array(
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
		if ( null === $q['lat'] || null === $q['blat'] ) {
			$res['reason'] = 'no_destination';
			return $res;
		}
		$utc           = ATC_Search::pickup_utc( $q, $airport );
		$res['pickup'] = array( 'utc' => $utc, 'date' => $q['date'], 'time' => $q['time'] );
		$pax           = (int) $q['adults'] + (int) $q['children'];
		$got           = self::quote( array( 'airport' => (int) $airport['id'], 'alat' => $q['lat'], 'alng' => $q['lng'], 'blat' => $q['blat'], 'blng' => $q['blng'], 'pax' => $pax ) );
		$res['destination'] = array( 'label' => (string) $q['b_to'], 'lat' => (float) $q['blat'], 'lng' => (float) $q['blng'], 'pid' => '', 'zone_id' => null, 'zone' => (string) ( $got['b_zones'][0] ?? '' ) );
		$res['from']        = array( 'label' => (string) $q['to'], 'lat' => (float) $q['lat'], 'lng' => (float) $q['lng'], 'zone' => (string) ( $got['a_zones'][0] ?? '' ) );
		$lead               = null === $utc ? null : ( strtotime( $utc . ' UTC' ) - time() ) / 60;
		$blocked            = null === $utc ? array() : ATC_Blocks::covering( array_column( (array) $got['offers'], 'party_id' ), (string) $utc );
		foreach ( (array) $got['offers'] as $o ) {
			if ( ! $o['fits'] || ( null !== $lead && $lead < $o['min_notice'] ) ) {
				continue;
			}
			if ( $blocked && ATC_Blocks::is_blocked( $blocked, (int) $o['party_id'], (int) $o['vehicle_type_id'] ) ) {
				continue;
			}
			$res['offers'][] = $o + array( 'name' => $o['vehicle'], 'units' => null );
		}
		usort( $res['offers'], static fn( $x, $y ) => $x['vehicle_sort'] <=> $y['vehicle_sort'] ?: $x['retail'] <=> $y['retail'] );
		if ( ! $res['offers'] ) {
			$res['reason'] = $got['reason'] ?: 'none';
		}
		return $res;
	}

	/** Control → Point to point: the airport's shared zones (with centers) and its providers with their switch. */
	public static function setup( string $code ) {
		global $wpdb;
		$airport = ATC_Search::find_airport( $code );
		if ( ! $airport ) {
			return new WP_Error( 'atc_not_found', 'Airport not found.', array( 'status' => 404 ) );
		}
		$airport_id = (int) $airport['id'];
		$zones = array();
		foreach ( ATC_Catalog::zones( $airport_id ) as $z ) {
			$poly = (array) $z['polygon'];
			if ( count( $poly ) < 3 ) {
				continue;
			}
			$lat = array_sum( array_column( $poly, 0 ) ) / count( $poly );
			$lng = array_sum( array_column( $poly, 1 ) ) / count( $poly );
			$zones[] = array( 'id' => (int) $z['id'], 'name' => $z['provider_name'] ?: $z['name'], 'lat' => round( $lat, 6 ), 'lng' => round( $lng, 6 ) );
		}
		$parties = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT p.id, p.name FROM ' . self::t( 'parties' ) . ' p JOIN ' . self::t( 'services' ) . " s ON s.party_id = p.id AND s.status = 'live' WHERE p.type = 'provider' AND p.status = 'live' AND s.airport_id = %d ORDER BY p.name", $airport_id ), ARRAY_A );
		return array(
			'airport'   => array( 'id' => $airport_id, 'iata' => $airport['iata'], 'name' => $airport['name'] ),
			'zones'     => $zones,
			'providers' => array_map( static fn( $p ) => array( 'id' => (int) $p['id'], 'name' => $p['name'], 'on' => self::on( (int) $p['id'] ), 'choice' => self::choice( (int) $p['id'] ) ), $parties ),
			'rules'     => self::rules(),
			'all'       => self::all_on(),
		);
	}
}
