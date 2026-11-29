<?php
/**
 * Local companies at an airport: the transfer companies we found there (directory profiles), with their
 * contacts, the prices on their own websites, and where we are with them (invited to claim, asked for a
 * quote, answered, joined). Their prices are the benchmark for our estimated prices (median + 25%),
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
		return array( 'companies' => $rows, 'zones' => $est['zones'], 'vehicles' => $est['vehicles'], 'suggested' => self::suggested( $rows ) );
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

	/** Median price per destination and vehicle across the companies (one way, and round trip when they give one). */
	private static function suggested( array $companies ): array {
		$cells = array();
		foreach ( $companies as $c ) {
			foreach ( $c['prices']['rows'] as $r ) {
				$k = $r['zone_id'] . ':' . $r['vehicle'];
				$cells[ $k ]['zone_id']  = (int) $r['zone_id'];
				$cells[ $k ]['vehicle']  = (int) $r['vehicle'];
				$cells[ $k ]['one'][]    = (int) $r['one_way'];
				$cells[ $k ]['who'][]    = $c['name'] . ' ' . ATC_Book::money( (int) $r['one_way'] );
				if ( ! empty( $r['round_trip'] ) ) {
					$cells[ $k ]['rt'][] = (int) $r['round_trip'];
				}
			}
		}
		$median = static function ( array $v ): int {
			sort( $v );
			$n = count( $v );
			return $n % 2 ? $v[ intdiv( $n, 2 ) ] : (int) round( ( $v[ $n / 2 - 1 ] + $v[ $n / 2 ] ) / 2 );
		};
		$out = array();
		foreach ( $cells as $c ) {
			$out[] = array(
				'zone_id'    => $c['zone_id'],
				'vehicle'    => $c['vehicle'],
				'market'     => $median( $c['one'] ),
				'round_trip' => ! empty( $c['rt'] ) ? $median( $c['rt'] ) : null,
				'count'      => count( $c['one'] ),
				'who'        => implode( ', ', $c['who'] ),
			);
		}
		return $out;
	}

	/** Our estimated prices from the companies' median prices (every destination and vehicle where we have one). */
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
					'source'     => 'Median of ' . $s['count'] . ' local compan' . ( 1 === $s['count'] ? 'y' : 'ies' ) . ' (' . current_time( 'j M Y' ) . '): ' . $s['who'],
				)
			);
			if ( ! is_wp_error( $r ) ) {
				++$n;
			}
		}
		return array( 'applied' => $n ) + self::list( $airport_id );
	}
}
