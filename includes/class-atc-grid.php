<?php
/**
 * /destinations/grid: every published booking page as the homepage shows it (photo, IATA chip, title,
 * country and "from" price), so Noel can review the photos side by side. Not linked anywhere and noindex.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Grid {

	const PATH = 'destinations/grid';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	private static function is_grid(): bool {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		return self::PATH === $path;
	}

	public static function maybe_render(): void {
		if ( ! self::is_grid() || ! function_exists( 'atc_featured_url' ) ) {
			return;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		nocache_headers();
		add_filter( 'wp_robots', static fn( $r ) => array( 'noindex' => true, 'nofollow' => true ) );
		add_filter( 'pre_get_document_title', static fn() => 'All destinations (photo review) – Airport Transportation' );

		$posts = get_posts(
			array(
				'post_type'      => 'atc_booking',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$home  = array( 'cancun-airport-transportation', 'puerto-vallarta-airport-transportation', 'cabo-airport-transportation', 'punta-cana-airport-transportation', 'miami-airport-transportation', 'istanbul-airport-transportation', 'athens-airport-transportation', 'rome-airport-transportation', 'london-airport-transportation', 'paris-airport-transportation' );
		usort(
			$posts,
			static function ( $a, $b ) use ( $home ) {
				$x = array_search( $a->post_name, $home, true );
				$y = array_search( $b->post_name, $home, true );
				$x = false === $x ? 999 : $x;
				$y = false === $y ? 999 : $y;
				return $x <=> $y ?: strcasecmp( $a->post_title, $b->post_title );
			}
		);
		// Coverage (Control → Coverage) gives each booking page its state and Google volume; bookings are counted all time.
		$info = array(); // page id => [state, volume, airport ids]
		if ( class_exists( 'ATC_Coverage' ) ) {
			$rep = ATC_Coverage::report();
			foreach ( (array) ( $rep['rows'] ?? array() ) as $r ) {
				$pid = (int) ( $r['page']['id'] ?? 0 );
				if ( ! $pid ) {
					continue;
				}
				$i = $info[ $pid ] ?? array( 'state' => '', 'volume' => null, 'airports' => array() );
				if ( 'sells' === $r['state'] || '' === $i['state'] ) {
					$i['state'] = (string) $r['state'];
				}
				if ( null !== $r['volume'] ) {
					$i['volume'] = max( (int) $i['volume'], (int) $r['volume'] );
				}
				if ( ! empty( $r['id'] ) ) {
					$i['airports'][] = (int) $r['id'];
				}
				$info[ $pid ] = $i;
			}
		}
		global $wpdb;
		$books = array();
		foreach ( $wpdb->get_results( 'SELECT sv.airport_id a, COUNT(DISTINCT b.id) n FROM ' . ATC_Schema::table( 'bookings' ) . ' b JOIN ' . ATC_Schema::table( 'booking_legs' ) . ' l ON l.booking_id = b.id JOIN ' . ATC_Schema::table( 'services' ) . " sv ON sv.id = l.service_id WHERE b.status IN ('confirmed','completed') AND b.number NOT LIKE 'DEMO%' GROUP BY sv.airport_id", ARRAY_A ) as $b ) { // phpcs:ignore
			$books[ (int) $b['a'] ] = (int) $b['n'];
		}
		$vol_of  = static fn( $p ) => $info[ $p->ID ]['volume'] ?? null;
		$book_of = static function ( $p ) use ( $info, $books ) {
			$n = 0;
			foreach ( array_unique( $info[ $p->ID ]['airports'] ?? array() ) as $a ) {
				$n += $books[ $a ] ?? 0;
			}
			return $n;
		};

		$show = isset( $_GET['show'] ) && 'sells' === $_GET['show'] ? 'sells' : 'all'; // phpcs:ignore
		$sort = isset( $_GET['sort'] ) && in_array( $_GET['sort'], array( 'searched', 'booked', 'recent' ), true ) ? (string) $_GET['sort'] : 'home'; // phpcs:ignore
		$all  = count( $posts );
		if ( 'sells' === $show ) {
			$posts = array_values( array_filter( $posts, static fn( $p ) => 'sells' === ( $info[ $p->ID ]['state'] ?? '' ) ) );
		}
		$sells_n = count( array_filter( $info, static fn( $i ) => 'sells' === $i['state'] ) );
		if ( 'searched' === $sort ) {
			usort( $posts, static fn( $a, $b ) => (int) $vol_of( $b ) <=> (int) $vol_of( $a ) ?: strcasecmp( $a->post_title, $b->post_title ) );
		} elseif ( 'recent' === $sort ) {
			// Newest photo first: when our generator made it (meta _atc_img.at), else when the page's own image was uploaded.
			$made_at = static function ( $p ) {
				$m = get_post_meta( $p->ID, '_atc_img', true );
				if ( is_array( $m ) && ! empty( $m['at'] ) ) {
					return (string) $m['at'];
				}
				$t = (int) get_post_thumbnail_id( $p );
				return $t && (int) get_post_field( 'post_parent', $t ) === (int) $p->ID ? (string) get_post_field( 'post_date_gmt', $t ) : '';
			};
			usort( $posts, static fn( $a, $b ) => strcmp( $made_at( $b ), $made_at( $a ) ) ?: strcasecmp( $a->post_title, $b->post_title ) );
		} elseif ( 'booked' === $sort ) {
			usort( $posts, static fn( $a, $b ) => $book_of( $b ) <=> $book_of( $a ) ?: (int) $vol_of( $b ) <=> (int) $vol_of( $a ) ?: strcasecmp( $a->post_title, $b->post_title ) );
		}
		// Photo kind: "new" = made for this page by us (generator, or uploaded after the move); "old" = this page's own
		// photo brought over from the old site (October 2026 import); "stock" = no photo or a shared vehicle photo.
		$kind_of = static function ( $p ) {
			$t = (int) get_post_thumbnail_id( $p );
			if ( ! $t || (int) get_post_field( 'post_parent', $t ) !== (int) $p->ID ) {
				return 'stock';
			}
			// Made by our generator, or an old-site photo Noel reviewed and kept (_atc_photo_ok, 1 Dec 2026).
			if ( get_post_meta( $p->ID, '_atc_img', true ) || get_post_meta( $p->ID, '_atc_photo_ok', true ) ) {
				return 'new';
			}
			return 0 === strpos( (string) get_post_meta( $t, '_wp_attached_file', true ), '2026/10/' ) ? 'old' : 'new';
		};
		$kinds = array();
		foreach ( $posts as $p ) {
			$kinds[ $p->ID ] = $kind_of( $p );
		}
		$photo = isset( $_GET['photo'] ) && in_array( $_GET['photo'], array( 'new', 'old', 'stock' ), true ) ? (string) $_GET['photo'] : 'any'; // phpcs:ignore
		$pc    = array_count_values( $kinds ) + array( 'new' => 0, 'old' => 0, 'stock' => 0 );
		if ( 'any' !== $photo ) {
			$posts = array_values( array_filter( $posts, static fn( $p ) => $kinds[ $p->ID ] === $photo ) );
		}
		$url  = static fn( $sh, $so, $ph = null ) => esc_url( add_query_arg( array_filter( array( 'show' => 'all' === $sh ? null : $sh, 'sort' => 'home' === $so ? null : $so, 'photo' => 'any' === ( $ph ?? $photo ) ? null : ( $ph ?? $photo ) ) ), home_url( '/' . self::PATH . '/' ) ) );
		$pill = static fn( $on, $href, $txt ) => '<a href="' . $href . '" style="display:inline-block;padding:8px 14px;border-radius:999px;font-weight:700;font-size:14px;text-decoration:none;' . ( $on ? 'background:#111;color:#fff' : 'background:#fff;color:#111;border:1px solid #ddd' ) . '">' . esc_html( $txt ) . '</a>';

		get_header();
		?>
		<section class="atc-band">
			<div class="atc-wrap">
				<div class="atc-sechead">
					<span class="atc-eyebrow">Photo review</span>
					<h1 class="atc-h2">All destinations</h1>
					<p><?php echo (int) count( $posts ); ?> booking pages<?php echo 'sells' === $show ? ' that sell' : ''; ?>, <?php echo 'searched' === $sort ? 'most searched on Google first (global monthly searches for "… airport transportation", transfer, shuttle and taxi)' : ( 'booked' === $sort ? 'most booked on our site first (all time)' : ( 'recent' === $sort ? 'newest photos first' : 'homepage ones first, then A–Z' ) ); ?>. Photos: <?php echo (int) $pc['new']; ?> new, <?php echo (int) $pc['old']; ?> from the old site, <?php echo (int) $pc['stock']; ?> stock or none.</p>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px">
					<?php echo $pill( 'all' === $show, $url( 'all', $sort ), 'All · ' . $all ); // phpcs:ignore ?>
					<?php echo $pill( 'sells' === $show, $url( 'sells', $sort ), 'Sells · ' . $sells_n ); // phpcs:ignore ?>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;align-items:center">
					<span class="atc-muted" style="font-size:14px">Photo</span>
					<?php echo $pill( 'any' === $photo, $url( $show, $sort, 'any' ), 'Any' ); // phpcs:ignore ?>
					<?php echo $pill( 'new' === $photo, $url( $show, $sort, 'new' ), 'New · ' . $pc['new'] ); // phpcs:ignore ?>
					<?php echo $pill( 'old' === $photo, $url( $show, $sort, 'old' ), 'Old site · ' . $pc['old'] ); // phpcs:ignore ?>
					<?php echo $pill( 'stock' === $photo, $url( $show, $sort, 'stock' ), 'Stock or none · ' . $pc['stock'] ); // phpcs:ignore ?>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 28px;align-items:center">
					<span class="atc-muted" style="font-size:14px">Rank by</span>
					<?php echo $pill( 'home' === $sort, $url( $show, 'home' ), 'Homepage, A–Z' ); // phpcs:ignore ?>
					<?php echo $pill( 'searched' === $sort, $url( $show, 'searched' ), 'Most searched (Google, global)' ); // phpcs:ignore ?>
					<?php echo $pill( 'booked' === $sort, $url( $show, 'booked' ), 'Most booked (our site)' ); // phpcs:ignore ?>
					<?php echo $pill( 'recent' === $sort, $url( $show, 'recent' ), 'Newest photos first' ); // phpcs:ignore ?>
				</div>
				<div class="atc-grid is-4">
					<?php foreach ( $posts as $c ) :
						$m     = atc_meta( $c->ID );
						$img   = atc_featured_url( $c->ID );
						$terms = get_the_terms( $c->ID, 'atc_country' );
						$kind  = $kinds[ $c->ID ];
						$onhp  = in_array( $c->post_name, $home, true );
						?>
						<a class="atc-dest" href="<?php echo esc_url( get_permalink( $c ) ); ?>">
							<span class="atc-card-media" style="<?php echo $img ? 'background-image:url(' . esc_url( $img ) . ')' : 'background:#E9E4DB'; ?>">
								<span style="display:flex;gap:6px;flex-wrap:wrap"><?php if ( atc_m( $m, 'iata' ) ) : ?><span class="atc-code"><?php echo esc_html( $m['iata'] ); ?></span><?php endif; ?>
								<?php if ( 'stock' === $kind ) : ?><span class="atc-code" style="background:#C0392B;color:#fff">Stock photo</span><?php elseif ( 'old' === $kind ) : ?><span class="atc-code" style="background:#E67E22;color:#fff">Old-site photo</span><?php endif; ?><?php if ( $onhp ) : ?><span class="atc-code">Homepage</span><?php endif; ?></span>
							</span>
							<span style="display:flex;flex-direction:column;gap:4px"><strong><?php echo esc_html( get_the_title( $c ) ); ?></strong><span class="atc-muted"><?php echo $terms && ! is_wp_error( $terms ) ? esc_html( $terms[0]->name ) : ''; ?><?php echo atc_m( $m, 'from' ) ? ' · from ' . esc_html( atc_price( $m['from'] ) ) : ''; ?></span><span class="atc-muted" style="font-size:13px"><?php $v = $vol_of( $c ); echo esc_html( ( null === $v ? 'Google: –' : 'Google: ' . number_format( $v ) . '/mo' ) . ' · ' . $book_of( $c ) . ' booked' ); ?></span></span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
		<?php
		get_footer();
		exit;
	}
}
