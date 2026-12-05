<?php
/**
 * Price editor and price-list upload, shared by the provider portal and the control panel.
 *
 * Grid: one airport, zones as rows, vehicle categories as columns, one way and round trip.
 * The provider types either the Suggested retail price or the Amount they get paid; the other follows
 * from the commission (retail is rounded up to whole dollars so the provider never gets less than typed).
 *
 * Upload: their spreadsheet is read in the browser and sent as rows of text. We match their vehicle
 * names to our categories and their place names to our zones (their earlier names first, then our zone
 * names, then Google: a place inside one of our zone shapes takes that zone). A place outside every zone
 * becomes a proposed zone our team approves; its prices are saved and wait ("zone pending").
 * Their names are remembered as aliases; travelers only ever see our zone names.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Prices {

	/**
	 * The live price of one service for one zone and direction. A round trip with no round-trip price falls back
	 * to twice the one-way price (Noel, 5 Dec 2026): providers who only priced one way still sell round trips.
	 * Returns [retail_cents, provider_cents] or null.
	 */
	public static function lookup( int $service_id, int $zone_id, string $direction ): ?array {
		global $wpdb;
		$t   = ATC_Schema::table( 'prices' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT retail_cents, provider_cents FROM {$t} WHERE service_id = %d AND zone_id = %d AND direction = %s AND valid_from IS NULL", $service_id, $zone_id, $direction ), ARRAY_A ); // phpcs:ignore
		if ( $row && (int) $row['retail_cents'] > 0 ) {
			return array( 'retail_cents' => (int) $row['retail_cents'], 'provider_cents' => (int) $row['provider_cents'] );
		}
		if ( 'round_trip' !== $direction ) {
			return null;
		}
		$ow = $wpdb->get_row( $wpdb->prepare( "SELECT retail_cents, provider_cents FROM {$t} WHERE service_id = %d AND zone_id = %d AND direction = 'one_way' AND valid_from IS NULL", $service_id, $zone_id ), ARRAY_A ); // phpcs:ignore
		if ( ! $ow || (int) $ow['retail_cents'] <= 0 ) {
			return null;
		}
		return array( 'retail_cents' => 2 * (int) $ow['retail_cents'], 'provider_cents' => 2 * (int) $ow['provider_cents'] );
	}

	const MIN_CENTS    = 1000;    // under USD 10: flagged
	const MAX_CENTS    = 500000;  // over USD 5,000: flagged
	const HARD_MAX     = 5000000; // over USD 50,000: refused
	const GOOGLE_LIMIT = 40;      // lookups per upload
	const SHAPE_LIMIT  = 12;      // new zones shaped per upload (OpenStreetMap allows one request a second)

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function now(): string {
		return current_time( 'mysql', true );
	}

	/** True when our team raised the traveler price above the provider amount + standard commission. */
	public static function is_raised( int $retail_cents, int $provider_cents, int $commission_bp ): bool {
		return $retail_cents > ATC_Money::retail_from_provider( $provider_cents, $commission_bp );
	}

	public static function commission_bp( int $party_id ): int {
		$p = ATC_Catalog::party( $party_id );
		return ( $p && null !== $p['commission_bp'] ) ? (int) $p['commission_bp'] : (int) ATC_Settings::get( 'provider_commission_bp' );
	}

	/** Airports this provider sells or has prices at, plus its home airport. */
	public static function airports_for( int $party_id ): array {
		$ids = ATC_Partner::airport_ids( $party_id );
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			$a = ATC_Catalog::airport( $id );
			if ( $a ) {
				$out[] = array( 'id' => (int) $a['id'], 'label' => ATC_Catalog::airport_label( $a ), 'iata' => $a['iata'] );
			}
		}
		return $out;
	}

	/** Zones a provider may price at an airport: our active zones plus the ones they proposed. */
	private static function zone_rows( int $party_id, int $airport_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, COALESCE(NULLIF(provider_name, \'\'), name) AS name, name AS public_name, slug, sort, status, party_id, (polygon IS NOT NULL AND polygon <> \'\' AND polygon <> \'[]\') AS shaped FROM ' . self::t( 'zones' ) . "
				WHERE airport_id = %d AND ((status = 'active' AND (party_id IS NULL OR party_id = %d)) OR (status = 'proposed' AND source = %s)) ORDER BY party_id IS NOT NULL, sort, name",
				$airport_id,
				$party_id,
				'provider:' . $party_id
			),
			ARRAY_A
		);
		foreach ( $rows as &$r ) {
			$r['own']    = null !== $r['party_id'];
			unset( $r['party_id'] );
			$r['id']     = (int) $r['id'];
			$r['shaped'] = (bool) $r['shaped'];
		}
		return $rows;
	}

	/** Everything the price grid needs for one airport. */
	public static function grid( int $party_id, int $airport_id, bool $for_provider = false ): array {
		global $wpdb;
		$airport = ATC_Catalog::airport( $airport_id );
		if ( ! $airport ) {
			return array( 'airport' => null );
		}
		$services = $wpdb->get_results( $wpdb->prepare( 'SELECT id, vehicle_type_id, status FROM ' . self::t( 'services' ) . ' WHERE party_id = %d AND airport_id = %d', $party_id, $airport_id ), ARRAY_A );
		$by_svc   = array();
		$offered  = array();
		foreach ( $services as $s ) {
			$by_svc[ (int) $s['id'] ]                 = (int) $s['vehicle_type_id'];
			$offered[ (int) $s['vehicle_type_id'] ] = $s['status'];
		}
		$served = array();
		$cells  = array();
		if ( $by_svc ) {
			$in = implode( ',', array_map( 'intval', array_keys( $by_svc ) ) );
			foreach ( $wpdb->get_results( 'SELECT service_id, zone_id FROM ' . self::t( 'service_zones' ) . " WHERE service_id IN ({$in})", ARRAY_A ) as $sz ) { // phpcs:ignore
				$served[ (int) $sz['zone_id'] ] = true;
			}
			foreach ( $wpdb->get_results( 'SELECT service_id, zone_id, direction, retail_cents, provider_cents FROM ' . self::t( 'prices' ) . " WHERE valid_from IS NULL AND service_id IN ({$in})", ARRAY_A ) as $p ) { // phpcs:ignore
				$key                                = (int) $p['zone_id'] . ':' . $by_svc[ (int) $p['service_id'] ];
				$cells[ $key ][ $p['direction'] ] = array( 'retail' => (int) $p['retail_cents'], 'provider' => (int) $p['provider_cents'] );
				$served[ (int) $p['zone_id'] ]      = true;
			}
		}
		// Where we raised our margin, the provider never sees what travelers pay at this airport (Noel, 4 Dec 2026).
		$bp     = self::commission_bp( $party_id );
		$raised = false;
		foreach ( $cells as $dirs ) {
			foreach ( $dirs as $c ) {
				$raised = $raised || self::is_raised( $c['retail'], $c['provider'], $bp );
			}
		}
		if ( $for_provider && $raised ) {
			foreach ( $cells as $k => $dirs ) {
				foreach ( $dirs as $d => $c ) {
					$cells[ $k ][ $d ]['retail'] = null;
				}
			}
		}
		$zones = self::zone_rows( $party_id, $airport_id );
		foreach ( $zones as &$z ) {
			$z['served'] = isset( $served[ $z['id'] ] );
		}
		unset( $z );
		$types = ATC_Catalog::vehicle_types();
		foreach ( $types as &$t ) {
			$t['id']      = (int) $t['id'];
			$t['offered'] = $offered[ $t['id'] ] ?? null;
		}
		return array(
			'airport'       => array( 'id' => (int) $airport['id'], 'label' => ATC_Catalog::airport_label( $airport ), 'iata' => $airport['iata'] ),
			'airports'      => self::airports_for( $party_id ),
			'commission_bp' => $bp,
			'retail_hidden' => $for_provider && $raised,
			'raised'        => ! $for_provider && $raised,
			'zones'         => $zones,
			'vehicle_types' => $types,
			'cells'         => (object) $cells,
			'limits'        => array( 'min' => self::MIN_CENTS, 'max' => self::MAX_CENTS ),
		);
	}

	/** The service for (provider, airport, category), created when missing; live straight away for live providers. */
	private static function service_id( int $party_id, int $airport_id, int $type_id, bool $resume = false ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM ' . self::t( 'services' ) . ' WHERE party_id = %d AND airport_id = %d AND vehicle_type_id = %d', $party_id, $airport_id, $type_id ), ARRAY_A );
		$p   = ATC_Catalog::party( $party_id );
		if ( $row ) {
			// Uploading a price list for a category the provider had stopped selling means it sells it again.
			if ( $resume && 'paused' === $row['status'] ) {
				$wpdb->update( self::t( 'services' ), array( 'status' => ( $p && 'live' === $p['status'] ) ? 'live' : 'draft', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) );
				ATC_Install::log( 'service', (int) $row['id'], 'resumed_by_price_list', array( 'party_id' => $party_id ) );
			}
			return (int) $row['id'];
		}
		$res = ATC_Catalog::save_service(
			$party_id,
			array(
				'airport_id'         => $airport_id,
				'vehicle_type_id'    => $type_id,
				'status'             => ( $p && 'live' === $p['status'] ) ? 'live' : 'draft',
				'min_notice_minutes' => ( $p && null !== $p['min_notice_minutes'] ) ? (int) $p['min_notice_minutes'] : 1440,
			)
		);
		return is_wp_error( $res ) ? $res : (int) $res['id'];
	}

	/**
	 * Save price cells. Each cell: zone_id, vehicle_type_id, direction (one_way|round_trip) and either
	 * retail (cents), provider (cents) or clear=true.
	 *
	 * @return array|WP_Error {saved, cleared, flagged[]}
	 */
	public static function save( int $party_id, int $airport_id, array $cells, bool $resume = false, bool $staff = false ) {
		global $wpdb;
		if ( ! ATC_Catalog::airport( $airport_id ) ) {
			return new WP_Error( 'atc_airport', 'Unknown airport.', array( 'status' => 400 ) );
		}
		$bp      = self::commission_bp( $party_id );
		$zones   = array();
		foreach ( self::zone_rows( $party_id, $airport_id ) as $z ) {
			$zones[ $z['id'] ] = $z;
		}
		$types = array();
		foreach ( ATC_Catalog::vehicle_types() as $t ) {
			$types[ (int) $t['id'] ] = $t['name'];
		}
		$out = array( 'saved' => 0, 'cleared' => 0, 'flagged' => array() );
		$t   = self::t( 'prices' );
		$sz  = self::t( 'service_zones' );
		foreach ( array_slice( $cells, 0, 3000 ) as $c ) {
			$zid = (int) ( $c['zone_id'] ?? 0 );
			$vid = (int) ( $c['vehicle_type_id'] ?? 0 );
			$dir = 'round_trip' === ( $c['direction'] ?? '' ) ? 'round_trip' : 'one_way';
			if ( ! isset( $zones[ $zid ], $types[ $vid ] ) ) {
				continue;
			}
			$svc = self::service_id( $party_id, $airport_id, $vid, $resume );
			if ( is_wp_error( $svc ) ) {
				return $svc;
			}
			$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE service_id = %d AND zone_id = %d AND direction = %s AND valid_from IS NULL", $svc, $zid, $dir ) );
			if ( ! empty( $c['clear'] ) ) {
				if ( $existing ) {
					$wpdb->delete( $t, array( 'id' => $existing ) );
					++$out['cleared'];
				}
				continue;
			}
			$has_r = isset( $c['retail'] ) && '' !== $c['retail'] && null !== $c['retail'];
			$has_p = isset( $c['provider'] ) && '' !== $c['provider'] && null !== $c['provider'];
			if ( $staff && $has_r && $has_p ) {
				// Our team only: raise the traveler price and keep what the provider gets (our margin grows).
				// Never below the provider amount + commission.
				$provider = max( 0, (int) $c['provider'] );
				$floor    = ATC_Money::retail_from_provider( $provider, $bp );
				$retail   = max( 0, (int) $c['retail'] );
				if ( $retail < $floor ) {
					$out['flagged'][] = $zones[ $zid ]['name'] . ' · ' . $types[ $vid ] . ': traveler price raised to USD ' . number_format( $floor / 100, 2 ) . ', the lowest that keeps our commission.';
					$retail = $floor;
				}
			} elseif ( $has_r ) {
				$retail   = max( 0, (int) $c['retail'] );
				$provider = ATC_Money::provider_from_retail( $retail, $bp );
			} elseif ( $has_p ) {
				$provider = max( 0, (int) $c['provider'] );
				$retail   = ATC_Money::retail_from_provider( $provider, $bp );
			} else {
				continue;
			}
			if ( $retail <= 0 || $retail > self::HARD_MAX ) {
				$out['flagged'][] = $zones[ $zid ]['name'] . ' · ' . $types[ $vid ] . ': USD ' . number_format( $retail / 100, 2 ) . ' was not saved.';
				continue;
			}
			if ( $retail < self::MIN_CENTS || $retail > self::MAX_CENTS ) {
				$out['flagged'][] = $zones[ $zid ]['name'] . ' · ' . $types[ $vid ] . ': USD ' . number_format( $retail / 100, 2 ) . ' looks unusual. Check it is in US dollars.';
			}
			$data = array(
				'retail_cents'   => $retail,
				'provider_cents' => $provider,
				'currency'       => 'USD',
				'updated_by'     => get_current_user_id() ?: null,
				'updated_at'     => self::now(),
			);
			if ( $existing ) {
				$wpdb->update( $t, $data, array( 'id' => $existing ) );
			} else {
				$wpdb->insert( $t, $data + array( 'service_id' => $svc, 'zone_id' => $zid, 'direction' => $dir ) );
			}
			// A priced zone is a served zone.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$sz} (service_id, zone_id) VALUES (%d, %d)", $svc, $zid ) ); // phpcs:ignore
			++$out['saved'];
		}
		if ( $out['saved'] || $out['cleared'] ) {
			ATC_Install::log( 'party', $party_id, 'prices_saved', array( 'airport_id' => $airport_id, 'saved' => $out['saved'], 'cleared' => $out['cleared'] ) );
			ATC_Live_Prices::flush();
		}
		return $out;
	}

	/* ---------- Upload ---------- */

	private static function norm( string $s ): string {
		$s = remove_accents( mb_strtolower( trim( $s ) ) );
		$s = preg_replace( '/[^a-z0-9]+/', ' ', $s );
		return trim( preg_replace( '/\s+/', ' ', $s ) );
	}

	/** Words that say nothing about which place it is. */
	private static function core( string $s ): string {
		$s = ' ' . self::norm( $s ) . ' ';
		$s = preg_replace( '/ (area|zone|zona|region|district|the|de|del|la|el|centre|center|centro) /', ' ', $s );
		$s = preg_replace( '/ (area|zone|zona|region|district|the|de|del|la|el|centre|center|centro) /', ' ', $s );
		return trim( preg_replace( '/\s+/', ' ', $s ) );
	}

	/** Our category for their vehicle name, or null. */
	public static function match_vehicle( int $party_id, string $raw ): array {
		global $wpdb;
		$types = array();
		foreach ( ATC_Catalog::vehicle_types() as $t ) {
			$types[ $t['slug'] ] = (int) $t['id'];
		}
		$alias = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT target_id FROM ' . self::t( 'aliases' ) . " WHERE party_id = %d AND kind = 'vehicle' AND alias = %s", $party_id, mb_substr( trim( $raw ), 0, 190 ) ) );
		if ( $alias ) {
			return array( $alias, 'your earlier name' );
		}
		$n = self::norm( $raw );
		foreach ( ATC_Catalog::vehicle_types() as $t ) {
			if ( self::norm( $t['name'] ) === $n || self::norm( $t['slug'] ) === $n ) {
				return array( (int) $t['id'], 'same name' );
			}
		}
		$has = static fn( string $re ) => (bool) preg_match( '/\b(' . $re . ')\b/', $n );
		$slug = null;
		if ( $has( 'limo|limos|limousine|limousines|stretch|hummer' ) ) {
			// Limousines before SUVs and vans: "Limo Suburban" is the stretch Suburban, not an SUV.
			if ( $has( 'hummer|h2' ) ) {
				$slug = 'hummer-h2-stretch-limousine';
			} elseif ( $has( 'suburban|tahoe' ) ) {
				$slug = 'suburban-stretch-limousine';
			} elseif ( $has( 'escalade|cadillac' ) ) {
				$slug = 'escalade-stretch-limousine';
			} elseif ( $has( 'sprinter|van|party bus' ) ) {
				$slug = 'sprinter-limousine';
			} elseif ( $has( 'chrysler|300' ) ) {
				$slug = 'chrysler-300-stretch-limousine';
			} elseif ( $has( 'lincoln|town car' ) ) {
				$slug = 'lincoln-stretch-limousine';
			}
		} elseif ( $has( 'large coach|big coach|full size coach|50 seat|55 seat|56 seat' ) ) {
			$slug = 'large-coach';
		} elseif ( $has( 'midi coach|midicoach|midi bus|35 seat|33 seat' ) ) {
			$slug = 'midi-coach';
		} elseif ( $has( 'mini coach|minicoach|coaster|rosa|25 seat|24 seat' ) ) {
			$slug = 'mini-coach';
		} elseif ( $has( 'coach|autobus|bus 45|45 seat' ) ) {
			$slug = 'coach';
		} elseif ( $has( 'minibus|mini bus|sprinter|crafter|transit|hiace|urvan|h1|h 1|toyota hiace|van 10|van 12|van 14|14 seat|12 seat' ) ) {
			$slug = 'minibus';
		} elseif ( $has( 'minivan|mini van|van|mpv|sienna|odyssey|alphard|vito|v class|v class|caravan|carnival|staria' ) ) {
			$slug = 'minivan';
		} elseif ( $has( 'suv' ) || $has( 'suburban|tahoe|yukon|escalade|navigator|expedition|range rover|x5|gls|q7' ) ) {
			// Luxury SUV = the top class (Escalade, Navigator); Premium SUV = Suburban, Tahoe, Yukon class.
			if ( $has( 'luxury|lux|vip|escalade|navigator|range rover|gls|x7|black' ) ) {
				$slug = 'luxury-suv';
			} elseif ( $has( 'premium|suburban|tahoe|yukon|expedition|executive|exec' ) ) {
				$slug = 'premium-suv';
			} else {
				$slug = 'standard-suv';
			}
		} elseif ( $has( 'sedan|saloon|car|taxi|berline|auto|coche|camry|corolla|e class|s class|5 series|tesla' ) ) {
			$slug = $has( 'executive|exec|business|luxury|lux|vip|premium|first|e class|s class|5 series|7 series|mercedes|bmw|audi|lexus' ) ? 'executive-sedan' : 'standard-sedan';
		}
		return ( $slug && isset( $types[ $slug ] ) ) ? array( $types[ $slug ], 'looks like it' ) : array( null, null );
	}

	/** Our zone for their place name: their earlier name, any provider's name, our zone name, then Google. */
	private static function match_place( int $party_id, int $airport_id, string $raw, array $zones, int &$google_left ): array {
		global $wpdb;
		$alias = mb_substr( trim( $raw ), 0, 190 );
		$zt    = self::t( 'zones' );
		$id    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT a.target_id FROM ' . self::t( 'aliases' ) . " a JOIN {$zt} z ON z.id = a.target_id WHERE a.kind = 'zone' AND a.alias = %s AND z.airport_id = %d AND (z.status = 'active' OR z.source = %s) ORDER BY a.party_id = %d DESC LIMIT 1", $alias, $airport_id, 'provider:' . $party_id, $party_id ) );
		if ( $id ) {
			return array( 'zone_id' => $id, 'how' => 'known name' );
		}
		$n = self::norm( $raw );
		$c = self::core( $raw );
		foreach ( $zones as $z ) {
			if ( self::norm( $z['name'] ) === $n || $z['slug'] === sanitize_title( $raw ) ) {
				return array( 'zone_id' => $z['id'], 'how' => 'same name' );
			}
		}
		if ( '' !== $c ) {
			foreach ( $zones as $z ) {
				if ( self::core( $z['name'] ) === $c ) {
					return array( 'zone_id' => $z['id'], 'how' => 'same name' );
				}
			}
		}
		if ( $google_left <= 0 ) {
			return array( 'zone_id' => null, 'how' => 'not looked up' );
		}
		--$google_left;
		$airport = ATC_Catalog::airport( $airport_id );
		$key     = 'atc_pl_' . md5( $airport_id . '|' . $n );
		$found   = get_transient( $key );
		if ( false === $found ) {
			[ $found, $err ] = ATC_Geo::find_place( $raw . ', ' . $airport['city'], (float) $airport['lat'], (float) $airport['lng'] );
			if ( $err && 'Not found' !== $err ) {
				return array( 'zone_id' => null, 'how' => 'Google: ' . $err );
			}
			set_transient( $key, $found ?: array(), DAY_IN_SECONDS );
		}
		if ( empty( $found ) ) {
			return array( 'zone_id' => null, 'how' => 'not found on Google' );
		}
		$far = ATC_Geo::km( (float) $airport['lat'], (float) $airport['lng'], (float) $found['lat'], (float) $found['lng'] );
		$at  = ATC_Catalog::zone_at( $airport_id, (float) $found['lat'], (float) $found['lng'], (string) $found['google_place_id'] );
		if ( $at['zone_id'] ) {
			return array( 'zone_id' => (int) $at['zone_id'], 'how' => 'on the map, inside ' . $at['zone'], 'place' => $found, 'km' => round( $far ) );
		}
		return array( 'zone_id' => null, 'how' => 'on the map, outside our zones', 'place' => $found, 'km' => round( $far ) );
	}

	private static function amount( $v ): ?int {
		$s = trim( (string) $v );
		if ( '' === $s ) {
			return null;
		}
		$s = preg_replace( '/[^0-9.,]/', '', $s );
		if ( '' === $s ) {
			return null;
		}
		if ( false !== strpos( $s, ',' ) && false !== strpos( $s, '.' ) ) {
			$s = strrpos( $s, ',' ) > strrpos( $s, '.' ) ? str_replace( array( '.', ',' ), array( '', '.' ), $s ) : str_replace( ',', '', $s );
		} elseif ( false !== strpos( $s, ',' ) ) {
			$s = preg_match( '/,\d{3}$/', $s ) ? str_replace( ',', '', $s ) : str_replace( ',', '.', $s );
		}
		return is_numeric( $s ) ? (int) round( (float) $s * 100 ) : null;
	}

	private static function header_kind( string $h ): ?string {
		$n = self::norm( $h );
		if ( '' === $n ) {
			return null;
		}
		if ( preg_match( '/\b(round|roundtrip|rt|return|redondo|vuelta|aller retour|ar)\b/', $n ) ) {
			return 'round_trip';
		}
		if ( preg_match( '/\b(one way|oneway|ow|single|sencillo|ida|price|rate|precio|tarifa|prix|cost|amount|usd)\b/', $n ) ) {
			return 'one_way';
		}
		if ( preg_match( '/\b(vehicle|vehicles|vehiculo|vehicule|unit|type|category|categoria|service|servicio|fleet)\b/', $n ) ) {
			return 'vehicle';
		}
		if ( preg_match( '/\b(zone|zona|area|destination|destino|place|hotel|city|location|to|from|route|ruta|lugar)\b/', $n ) ) {
			return 'place';
		}
		return null;
	}

	/**
	 * A price list sent as a PDF or a photo: OpenAI reads the table and gives back its rows as text, in the
	 * same shape an Excel upload gives (first row = headers). The rows then go through preview() like any upload.
	 *
	 * @return array|WP_Error {rows, note}
	 */
	public static function extract( string $name, string $type, string $b64 ) {
		$key = defined( 'ATC_OPENAI_KEY' ) ? trim( (string) ATC_OPENAI_KEY ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'atc_extract', 'Reading PDFs and photos is not set up yet. Upload an Excel or CSV file, or paste the table.', array( 'status' => 424 ) );
		}
		if ( ! ATC_Partner::rate_ok( 'price_extract', 20 ) ) {
			return new WP_Error( 'atc_extract', 'Too many files in a short time. Try again in a few minutes.', array( 'status' => 429 ) );
		}
		$b64  = preg_replace( '/^data:[^,]*,/', '', $b64 );
		$size = (int) ( strlen( $b64 ) * 3 / 4 );
		if ( $size < 100 || $size > 12 * MB_IN_BYTES ) {
			return new WP_Error( 'atc_extract', 'The file must be under 12 MB.', array( 'status' => 400 ) );
		}
		$type = strtolower( $type );
		$name = sanitize_file_name( $name ) ?: 'prices';
		if ( 'application/pdf' === $type || preg_match( '/\.pdf$/i', $name ) ) {
			$part = array( 'type' => 'input_file', 'filename' => $name, 'file_data' => 'data:application/pdf;base64,' . $b64 );
		} elseif ( preg_match( '#^image/(png|jpe?g|webp|gif)$#', $type ) ) {
			$part = array( 'type' => 'input_image', 'image_url' => 'data:' . $type . ';base64,' . $b64 );
		} else {
			return new WP_Error( 'atc_extract', 'Send a PDF or a photo (JPG, PNG or WebP).', array( 'status' => 400 ) );
		}
		$ask = 'This is a price list from an airport transportation company. Copy every price table into JSON, exactly as written: '
			. '{"rows": [["header 1","header 2",...],["cell","cell",...],...], "note": "..."}. '
			. 'The first row is the header row (destination or zone, then each vehicle type, with "one way" or "round trip" in the header when the list says so). '
			. 'One row per destination or zone. Keep the place names and vehicle names as written. Write prices as plain numbers without currency signs; leave a cell empty when there is no price. '
			. 'If there are several tables (for example one per vehicle or per direction), merge them into one table with columns like "Van one way", "Van round trip". '
			. 'In "note", say in one sentence which currency the prices are in and anything you could not read. Do not invent prices.';
		$models = array_values( array_unique( array_filter( array( (string) get_option( 'atc_vision_model', '' ), 'gpt-4.1', 'gpt-4o' ) ) ) );
		$last   = '';
		foreach ( $models as $model ) {
			$resp = wp_remote_post(
				'https://api.openai.com/v1/responses',
				array(
					'timeout' => 150,
					'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'model' => $model,
							'input' => array( array( 'role' => 'user', 'content' => array( array( 'type' => 'input_text', 'text' => $ask ), $part ) ) ),
							'text'  => array( 'format' => array( 'type' => 'json_object' ) ),
						)
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return new WP_Error( 'atc_extract', 'OpenAI did not answer: ' . $resp->get_error_message(), array( 'status' => 424 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( 200 !== $code ) {
				$last = (string) ( $data['error']['message'] ?? 'error ' . $code );
				if ( 404 === $code || false !== stripos( $last, 'model' ) ) {
					continue; // try the next model
				}
				return new WP_Error( 'atc_extract', 'The file could not be read: ' . $last, array( 'status' => 424 ) );
			}
			$text = (string) ( $data['output_text'] ?? '' );
			if ( '' === $text ) {
				foreach ( (array) ( $data['output'] ?? array() ) as $o ) {
					foreach ( (array) ( $o['content'] ?? array() ) as $c ) {
						if ( 'output_text' === ( $c['type'] ?? '' ) ) {
							$text .= (string) $c['text'];
						}
					}
				}
			}
			$out  = json_decode( $text, true );
			$rows = array();
			foreach ( (array) ( $out['rows'] ?? array() ) as $r ) {
				if ( is_array( $r ) ) {
					$rows[] = array_map( static fn( $c ) => mb_substr( sanitize_text_field( is_scalar( $c ) ? (string) $c : '' ), 0, 120 ), array_slice( $r, 0, 40 ) );
				}
			}
			if ( count( $rows ) < 2 ) {
				return new WP_Error( 'atc_extract', 'We could not find a price table in this file. Try a clearer photo, or paste the table.', array( 'status' => 422 ) );
			}
			update_option( 'atc_vision_model', $model, false );
			return array( 'rows' => array_slice( $rows, 0, 2000 ), 'note' => sanitize_text_field( (string) ( $out['note'] ?? '' ) ) );
		}
		return new WP_Error( 'atc_extract', 'The file could not be read: ' . $last, array( 'status' => 424 ) );
	}

	/**
	 * Read their rows (text) into price lines: [place, vehicle, direction, amount].
	 * Two layouts: "long" (a vehicle column, one-way and round-trip columns) and "wide" (one column per vehicle,
	 * optionally "… round trip" columns). The first row with two or more filled cells is the header.
	 */
	public static function parse_rows( array $rows ): array {
		$rows = array_values( array_filter( array_map( static fn( $r ) => array_map( static fn( $c ) => trim( (string) $c ), (array) $r ), array_slice( $rows, 0, 2000 ) ), static fn( $r ) => count( array_filter( $r, 'strlen' ) ) > 0 ) );
		$hi   = null;
		foreach ( $rows as $i => $r ) {
			if ( count( array_filter( $r, 'strlen' ) ) >= 2 ) {
				$hi = $i;
				break;
			}
		}
		if ( null === $hi ) {
			return array( array(), 'We could not find a header row (place, then vehicles or prices).' );
		}
		$head  = $rows[ $hi ];
		$kinds = array_map( array( __CLASS__, 'header_kind' ), $head );
		$place = array_search( 'place', $kinds, true );
		$veh   = array_search( 'vehicle', $kinds, true );
		// A second header row with "one way" / "round trip" under each vehicle (merged vehicle cells above).
		$sub = null;
		if ( isset( $rows[ $hi + 1 ] ) ) {
			$sk = array_map( array( __CLASS__, 'header_kind' ), $rows[ $hi + 1 ] );
			if ( count( array_filter( $sk, static fn( $k ) => in_array( $k, array( 'one_way', 'round_trip' ), true ) ) ) >= 2 ) {
				$sub = $sk;
			}
		}
		$data = array_slice( $rows, $hi + ( $sub ? 2 : 1 ) );
		if ( false === $place ) {
			// No "place" header: the column with the most words in it (not the row numbers).
			$best = -1;
			$place = 0;
			$width = max( array_map( 'count', array_merge( array( $head ), array_slice( $data, 0, 40 ) ) ) );
			for ( $c = 0; $c < $width; $c++ ) {
				if ( false !== $veh && $c === $veh ) {
					continue;
				}
				$n = 0;
				foreach ( array_slice( $data, 0, 40 ) as $r ) {
					$v = (string) ( $r[ $c ] ?? '' );
					if ( '' !== $v && ! preg_match( '/^[\s$€£#.,0-9%-]*$/u', $v ) && null === self::amount( $v ) ) {
						++$n;
					}
				}
				if ( $n > $best ) {
					$best  = $n;
					$place = $c;
				}
			}
		}
		$lines = array();
		if ( false !== $veh ) {
			$ow = array_search( 'one_way', $kinds, true );
			$rt = array_search( 'round_trip', $kinds, true );
			if ( false === $ow && false === $rt ) {
				return array( array(), 'There is a vehicle column but no price column (one way or round trip).' );
			}
			foreach ( $data as $r ) {
				$p = $r[ $place ] ?? '';
				$v = $r[ $veh ] ?? '';
				if ( '' === $p || '' === $v ) {
					continue;
				}
				foreach ( array( 'one_way' => $ow, 'round_trip' => $rt ) as $dir => $col ) {
					if ( false !== $col && null !== ( $amt = self::amount( $r[ $col ] ?? '' ) ) && $amt > 0 ) {
						$lines[] = array( $p, $v, $dir, $amt );
					}
				}
			}
			return array( $lines, null );
		}
		// Wide: every other headed column is a vehicle; "round trip" in the header makes it a round-trip column.
		// A column with no header right after a vehicle (a merged cell) is that vehicle's round trip.
		$cols    = array();
		$last    = null;
		$numeric = static function ( int $c ) use ( $data ): bool {
			foreach ( array_slice( $data, 0, 40 ) as $r ) {
				if ( null !== self::amount( (string) ( $r[ $c ] ?? '' ) ) ) {
					return true;
				}
			}
			return false;
		};
		$width = max( array_map( 'count', array_merge( array( $head ), array_slice( $data, 0, 40 ) ) ) );
		for ( $i = 0; $i < $width; $i++ ) {
			$h = (string) ( $head[ $i ] ?? '' );
			if ( $i <= $place ) {
				continue; // the place, and row numbers before it
			}
			if ( '' === $h ) {
				if ( null !== $last && $numeric( $i ) ) {
					$dir        = $sub && ! empty( $sub[ $i ] ) ? $sub[ $i ] : ( 'one_way' === $last[1] ? 'round_trip' : 'one_way' );
					$cols[ $i ] = array( $last[0], $dir );
					$last       = array( $last[0], $dir );
				}
				continue;
			}
			$dir  = $sub && ! empty( $sub[ $i ] ) ? $sub[ $i ] : ( 'round_trip' === $kinds[ $i ] ? 'round_trip' : 'one_way' );
			$name = trim( preg_replace( '/\b(round ?trip|rt|return|redondo|ida y vuelta|one ?way|ow|sencillo|price|precio|usd|\$)\b/i', ' ', $h ) );
			$name = trim( preg_replace( '/[\s\-–\/()]+$|^[\s\-–\/()]+/u', '', $name ) );
			$cols[ $i ] = array( $name, $dir );
			$last       = array( $name, $dir );
		}
		foreach ( $data as $r ) {
			$p = $r[ $place ] ?? '';
			if ( '' === $p ) {
				continue;
			}
			foreach ( $cols as $i => [ $name, $dir ] ) {
				$amt = self::amount( $r[ $i ] ?? '' );
				if ( null !== $amt && $amt > 0 ) {
					$lines[] = array( $p, $name, $dir, $amt );
				}
			}
		}
		return array( $lines, $lines ? null : 'No prices found under the header row.' );
	}

	/** Upload, step 1: what we understood and how we matched it. Nothing is saved. */
	public static function preview( int $party_id, int $airport_id, array $rows ) {
		if ( ! ATC_Catalog::airport( $airport_id ) ) {
			return new WP_Error( 'atc_airport', 'Pick the airport these prices are for.', array( 'status' => 400 ) );
		}
		[ $lines, $err ] = self::parse_rows( $rows );
		if ( $err ) {
			return new WP_Error( 'atc_prices_file', $err, array( 'status' => 400 ) );
		}
		$zones   = self::zone_rows( $party_id, $airport_id );
		$places  = array();
		$vehicles = array();
		$left    = self::GOOGLE_LIMIT;
		foreach ( $lines as [ $p, $v ] ) {
			if ( ! isset( $places[ $p ] ) ) {
				$places[ $p ] = array( 'name' => $p ) + self::match_place( $party_id, $airport_id, $p, $zones, $left );
			}
			if ( ! isset( $vehicles[ $v ] ) ) {
				[ $id, $how ]    = '' === $v ? array( null, null ) : self::match_vehicle( $party_id, $v );
				$vehicles[ $v ] = array( 'name' => $v, 'vehicle_type_id' => $id, 'how' => $how );
			}
		}
		$count = array();
		foreach ( $lines as [ $p ] ) {
			$count[ $p ] = ( $count[ $p ] ?? 0 ) + 1;
		}
		// Places that match none of the zones: the shape we would draw for them, near the airport.
		$airport = ATC_Catalog::airport( $airport_id );
		$shapes  = self::SHAPE_LIMIT;
		@set_time_limit( 120 ); // phpcs:ignore
		foreach ( $places as $k => &$pl ) {
			$pl['prices'] = $count[ $k ];
			if ( empty( $pl['zone_id'] ) && $shapes > 0 && '' !== trim( (string) $k ) ) {
				--$shapes;
				$pl['shape'] = ATC_Geo::best_shape( (string) $k . ( false === stripos( (string) $k, (string) $airport['city'] ) ? ', ' . $airport['city'] : '' ), $airport, $pl['place'] ?? null );
				if ( ! $pl['shape'] && ! empty( $pl['place'] ) ) {
					$pl['shape'] = ATC_Geo::best_shape( (string) $k, $airport, $pl['place'] );
				}
			}
		}
		unset( $pl );
		return array(
			'lines'         => $lines,
			'places'        => array_values( $places ),
			'vehicles'      => array_values( $vehicles ),
			'zones'         => array_map( static fn( $z ) => array( 'id' => $z['id'], 'name' => $z['name'], 'status' => $z['status'] ), $zones ),
			'vehicle_types' => ATC_Catalog::vehicle_types(),
			'commission_bp' => self::commission_bp( $party_id ),
			'google_used'   => self::GOOGLE_LIMIT - $left,
		);
	}

	/** Make a zone the provider proposed; our team approves it and draws its shape. */
	private static function propose_zone( int $party_id, int $airport_id, string $name, ?array $place ): int {
		global $wpdb;
		$name = mb_substr( trim( sanitize_text_field( $name ) ), 0, 100 );
		$t    = self::t( 'zones' );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE airport_id = %d AND name = %s AND status IN ('active','proposed')", $airport_id, $name ) );
		if ( $id ) {
			return $id;
		}
		$base = sanitize_title( $name ) ?: 'zone';
		$slug = $base;
		for ( $i = 2; $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE airport_id = %d AND slug = %s", $airport_id, $slug ) ); $i++ ) {
			$slug = $base . '-' . $i;
		}
		$sort = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort),0) + 10 FROM {$t} WHERE airport_id = %d", $airport_id ) );
		$wpdb->insert( $t, array( 'airport_id' => $airport_id, 'name' => $name, 'slug' => $slug, 'polygon' => null, 'source' => 'provider:' . $party_id, 'sort' => $sort, 'status' => 'proposed' ) );
		$id = (int) $wpdb->insert_id;
		// Where Google found it, so our team sees it on the map.
		if ( $place && isset( $place['lat'], $place['lng'] ) ) {
			$res = ATC_Catalog::save_place( array( 'airport_id' => $airport_id, 'name' => $place['name'] ?? $name, 'address' => $place['address'] ?? '', 'lat' => $place['lat'], 'lng' => $place['lng'], 'google_place_id' => $place['google_place_id'] ?? '', 'type' => 'other' ) );
			if ( ! is_wp_error( $res ) ) {
				$wpdb->update( self::t( 'places' ), array( 'zone_id' => $id, 'matched_by' => 'manual' ), array( 'id' => (int) $res['id'] ) );
			}
		}
		ATC_Install::log( 'zone', $id, 'proposed', array( 'party_id' => $party_id, 'name' => $name ) );
		self::notify_team( $party_id, $airport_id, $name );
		return $id;
	}

	private static function notify_team( int $party_id, int $airport_id, string $name ): void {
		$p = ATC_Catalog::party( $party_id );
		$a = ATC_Catalog::airport( $airport_id );
		wp_mail(
			(string) ATC_Settings::get( 'from_email' ),
			'New zone to approve: ' . $name . ' (' . ( $a ? ATC_Catalog::airport_label( $a ) : '' ) . ')',
			( $p ? $p['name'] : 'A provider' ) . " uploaded prices for a place outside our zones: {$name}.\n\nIts prices are saved and wait until the zone is approved and has a shape.\n\nApprove it from the control panel dashboard: " . home_url( '/control/' )
		);
	}

	/**
	 * Upload, step 2: save with the matches the person confirmed.
	 * $places: their name => zone id | 'new' | 'skip'; $vehicles: their name => vehicle type id | 'skip';
	 * $basis: 'retail' (amounts are what travelers pay) or 'provider' (what the provider gets paid).
	 */
	public static function apply( int $party_id, int $airport_id, array $lines, array $places, array $vehicles, string $basis, array $found = array() ) {
		global $wpdb;
		$to_draw = array();
		$zones   = array();
		foreach ( self::zone_rows( $party_id, $airport_id ) as $z ) {
			$zones[ $z['id'] ] = true;
		}
		$types = array_map( 'intval', wp_list_pluck( ATC_Catalog::vehicle_types(), 'id' ) );
		$zmap  = array();
		$new   = array();
		foreach ( $places as $name => $choice ) {
			$name = (string) $name;
			if ( 'new' === $choice ) {
				// A zone of the provider's own, shaped from its name: live at once, no approval.
				$f     = isset( $found[ $name ] ) && is_array( $found[ $name ] ) ? $found[ $name ] : array();
				$shape = isset( $f['shape'] ) && is_array( $f['shape'] ) ? $f['shape'] : null;
				if ( ! $shape ) {
					$airport = ATC_Catalog::airport( $airport_id );
					$s2      = $airport ? ATC_Geo::best_shape( $name, $airport, isset( $f['lat'], $f['lng'] ) ? $f : null ) : null;
					$shape   = $s2 ? $s2['polygon'] : null;
				}
				$own = $shape ? ATC_Partner::save_own_zone( $party_id, array( 'name' => mb_substr( trim( sanitize_text_field( $name ) ), 0, 100 ), 'polygon' => $shape, 'airport_id' => $airport_id ) ) : new WP_Error( 'atc_zone', 'no shape' );
				if ( is_wp_error( $own ) ) {
					// Same name already drawn by them: use it.
					$same = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'zones' ) . " WHERE party_id = %d AND airport_id = %d AND status = 'active' AND name = %s", $party_id, $airport_id, mb_substr( trim( sanitize_text_field( $name ) ), 0, 100 ) ) );
					if ( $same ) {
						$zmap[ $name ]           = (int) $same;
						$zones[ (int) $same ] = true;
					} else {
						$to_draw[] = $name;
					}
					continue;
				}
				$zmap[ $name ]           = (int) $own['id'];
				$zones[ (int) $own['id'] ] = true;
				$new[]                    = $name;
			} elseif ( is_numeric( $choice ) && isset( $zones[ (int) $choice ] ) ) {
				$zmap[ $name ] = (int) $choice;
			}
		}
		$vmap = array();
		foreach ( $vehicles as $name => $choice ) {
			if ( is_numeric( $choice ) && in_array( (int) $choice, $types, true ) ) {
				$vmap[ (string) $name ] = (int) $choice;
			}
		}
		$cells = array();
		foreach ( array_slice( $lines, 0, 3000 ) as $l ) {
			[ $p, $v, $dir, $amt ] = array( (string) ( $l[0] ?? '' ), (string) ( $l[1] ?? '' ), (string) ( $l[2] ?? '' ), (int) ( $l[3] ?? 0 ) );
			if ( ! isset( $zmap[ $p ], $vmap[ $v ] ) || $amt <= 0 ) {
				continue;
			}
			$cells[] = array( 'zone_id' => $zmap[ $p ], 'vehicle_type_id' => $vmap[ $v ], 'direction' => $dir, ( 'provider' === $basis ? 'provider' : 'retail' ) => $amt );
		}
		$res = self::save( $party_id, $airport_id, $cells, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		// Remember their names, so the next upload matches by itself.
		foreach ( $zmap as $name => $zid ) {
			ATC_Migration::alias_set( $party_id, 'zone', $name, $zid );
		}
		foreach ( $vmap as $name => $vid ) {
			if ( '' !== $name ) {
				ATC_Migration::alias_set( $party_id, 'vehicle', $name, $vid );
			}
		}
		$res['new_zones'] = $new;
		$res['to_draw']   = $to_draw;
		return $res;
	}

	/* ---------- Proposed zones (our team) ---------- */

	public static function proposed_zones(): array {
		global $wpdb;
		$z    = self::t( 'zones' );
		$rows = $wpdb->get_results(
			"SELECT z.id, z.name, z.airport_id, z.source, a.iata, a.name airport,
				(SELECT COUNT(*) FROM " . self::t( 'prices' ) . " p WHERE p.zone_id = z.id) prices,
				(SELECT CONCAT(pl.lat, ',', pl.lng) FROM " . self::t( 'places' ) . " pl WHERE pl.zone_id = z.id LIMIT 1) at
			FROM {$z} z JOIN " . self::t( 'airports' ) . " a ON a.id = z.airport_id WHERE z.status = 'proposed' ORDER BY z.id DESC LIMIT 50",
			ARRAY_A
		); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$pid           = (int) substr( (string) $r['source'], 9 );
			$p             = $pid ? ATC_Catalog::party( $pid ) : null;
			$r['provider'] = $p ? $p['name'] : '';
			$r['party_id'] = $pid;
			$r['id']       = (int) $r['id'];
			$r['prices']   = (int) $r['prices'];
			unset( $r['source'] );
		}
		return $rows;
	}

	/** Approve (the zone becomes ours, still needing a shape) or reject (zone and its prices go). */
	public static function decide_zone( int $id, bool $approve ) {
		global $wpdb;
		$z = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'zones' ) . " WHERE id = %d AND status = 'proposed'", $id ), ARRAY_A );
		if ( ! $z ) {
			return new WP_Error( 'atc_not_found', 'That zone is no longer waiting.', array( 'status' => 404 ) );
		}
		if ( $approve ) {
			$wpdb->update( self::t( 'zones' ), array( 'status' => 'active' ), array( 'id' => $id ) );
		} else {
			$wpdb->update( self::t( 'zones' ), array( 'status' => 'archived' ), array( 'id' => $id ) );
			$wpdb->delete( self::t( 'prices' ), array( 'zone_id' => $id ) );
			$wpdb->delete( self::t( 'service_zones' ), array( 'zone_id' => $id ) );
		}
		ATC_Install::log( 'zone', $id, $approve ? 'approved' : 'rejected' );
		return array( 'ok' => true, 'airport_id' => (int) $z['airport_id'] );
	}
}
