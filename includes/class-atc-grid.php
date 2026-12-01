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
		$missing = 0;
		foreach ( $posts as $p ) {
			if ( ! has_post_thumbnail( $p ) ) {
				++$missing;
			}
		}

		get_header();
		?>
		<section class="atc-band">
			<div class="atc-wrap">
				<div class="atc-sechead">
					<span class="atc-eyebrow">Photo review</span>
					<h1 class="atc-h2">All destinations</h1>
					<p><?php echo (int) count( $posts ); ?> booking pages, homepage ones first, then A–Z. <?php echo $missing ? (int) $missing . ' without their own photo (marked).' : 'All have their own photo.'; ?></p>
				</div>
				<div class="atc-grid is-4">
					<?php foreach ( $posts as $c ) :
						$m     = atc_meta( $c->ID );
						$img   = atc_featured_url( $c->ID );
						$terms = get_the_terms( $c->ID, 'atc_country' );
						$own   = has_post_thumbnail( $c );
						$onhp  = in_array( $c->post_name, $home, true );
						?>
						<a class="atc-dest" href="<?php echo esc_url( get_permalink( $c ) ); ?>">
							<span class="atc-card-media" style="<?php echo $img ? 'background-image:url(' . esc_url( $img ) . ')' : 'background:#E9E4DB'; ?>">
								<span style="display:flex;gap:6px;flex-wrap:wrap"><?php if ( atc_m( $m, 'iata' ) ) : ?><span class="atc-code"><?php echo esc_html( $m['iata'] ); ?></span><?php endif; ?>
								<?php if ( ! $own ) : ?><span class="atc-code" style="background:#C0392B;color:#fff">No own photo</span><?php elseif ( $onhp ) : ?><span class="atc-code">Homepage</span><?php endif; ?></span>
							</span>
							<span style="display:flex;flex-direction:column;gap:4px"><strong><?php echo esc_html( get_the_title( $c ) ); ?></strong><span class="atc-muted"><?php echo $terms && ! is_wp_error( $terms ) ? esc_html( $terms[0]->name ) : ''; ?><?php echo atc_m( $m, 'from' ) ? ' · from ' . esc_html( atc_price( $m['from'] ) ) : ''; ?></span></span>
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
