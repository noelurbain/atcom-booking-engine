<?php
/**
 * Traveler account, without a password: on Manage booking a traveler types their email and we send a link
 * (valid 24 hours) to /my-bookings/, which lists every booking made with that email, each with its own
 * Manage booking link. Nothing to remember, nothing to sign up for.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Account {

	const PATH = 'my-bookings';
	const TTL  = DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 2 ); // after ATC_I18n::start (1), so it is translated
	}

	private static function sign( string $data ): string {
		return substr( hash_hmac( 'sha256', $data, wp_salt( 'auth' ) . 'atc-account' ), 0, 32 );
	}

	public static function token( string $email ): string {
		$exp  = time() + self::TTL;
		$data = strtolower( trim( $email ) ) . '|' . $exp;
		return rtrim( strtr( base64_encode( $data . '|' . self::sign( $data ) ), '+/', '-_' ), '=' );
	}

	/** The email in a valid token, or ''. */
	public static function email_of( string $t ): string {
		$raw = base64_decode( strtr( $t, '-_', '+/' ), true );
		if ( ! $raw || 2 !== substr_count( $raw, '|' ) ) {
			return '';
		}
		[ $email, $exp, $sig ] = explode( '|', $raw );
		if ( (int) $exp < time() || ! hash_equals( self::sign( $email . '|' . $exp ), $sig ) || ! is_email( $email ) ) {
			return '';
		}
		return $email;
	}

	private static function bookings( string $email ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'bookings' ) . " WHERE email = %s AND status IN ('confirmed','completed','cancelled') ORDER BY created_at DESC LIMIT 100", $email ) ); // phpcs:ignore
		return array_values( array_filter( array_map( static fn( $id ) => ATC_Checkout::find( '', (int) $id ), $ids ) ) );
	}

	/** The bookings of this email, short, for the app. */
	public static function summaries( string $email ): array {
		$out = array();
		foreach ( self::bookings( $email ) as $b ) {
			$s     = $b['snap'];
			$tz    = (string) ( $s['timezone'] ?? 'UTC' );
			$out[] = array(
				'number'  => $b['number'],
				'status'  => $b['status'],
				'route'   => ATC_Mail::subject_route( $b ),
				'pickup'  => ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'Y-m-d H:i' ),
				'when'    => ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'D j M Y, H:i' ),
				'vehicle' => (string) ( $s['vehicle'] ?? '' ),
				'total'   => ATC_Book::money( (int) $b['total_cents'] ),
				'url'     => ATC_Checkout::reservation_url( $b['number'], ATC_Checkout::key_of( $b ) ),
			);
		}
		return $out;
	}

	/** Manage booking → "See all my bookings": the link goes to the email, if it has bookings. Same answer either way. */
	public static function request( string $email ): array {
		$email = sanitize_email( $email );
		if ( is_email( $email ) && ATC_Partner::rate_ok( 'account_link', 5 ) ) {
			$list = self::bookings( $email );
			if ( $list ) {
				$url  = add_query_arg( 't', self::token( $email ), home_url( '/' . self::PATH . '/' ) );
				$body = ATC_Mail::p( 'Here is the link to see all the bookings made with this email. It works for 24 hours, on any device.' );
				ATC_Mail::send( $email, 'Your bookings', ATC_Mail::wrap( 'Your bookings', $body, 'See my bookings', $url ), array( 'kind' => 'account_link', 'lang' => (string) ( $list[0]['snap']['lang'] ?? '' ) ) );
			}
		}
		return array( 'ok' => true );
	}

	private static function is_here(): bool {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		return self::PATH === $path;
	}

	public static function maybe_render(): void {
		if ( ! self::is_here() ) {
			return;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter( 'pre_get_document_title', static fn() => 'My bookings · Airport Transportation' );
		add_filter( 'body_class', static fn( $c ) => array_merge( $c, array( 'ab-page' ) ) );
		$email = self::email_of( (string) ( $_GET['t'] ?? '' ) ); // phpcs:ignore
		get_header();
		echo '<section class="ab-wrap ab-main"><div class="ab-col" style="max-width:760px">';
		echo '<h1 class="ab-h1">My bookings</h1>';
		if ( '' === $email ) {
			echo '<div class="ab-nothing"><h2 class="ab-h3">This link has expired</h2><p>Ask for a new one on Manage booking: type your email and we send it again.</p><div class="ab-actions"><a class="ab-btn is-accent" href="' . esc_url( home_url( '/manage-booking/' ) ) . '">Manage booking</a></div></div>';
		} else {
			echo '<p class="ab-muted">Bookings made with <span translate="no">' . esc_html( $email ) . '</span>.</p>';
			$labels = array( 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled' );
			foreach ( self::bookings( $email ) as $b ) {
				$s    = $b['snap'];
				$tz   = (string) ( $s['timezone'] ?? 'UTC' );
				$when = ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'D j M Y, H:i' );
				$url  = ATC_Checkout::reservation_url( $b['number'], ATC_Checkout::key_of( $b ) );
				echo '<article class="ab-offer"><div class="ab-offer-main"><h2 class="ab-h3" style="margin:0"><span translate="no">' . esc_html( ATC_Mail::subject_route( $b ) ) . '</span></h2>';
				echo '<span>' . esc_html( $when ) . ' · <span translate="no">' . esc_html( $b['number'] ) . '</span> · ' . esc_html( $labels[ $b['status'] ] ?? ucfirst( $b['status'] ) ) . '</span></div>';
				echo '<div class="ab-price"><strong>' . esc_html( ATC_Book::money( (int) $b['total_cents'] ) ) . '</strong><a class="ab-btn is-accent" href="' . esc_url( $url ) . '">Open</a></div></article>';
			}
		}
		echo '</div></section>';
		get_footer();
		exit;
	}
}
