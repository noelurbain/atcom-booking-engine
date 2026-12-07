<?php
/**
 * Group events (weddings, corporate, sports teams…), 7 Dec 2026. An event is one page under /events/
 * (e.g. /events/alaina-isaac-wedding/) with its own discount code. This adds:
 * - a booking box on the event page, already filled in (airport, venue, arrival and return dates);
 * - "hide from Google" (noindex) and an automatic 301 to /events/ once the event is over;
 * - the event stored on every booking made through it (its page visited, or its code used);
 * - Control → Events: bookings, revenue and the arrivals list per event;
 * - the event request form (theme, /events/) feeding a quote request in Control → Quotes.
 *
 * @package ATCOM
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Events {

	const OPT    = 'atc_group_events';
	const COOKIE = 'atc_event';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'after_event' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 99 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 22 );
		add_action( 'save_post_atc_message', array( __CLASS__, 'form_to_quote' ), 10, 3 );
	}

	/* ---------- Storage ---------- */

	public static function all(): array {
		$e = get_option( self::OPT, array() );
		return is_array( $e ) ? $e : array();
	}

	public static function get( int $id ): ?array {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	public static function for_page( int $page_id ): ?array {
		foreach ( self::all() as $e ) {
			if ( (int) $e['page_id'] === $page_id && 'archived' !== ( $e['status'] ?? '' ) ) {
				return $e;
			}
		}
		return null;
	}

	public static function save( array $in ) {
		$all = self::all();
		$id  = (int) ( $in['id'] ?? 0 );
		if ( $id && ! isset( $all[ $id ] ) ) {
			return new WP_Error( 'atc_event', 'Unknown event.', array( 'status' => 404 ) );
		}
		$s    = static fn( $k, $max = 190 ) => mb_substr( trim( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) ), 0, $max );
		$date = static fn( $k ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in[ $k ] ?? '' ) ) ? (string) $in[ $k ] : '';
		$name = $s( 'name' );
		if ( '' === $name ) {
			return new WP_Error( 'atc_event', 'Give the event a name.', array( 'status' => 400 ) );
		}
		$page = (int) ( $in['page_id'] ?? 0 );
		if ( ! $page && ! empty( $in['page'] ) ) {
			$path = trim( (string) wp_parse_url( (string) $in['page'], PHP_URL_PATH ), '/' );
			$p    = '' !== $path ? get_page_by_path( $path ) : null;
			$page = $p ? (int) $p->ID : 0;
		}
		if ( $page && 'page' !== get_post_type( $page ) ) {
			return new WP_Error( 'atc_event', 'The event page must be a page (e.g. /events/alaina-isaac-wedding/).', array( 'status' => 400 ) );
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) ( $in['code'] ?? '' ) ) );
		$e    = array(
			'id'          => $id ?: ( $all ? max( array_keys( $all ) ) + 1 : 1 ),
			'name'        => $name,
			'kind'        => sanitize_key( (string) ( $in['kind'] ?? '' ) ),
			'page_id'     => $page,
			'code'        => $code,
			'airport'     => strtoupper( $s( 'airport', 4 ) ),
			'dest'        => $s( 'dest', 255 ),
			'date_from'   => $date( 'date_from' ),
			'date_to'     => $date( 'date_to' ),
			'noindex'     => ! empty( $in['noindex'] ),
			'redirect'    => ! empty( $in['redirect'] ),
			'redirect_to' => '/' . trim( (string) wp_parse_url( (string) ( $in['redirect_to'] ?? '/events/' ), PHP_URL_PATH ), '/' ) . '/',
			'contact'     => $s( 'contact' ),
			'email'       => sanitize_email( (string) ( $in['email'] ?? '' ) ),
			'guests'      => max( 0, (int) ( $in['guests'] ?? 0 ) ),
			'notes'       => mb_substr( sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ), 0, 2000 ),
			'status'      => 'archived' === ( $in['status'] ?? '' ) ? 'archived' : 'active',
			'created_at'  => $id ? (string) $all[ $id ]['created_at'] : current_time( 'mysql', true ),
		);
		if ( '//' === $e['redirect_to'] ) {
			$e['redirect_to'] = '/events/';
		}
		$all[ $e['id'] ] = $e;
		update_option( self::OPT, $all, false );
		ATC_Install::log( 'event', (int) $e['id'], $id ? 'updated' : 'created', array( 'by' => get_current_user_id() ) );
		return self::row( $e );
	}

	/* ---------- Front end ---------- */

	private static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	private static function over( array $e ): bool {
		return '' !== $e['date_to'] && $e['date_to'] < self::today();
	}

	private static function current(): ?array {
		return is_page() ? self::for_page( (int) get_queried_object_id() ) : null;
	}

	/** After the last day of the event, its page answers 301 to /events/ (or the page chosen). */
	public static function after_event(): void {
		$e = self::current();
		if ( $e && $e['redirect'] && self::over( $e ) && ! current_user_can( 'edit_pages' ) ) {
			wp_safe_redirect( home_url( $e['redirect_to'] ), 301 );
			exit;
		}
	}

	public static function robots( array $r ): array {
		$e = self::current();
		if ( $e && $e['noindex'] ) {
			unset( $r['index'], $r['max-image-preview'] );
			$r['noindex'] = true;
			$r['follow']  = true;
		}
		return $r;
	}

	/** The booking box, filled in for the event, placed under the page's first section; remembers the event and its code. */
	public static function footer(): void {
		$e = self::current();
		if ( ! $e ) {
			return;
		}
		$from  = $e['date_from'] >= self::today() ? $e['date_from'] : '';
		$to    = $e['date_to'] >= self::today() && $e['date_to'] !== $e['date_from'] ? $e['date_to'] : '';
		$box   = '';
		if ( '' !== $e['airport'] && class_exists( 'ATC_Book' ) ) {
			$box = ATC_Book::search_box(
				array(
					'airport'     => $e['airport'],
					'to'          => $e['dest'],
					'date'        => $from,
					'trip'        => $to ? 'round_trip' : 'one_way',
					'return_date' => $to,
				)
			);
		}
		$code = $e['code'];
		?>
<section class="atc-band" id="atc-event-book"><div class="atc-wrap atc-narrow" style="margin:0 auto">
<h2 style="margin:0 0 6px"><?php echo esc_html( 'Book your airport transfer' ); ?></h2>
<p class="atc-muted" style="margin:0 0 14px"><?php echo esc_html( '' !== $code ? 'Airport, venue and dates are filled in for you. The event discount is applied at checkout.' : 'Airport, venue and dates are filled in for you.' ); ?></p>
		<?php echo $box; // phpcs:ignore -- built by the booking engine, escaped there ?>
</div></section>
<script>(function(){try{var d=new Date();d.setTime(d.getTime()+60*864e5);document.cookie='<?php echo esc_js( self::COOKIE ); ?>=<?php echo (int) $e['id']; ?>;path=/;expires='+d.toUTCString()+';SameSite=Lax';<?php if ( '' !== $code ) : ?>if(document.cookie.indexOf('atc_code=')<0){document.cookie='atc_code=<?php echo esc_js( $code ); ?>;path=/;max-age=2592000;SameSite=Lax';}<?php endif; ?>}catch(x){}
var b=document.getElementById('atc-event-book'),s=document.querySelector('main > section');if(b&&s&&s.parentNode){s.parentNode.insertBefore(b,s.nextSibling);}})();</script>
		<?php
	}

	/** Which event a booking came through: its code, else the event page the traveler visited (cookie, 60 days). */
	public static function for_booking( array $b ): int {
		$code = strtoupper( (string) ( $b['coupon_code'] ?? ( $b['snap']['coupon']['code'] ?? '' ) ) );
		foreach ( self::all() as $e ) {
			if ( '' !== $code && $code === $e['code'] ) {
				return (int) $e['id'];
			}
		}
		$c = isset( $_COOKIE[ self::COOKIE ] ) ? (int) $_COOKIE[ self::COOKIE ] : 0; // phpcs:ignore
		return $c && self::get( $c ) ? $c : 0;
	}

	/* ---------- Event form → quote request ---------- */

	/**
	 * The theme saves the event form as a Form message once its spam checks passed; this turns it into a
	 * quote request (Control → Quotes) so the local companies are asked for a price straight away.
	 */
	public static function form_to_quote( int $post_id, $post, bool $update ): void {
		if ( $update || 0 !== strpos( (string) $post->post_title, 'Event request' ) || ! class_exists( 'ATC_Quotes' ) ) {
			return;
		}
		$g     = static fn( $k ) => isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore -- nonce checked by the theme handler
		$air   = $g( 'airport' );
		$iata  = preg_match( '/\b([A-Z]{3})\b/', $air, $m ) ? $m[1] : $air;
		$date  = $g( 'date' );
		$day   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && $date >= self::today() ? $date : '';
		$kind  = $g( 'kind' );
		$msg   = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : ''; // phpcs:ignore
		$notes = trim( 'Event request (' . ( $kind ?: 'event' ) . '), ' . max( 0, (int) $g( 'guests' ) ) . " guests.\n" . $msg );
		if ( '' === $day ) {
			update_post_meta( $post_id, '_atc_quote', 'no future date: not sent to quotes' );
			return;
		}
		$req = new WP_REST_Request( 'POST', '/atc/v1/quotes' );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body(
			wp_json_encode(
				array(
					'name'          => $g( 'name' ),
					'email'         => $g( 'email' ),
					'date'          => $day,
					'place'         => $g( 'venue' ) ?: $air,
					'airport'       => $iata,
					'airport_label' => $air,
					'adults'        => min( 99, max( 1, (int) $g( 'guests' ) ) ),
					'reason'        => 'event',
					'notes'         => $notes,
				)
			)
		);
		$res = ATC_Quotes::rest_create( $req );
		$num = is_wp_error( $res ) ? '' : (string) ( $res->get_data()['number'] ?? '' );
		update_post_meta( $post_id, '_atc_quote', '' !== $num ? $num : ( is_wp_error( $res ) ? 'error: ' . $res->get_error_message() : 'not created' ) );
	}

	/* ---------- Control ---------- */

	private static function bookings( array $e ): array {
		global $wpdb;
		$t     = ATC_Schema::table( 'bookings' );
		$where = array( $wpdb->prepare( 'snapshot LIKE %s', '%"event":' . (int) $e['id'] . ',%' ), $wpdb->prepare( 'snapshot LIKE %s', '%"event":' . (int) $e['id'] . '}%' ) );
		if ( '' !== $e['code'] ) {
			$where[] = $wpdb->prepare( 'coupon_code = %s', $e['code'] );
		}
		return $wpdb->get_results( "SELECT id, number, status, first_name, last_name, email, phone, adults, children, total_cents, discount_cents, created_at FROM {$t} WHERE (" . implode( ' OR ', $where ) . ") AND number NOT LIKE 'DEMO%' ORDER BY id DESC", ARRAY_A ); // phpcs:ignore
	}

	private static function row( array $e, bool $detail = false ): array {
		$rows = self::bookings( $e );
		$paid = array_values( array_filter( $rows, static fn( $b ) => in_array( $b['status'], array( 'confirmed', 'completed' ), true ) ) );
		$out  = $e + array(
			'url'       => $e['page_id'] ? get_permalink( $e['page_id'] ) : '',
			'page'      => $e['page_id'] ? get_the_title( $e['page_id'] ) : '',
			'bookings'  => count( $paid ),
			'unpaid'    => count( $rows ) - count( $paid ),
			'revenue'   => array_sum( array_map( static fn( $b ) => (int) $b['total_cents'], $paid ) ),
			'discounts' => array_sum( array_map( static fn( $b ) => (int) $b['discount_cents'], $paid ) ),
			'guests'    => $e['guests'],
			'over'      => self::over( $e ),
			'share'     => $e['page_id'] && '' !== $e['code'] ? add_query_arg( 'code', $e['code'], get_permalink( $e['page_id'] ) ) : '',
		);
		if ( ! $detail ) {
			return $out;
		}
		global $wpdb;
		$out['rows']     = $rows;
		$out['arrivals'] = array();
		$ids             = array_map( static fn( $b ) => (int) $b['id'], $paid );
		if ( $ids ) {
			$legs = $wpdb->get_results( 'SELECT l.booking_id, l.direction, l.pickup_at, l.flight_airline, l.flight_number, l.flight_time, l.from_place, l.to_place, l.suitcases, l.party_id, l.status FROM ' . ATC_Schema::table( 'booking_legs' ) . ' l WHERE l.booking_id IN (' . implode( ',', $ids ) . ") AND l.status <> 'cancelled' ORDER BY l.pickup_at", ARRAY_A ); // phpcs:ignore
			$by   = array();
			foreach ( $paid as $b ) {
				$by[ (int) $b['id'] ] = $b;
			}
			foreach ( $legs as $l ) {
				$b = $by[ (int) $l['booking_id'] ];
				$p = $l['party_id'] ? ATC_Catalog::party( (int) $l['party_id'] ) : null;
				$out['arrivals'][] = array(
					'number'    => $b['number'],
					'name'      => trim( $b['first_name'] . ' ' . $b['last_name'] ),
					'phone'     => $b['phone'],
					'pax'       => (int) $b['adults'] + (int) $b['children'],
					'direction' => $l['direction'],
					'pickup_at' => $l['pickup_at'],
					'flight'    => trim( $l['flight_airline'] . ' ' . $l['flight_number'] ),
					'from'      => $l['from_place'],
					'to'        => $l['to_place'],
					'bags'      => (int) $l['suitcases'],
					'provider'  => $p ? $p['name'] : '',
				);
			}
		}
		return $out;
	}

	public static function routes(): void {
		$can = static fn() => current_user_can( 'atc_manage' );
		register_rest_route(
			'atc/v1',
			'/control/events',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static fn() => rest_ensure_response( array( 'events' => array_values( array_map( array( __CLASS__, 'row' ), array_reverse( self::all(), true ) ) ) ) ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$res = self::save( (array) $r->get_json_params() );
						return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
					},
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/events/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$e = self::get( (int) $r['id'] );
						return $e ? rest_ensure_response( self::row( $e, true ) ) : new WP_Error( 'atc_event', 'Unknown event.', array( 'status' => 404 ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$res = self::save( array( 'id' => (int) $r['id'] ) + (array) $r->get_json_params() );
						return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
					},
				),
			)
		);
	}
}
