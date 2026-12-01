<?php
/**
 * Local companies at an airport: the transfer companies we found there (directory profiles), with their
 * contacts, the prices on their own websites, and where we are with them (invited to claim, asked for a
 * quote, answered, joined). Their prices are the benchmark for our estimated prices (one company's price + 25%),
 * and they are the first ones asked when a traveler books at an estimated price.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Companies {

	const AIRPORT = '_atc_airport';  // private: the airport ids this company serves (comma list)
	const PRICES  = '_atc_prices';   // private: prices found on its website {checked, url, rows:[{zone_id, vehicle, one_way, round_trip}]}

	/** Profile ids linked to an airport: by our link, by the city in the directory, or because they joined and sell there. */
	public static function ids_for( int $airport_id ): array {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s AND p.post_status = 'publish' WHERE m.meta_key = %s AND FIND_IN_SET(%d, m.meta_value)", ATC_Directory::PT, self::AIRPORT, $airport_id ) ) ); // phpcs:ignore
		$a   = ATC_Catalog::airport( $airport_id );
		$city = $a ? trim( (string) $a['city'] ) : '';
		if ( '' !== $city && taxonomy_exists( ATC_Directory::TAX ) ) {
			$terms = get_terms( array( 'taxonomy' => ATC_Directory::TAX, 'name' => $city, 'hide_empty' => false, 'fields' => 'ids' ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$ids = array_merge( $ids, get_posts( array( 'post_type' => ATC_Directory::PT, 'post_status' => 'publish', 'posts_per_page' => 60, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => ATC_Directory::TAX, 'terms' => $terms ) ) ) ) ); // phpcs:ignore
			}
		}
		// Providers who joined and sell at this airport, through their profile.
		$parties = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT party_id FROM ' . ATC_Schema::table( 'services' ) . ' WHERE airport_id = %d AND party_id <> %d', $airport_id, ATC_Estimates::party_id() ) ); // phpcs:ignore
		if ( $parties ) {
			$ids = array_merge( $ids, array_map( 'intval', $wpdb->get_col( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '" . ATC_Directory::LINK . "' AND m.meta_value IN (" . implode( ',', array_map( 'intval', $parties ) ) . ')' ) ) ); // phpcs:ignore
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/** The company's first email we found (claim contacts), or its provider's email once it joined. */
	private static function contact( int $post_id ): array {
		$c   = (array) get_post_meta( $post_id, ATC_Directory::CLAIM_CONTACT, true );
		$pid = (int) get_post_meta( $post_id, ATC_Directory::LINK, true );
		$p   = $pid ? ATC_Catalog::party( $pid ) : null;
		$email = '';
		foreach ( preg_split( '/[\s,;]+/', (string) ( $c['email'] ?? '' ) ) as $e ) {
			if ( is_email( sanitize_email( $e ) ) ) {
				$email = sanitize_email( $e );
				break;
			}
		}
		return array(
			'email'    => $p && is_email( (string) $p['email'] ) ? (string) $p['email'] : $email,
			'phone'    => (string) ( $p['phone'] ?? '' ) ?: (string) ( $c['phone'] ?? '' ),
			'whatsapp' => (string) ( $c['whatsapp'] ?? '' ),
			'website'  => (string) ( $c['website'] ?? '' ),
			'contact'  => (string) ( $c['contact'] ?? '' ),
			'party'    => $p ? array( 'id' => (int) $p['id'], 'status' => (string) $p['status'] ) : null,
		);
	}

	/** Every quote request at this airport: who we asked, who answered and how much (by email). */
	private static function quotes_by_email( int $airport_id ): array {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT number, snapshot, created_at FROM ' . ATC_Schema::table( 'quotes' ) . ' WHERE airport_id = %d ORDER BY id DESC LIMIT 200', $airport_id ), ARRAY_A ) as $q ) { // phpcs:ignore
			$s = json_decode( (string) $q['snapshot'], true ) ?: array();
			foreach ( (array) ( $s['asked'] ?? array() ) as $a ) {
				$e = strtolower( (string) ( $a['email'] ?? '' ) );
				if ( $e ) {
					$out[ $e ]['asked'][] = $q['number'];
				}
			}
			foreach ( (array) ( $s['offers'] ?? array() ) as $o ) {
				$e = strtolower( (string) ( $o['email'] ?? '' ) );
				if ( $e ) {
					$out[ $e ]['offers'][] = array( 'number' => $q['number'], 'amount' => (float) ( $o['amount'] ?? 0 ), 'vehicle' => (string) ( $o['vehicle'] ?? '' ), 'at' => substr( (string) ( $o['at'] ?? '' ), 0, 10 ) );
				}
			}
		}
		return $out;
	}

	public static function list( int $airport_id ): array {
		$quotes = self::quotes_by_email( $airport_id );
		$rows   = array();
		foreach ( self::ids_for( $airport_id ) as $id ) {
			$c      = self::contact( $id );
			$m      = (array) get_post_meta( $id, '_atc', true );
			$prices = (array) get_post_meta( $id, self::PRICES, true );
			$q      = $c['email'] ? ( $quotes[ strtolower( $c['email'] ) ] ?? array() ) : array();
			$state  = $c['party'] ? ( 'live' === $c['party']['status'] ? 'joined' : 'signing_up' ) : ( ! empty( $q['offers'] ) ? 'quoted' : ( ! empty( $q['asked'] ) ? 'asked' : ( get_post_meta( $id, ATC_Directory::CLAIM_INVITED, true ) ? 'invited' : 'found' ) ) );
			$rows[] = array(
				'id'       => $id,
				'name'     => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
				'url'      => get_permalink( $id ),
				'location' => (string) ( $m['location'] ?? '' ),
				'services' => array_values( (array) ( $m['services'] ?? array() ) ),
				'contact'  => $c,
				'state'    => $state,
				'invited'  => substr( (string) get_post_meta( $id, ATC_Directory::CLAIM_INVITED, true ), 0, 10 ),
				'asked'    => array_values( array_unique( (array) ( $q['asked'] ?? array() ) ) ),
				'offers'   => (array) ( $q['offers'] ?? array() ),
				'prices'   => array(
					'checked' => (string) ( $prices['checked'] ?? '' ),
					'url'     => (string) ( $prices['url'] ?? '' ),
					'rows'    => array_values( (array) ( $prices['rows'] ?? array() ) ),
				),
			);
		}
		$order = array( 'joined' => 0, 'signing_up' => 1, 'quoted' => 2, 'asked' => 3, 'invited' => 4, 'found' => 5 );
		usort( $rows, static fn( $a, $b ) => $order[ $a['state'] ] <=> $order[ $b['state'] ] ?: strcasecmp( $a['name'], $b['name'] ) );
		$est = ATC_Estimates::list( $airport_id );
		// A company can work at several airports: only its prices for this airport's destinations count here.
		$here = array_map( 'intval', array_column( ATC_Catalog::zones( $airport_id ), 'id' ) );
		$refs = self::references( $airport_id );
		return array( 'companies' => $rows, 'references' => array_column( $refs, 'name' ), 'zones' => $est['zones'], 'vehicles' => $est['vehicles'], 'suggested' => self::suggested( array_merge( $rows, $refs ), $here ) );
	}

	/**
	 * Booking platforms that sell transfers like we do (Noel 30 Nov): never shown, invited or asked for quotes,
	 * but the prices on their sites count as a market reference for our estimates. Their profiles stay in draft.
	 */
	const REFERENCE = '_atc_price_reference';

	private static function references( int $airport_id ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} r ON r.post_id = m.post_id AND r.meta_key = %s AND r.meta_value = '1' WHERE m.meta_key = %s AND FIND_IN_SET(%d, m.meta_value)", self::REFERENCE, self::AIRPORT, $airport_id ) ); // phpcs:ignore
		$out = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$p     = (array) get_post_meta( $id, self::PRICES, true );
			$out[] = array(
				'id'       => $id,
				'platform' => true,
				'name'     => html_entity_decode( get_the_title( $id ), ENT_QUOTES ) . ' (platform)',
				'prices'   => array( 'rows' => array_values( (array) ( $p['rows'] ?? array() ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Control → Local companies: every company we linked to an airport (coverage batches and by hand),
	 * across all airports, with where we are with each; plus the platforms kept as price reference.
	 */
	public static function all(): array {
		global $wpdb;
		$metas = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value, p.post_status FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = %s WHERE m.meta_key = %s AND m.meta_value <> ''", ATC_Directory::PT, self::AIRPORT ), ARRAY_A ); // phpcs:ignore
		$airports = array();
		foreach ( $metas as $m ) {
			foreach ( array_filter( array_map( 'intval', explode( ',', (string) $m['meta_value'] ) ) ) as $aid ) {
				$airports[ $aid ] = true;
			}
		}
		$rows = array();
		$refs = array();
		foreach ( array_keys( $airports ) as $aid ) {
			$a = ATC_Catalog::airport( $aid );
			if ( ! $a ) {
				continue;
			}
			$label = trim( (string) $a['iata'] . ' · ' . (string) ( $a['city'] ?: $a['name'] ) );
			foreach ( self::list( $aid )['companies'] as $c ) {
				if ( ! isset( $rows[ $c['id'] ] ) ) {
					$rows[ $c['id'] ] = array(
						'id'       => (int) $c['id'],
						'name'     => $c['name'],
						'url'      => $c['url'],
						'edit'     => admin_url( 'post.php?post=' . (int) $c['id'] . '&action=edit' ),
						'location' => $c['location'],
						'email'    => $c['contact']['email'],
						'phone'    => $c['contact']['phone'] ?: $c['contact']['whatsapp'],
						'website'  => $c['contact']['website'],
						'state'    => $c['state'],
						'invited'  => $c['invited'],
						'prices'   => 0,
						'airports' => array(),
						'added'    => substr( (string) get_post_field( 'post_date', (int) $c['id'] ), 0, 10 ),
					);
				}
				$here = array_map( 'intval', array_column( ATC_Catalog::zones( $aid ), 'id' ) );
				$rows[ $c['id'] ]['prices'] += count( array_filter( $c['prices']['rows'], static fn( $r ) => in_array( (int) $r['zone_id'], $here, true ) ) );
				$rows[ $c['id'] ]['airports'][] = array( 'id' => $aid, 'label' => $label );
			}
			foreach ( self::references( $aid ) as $r ) {
				$refs[ $r['name'] ]['name']       = $r['name'];
				$refs[ $r['name'] ]['airports'][] = $label;
				$refs[ $r['name'] ]['prices']     = ( $refs[ $r['name'] ]['prices'] ?? 0 ) + count( $r['prices']['rows'] );
			}
		}
		$rows = array_values( $rows );
		usort( $rows, static fn( $a, $b ) => strcmp( $b['added'], $a['added'] ) ?: strcasecmp( $a['name'], $b['name'] ) );
		return array( 'rows' => $rows, 'platforms' => array_values( $refs ) );
	}

	/** Mark profiles as price reference only (platforms): drafted, kept out of the lists, prices still counted. */
	public static function set_reference( array $ids, bool $on = true ): array {
		$done = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( ATC_Directory::PT !== get_post_type( $id ) ) {
				continue;
			}
			if ( $on ) {
				update_post_meta( $id, self::REFERENCE, '1' );
				if ( 'publish' === get_post_status( $id ) ) {
					wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
				}
			} else {
				delete_post_meta( $id, self::REFERENCE );
			}
			$done[] = $id;
		}
		return array( 'updated' => $done );
	}

	/** Link a directory profile to an airport (so it shows here and gets the price requests). */
	public static function link( int $post_id, int $airport_id, bool $on = true ) {
		if ( ATC_Directory::PT !== get_post_type( $post_id ) || ! ATC_Catalog::airport( $airport_id ) ) {
			return new WP_Error( 'atc_company', 'Directory profile or airport not found.', array( 'status' => 404 ) );
		}
		$ids = array_filter( array_map( 'intval', explode( ',', (string) get_post_meta( $post_id, self::AIRPORT, true ) ) ) );
		$ids = $on ? array_unique( array_merge( $ids, array( $airport_id ) ) ) : array_diff( $ids, array( $airport_id ) );
		update_post_meta( $post_id, self::AIRPORT, implode( ',', $ids ) );
		return self::list( $airport_id );
	}

	/**
	 * Save the prices found on a company's website (USD; replaces that company's rows for the destinations sent).
	 * rows: [{zone_id, vehicle, one_way, round_trip}]
	 */
	public static function save_prices( int $post_id, int $airport_id, array $in ) {
		if ( ATC_Directory::PT !== get_post_type( $post_id ) ) {
			return new WP_Error( 'atc_company', 'Directory profile not found.', array( 'status' => 404 ) );
		}
		$cur  = (array) get_post_meta( $post_id, self::PRICES, true );
		$keep = array();
		foreach ( (array) ( $cur['rows'] ?? array() ) as $r ) {
			$keep[ (int) $r['zone_id'] . ':' . (int) $r['vehicle'] ] = $r;
		}
		$cents = static fn( $v ) => '' === trim( (string) $v ) ? 0 : (int) round( 100 * (float) str_replace( ',', '.', (string) $v ) );
		foreach ( (array) ( $in['rows'] ?? array() ) as $r ) {
			$k   = (int) ( $r['zone_id'] ?? 0 ) . ':' . (int) ( $r['vehicle'] ?? 0 );
			$one = $cents( $r['one_way'] ?? '' );
			if ( ! $one ) {
				unset( $keep[ $k ] );
				continue;
			}
			$keep[ $k ] = array( 'zone_id' => (int) $r['zone_id'], 'vehicle' => (int) $r['vehicle'], 'one_way' => $one, 'round_trip' => $cents( $r['round_trip'] ?? '' ) ?: null );
		}
		update_post_meta(
			$post_id,
			self::PRICES,
			array(
				'checked' => current_time( 'Y-m-d' ),
				'url'     => esc_url_raw( (string) ( $in['url'] ?? ( $cur['url'] ?? '' ) ) ),
				'rows'    => array_values( $keep ),
			)
		);
		self::link( $post_id, $airport_id );
		return self::list( $airport_id );
	}

	/**
	 * Our price per destination and vehicle comes from one real company (Noel, 1 Dec 2026), so a booking at
	 * that price is tied to that company: 1 company priced → its price; 2 → the cheaper; 3 or more → the
	 * middle one (the lower of the two middle ones when the count is even). Local operators are used first;
	 * booking platforms only when no local operator has a price for that pair.
	 */
	private static function suggested( array $companies, array $zone_ids = array() ): array {
		$cells = array();
		foreach ( $companies as $c ) {
			$platform = ! empty( $c['platform'] );
			foreach ( $c['prices']['rows'] as $r ) {
				if ( $zone_ids && ! in_array( (int) $r['zone_id'], $zone_ids, true ) ) {
					continue;
				}
				$k = $r['zone_id'] . ':' . $r['vehicle'];
				$cells[ $k ]['zone_id']          = (int) $r['zone_id'];
				$cells[ $k ]['vehicle']          = (int) $r['vehicle'];
				$cells[ $k ][ $platform ? 'platforms' : 'locals' ][] = array(
					'id'   => (int) ( $c['id'] ?? 0 ),
					'name' => (string) $c['name'],
					'one'  => (int) $r['one_way'],
					'rt'   => empty( $r['round_trip'] ) ? null : (int) $r['round_trip'],
				);
			}
		}
		$out = array();
		foreach ( $cells as $c ) {
			$pool = ! empty( $c['locals'] ) ? $c['locals'] : (array) ( $c['platforms'] ?? array() );
			if ( ! $pool ) {
				continue;
			}
			usort( $pool, static fn( $a, $b ) => $a['one'] <=> $b['one'] );
			$n    = count( $pool );
			$pick = $pool[ $n <= 2 ? 0 : intdiv( $n - 1, 2 ) ];
			$how  = 1 === $n ? 'only price' : ( 2 === $n ? 'cheaper of 2' : 'middle of ' . $n );
			$all  = array_merge( (array) ( $c['locals'] ?? array() ), (array) ( $c['platforms'] ?? array() ) );
			$out[] = array(
				'zone_id'    => $c['zone_id'],
				'vehicle'    => $c['vehicle'],
				'market'     => $pick['one'],
				'round_trip' => $pick['rt'],
				'company_id' => $pick['id'],
				'company'    => $pick['name'],
				'how'        => $how,
				'count'      => $n,
				'who'        => implode( ', ', array_map( static fn( $x ) => $x['name'] . ' ' . ATC_Book::money( $x['one'] ), $all ) ),
			);
		}
		return $out;
	}

	/** Our estimated prices from one company's price per destination and vehicle (see suggested()). */
	public static function apply( int $airport_id ) {
		$list = self::list( $airport_id );
		$n    = 0;
		foreach ( $list['suggested'] as $s ) {
			$r = ATC_Estimates::save(
				array(
					'zone_id'    => $s['zone_id'],
					'vehicle'    => $s['vehicle'],
					'market'     => $s['market'] / 100,
					'round_trip' => null === $s['round_trip'] ? '' : $s['round_trip'] / 100,
					'company_id' => $s['company_id'],
					'source'     => 'Company price: ' . $s['company'] . ' (' . $s['how'] . ', ' . current_time( 'j M Y' ) . '): ' . $s['who'],
				)
			);
			if ( ! is_wp_error( $r ) ) {
				++$n;
			}
		}
		// Estimates we made from company prices that no company here backs any more (a company was
		// removed, e.g. a booking platform like ours, Noel 30 Nov) are taken down. Hand-set ones stay.
		global $wpdb;
		$keep   = array();
		foreach ( $list['suggested'] as $s ) {
			$keep[ $s['zone_id'] . ':' . $s['vehicle'] ] = true;
		}
		$zones  = array_map( 'intval', array_column( ATC_Catalog::zones( $airport_id ), 'id' ) );
		$pruned = 0;
		if ( $zones ) {
			$rows = $wpdb->get_results( 'SELECT zone_id, vehicle_type_id FROM ' . ATC_Schema::table( 'estimates' ) . " WHERE ( source LIKE 'Median of %' OR source LIKE 'Company price: %' ) AND zone_id IN (" . implode( ',', $zones ) . ')', ARRAY_A ); // phpcs:ignore
			foreach ( (array) $rows as $e ) {
				if ( empty( $keep[ $e['zone_id'] . ':' . $e['vehicle_type_id'] ] ) ) {
					ATC_Estimates::save( array( 'zone_id' => (int) $e['zone_id'], 'vehicle' => (int) $e['vehicle_type_id'], 'market' => '' ) );
					++$pruned;
				}
			}
		}
		return array( 'applied' => $n, 'removed' => $pruned ) + self::list( $airport_id );
	}

	/**
	 * Set up an airport from our research in one call (Coverage batches, Noel 30 Nov):
	 * destinations (shared zones, outline from OpenStreetMap/Google), the local companies' directory profiles
	 * with their contacts and the prices on their websites, then our estimated prices (one company's price + 25%: see suggested()).
	 * Existing zones and profiles with the same name are reused, so it can be sent again to add or correct.
	 *
	 * in: {airport_id, apply:bool, zones:[{name, query?}], companies:[{name, summary, about:[para], location,
	 *      services:[], destinations:[], phone, whatsapp, email, website, prices_url, prices:[{zone, vehicle, one_way, round_trip}]}]}
	 */
	public static function setup( array $in ) {
		global $wpdb;
		$aid     = (int) ( $in['airport_id'] ?? 0 );
		$airport = ATC_Catalog::airport( $aid );
		if ( ! $airport ) {
			return new WP_Error( 'atc_airport', 'Unknown airport.', array( 'status' => 404 ) );
		}
		$report = array( 'zones' => array(), 'companies' => array() );

		// Destinations.
		$zone_ids = array();
		foreach ( ATC_Catalog::zones( $aid ) as $z ) {
			if ( empty( $z['party_id'] ) ) {
				$zone_ids[ strtolower( trim( (string) $z['name'] ) ) ] = (int) $z['id'];
			}
		}
		foreach ( (array) ( $in['zones'] ?? array() ) as $z ) {
			$name = trim( sanitize_text_field( (string) ( is_array( $z ) ? ( $z['name'] ?? '' ) : $z ) ) );
			if ( '' === $name ) {
				continue;
			}
			$key = strtolower( $name );
			if ( isset( $zone_ids[ $key ] ) ) {
				$report['zones'][] = array( 'name' => $name, 'id' => $zone_ids[ $key ], 'result' => 'existing' );
				continue;
			}
			$q     = is_array( $z ) && ! empty( $z['query'] ) ? (string) $z['query'] : $name . ( false === stripos( $name, (string) $airport['city'] ) ? ', ' . $airport['city'] : '' );
			$point = null;
			[ $f ] = ATC_Geo::find_place( $q, (float) $airport['lat'], (float) $airport['lng'] );
			if ( is_array( $f ) && ! empty( $f['lat'] ) ) {
				$point = array( 'lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'name' => $name );
			}
			$shape = ATC_Geo::best_shape( $q, $airport, $point );
			if ( ! $shape ) {
				$report['zones'][] = array( 'name' => $name, 'result' => 'no_shape' );
				continue;
			}
			$r = ATC_Catalog::save_zone( array( 'name' => $name, 'airport_id' => $aid, 'polygon' => $shape['polygon'] ) );
			if ( is_wp_error( $r ) ) {
				$report['zones'][] = array( 'name' => $name, 'result' => 'error', 'why' => $r->get_error_message() );
				continue;
			}
			$zid               = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'zones' ) . ' WHERE airport_id = %d AND name = %s AND party_id IS NULL ORDER BY id DESC LIMIT 1', $aid, $name ) ); // phpcs:ignore
			$zone_ids[ $key ]  = $zid;
			$report['zones'][] = array( 'name' => $name, 'id' => $zid, 'result' => 'created', 'shape' => $shape['label'] . ' · ' . $shape['kind'], 'km2' => $shape['km2'], 'approx' => $shape['approx'] );
		}

		// Companies.
		$term = '';
		if ( taxonomy_exists( ATC_Directory::TAX ) && '' !== trim( (string) $airport['city'] ) ) {
			$t    = term_exists( (string) $airport['city'], ATC_Directory::TAX ) ?: wp_insert_term( (string) $airport['city'], ATC_Directory::TAX );
			$term = is_array( $t ) ? (int) $t['term_id'] : (int) $t;
		}
		foreach ( (array) ( $in['companies'] ?? array() ) as $c ) {
			$name = trim( sanitize_text_field( (string) ( $c['name'] ?? '' ) ) );
			if ( '' === $name ) {
				continue;
			}
			$pid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title = %s AND post_status IN ('publish','draft') ORDER BY ID LIMIT 1", ATC_Directory::PT, $name ) ); // phpcs:ignore
			$new = ! $pid;
			if ( $new ) {
				$content = '';
				foreach ( (array) ( $c['about'] ?? array() ) as $p ) {
					$content .= '<p>' . esc_html( (string) $p ) . '</p>';
				}
				$pid = wp_insert_post( array( 'post_type' => ATC_Directory::PT, 'post_title' => $name, 'post_status' => 'publish', 'post_content' => $content ), true );
				if ( is_wp_error( $pid ) ) {
					$report['companies'][] = array( 'name' => $name, 'result' => 'error', 'why' => $pid->get_error_message() );
					continue;
				}
				$loc = (string) ( $c['location'] ?? ( $airport['city'] . ', ' . $airport['country'] ) );
				update_post_meta(
					$pid,
					'_atc',
					array(
						'seo_title'    => $name . ': airport transfers',
						'seo_desc'     => 'Book a private airport transfer with ' . $name . ' in ' . $loc . ': professional drivers and a fixed price paid online.',
						'og_image'     => 'https://airporttransportation.com/wp-content/uploads/2026/10/airport-transportation-pickup.webp',
						'h1'           => $name,
						'logo'         => '',
						'category'     => 'Ground Transportation',
						'location'     => $loc,
						'summary'      => sanitize_text_field( (string) ( $c['summary'] ?? '' ) ),
						'services'     => array_values( array_map( 'sanitize_text_field', (array) ( $c['services'] ?? array() ) ) ),
						'destinations' => array_values( array_map( 'sanitize_text_field', (array) ( $c['destinations'] ?? array() ) ) ),
						'phone'        => sanitize_text_field( (string) ( $c['phone'] ?? '' ) ),
						'whatsapp'     => sanitize_text_field( (string) ( $c['whatsapp'] ?? '' ) ),
						'website'      => '',
						'address'      => '',
					)
				);
				update_post_meta( $pid, '_atc_src', 'coverage' );
				if ( $term ) {
					wp_set_object_terms( $pid, array( $term ), ATC_Directory::TAX, true );
				}
			}
			$contact = array_filter(
				array(
					'email'      => sanitize_text_field( (string) ( $c['email'] ?? '' ) ),
					'phone'      => sanitize_text_field( (string) ( $c['phone'] ?? '' ) ),
					'whatsapp'   => sanitize_text_field( (string) ( $c['whatsapp'] ?? '' ) ),
					'website'    => esc_url_raw( (string) ( $c['website'] ?? '' ) ),
					'confidence' => 'Medium',
				)
			);
			if ( $contact ) {
				$old = (array) get_post_meta( $pid, ATC_Directory::CLAIM_CONTACT, true );
				update_post_meta( $pid, ATC_Directory::CLAIM_CONTACT, array_merge( $old, $contact ) );
			}
			self::link( $pid, $aid );
			$rows = array();
			$miss = array();
			foreach ( (array) ( $c['prices'] ?? array() ) as $p ) {
				$zk = strtolower( trim( (string) ( $p['zone'] ?? '' ) ) );
				if ( ! isset( $zone_ids[ $zk ] ) ) {
					$miss[] = (string) ( $p['zone'] ?? '' );
					continue;
				}
				$rows[] = array( 'zone_id' => $zone_ids[ $zk ], 'vehicle' => (int) ( $p['vehicle'] ?? 0 ), 'one_way' => $p['one_way'] ?? '', 'round_trip' => $p['round_trip'] ?? '' );
			}
			if ( $rows ) {
				self::save_prices( $pid, $aid, array( 'rows' => $rows, 'url' => (string) ( $c['prices_url'] ?? '' ) ) );
			}
			// A booking platform: prices only, never listed or invited.
			if ( ! empty( $c['reference'] ) ) {
				self::set_reference( array( (int) $pid ) );
			}
			$report['companies'][] = array( 'name' => $name, 'id' => (int) $pid, 'result' => $new ? 'created' : 'existing', 'prices' => count( $rows ), 'unknown_zones' => array_values( array_unique( $miss ) ), 'email' => $contact['email'] ?? '' );
		}

		if ( ! empty( $in['apply'] ) ) {
			$a                 = self::apply( $aid );
			$report['applied'] = $a['applied'];
		}
		$list                = self::list( $aid );
		$report['suggested'] = $list['suggested'];
		delete_transient( ATC_Coverage::CACHE );
		ATC_Install::log( 'airport', $aid, 'coverage_setup', array( 'zones' => count( $report['zones'] ), 'companies' => count( $report['companies'] ) ) );
		return $report;
	}
}
