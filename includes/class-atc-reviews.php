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

	const OPT     = 'atc_public_reviews';
	const OPT_CAT = 'atc_public_reviews_cat'; // Tripadvisor reviews of our Cancún service (Noel, 3 Dec 2026)

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'atc_reviews_page', array( __CLASS__, 'page' ) );
	}

	/** Clean one platform review; null when incomplete. */
	private static function clean( array $x ): ?array {
		$text = trim( sanitize_textarea_field( (string) ( $x['text'] ?? '' ) ) );
		$name = trim( sanitize_text_field( (string) ( $x['name'] ?? '' ) ) );
		$date = preg_match( '/^\d{4}-\d{2}$/', (string) ( $x['date'] ?? '' ) ) ? (string) $x['date'] : '';
		if ( '' === $text || '' === $date ) {
			return null;
		}
		return array(
			'name'   => mb_substr( '' !== $name ? $name : 'Tripadvisor traveler', 0, 60 ),
			'date'   => $date,
			'rating' => max( 1, min( 5, (int) ( $x['rating'] ?? 5 ) ) ),
			'title'  => mb_substr( trim( sanitize_text_field( (string) ( $x['title'] ?? '' ) ) ), 0, 120 ),
			'text'   => mb_substr( $text, 0, 900 ),
			'source' => mb_substr( trim( sanitize_text_field( (string) ( $x['source'] ?? 'Tripadvisor' ) ) ), 0, 40 ) ?: 'Tripadvisor',
			'url'    => esc_url_raw( (string) ( $x['url'] ?? '' ) ),
			'place'  => mb_substr( trim( sanitize_text_field( (string) ( $x['place'] ?? '' ) ) ), 0, 60 ),
		);
	}

	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/control/reviews/ask',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				'callback'            => static fn( WP_REST_Request $r ) => rest_ensure_response( self::ask( (array) $r->get_json_params() ) ),
			)
		);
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
						$b   = (array) $r->get_json_params();
						$out = array();
						foreach ( (array) ( $b['reviews'] ?? array() ) as $x ) {
							$c = self::clean( (array) $x );
							if ( $c ) {
								$out[] = $c;
							}
						}
						$opt = 'cat' === ( $b['set'] ?? '' ) ? self::OPT_CAT : self::OPT;
						update_option( $opt, $out, false );
						return rest_ensure_response( array( 'saved' => count( $out ), 'set' => $opt, 'shown' => self::latest( 8 ) ) );
					},
				),
			)
		);
	}

	/**
	 * POST /control/reviews/ask {numbers:[…], test_to?:email}: personal rating emails for finished rides
	 * that were never asked and not rated. Skips anything else and says why.
	 */
	public static function ask( array $b ): array {
		$out = array( 'sent' => array(), 'skipped' => array() );
		foreach ( array_slice( (array) ( $b['numbers'] ?? array() ), 0, 50 ) as $n ) {
			$bk = ATC_Checkout::find( strtoupper( sanitize_key( (string) $n ) ) );
			if ( ! $bk ) {
				$out['skipped'][] = $n . ': not found';
				continue;
			}
			if ( ATC_Manage::reviewed( (int) $bk['id'] ) ) {
				$out['skipped'][] = $n . ': already rated';
				continue;
			}
			if ( ! ATC_Manage::can_review( $bk ) ) {
				$out['skipped'][] = $n . ': not ridden yet or not confirmed';
				continue;
			}
			$test = sanitize_email( (string) ( $b['test_to'] ?? '' ) );
			if ( '' === $test && ! empty( $bk['snap']['review_asked'] ) ) {
				$out['skipped'][] = $n . ': already asked on ' . $bk['snap']['review_asked'];
				continue;
			}
			if ( ATC_Mail::review_ask_personal( $bk, $test ) ) {
				$out['sent'][] = $n . ( $test ? ' (test to ' . $test . ')' : '' );
			} else {
				$out['skipped'][] = $n . ': email failed';
			}
		}
		return $out;
	}

	public static function curated( string $opt = self::OPT ): array {
		$v = get_option( $opt, array() );
		return is_array( $v ) ? $v : array();
	}

	/** Lowest rating shown to visitors (Noel decides between 4 and 3; default 4). */
	public static function min_rating(): int {
		return max( 3, min( 5, (int) get_option( 'atc_reviews_min', 4 ) ) );
	}

	/**
	 * Every real review, newest first. Each: text ('' = stars only), name, ym, when, rating, source, url, place.
	 * $min: lowest rating; $text: only reviews with words.
	 */
	public static function all( int $min = 4, bool $text = false ): array {
		global $wpdb;
		$all  = array();
		$rows = $wpdb->get_results(
			'SELECT r.rating, r.comment, r.created_at, b.first_name, b.last_name, b.snapshot FROM ' . ATC_Schema::table( 'reviews' ) . ' r
			JOIN ' . ATC_Schema::table( 'bookings' ) . " b ON b.id = r.booking_id
			WHERE r.status = 'published' ORDER BY r.created_at DESC LIMIT 500",
			ARRAY_A
		); // phpcs:ignore
		foreach ( (array) $rows as $r ) {
			$s     = json_decode( (string) $r['snapshot'], true );
			$s     = is_array( $s ) ? $s : array();
			$air   = ! empty( $s['airport_id'] ) ? ATC_Catalog::airport( (int) $s['airport_id'] ) : null;
			$last  = trim( (string) $r['last_name'] );
			$all[] = array(
				'text'   => trim( (string) $r['comment'] ),
				'name'   => trim( ucfirst( trim( (string) $r['first_name'] ) ) . ( '' !== $last ? ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.' : '' ) ),
				'ym'     => substr( (string) $r['created_at'], 0, 7 ),
				'rating' => (int) $r['rating'],
				'source' => 'Verified ride',
				'url'    => '',
				'place'  => $air ? (string) ( $air['city'] ?: $air['name'] ) : '',
				'iata'   => $air ? strtoupper( (string) $air['iata'] ) : '',
			);
		}
		foreach ( array( self::OPT, self::OPT_CAT ) as $opt ) {
			foreach ( self::curated( $opt ) as $c ) {
				$all[] = array(
					'text'   => $c['text'],
					'name'   => $c['name'],
					'ym'     => $c['date'],
					'rating' => (int) $c['rating'],
					'source' => $c['source'],
					'url'    => $c['url'],
					'place'  => $c['place'],
					'iata'   => '',
				);
			}
		}
		$all = array_values( array_filter( $all, static fn( $a ) => $a['rating'] >= $min && ( ! $text || mb_strlen( $a['text'] ) >= 15 ) ) );
		usort( $all, static fn( $a, $b ) => strcmp( $b['ym'], $a['ym'] ) );
		foreach ( $all as &$a ) {
			$a['when'] = date_i18n( 'F Y', strtotime( $a['ym'] . '-01' ) );
		}
		unset( $a );
		return $all;
	}

	/**
	 * The newest reviews with words, for the block on the home, booking, route and Destinations pages.
	 * On a booking page (or a route page under one), that airport's reviews come first: rides from that
	 * airport, and platform reviews whose place is the airport's city or one of its destinations (Noel,
	 * 5 Dec 2026). The rest of the site's reviews fill the block after them.
	 */
	public static function latest( int $n = 4 ): array {
		$all  = self::all( max( 4, self::min_rating() ), true );
		$here = self::page_airport();
		if ( $here ) {
			$names = self::place_names( $here );
			$local = array();
			$other = array();
			foreach ( $all as $r ) {
				$is = ( '' !== $r['iata'] && $r['iata'] === $here['iata'] ) || ( '' === $r['iata'] && '' !== $r['place'] && isset( $names[ self::norm( $r['place'] ) ] ) );
				if ( $is ) {
					$local[] = $r;
				} else {
					$other[] = $r;
				}
			}
			$all = array_merge( $local, $other );
		}
		return array_slice( $all, 0, max( 1, $n ) );
	}

	/** The airport row (with iata) of the booking or route page being shown, else null. */
	private static function page_airport(): ?array {
		if ( ! is_singular( array( 'atc_booking', 'atc_route' ) ) ) {
			return null;
		}
		$id = (int) get_queried_object_id();
		$m  = get_post_meta( $id, '_atc', true );
		$m  = is_array( $m ) ? $m : array();
		if ( 'atc_route' === get_post_type( $id ) ) {
			$parent = ! empty( $m['parent'] ) ? get_page_by_path( trim( (string) $m['parent'], '/' ), OBJECT, 'atc_booking' ) : null;
			$m      = $parent ? get_post_meta( $parent->ID, '_atc', true ) : array();
			$m      = is_array( $m ) ? $m : array();
		}
		$iata = strtoupper( trim( (string) ( $m['iata'] ?? '' ) ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $iata ) ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, iata, name, city FROM ' . ATC_Schema::table( 'airports' ) . ' WHERE iata = %s', $iata ), ARRAY_A ); // phpcs:ignore
		return $row ?: null;
	}

	/** Place names that count as this airport: its city, its name and its active destinations. */
	private static function place_names( array $air ): array {
		$out = array();
		foreach ( array( $air['city'], $air['name'] ) as $s ) {
			$out[ self::norm( (string) $s ) ] = true;
		}
		foreach ( ATC_Catalog::zones( (int) $air['id'] ) as $z ) {
			$out[ self::norm( (string) $z['name'] ) ] = true;
		}
		// Region names travelers use that are not a destination of their own.
		$regions = array( 'CUN' => array( 'riviera maya', 'mexican caribbean' ), 'SJD' => array( 'los cabos', 'cabo' ), 'PVR' => array( 'riviera nayarit', 'vallarta' ) );
		foreach ( $regions[ strtoupper( (string) $air['iata'] ) ] ?? array() as $s ) {
			$out[ $s ] = true;
		}
		unset( $out[''] );
		return $out;
	}

	private static function norm( string $s ): string {
		return strtolower( trim( remove_accents( $s ) ) );
	}

	/** One review card (same look as the block in the theme). */
	public static function card( array $r ): string {
		$stars = str_repeat( '★', $r['rating'] ) . str_repeat( '☆', 5 - $r['rating'] );
		$src   = $r['url'] ? '<a class="atc-review-src" href="' . esc_url( $r['url'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $r['source'] ) . '</a>' : '<span class="atc-review-src">' . esc_html( $r['source'] ) . '</span>';
		$quote = '' !== $r['text'] ? '<blockquote>“' . esc_html( $r['text'] ) . '”</blockquote>' : '<p class="atc-muted" style="margin:0">Rated their ride ' . (int) $r['rating'] . ' out of 5.</p>';
		return '<figure class="atc-review"><div class="atc-review-top"><span class="atc-stars" aria-label="' . (int) $r['rating'] . ' out of 5 stars">' . esc_html( $stars ) . '</span>' . $src . '</div>' . $quote
			. '<figcaption><span class="atc-avatar" role="img" aria-label="' . esc_attr( $r['name'] ) . '"></span><span><strong>' . esc_html( $r['name'] ) . '</strong><small>' . esc_html( $r['when'] . ( $r['place'] ? ' · ' . $r['place'] : '' ) ) . '</small></span></figcaption></figure>';
	}

	/**
	 * [atc_reviews_page]: /reviews, every review from the lowest rating set (default 4 stars).
	 * Our team can preview other floors with ?min=3 (or 4, 5).
	 */
	public static function page(): string {
		$min = self::min_rating();
		if ( isset( $_GET['min'] ) && current_user_can( 'edit_posts' ) ) { // phpcs:ignore
			$min = max( 1, min( 5, (int) $_GET['min'] ) ); // phpcs:ignore
		}
		$list = self::all( $min );
		if ( ! $list ) {
			return '<p class="atc-muted">No reviews yet.</p>';
		}
		$count = array( 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 );
		$sum   = 0;
		foreach ( $list as $r ) {
			++$count[ $r['rating'] ];
			$sum += $r['rating'];
		}
		$avg  = round( $sum / count( $list ), 1 );
		$head = '<p class="atc-muted" style="margin:0 0 24px">' . esc_html( number_format_i18n( count( $list ) ) ) . ' reviews shown here · average ' . esc_html( number_format_i18n( $avg, 1 ) ) . ' out of 5';
		foreach ( $count as $k => $v ) {
			if ( $v ) {
				$head .= ' · ' . $k . '★ ' . $v;
			}
		}
		$head .= '. Reviews left after a ride on our site are marked “Verified ride”; the others link to the original review on Tripadvisor.</p>';
		if ( $min < self::min_rating() || $min !== self::min_rating() ) {
			$head = '<p class="atc-alert" style="background:#FFF4E5;padding:10px 14px;border-radius:12px">Team preview: reviews from ' . (int) $min . ' stars (visitors see from ' . self::min_rating() . ' stars).</p>' . $head;
		}
		return '<div class="atc-reviews-page">' . $head . '<div class="atc-grid is-3">' . implode( '', array_map( array( __CLASS__, 'card' ), $list ) ) . '</div></div>';
	}
}
