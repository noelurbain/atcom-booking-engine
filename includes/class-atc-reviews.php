<?php
/**
 * Reviews shown on the site ("Airport Transportation happy customers", on the home page, booking pages,
 * route pages and Destinations). Two real sources, newest first:
 * - ratings travelers leave after their ride (4–5 stars with a comment), from our reviews table;
 * - real reviews copied from public platforms (Tripadvisor…), kept in the option atc_public_reviews,
 *   each with its platform name and a link to the original review.
 * Nothing is invented here: an empty list shows nothing.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Reviews {

	const OPT = 'atc_public_reviews';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/control/reviews/public',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					'callback'            => static fn() => rest_ensure_response( array( 'public' => self::curated(), 'shown' => self::latest( 8 ) ) ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					// {reviews:[{name, date:"YYYY-MM", rating, title, text, source, url, place}]} replaces the list.
					'callback'            => static function ( WP_REST_Request $r ) {
						$out = array();
						foreach ( (array) ( $r->get_json_params()['reviews'] ?? array() ) as $x ) {
							$x    = (array) $x;
							$text = trim( sanitize_textarea_field( (string) ( $x['text'] ?? '' ) ) );
							$name = trim( sanitize_text_field( (string) ( $x['name'] ?? '' ) ) );
							$date = preg_match( '/^\d{4}-\d{2}$/', (string) ( $x['date'] ?? '' ) ) ? (string) $x['date'] : '';
							if ( '' === $text || '' === $name || '' === $date ) {
								continue;
							}
							$out[] = array(
								'name'   => mb_substr( $name, 0, 60 ),
								'date'   => $date,
								'rating' => max( 1, min( 5, (int) ( $x['rating'] ?? 5 ) ) ),
								'title'  => mb_substr( trim( sanitize_text_field( (string) ( $x['title'] ?? '' ) ) ), 0, 120 ),
								'text'   => mb_substr( $text, 0, 600 ),
								'source' => mb_substr( trim( sanitize_text_field( (string) ( $x['source'] ?? '' ) ) ), 0, 40 ),
								'url'    => esc_url_raw( (string) ( $x['url'] ?? '' ) ),
								'place'  => mb_substr( trim( sanitize_text_field( (string) ( $x['place'] ?? '' ) ) ), 0, 60 ),
							);
						}
						update_option( self::OPT, $out, false );
						return rest_ensure_response( array( 'saved' => count( $out ), 'shown' => self::latest( 8 ) ) );
					},
				),
			)
		);
	}

	public static function curated(): array {
		$v = get_option( self::OPT, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Newest real reviews, mixed: our riders' ratings (4–5 stars, with a comment) and the platform reviews.
	 * Each: text, name, when ("March 2026"), rating, source ("Verified ride" or the platform), url, place, ym.
	 */
	public static function latest( int $n = 4 ): array {
		global $wpdb;
		$all  = array();
		$rows = $wpdb->get_results(
			'SELECT r.rating, r.comment, r.created_at, b.first_name, b.last_name, b.snapshot FROM ' . ATC_Schema::table( 'reviews' ) . ' r
			JOIN ' . ATC_Schema::table( 'bookings' ) . " b ON b.id = r.booking_id
			WHERE r.status = 'published' AND r.rating >= 4 AND r.comment IS NOT NULL AND CHAR_LENGTH(TRIM(r.comment)) >= 15
			ORDER BY r.created_at DESC LIMIT 20",
			ARRAY_A
		); // phpcs:ignore
		foreach ( (array) $rows as $r ) {
			$s     = json_decode( (string) $r['snapshot'], true );
			$s     = is_array( $s ) ? $s : array();
			$air   = ! empty( $s['airport_id'] ) ? ATC_Catalog::airport( (int) $s['airport_id'] ) : null;
			$place = $air ? (string) ( $air['city'] ?: $air['name'] ) : '';
			$last  = trim( (string) $r['last_name'] );
			$all[] = array(
				'text'   => trim( (string) $r['comment'] ),
				'name'   => trim( ucfirst( (string) $r['first_name'] ) . ( '' !== $last ? ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.' : '' ) ),
				'ym'     => substr( (string) $r['created_at'], 0, 7 ),
				'rating' => (int) $r['rating'],
				'source' => 'Verified ride',
				'url'    => '',
				'place'  => $place,
			);
		}
		foreach ( self::curated() as $c ) {
			if ( (int) $c['rating'] < 4 ) {
				continue;
			}
			$all[] = array(
				'text'   => $c['text'],
				'name'   => $c['name'],
				'ym'     => $c['date'],
				'rating' => (int) $c['rating'],
				'source' => $c['source'],
				'url'    => $c['url'],
				'place'  => $c['place'],
			);
		}
		usort( $all, static fn( $a, $b ) => strcmp( $b['ym'], $a['ym'] ) );
		foreach ( $all as &$a ) {
			$a['when'] = date_i18n( 'F Y', strtotime( $a['ym'] . '-01' ) );
		}
		unset( $a );
		return array_slice( $all, 0, max( 1, $n ) );
	}
}
