<?php
/**
 * Blog clean-up switches, per post (reversible, the post itself is kept):
 * - post meta _atc_noindex = 1      → <meta robots noindex,follow> and left out of the WordPress sitemap.
 * - post meta _atc_redirect_to = URL → a visit to the post answers 301 to that URL (merged into another page),
 *                                      also left out of the sitemap.
 * Control → POST /blog/flags applies them to a list of posts in one go (and can undo them).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Noindex {

	const NOINDEX  = '_atc_noindex';
	const REDIRECT = '_atc_redirect_to';

	/** Page types the switches work on. Airline and airport pages added 5 Dec 2026 (airline pages with no clicks, Noel). */
	const TYPES = array( 'post', 'atc_booking', 'atc_route', 'atc_airline', 'atc_airport' );

	public static function init(): void {
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 0 );
	}

	public static function robots( array $robots ): array {
		if ( is_singular() && get_post_meta( (int) get_queried_object_id(), self::NOINDEX, true ) ) {
			unset( $robots['index'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	public static function sitemap( array $args, string $post_type ): array {
		if ( ! in_array( $post_type, self::TYPES, true ) ) {
			return $args;
		}
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'AND',
			array( 'key' => self::NOINDEX, 'compare' => 'NOT EXISTS' ),
			array( 'key' => self::REDIRECT, 'compare' => 'NOT EXISTS' ),
		);
		return $args;
	}

	public static function redirect(): void {
		if ( ! is_singular( self::TYPES ) ) {
			return;
		}
		$to = (string) get_post_meta( (int) get_queried_object_id(), self::REDIRECT, true );
		if ( '' !== $to && wp_http_validate_url( $to ) ) {
			wp_safe_redirect( $to, 301, 'Airport Transportation' );
			exit;
		}
	}

	/**
	 * Apply or undo in bulk. $in: noindex => [ids], redirect => { id: url }, undo => [ids] (clears both).
	 * Only published blog posts are touched; redirect targets must be on this site.
	 */
	public static function apply( array $in ): array {
		$done = array( 'noindex' => 0, 'redirect' => 0, 'undo' => 0, 'skipped' => array() );
		$ok   = static fn( $id ) => in_array( get_post_type( $id ), self::TYPES, true ) && 'publish' === get_post_status( $id );
		foreach ( array_map( 'intval', (array) ( $in['noindex'] ?? array() ) ) as $id ) {
			if ( ! $ok( $id ) ) {
				$done['skipped'][] = $id;
				continue;
			}
			update_post_meta( $id, self::NOINDEX, 1 );
			++$done['noindex'];
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( (array) ( $in['redirect'] ?? array() ) as $id => $url ) {
			$id  = (int) $id;
			$url = esc_url_raw( (string) $url );
			if ( ! $ok( $id ) || wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
				$done['skipped'][] = $id;
				continue;
			}
			update_post_meta( $id, self::REDIRECT, $url );
			++$done['redirect'];
		}
		foreach ( array_map( 'intval', (array) ( $in['undo'] ?? array() ) ) as $id ) {
			delete_post_meta( $id, self::NOINDEX );
			delete_post_meta( $id, self::REDIRECT );
			++$done['undo'];
		}
		ATC_Install::log( 'blog', 0, 'flags', array( 'noindex' => $done['noindex'], 'redirect' => $done['redirect'], 'undo' => $done['undo'] ) );
		return $done;
	}
}
