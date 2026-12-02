<?php
/**
 * /destinations/grid: every published booking page (or destination page) as the homepage shows it (photo, IATA
 * chip, title, country and "from" price), so Noel can review the photos side by side, or one by one in a big
 * slider (view=slider). Not linked anywhere and noindex.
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

	/** The page's own _atc meta as an array. */
	private static function meta( int $id ): array {
		$m = get_post_meta( $id, '_atc', true );
		if ( is_string( $m ) ) {
			$m = json_decode( $m, true );
		}
		return is_array( $m ) ? $m : array();
	}

	/** Featured image URL at a size, falling back to the theme helper (which knows the stock photos). */
	private static function img( WP_Post $p, string $size ): string {
		$t = (int) get_post_thumbnail_id( $p );
		if ( $t ) {
			$u = wp_get_attachment_image_url( $t, $size );
			if ( $u ) {
				return (string) $u;
			}
		}
		return function_exists( 'atc_featured_url' ) ? (string) atc_featured_url( $p->ID ) : '';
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

		$type = isset( $_GET['type'] ) && 'routes' === $_GET['type'] ? 'routes' : 'booking'; // phpcs:ignore
		$view = isset( $_GET['view'] ) && 'slider' === $_GET['view'] ? 'slider' : 'grid'; // phpcs:ignore
		$of   = isset( $_GET['of'] ) ? absint( $_GET['of'] ) : 0; // phpcs:ignore

		$bookings = get_posts(
			array(
				'post_type'      => 'atc_booking',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$home = array( 'cancun-airport-transportation', 'puerto-vallarta-airport-transportation', 'cabo-airport-transportation', 'punta-cana-airport-transportation', 'miami-airport-transportation', 'istanbul-airport-transportation', 'athens-airport-transportation', 'rome-airport-transportation', 'london-airport-transportation', 'paris-airport-transportation' );
		$hrank = static function ( $slug ) use ( $home ) {
			$x = array_search( $slug, $home, true );
			return false === $x ? 999 : $x;
		};
		usort( $bookings, static fn( $a, $b ) => $hrank( $a->post_name ) <=> $hrank( $b->post_name ) ?: strcasecmp( $a->post_title, $b->post_title ) );
		$by_slug = array();
		foreach ( $bookings as $b ) {
			$by_slug[ $b->post_name ] = $b;
		}

		// Coverage (Control → Coverage) gives each booking page its state and Google volume; bookings are counted all time.
		$info = array(); // booking page id => [state, volume, airport ids]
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

		// For a destination page, the numbers are its booking page's (its airport).
		$parent_of = static function ( $p ) use ( $by_slug ) {
			if ( 'atc_booking' === $p->post_type ) {
				return $p;
			}
			$m    = self::meta( $p->ID );
			$slug = trim( (string) ( $m['parent'] ?? '' ), '/' );
			return $by_slug[ $slug ] ?? null;
		};
		$vol_of  = static function ( $p ) use ( $info, $parent_of ) {
			$b = $parent_of( $p );
			return $b ? ( $info[ $b->ID ]['volume'] ?? null ) : null;
		};
		$book_of = static function ( $p ) use ( $info, $books, $parent_of ) {
			$b = $parent_of( $p );
			$n = 0;
			foreach ( array_unique( $b ? ( $info[ $b->ID ]['airports'] ?? array() ) : array() ) as $a ) {
				$n += $books[ $a ] ?? 0;
			}
			return $n;
		};
		$state_of = static function ( $p ) use ( $info, $parent_of ) {
			$b = $parent_of( $p );
			return $b ? (string) ( $info[ $b->ID ]['state'] ?? '' ) : '';
		};

		if ( 'routes' === $type ) {
			$posts = get_posts(
				array(
					'post_type'      => 'atc_route',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);
			// Default order: the homepage airports' destinations first, then by airport and title.
			usort(
				$posts,
				static function ( $a, $b ) use ( $parent_of, $hrank ) {
					$pa = $parent_of( $a );
					$pb = $parent_of( $b );
					return $hrank( $pa ? $pa->post_name : '' ) <=> $hrank( $pb ? $pb->post_name : '' ) ?: strcasecmp( $pa ? $pa->post_title : 'zz', $pb ? $pb->post_title : 'zz' ) ?: strcasecmp( $a->post_title, $b->post_title );
				}
			);
		} else {
			$posts = $bookings;
		}
		$route_n = 'routes' === $type ? count( $posts ) : (int) wp_count_posts( 'atc_route' )->publish;
		$book_n  = count( $bookings );

		// Airports that have destination pages, for the "Airport" picker.
		$parents = array();
		if ( 'routes' === $type ) {
			foreach ( $posts as $p ) {
				$b = $parent_of( $p );
				if ( $b ) {
					$parents[ $b->ID ] = array( $b->post_title, ( $parents[ $b->ID ][1] ?? 0 ) + 1 );
				}
			}
			uasort( $parents, static fn( $x, $y ) => strcasecmp( $x[0], $y[0] ) );
			if ( $of ) {
				$posts = array_values( array_filter( $posts, static fn( $p ) => ( $parent_of( $p )->ID ?? 0 ) === $of ) );
			}
		}

		$show = isset( $_GET['show'] ) && 'sells' === $_GET['show'] ? 'sells' : 'all'; // phpcs:ignore
		$sort = isset( $_GET['sort'] ) && in_array( $_GET['sort'], array( 'searched', 'booked', 'recent' ), true ) ? (string) $_GET['sort'] : 'home'; // phpcs:ignore
		$all  = count( $posts );
		$sells_n = count( array_filter( $posts, static fn( $p ) => 'sells' === $state_of( $p ) ) );
		if ( 'sells' === $show ) {
			$posts = array_values( array_filter( $posts, static fn( $p ) => 'sells' === $state_of( $p ) ) );
		}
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
		// photo brought over from the old site (October 2026 import); "stock" = no photo or a shared photo.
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

		// Every choice stays in the URL. $set overrides some of them.
		$state = array( 'type' => $type, 'view' => $view, 'show' => $show, 'sort' => $sort, 'photo' => $photo, 'of' => $of );
		$url   = static function ( array $set = array() ) use ( $state ) {
			$q   = array_merge( $state, $set );
			$def = array( 'type' => 'booking', 'view' => 'grid', 'show' => 'all', 'sort' => 'home', 'photo' => 'any', 'of' => 0 );
			foreach ( $def as $k => $v ) {
				if ( $q[ $k ] === $v ) {
					unset( $q[ $k ] );
				}
			}
			return esc_url( add_query_arg( $q, home_url( '/' . self::PATH . '/' ) ) );
		};
		$pill = static fn( $on, $href, $txt ) => '<a href="' . $href . '" style="display:inline-block;padding:8px 14px;border-radius:999px;font-weight:700;font-size:14px;text-decoration:none;' . ( $on ? 'background:#111;color:#fff' : 'background:#fff;color:#111;border:1px solid #ddd' ) . '">' . esc_html( $txt ) . '</a>';

		// One item per card / slide.
		$items = array();
		foreach ( $posts as $c ) {
			$m      = 'atc_booking' === $c->post_type && function_exists( 'atc_meta' ) ? (array) atc_meta( $c->ID ) : self::meta( $c->ID );
			$parent = $parent_of( $c );
			$pm     = $parent && $parent !== $c && function_exists( 'atc_meta' ) ? (array) atc_meta( $parent->ID ) : $m;
			$terms  = get_the_terms( $parent ? $parent->ID : $c->ID, 'atc_country' );
			$v      = $vol_of( $c );
			$sub    = 'atc_route' === $c->post_type
				? ( $parent ? html_entity_decode( $parent->post_title, ENT_QUOTES, 'UTF-8' ) : 'No booking page' )
				: ( ( $terms && ! is_wp_error( $terms ) ? $terms[0]->name : '' ) . ( ! empty( $m['from'] ) && function_exists( 'atc_price' ) ? ' · from ' . atc_price( $m['from'] ) : '' ) );
			$items[] = array(
				'id'    => $c->ID,
				'title' => html_entity_decode( get_the_title( $c ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( $c ),
				'card'  => 'atc_booking' === $c->post_type ? (string) atc_featured_url( $c->ID ) : self::img( $c, 'large' ),
				'full'  => self::img( $c, 'full' ),
				'thumb' => self::img( $c, 'medium' ),
				'iata'  => (string) ( $pm['iata'] ?? '' ),
				'kind'  => $kinds[ $c->ID ],
				'onhp'  => 'atc_booking' === $c->post_type && in_array( $c->post_name, $home, true ),
				'sub'   => $sub,
				'nums'  => ( null === $v ? 'Google: –' : 'Google: ' . number_format( $v ) . '/mo' ) . ' · ' . $book_of( $c ) . ' booked' . ( 'atc_route' === $c->post_type ? ' (airport)' : '' ),
				'alt'   => (string) get_post_meta( (int) get_post_thumbnail_id( $c ), '_wp_attachment_image_alt', true ),
			);
		}
		$what = 'routes' === $type ? 'destination pages' : 'booking pages';

		get_header();
		?>
		<section class="atc-band">
			<div class="atc-wrap">
				<div class="atc-sechead">
					<span class="atc-eyebrow">Photo review</span>
					<h1 class="atc-h2"><?php echo 'routes' === $type ? 'All destination pages' : 'All destinations'; ?></h1>
					<p><?php echo (int) count( $items ); ?> <?php echo esc_html( $what ); ?><?php echo 'sells' === $show ? ' that sell' : ''; ?><?php echo $of && isset( $parents[ $of ] ) ? ' from ' . esc_html( $parents[ $of ][0] ) : ''; ?>, <?php echo 'searched' === $sort ? 'most searched on Google first (global monthly searches for "… airport transportation", transfer, shuttle and taxi' . ( 'routes' === $type ? ', of the airport' : '' ) . ')' : ( 'booked' === $sort ? 'most booked on our site first (all time' . ( 'routes' === $type ? ', at the airport' : '' ) . ')' : ( 'recent' === $sort ? 'newest photos first' : ( 'routes' === $type ? 'homepage airports first, then by airport' : 'homepage ones first, then A–Z' ) ) ); ?>. Photos: <?php echo (int) $pc['new']; ?> new, <?php echo (int) $pc['old']; ?> from the old site, <?php echo (int) $pc['stock']; ?> stock or none.</p>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;align-items:center">
					<span class="atc-muted" style="font-size:14px">Pages</span>
					<?php echo $pill( 'booking' === $type, $url( array( 'type' => 'booking', 'of' => 0 ) ), 'Booking pages · ' . $book_n ); // phpcs:ignore ?>
					<?php echo $pill( 'routes' === $type, $url( array( 'type' => 'routes', 'of' => 0 ) ), 'Destination pages · ' . $route_n ); // phpcs:ignore ?>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;align-items:center">
					<span class="atc-muted" style="font-size:14px">View</span>
					<?php echo $pill( 'grid' === $view, $url( array( 'view' => 'grid' ) ), '▦ Grid' ); // phpcs:ignore ?>
					<?php echo $pill( 'slider' === $view, $url( array( 'view' => 'slider' ) ), '▶ Slider' ); // phpcs:ignore ?>
				</div>
				<?php if ( 'routes' === $type && $parents ) : ?>
					<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;align-items:center">
						<label class="atc-muted" style="font-size:14px" for="atc-grid-of">Airport</label>
						<select id="atc-grid-of" style="padding:8px 12px;border-radius:999px;border:1px solid #ddd;font-weight:700;font-size:14px;max-width:100%" onchange="location.href=this.value">
							<option value="<?php echo $url( array( 'of' => 0 ) ); // phpcs:ignore ?>">All airports</option>
							<?php foreach ( $parents as $pid => $pp ) : ?>
								<option value="<?php echo $url( array( 'of' => (int) $pid ) ); // phpcs:ignore ?>" <?php selected( $of, (int) $pid ); ?>><?php echo esc_html( $pp[0] . ' · ' . $pp[1] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px">
					<?php echo $pill( 'all' === $show, $url( array( 'show' => 'all' ) ), 'All · ' . $all ); // phpcs:ignore ?>
					<?php echo $pill( 'sells' === $show, $url( array( 'show' => 'sells' ) ), 'Sells · ' . $sells_n ); // phpcs:ignore ?>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px;align-items:center">
					<span class="atc-muted" style="font-size:14px">Photo</span>
					<?php echo $pill( 'any' === $photo, $url( array( 'photo' => 'any' ) ), 'Any' ); // phpcs:ignore ?>
					<?php echo $pill( 'new' === $photo, $url( array( 'photo' => 'new' ) ), 'New · ' . $pc['new'] ); // phpcs:ignore ?>
					<?php echo $pill( 'old' === $photo, $url( array( 'photo' => 'old' ) ), 'Old site · ' . $pc['old'] ); // phpcs:ignore ?>
					<?php echo $pill( 'stock' === $photo, $url( array( 'photo' => 'stock' ) ), 'Stock or none · ' . $pc['stock'] ); // phpcs:ignore ?>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 28px;align-items:center">
					<span class="atc-muted" style="font-size:14px">Rank by</span>
					<?php echo $pill( 'home' === $sort, $url( array( 'sort' => 'home' ) ), 'routes' === $type ? 'Homepage, by airport' : 'Homepage, A–Z' ); // phpcs:ignore ?>
					<?php echo $pill( 'searched' === $sort, $url( array( 'sort' => 'searched' ) ), 'Most searched (Google, global)' ); // phpcs:ignore ?>
					<?php echo $pill( 'booked' === $sort, $url( array( 'sort' => 'booked' ) ), 'Most booked (our site)' ); // phpcs:ignore ?>
					<?php echo $pill( 'recent' === $sort, $url( array( 'sort' => 'recent' ) ), 'Newest photos first' ); // phpcs:ignore ?>
				</div>

				<?php if ( 'slider' === $view ) : ?>
					<?php self::slider( $items ); ?>
				<?php else : ?>
					<div class="atc-grid is-4">
						<?php foreach ( $items as $n => $it ) : ?>
							<div style="position:relative">
								<a class="atc-dest" href="<?php echo esc_url( $it['url'] ); ?>">
									<span class="atc-card-media" style="<?php echo $it['card'] ? 'background-image:url(' . esc_url( $it['card'] ) . ')' : 'background:#E9E4DB'; ?>">
										<span style="display:flex;gap:6px;flex-wrap:wrap"><?php if ( $it['iata'] ) : ?><span class="atc-code"><?php echo esc_html( $it['iata'] ); ?></span><?php endif; ?>
										<?php if ( 'stock' === $it['kind'] ) : ?><span class="atc-code" style="background:#C0392B;color:#fff">Stock photo</span><?php elseif ( 'old' === $it['kind'] ) : ?><span class="atc-code" style="background:#E67E22;color:#fff">Old-site photo</span><?php endif; ?><?php if ( $it['onhp'] ) : ?><span class="atc-code">Homepage</span><?php endif; ?></span>
									</span>
									<span style="display:flex;flex-direction:column;gap:4px"><strong><?php echo esc_html( $it['title'] ); ?></strong><span class="atc-muted"><?php echo esc_html( $it['sub'] ); ?></span><span class="atc-muted" style="font-size:13px"><?php echo esc_html( $it['nums'] ); ?></span></span>
								</a>
								<a href="<?php echo $url( array( 'view' => 'slider' ) ) . '#' . ( $n + 1 ); // phpcs:ignore ?>" title="See it big in the slider" aria-label="See <?php echo esc_attr( $it['title'] ); ?> big in the slider" style="position:absolute;top:10px;right:10px;width:36px;height:36px;border-radius:999px;background:rgba(17,17,17,.75);color:#fff;display:flex;align-items:center;justify-content:center;text-decoration:none;font-size:17px;line-height:1">⤢</a>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</section>
		<?php
		get_footer();
		exit;
	}

	/** Big one-by-one viewer: arrows, keyboard, swipe, thumbnail strip; the slide number stays in the URL (#12). */
	private static function slider( array $items ): void {
		if ( ! $items ) {
			echo '<p>No pages match.</p>';
			return;
		}
		$data = array_map(
			static fn( $it ) => array(
				'f' => $it['full'] ?: $it['card'],
				't' => $it['title'],
				's' => $it['sub'],
				'n' => $it['nums'],
				'u' => $it['url'],
				'c' => $it['iata'],
				'k' => $it['kind'],
				'a' => $it['alt'],
				'm' => $it['thumb'] ?: $it['card'],
			),
			$items
		);
		?>
		<style>
			.atcs{background:#111;color:#fff;border-radius:18px;overflow:hidden;margin:0 -4px}
			.atcs-stage{position:relative;display:flex;align-items:center;justify-content:center;background:#000;height:min(72vh,calc(100vw * .7));min-height:240px;touch-action:pan-y;user-select:none}
			.atcs-stage img{max-width:100%;max-height:100%;object-fit:contain;display:block}
			.atcs-nav{position:absolute;top:50%;transform:translateY(-50%);width:48px;height:48px;border-radius:999px;border:0;background:rgba(255,255,255,.88);color:#111;font-size:24px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center}
			.atcs-prev{left:10px}.atcs-next{right:10px}
			.atcs-count{position:absolute;top:10px;left:10px;background:rgba(0,0,0,.6);padding:5px 10px;border-radius:999px;font-size:13px;font-weight:700}
			.atcs-full{position:absolute;top:10px;right:10px;background:rgba(0,0,0,.6);color:#fff;padding:5px 10px;border-radius:999px;font-size:13px;font-weight:700;text-decoration:none}
			.atcs-cap{padding:14px 16px 6px;display:flex;flex-direction:column;gap:4px}
			.atcs-cap strong{font-size:18px}
			.atcs-cap a{color:#fff}
			.atcs-cap .m{color:#bbb;font-size:14px}
			.atcs-chip{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;margin-right:6px;background:#fff;color:#111}
			.atcs-strip{display:flex;gap:6px;overflow-x:auto;padding:10px 16px 16px;scroll-snap-type:x mandatory}
			.atcs-strip button{flex:0 0 auto;width:84px;height:56px;padding:0;border:2px solid transparent;border-radius:8px;overflow:hidden;background:#333;cursor:pointer;scroll-snap-align:center;opacity:.6}
			.atcs-strip button.on{border-color:#F5A623;opacity:1}
			.atcs-strip img{width:100%;height:100%;object-fit:cover;display:block}
			.atcs:fullscreen{border-radius:0;display:flex;flex-direction:column}
			.atcs:fullscreen .atcs-stage{flex:1;height:auto}
			@media (min-width:900px){.atcs-stage{height:76vh}.atcs-strip button{width:110px;height:73px}}
		</style>
		<div class="atcs" id="atcs">
			<div class="atcs-stage" id="atcs-stage">
				<img id="atcs-img" alt="">
				<span class="atcs-count" id="atcs-count"></span>
				<a class="atcs-full" id="atcs-fs" href="#" role="button">⛶ Full screen</a>
				<button class="atcs-nav atcs-prev" id="atcs-prev" aria-label="Previous">‹</button>
				<button class="atcs-nav atcs-next" id="atcs-next" aria-label="Next">›</button>
			</div>
			<div class="atcs-cap">
				<div><span id="atcs-chips"></span><strong id="atcs-title"></strong></div>
				<span class="m" id="atcs-sub"></span>
				<span class="m" id="atcs-alt" style="font-style:italic"></span>
				<span class="m"><span id="atcs-nums"></span> · <a id="atcs-open" href="#" target="_blank" rel="noopener">Open the page ↗</a> · <a id="atcs-img-link" href="#" target="_blank" rel="noopener">Image file ↗</a></span>
			</div>
			<div class="atcs-strip" id="atcs-strip"></div>
		</div>
		<p class="atc-muted" style="font-size:13px;margin-top:10px">Swipe, tap the arrows or use ← → on the keyboard. The slide number stays in the address, so a reload keeps your place.</p>
		<script>
		(function(){
			var D=<?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>;
			var i=0,$=function(id){return document.getElementById(id);},img=$('atcs-img'),strip=$('atcs-strip');
			var kinds={stock:['Stock photo','#C0392B'],old:['Old-site photo','#E67E22']};
			D.forEach(function(d,n){
				var b=document.createElement('button');b.type='button';b.setAttribute('aria-label',(n+1)+'. '+d.t);
				var t=document.createElement('img');t.loading='lazy';t.alt='';t.src=d.m||d.f;b.appendChild(t);
				b.addEventListener('click',function(){go(n);});strip.appendChild(b);
			});
			function chip(txt,bg){var s=document.createElement('span');s.className='atcs-chip';s.textContent=txt;if(bg){s.style.background=bg;s.style.color='#fff';}return s;}
			function go(n){
				i=(n+D.length)%D.length;var d=D[i];
				img.src=d.f;img.alt=d.a||d.t;
				$('atcs-title').textContent=d.t;$('atcs-sub').textContent=d.s;$('atcs-nums').textContent=d.n;$('atcs-alt').textContent=d.a?('ALT: '+d.a):'';
				$('atcs-open').href=d.u;$('atcs-img-link').href=d.f;$('atcs-count').textContent=(i+1)+' / '+D.length;
				var c=$('atcs-chips');c.textContent='';if(d.c)c.appendChild(chip(d.c));if(kinds[d.k])c.appendChild(chip(kinds[d.k][0],kinds[d.k][1]));
				[].forEach.call(strip.children,function(b,k){b.className=k===i?'on':'';});
				var on=strip.children[i];if(on)strip.scrollTo({left:on.offsetLeft-strip.clientWidth/2+on.clientWidth/2,behavior:'smooth'});
				[i+1,i-1].forEach(function(k){var p=D[(k+D.length)%D.length];if(p){var im=new Image();im.src=p.f;}});
				try{history.replaceState(null,'','#'+(i+1));}catch(e){}
			}
			$('atcs-prev').addEventListener('click',function(){go(i-1);});
			$('atcs-next').addEventListener('click',function(){go(i+1);});
			document.addEventListener('keydown',function(e){if(e.target.closest&&e.target.closest('input,select,textarea'))return;if(e.key==='ArrowLeft')go(i-1);if(e.key==='ArrowRight')go(i+1);});
			var x0=null,st=$('atcs-stage');
			st.addEventListener('touchstart',function(e){x0=e.touches[0].clientX;},{passive:true});
			st.addEventListener('touchend',function(e){if(x0===null)return;var dx=e.changedTouches[0].clientX-x0;if(Math.abs(dx)>40)go(dx<0?i+1:i-1);x0=null;});
			$('atcs-fs').addEventListener('click',function(e){e.preventDefault();var el=$('atcs');if(document.fullscreenElement){document.exitFullscreen();}else if(el.requestFullscreen){el.requestFullscreen();}});
			var h=parseInt((location.hash||'').slice(1),10);go(h>0&&h<=D.length?h-1:0);
		})();
		</script>
		<?php
	}
}
