<?php
/**
 * Airport guides (/airports/{iata}/, post type atc_airport) built from a short spec, with the same
 * section layout as the imported guides (About, operator, arrival tips, ground transportation, terminals,
 * airlines, facilities, FAQ, Book a transfer + map). Used by Control for booking pages that have no guide.
 *
 * POST /atc/v1/control/airport-guides {iata, name, icao?, city, country, address, terminals, aka?[], seo_title,
 *   seo_desc, html, faqs:[[q,a],…], status?}
 * GET  /atc/v1/control/airport-guides/missing  booking pages (published) with no guide.
 *
 * @package ATCOM
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Airport_Guides {

	/** The Google Maps embed key, taken from an existing guide's map (it is not stored in the plugin). */
	private static function map_key(): string {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_type = 'atc_airport' AND post_status = 'publish' AND post_content LIKE '%maps/embed%' LIMIT 5" ) as $c ) { // phpcs:ignore
			if ( preg_match( '/maps\/embed\/v1\/place\?key=([A-Za-z0-9_\-]+)/', $c, $m ) ) {
				return $m[1];
			}
		}
		return '';
	}

	/** Published booking page for an IATA code, or null. */
	private static function booking( string $iata ): ?WP_Post {
		foreach ( get_posts( array( 'post_type' => 'atc_booking', 'post_status' => 'publish', 'posts_per_page' => -1 ) ) as $b ) {
			$m = get_post_meta( $b->ID, '_atc', true );
			if ( is_array( $m ) && strtoupper( (string) ( $m['iata'] ?? '' ) ) === $iata ) {
				return $b;
			}
		}
		return null;
	}

	/** Write guides from data/guides/{IATA}.json (specs shipped with the plugin). in: {iatas:[…]} or {all:true} */
	public static function import( array $in ): array {
		$dir   = ATC_DIR . 'data/guides/';
		$files = ! empty( $in['all'] ) ? glob( $dir . '*.json' ) : array_map( static fn( $c ) => $dir . strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $c ) ) . '.json', (array) ( $in['iatas'] ?? array() ) );
		$out   = array();
		foreach ( (array) $files as $f ) {
			$code = basename( $f, '.json' );
			if ( ! is_readable( $f ) ) {
				$out[ $code ] = 'no spec file';
				continue;
			}
			$d   = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore
			$res = is_array( $d ) ? self::save( $d ) : new WP_Error( 'atc_guide', 'Bad JSON.' );
			$out[ $code ] = is_wp_error( $res ) ? $res->get_error_message() : $res;
		}
		return $out;
	}

	public static function missing(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'atc_booking', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $b ) {
			$m    = get_post_meta( $b->ID, '_atc', true );
			$iata = is_array( $m ) ? strtoupper( (string) ( $m['iata'] ?? '' ) ) : '';
			if ( ! $iata || get_page_by_path( strtolower( $iata ), OBJECT, 'atc_airport' ) ) {
				continue;
			}
			$out[] = array( 'iata' => $iata, 'booking' => $b->post_title, 'booking_url' => get_permalink( $b ), 'country' => (string) ( $m['country'] ?? '' ) );
		}
		return array( 'count' => count( $out ), 'missing' => $out );
	}

	/** Create (or update, same IATA) a guide. */
	public static function save( array $d ) {
		foreach ( array( 'iata', 'name', 'city', 'country', 'address', 'terminals', 'seo_title', 'seo_desc', 'html', 'faqs' ) as $k ) {
			if ( empty( $d[ $k ] ) ) {
				return new WP_Error( 'atc_guide', 'Missing ' . $k . '.', array( 'status' => 400 ) );
			}
		}
		$iata = strtoupper( (string) $d['iata'] );
		if ( ! preg_match( '/^[A-Z]{3}$/', $iata ) ) {
			return new WP_Error( 'atc_guide', 'Bad IATA code.', array( 'status' => 400 ) );
		}
		$n = count( (array) $d['faqs'] );
		if ( $n < 6 || $n > 15 ) {
			return new WP_Error( 'atc_guide', 'A guide has 6 to 15 FAQs (got ' . $n . ').', array( 'status' => 400 ) );
		}
		$tl = mb_strlen( $d['seo_title'] );
		$dl = mb_strlen( $d['seo_desc'] );
		if ( $tl < 40 || $tl > 60 || $dl < 130 || $dl > 160 ) {
			return new WP_Error( 'atc_guide', "Meta title must be 40-60 characters (got {$tl}) and description 130-160 (got {$dl}).", array( 'status' => 400 ) );
		}
		if ( false === stripos( (string) $d['html'], '<h2>About ' ) ) {
			return new WP_Error( 'atc_guide', 'The html starts with an "About {airport}" h2 section.', array( 'status' => 400 ) );
		}
		global $wpdb;
		$air = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'atc_airports WHERE iata = %s', $iata ), ARRAY_A ); // phpcs:ignore
		$lat = $air ? (float) $air['lat'] : (float) ( $d['lat'] ?? 0 );
		$lng = $air ? (float) $air['lng'] : (float) ( $d['lng'] ?? 0 );
		$tz  = $air ? (string) $air['timezone'] : (string) ( $d['timezone'] ?? '' );

		$faq = '<h2>Frequently asked questions</h2>' . "\n";
		foreach ( (array) $d['faqs'] as $f ) {
			$faq .= '<details><summary><span>' . esc_html( (string) $f[0] ) . '</span></summary><div><div><p>' . wp_kses_post( (string) $f[1] ) . "</p>\n</div></div></details>\n";
		}
		$key  = self::map_key();
		$map  = ( $key && ( $lat || $lng ) ) ? '<iframe title="Airport location" loading="lazy" src="https://www.google.com/maps/embed/v1/place?key=' . esc_attr( $key ) . '&amp;q=' . rawurlencode( number_format( $lat, 6, '.', '' ) . ',' . number_format( $lng, 6, '.', '' ) ) . '&amp;zoom=15"></iframe>' : '';
		$html = trim( wp_kses_post( (string) $d['html'] ) ) . "\n" . $faq . '<h2>Book a transfer</h2>' . "\n" . $map;

		$slug     = strtolower( $iata );
		$existing = get_page_by_path( $slug, OBJECT, 'atc_airport' );
		$post     = array(
			'post_type'    => 'atc_airport',
			'post_status'  => in_array( $d['status'] ?? 'publish', array( 'publish', 'draft' ), true ) ? ( $d['status'] ?? 'publish' ) : 'publish',
			'post_title'   => (string) $d['name'],
			'post_name'    => $slug,
			'post_excerpt' => (string) $d['seo_desc'],
			'post_content' => $html,
		);
		if ( $existing ) {
			$post['ID'] = $existing->ID;
		}
		$id = $existing ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$aka  = array_filter( array_map( 'strval', (array) ( $d['aka'] ?? array() ) ) );
		$book = self::booking( $iata );
		$facts = array(
			array( 'Name', (string) $d['name'] ),
			array( 'IATA code', $iata ),
		);
		if ( ! empty( $d['icao'] ) ) {
			$facts[] = array( 'ICAO code', strtoupper( (string) $d['icao'] ) );
		}
		$facts = array_merge(
			$facts,
			array(
				array( 'City', (string) $d['city'] ),
				array( 'Country', (string) $d['country'] ),
				array( 'Address', (string) $d['address'] ),
				array( 'Coordinates', number_format( $lat, 4, '.', '' ) . ', ' . number_format( $lng, 4, '.', '' ) ),
				array( 'Time zone', $tz ),
				array( 'Terminals', (string) $d['terminals'] ),
			)
		);
		update_post_meta(
			$id,
			'_atc',
			array(
				'seo_title'    => (string) $d['seo_title'],
				'seo_desc'     => (string) $d['seo_desc'],
				'og_image'     => 'https://airporttransportation.com/wp-content/uploads/2026/10/airport-transportation-pickup.webp',
				'h1'           => (string) $d['name'],
				'subtitle'     => $aka ? 'Also known as: ' . implode( ', ', $aka ) . '.' : '',
				'image'        => '',
				'iata'         => $iata,
				'icao'         => strtoupper( (string) ( $d['icao'] ?? '' ) ),
				'city'         => (string) $d['city'],
				'country'      => (string) $d['country'],
				'facts'        => $facts,
				'booking_path' => $book ? '/' . $book->post_name : '',
				'from'         => 0,
			)
		);
		update_post_meta( $id, '_atc_src', '/airports/' . $slug );
		$term = get_term_by( 'name', (string) $d['country'], 'atc_country' );
		if ( $term ) {
			wp_set_object_terms( $id, (int) $term->term_id, 'atc_country' );
		}
		delete_transient( 'atc_coverage_v1' );
		ATC_Install::log( 'airport_guide', (int) $id, $existing ? 'updated' : 'created', array( 'iata' => $iata ) );
		return array( 'id' => (int) $id, 'url' => get_permalink( $id ), 'updated' => (bool) $existing, 'faqs' => $n, 'country_term' => (bool) $term, 'booking_path' => $book ? '/' . $book->post_name : '' );
	}
}
