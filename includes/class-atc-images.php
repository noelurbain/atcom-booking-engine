<?php
/**
 * Page images: make the hero photo of a destination (route) page with OpenAI's image model,
 * save it as {page-slug}.webp in the Media Library and set it as the page's featured image.
 *
 * The OpenAI key never touches the database: it is read from wp-config.php (ATC_OPENAI_KEY).
 * Control → Page images lists the pages still on a placeholder photo and makes them one by one.
 *
 * @package ATCOM_Booking_Engine
 */

defined( 'ABSPATH' ) || exit;

class ATC_Images {

	const NS    = 'atc/v1';
	const MODEL = 'gpt-image-1';
	const SIZE  = '1536x1024';
	const META  = '_atc_img';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function key(): string {
		return defined( 'ATC_OPENAI_KEY' ) ? trim( (string) ATC_OPENAI_KEY ) : '';
	}

	public static function routes(): void {
		$team = array( 'ATC_Rest_Control', 'can' );
		register_rest_route( self::NS, '/control/images', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'rest_list' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/images/fallback', array( 'methods' => 'POST', 'callback' => static fn() => rest_ensure_response( self::fallback_heroes() ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/images/(?P<id>\d+)', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_make' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/routes/(?P<id>\d+)/meta', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_route_meta' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/media/(?P<id>\d+)/copy', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_copy' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/images/(?P<id>\d+)/alt', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_alt' ), 'permission_callback' => $team ) );
		register_rest_route( self::NS, '/control/images/(?P<id>\d+)/prompt', array( 'methods' => 'GET', 'callback' => static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'prompt' => self::prompt( (int) $r['id'] ) ) ), 'permission_callback' => $team ) );
	}

	/* ---------- Which pages need a photo ---------- */

	/** A page has its own photo when its featured image file is named after the page. */
	public static function has_own( int $post_id ): bool {
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( ! $thumb ) {
			return false;
		}
		$slug = get_post_field( 'post_name', $post_id );
		$file = basename( (string) get_attached_file( $thumb ) );
		return '' !== $slug && 0 === strpos( $file, $slug );
	}

	private static function airport_label( string $title ): string {
		$p = stripos( $title, ' Airport to ' );
		return false === $p ? '' : trim( substr( $title, 0, $p ) );
	}

	private static function destination( int $post_id ): string {
		$m = get_post_meta( $post_id, '_atc', true );
		$t = is_array( $m ) && ! empty( $m['h1'] ) ? (string) $m['h1'] : get_the_title( $post_id );
		$p = stripos( $t, ' to ' );
		return html_entity_decode( false === $p ? $t : trim( substr( $t, $p + 4 ) ), ENT_QUOTES );
	}

	public static function rest_list( WP_REST_Request $r ): WP_REST_Response {
		$show = in_array( $r['show'], array( 'missing', 'done', 'all' ), true ) ? $r['show'] : 'missing';
		$ids  = get_posts(
			array(
				'post_type'      => 'atc_route',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$rows     = array();
		$airports = array();
		$missing  = 0;
		foreach ( $ids as $id ) {
			$own = self::has_own( $id );
			if ( ! $own ) {
				++$missing;
			}
			$title = html_entity_decode( get_the_title( $id ), ENT_QUOTES );
			$ap    = self::airport_label( $title );
			if ( $ap ) {
				$airports[ $ap ] = true;
			}
			if ( ( 'missing' === $show && $own ) || ( 'done' === $show && ! $own ) ) {
				continue;
			}
			if ( $r['airport'] && $ap !== (string) $r['airport'] ) {
				continue;
			}
			$thumb  = (int) get_post_thumbnail_id( $id );
			$made   = get_post_meta( $id, self::META, true );
			$rows[] = array(
				'id'          => $id,
				'title'       => $title,
				'airport'     => $ap,
				'slug'        => get_post_field( 'post_name', $id ),
				'status'      => get_post_status( $id ),
				'link'        => get_permalink( $id ),
				'thumb'       => $thumb ? (string) wp_get_attachment_image_url( $thumb, 'medium' ) : '',
				'full'        => $thumb ? (string) wp_get_attachment_image_url( $thumb, 'large' ) : '',
				'alt'         => $thumb && (int) get_post_field( 'post_parent', $thumb ) === (int) $id ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '',
				'own'         => $own,
				'made'        => is_array( $made ) ? (string) ( $made['at'] ?? '' ) : '',
			);
		}
		$airports = array_keys( $airports );
		sort( $airports );
		return rest_ensure_response(
			array(
				'key_set'  => '' !== self::key(),
				'missing'  => $missing,
				'total'    => count( $ids ),
				'airports' => $airports,
				'pages'    => $rows,
			)
		);
	}

	/* ---------- The prompt ---------- */

	public static function prompt( int $post_id ): string {
		$m    = get_post_meta( $post_id, '_atc', true );
		$m    = is_array( $m ) ? $m : array();
		$dest = self::destination( $post_id );
		$sub  = trim( (string) ( $m['subtitle'] ?? '' ) );
		$intro = wp_strip_all_tags( (string) ( $m['intro'] ?? '' ) );
		// The intro names the country ("... in Masaya, between Managua and Granada."): keep its last clause as context.
		$where = '';
		if ( preg_match( '/\bin ' . preg_quote( $dest, '/' ) . ',?\s*([^.]+)\./iu', $intro, $mm ) ) {
			$where = trim( $mm[1] );
		}
		$parts = array(
			'Photorealistic travel photograph of ' . $dest . ( $where ? ' (' . $where . ')' : '' ) . '.',
			$sub ? 'Show what the place is known for: ' . rtrim( $sub, '.' ) . '.' : 'Show the place\'s best-known view.',
			'Wide landscape shot, eye level or gentle high angle, natural daylight, true-to-life colors, sharp detail, the kind of photo a traveler would take on a clear day.',
			'The scene must look like the real ' . $dest . ': real architecture, landscape and vegetation of the region, no invented landmarks.',
			'No text, no signs with readable words, no logos, no watermarks, no frames. No close-up faces; people only small in the distance. No airplanes and no cars as the main subject.',
		);
		return implode( ' ', $parts );
	}

	/**
	 * Set the page fields of a destination (route) page: seo_title, seo_desc, h1, subtitle, intro,
	 * facts, parent, map, zones... Sent fields replace the saved ones; "replace": true starts from empty.
	 */
	public static function rest_route_meta( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! in_array( get_post_type( $id ), array( 'atc_route', 'post', 'page' ), true ) ) { // blog posts and site pages carry seo_title / seo_desc here too
			return new WP_Error( 'atc_not_found', 'Page not found.', array( 'status' => 404 ) );
		}
		$body = (array) $r->get_json_params();
		$in   = isset( $body['meta'] ) && is_array( $body['meta'] ) ? $body['meta'] : array();
		$old  = get_post_meta( $id, '_atc', true );
		$old  = is_array( $old ) && empty( $body['replace'] ) ? $old : array();
		$keep = array( 'seo_title', 'seo_desc', 'og_image', 'h1', 'eyebrow', 'subtitle', 'intro', 'facts', 'parent', 'map', 'image', 'zones' );
		foreach ( $in as $k => $v ) {
			if ( ! in_array( $k, $keep, true ) ) {
				continue;
			}
			if ( in_array( $k, array( 'facts', 'zones' ), true ) ) {
				$old[ $k ] = is_array( $v ) ? map_deep( $v, 'sanitize_text_field' ) : array();
			} elseif ( in_array( $k, array( 'map', 'og_image', 'image' ), true ) ) {
				$old[ $k ] = esc_url_raw( (string) $v );
			} else {
				$old[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		update_post_meta( $id, '_atc', $old );
		clean_post_cache( $id );
		return rest_ensure_response( array( 'id' => $id, 'meta' => $old ) );
	}

	/* ---------- Make and attach ---------- */

	public static function rest_make( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! in_array( get_post_type( $id ), array( 'atc_route', 'atc_booking', 'post' ), true ) ) {
			return new WP_Error( 'atc_not_found', 'Page not found.', array( 'status' => 404 ) );
		}
		$body   = (array) $r->get_json_params();
		$prompt = trim( (string) ( $body['prompt'] ?? '' ) );
		$alt    = sanitize_text_field( (string) ( $body['alt'] ?? '' ) );
		$file   = sanitize_title( (string) ( $body['filename'] ?? '' ) );
		$res    = self::make( $id, '' !== $prompt ? $prompt : self::prompt( $id ), $alt, $file, ! isset( $body['featured'] ) || ! empty( $body['featured'] ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * POST /control/media/{id}/copy {filename, alt, title, parent, featured}: the same picture saved again under an
	 * SEO-friendly file name (old hashed names from the old site), with ALT text. The old file stays, so nothing breaks.
	 */
	public static function rest_copy( WP_REST_Request $r ) {
		$id   = (int) $r['id'];
		$path = get_attached_file( $id );
		if ( ! $path || ! file_exists( $path ) || 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'atc_not_found', 'Image not found.', array( 'status' => 404 ) );
		}
		$b      = (array) $r->get_json_params();
		$name   = sanitize_title( (string) ( $b['filename'] ?? '' ) );
		$parent = (int) ( $b['parent'] ?? 0 );
		if ( '' === $name ) {
			return new WP_Error( 'atc_name', 'Give a file name.', array( 'status' => 400 ) );
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$up  = wp_upload_bits( $name . '.' . $ext, null, (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! empty( $up['error'] ) ) {
			return new WP_Error( 'atc_upload', 'Saving the image failed: ' . $up['error'], array( 'status' => 500 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$att = wp_insert_attachment( array( 'post_mime_type' => (string) get_post_mime_type( $id ), 'post_title' => sanitize_text_field( (string) ( $b['title'] ?? str_replace( '-', ' ', $name ) ) ), 'post_status' => 'inherit' ), $up['file'], $parent );
		if ( is_wp_error( $att ) || ! $att ) {
			return new WP_Error( 'atc_upload', 'The image could not be added to the Media Library.', array( 'status' => 500 ) );
		}
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, '_wp_attachment_image_alt', sanitize_text_field( (string) ( $b['alt'] ?? '' ) ) );
		if ( $parent && ! empty( $b['featured'] ) ) {
			set_post_thumbnail( $parent, $att );
		}
		return rest_ensure_response( array( 'media' => $att, 'from' => $id, 'url' => (string) wp_get_attachment_image_url( $att, 'large' ), 'full' => $up['url'], 'file' => basename( $up['file'] ) ) );
	}

	/** ALT text a generated image gets when none is written: what it shows and the route ("Tulum – private transfer from Cancún Airport"). */
	public static function default_alt( int $post_id ): string {
		$dest = self::destination( $post_id );
		$ap   = self::airport_label( html_entity_decode( get_the_title( $post_id ), ENT_QUOTES ) );
		return $dest . ( $ap ? ' – private transfer from ' . $ap . ' Airport' : ' – private airport transfer' );
	}

	/** POST {alt}: set the ALT text of the page's own featured image (one made or uploaded for this page). */
	public static function rest_alt( WP_REST_Request $r ) {
		$id    = (int) $r['id'];
		$thumb = (int) get_post_thumbnail_id( $id );
		if ( ! $thumb || (int) get_post_field( 'post_parent', $thumb ) !== $id ) {
			return new WP_Error( 'atc_not_own', 'This page has no image of its own (it uses a shared photo).', array( 'status' => 400 ) );
		}
		$alt = sanitize_text_field( (string) ( ( (array) $r->get_json_params() )['alt'] ?? '' ) );
		$alt = '' !== $alt ? $alt : self::default_alt( $id );
		update_post_meta( $thumb, '_wp_attachment_image_alt', $alt );
		return rest_ensure_response( array( 'id' => $id, 'media' => $thumb, 'alt' => $alt ) );
	}

	/** Image models this key can use, newest first (gpt-image / chatgpt-image), from OpenAI. */
	public static function models( string $key ): array {
		$resp = wp_remote_get( 'https://api.openai.com/v1/models', array( 'timeout' => 20, 'headers' => array( 'Authorization' => 'Bearer ' . $key ) ) );
		$data = is_wp_error( $resp ) ? null : json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$ids  = array();
		foreach ( (array) ( $data['data'] ?? array() ) as $m ) {
			$id = (string) ( $m['id'] ?? '' );
			if ( preg_match( '/^(gpt-image|chatgpt-image)/', $id ) ) {
				$ids[ $id ] = (int) ( $m['created'] ?? 0 );
			}
		}
		// Newest first; full models before "mini" ones.
		uksort( $ids, static fn( $a, $b ) => ( false !== strpos( $a, 'mini' ) ) <=> ( false !== strpos( $b, 'mini' ) ) ?: $ids[ $b ] <=> $ids[ $a ] ?: strcmp( $b, $a ) );
		return array_keys( $ids );
	}

	/**
	 * One landscape image as bytes. Uses the model that worked last time; if OpenAI says it no longer
	 * exists, picks the newest image model this key can use. If a setting is refused, retries with fewer.
	 *
	 * @return string|WP_Error
	 */
	private static function generate( string $key, string $prompt ) {
		$model   = (string) get_option( 'atc_image_model', '' ) ?: ( defined( 'ATC_OPENAI_IMAGE_MODEL' ) ? (string) ATC_OPENAI_IMAGE_MODEL : self::MODEL );
		$tries   = array(
			array( 'size' => self::SIZE, 'quality' => 'medium', 'output_format' => 'webp', 'output_compression' => 82 ),
			array( 'size' => self::SIZE, 'quality' => 'medium' ),
			array(),
		);
		$swapped = false;
		$last    = '';
		for ( $i = 0; $i < count( $tries ); $i++ ) {
			$resp = wp_remote_post(
				'https://api.openai.com/v1/images/generations',
				array(
					'timeout' => 200,
					'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( array( 'model' => $model, 'prompt' => $prompt, 'n' => 1 ) + $tries[ $i ] ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return new WP_Error( 'atc_openai', 'OpenAI did not answer: ' . $resp->get_error_message(), array( 'status' => 424 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( 200 === $code && ! empty( $data['data'][0]['b64_json'] ) ) {
				update_option( 'atc_image_model', $model, false );
				$bytes = base64_decode( (string) $data['data'][0]['b64_json'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				return $bytes ? $bytes : new WP_Error( 'atc_openai', 'The image could not be read.', array( 'status' => 424 ) );
			}
			$last = is_array( $data ) && ! empty( $data['error']['message'] ) ? (string) $data['error']['message'] : 'HTTP ' . $code;
			if ( ! $swapped && preg_match( '/model|does not exist|not found|deprecated/i', $last ) && ! preg_match( '/size|quality|format|compression/i', $last ) ) {
				$swapped = true;
				$found   = self::models( $key );
				if ( ! $found || $found[0] === $model ) {
					return new WP_Error( 'atc_openai', 'OpenAI refused the image: ' . $last . ( $found ? '' : ' (no image model is available to this key)' ), array( 'status' => 424 ) );
				}
				$model = $found[0];
				$i     = -1; // start again with the full settings on the new model
				continue;
			}
			if ( 400 !== $code ) {
				break;
			}
		}
		return new WP_Error( 'atc_openai', 'OpenAI refused the image (' . $model . '): ' . $last, array( 'status' => 424 ) );
	}

	/** @return array|WP_Error */
	/**
	 * Until a destination page gets its own photo, it shows the hero of its airport's booking page
	 * ("Managua Airport to Granada" → the "Managua Airport Transportation" photo) instead of a stock car.
	 * Pages with their own photo are never touched. Safe to run again: POST /control/images/fallback.
	 */
	public static function fallback_heroes(): array {
		$heroes = array();
		foreach ( get_posts( array( 'post_type' => 'atc_booking', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $bid ) {
			$thumb = (int) get_post_thumbnail_id( $bid );
			if ( ! $thumb || ! ( self::has_own( $bid ) || get_post_meta( $bid, self::META, true ) ) ) {
				continue;
			}
			$t = html_entity_decode( get_the_title( $bid ), ENT_QUOTES );
			$heroes[ mb_strtolower( remove_accents( trim( preg_replace( '/\s+Airport Transportation$/i', '', $t ) ) ) ) ] = $thumb;
		}
		$out = array( 'set' => 0, 'already' => 0, 'own' => 0, 'no_hero' => array() );
		foreach ( get_posts( array( 'post_type' => 'atc_route', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( self::has_own( $id ) ) {
				++$out['own'];
				continue;
			}
			$ap   = self::airport_label( html_entity_decode( get_the_title( $id ), ENT_QUOTES ) );
			$hero = $heroes[ mb_strtolower( remove_accents( $ap ) ) ] ?? 0;
			if ( ! $hero ) {
				$out['no_hero'][ $ap ] = ( $out['no_hero'][ $ap ] ?? 0 ) + 1;
				continue;
			}
			if ( (int) get_post_thumbnail_id( $id ) === $hero ) {
				++$out['already'];
				continue;
			}
			set_post_thumbnail( $id, $hero );
			clean_post_cache( $id );
			++$out['set'];
		}
		arsort( $out['no_hero'] );
		return $out;
	}

	public static function make( int $post_id, string $prompt, string $alt = '', string $filename = '', bool $featured = true ) {
		$key = self::key();
		if ( '' === $key ) {
			return new WP_Error( 'atc_no_key', 'Add your OpenAI key to wp-config.php first: define( \'ATC_OPENAI_KEY\', \'sk-...\' );', array( 'status' => 400 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 240 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$bytes = self::generate( $key, $prompt );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$ext = "\x89PNG" === substr( $bytes, 0, 4 ) ? 'png' : ( "\xFF\xD8" === substr( $bytes, 0, 2 ) ? 'jpg' : 'webp' );

		$slug = '' !== $filename ? $filename : get_post_field( 'post_name', $post_id );
		$up   = wp_upload_bits( $slug . '.' . $ext, null, $bytes );
		if ( ! empty( $up['error'] ) ) {
			return new WP_Error( 'atc_upload', 'Saving the image failed: ' . $up['error'], array( 'status' => 500 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$dest  = self::destination( $post_id );
		$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES );
		$att   = wp_insert_attachment(
			array(
				'post_mime_type' => 'png' === $ext ? 'image/png' : ( 'jpg' === $ext ? 'image/jpeg' : 'image/webp' ),
				'post_title'     => $title,
				'post_status'    => 'inherit',
			),
			$up['file'],
			$post_id
		);
		if ( is_wp_error( $att ) || ! $att ) {
			return new WP_Error( 'atc_upload', 'The image could not be added to the Media Library.', array( 'status' => 500 ) );
		}
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
		update_post_meta( $att, '_wp_attachment_image_alt', '' !== $alt ? $alt : self::default_alt( $post_id ) );

		$old = (int) get_post_thumbnail_id( $post_id );
		if ( ! $featured ) {
			return array( 'id' => $post_id, 'media' => $att, 'file' => basename( $up['file'] ), 'url' => (string) wp_get_attachment_image_url( $att, 'large' ), 'full' => $up['url'], 'prompt' => $prompt );
		}
		set_post_thumbnail( $post_id, $att );
		update_post_meta(
			$post_id,
			self::META,
			array(
				'at'       => current_time( 'mysql', true ),
				'by'       => get_current_user_id(),
				'prompt'   => $prompt,
				'previous' => $old,
				'media'    => $att,
			)
		);
		ATC_Install::log( 'route', $post_id, 'image_made', array( 'media' => $att, 'previous' => $old ) );
		if ( 'atc_booking' === get_post_type( $post_id ) ) {
			self::fallback_heroes();
		}
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $post_id );
		}

		return array(
			'id'     => $post_id,
			'media'  => $att,
			'file'   => basename( $up['file'] ),
			'url'    => (string) wp_get_attachment_image_url( $att, 'medium' ),
			'full'   => $up['url'],
			'prompt' => $prompt,
		);
	}
}
