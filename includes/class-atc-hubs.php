<?php
/**
 * Hub pages (a city with several airports: London, Paris, New York…): their "Choose your airport" cards
 * link to each airport's booking page. The "from USD …" on each card is worked out live from what can be
 * booked at that airport today (cheapest one-way price), so it follows providers' price changes.
 * A card for an airport with nothing bookable shows no price.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Hubs {

	public static function init(): void {
		add_filter( 'the_content', array( __CLASS__, 'live_prices' ), 20 );
		// The theme reads booking pages with get_the_content(), which takes the page's content from here.
		add_filter(
			'content_pagination',
			static function ( $pages, $post ) {
				if ( $post instanceof WP_Post && 'atc_booking' === $post->post_type && ! is_admin() ) {
					$pages = array_map( array( __CLASS__, 'live_prices' ), (array) $pages );
				}
				return $pages;
			},
			10,
			2
		);
	}

	public static function live_prices( $html ): string {
		$html = (string) $html;
		if ( ! is_singular( 'atc_booking' ) || false === strpos( (string) $html, '<li><a href="/' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'#<li><a href="/([a-z0-9-]+-airport-transportation)/?">(.*?)</a></li>#s',
			static function ( $m ) {
				$card  = preg_replace( '#\s*<p>from USD [0-9.,]+</p>#', '', $m[2] );
				$cents = self::from_cents( $m[1] );
				if ( $cents ) {
					$card = preg_replace( '#(\s*<div><span>Book from)#', ' <p>from ' . esc_html( ATC_Book::money( $cents ) ) . '</p>$1', $card, 1 );
				}
				return '<li><a href="/' . $m[1] . '">' . $card . '</a></li>';
			},
			$html
		);
	}

	/** Cheapest one-way price bookable today at the airport of a booking page, in cents (0 when none). */
	public static function from_cents( string $slug ): int {
		static $memo = array();
		if ( isset( $memo[ $slug ] ) ) {
			return $memo[ $slug ];
		}
		$key = 'atc_hubfrom_' . md5( $slug );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return $memo[ $slug ] = (int) $hit;
		}
		global $wpdb;
		$cents = 0;
		$page  = get_page_by_path( $slug, OBJECT, 'atc_booking' );
		$m     = $page ? get_post_meta( $page->ID, '_atc', true ) : array();
		$iata  = is_array( $m ) ? strtoupper( (string) ( $m['iata'] ?? '' ) ) : '';
		if ( preg_match( '/^[A-Z]{3}$/', $iata ) ) {
			$cents = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT MIN(x.retail_cents) FROM ' . ATC_Schema::table( 'services' ) . ' s
					JOIN ' . ATC_Schema::table( 'airports' ) . ' a ON a.id = s.airport_id AND a.iata = %s
					JOIN ' . ATC_Schema::table( 'parties' ) . " p ON p.id = s.party_id AND p.status = 'live'
					JOIN " . ATC_Schema::table( 'prices' ) . " x ON x.service_id = s.id AND x.valid_from IS NULL AND x.direction = 'one_way' AND x.retail_cents > 0
					WHERE s.status = 'live'",
					$iata
				)
			); // phpcs:ignore
		}
		set_transient( $key, $cents, 30 * MINUTE_IN_SECONDS );
		return $memo[ $slug ] = $cents;
	}
}
