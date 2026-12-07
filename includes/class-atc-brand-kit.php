<?php
/**
 * Brand kit: one place in Control (/control/brand/) for logos, the brand manual, colors, fonts and the
 * business details we copy into listings, press releases and partner forms. Team only.
 *
 * The same details feed the Organization structured data on the homepage (schema.org, with sameAs:
 * every real company profile), so Google and AI assistants connect the profiles to the brand. Change
 * a profile or the address here and the structured data follows.
 *
 * Storage: option atc_brand_kit (details) and atc_brand_kit_files (media library ids + labels).
 * REST (staff, atc_manage): GET/POST /atc/v1/control/brand, POST /control/brand/files (multipart
 * file + label), DELETE /control/brand/files/{id} (takes it out of the kit, the file stays in the
 * media library).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Brand_Kit {

	const OPT   = 'atc_brand_kit';
	const FILES = 'atc_brand_kit_files';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_head', array( __CLASS__, 'organization' ), 5 );
	}

	/** The standard facts (AT MKT, agreed with Noel 1 Dec 2026). */
	public static function defaults(): array {
		return array(
			'name'        => 'Airport Transportation',
			'alt_name'    => 'AirportTransportation.com',
			'website'     => 'https://airporttransportation.com',
			'email'       => 'hello@airporttransportation.com',
			'phone'       => '+1 786 943 8732',
			'street'      => '333 SE 2nd Ave Suite 2000',
			'city'        => 'Miami',
			'region'      => 'FL',
			'postal'      => '33131',
			'country'     => 'US',
			'founded'     => '2023',
			'team_size'   => '2-9',
			'tagline'     => 'Private airport transfers worldwide. We take you to your destination',
			'short'       => 'A booking platform for private airport transfers at 380+ airports worldwide, where a local transport company does each ride. Founded in 2023 by a team with over 20 years in tourism.',
			'long'        => "Airport Transportation (AirportTransportation.com) is a global booking platform for private airport transfers. Travelers book their ride online before they land, at a fixed price per vehicle, at more than 380 airports worldwide. A local transportation company then does the ride, so every traveler gets a driver who knows the airport and the city.\n\nWe offer private transfers, airport shuttles and airport taxi rides between the airport and hotels, resorts, homes, cruise ports and city centers. Travelers choose from sedans, SUVs, minivans, minibuses, coaches and limousines, for one passenger or a large group. Every booking includes flight tracking and free cancellation up to 24 hours before pickup, and travelers can change their own booking online.\n\nFor ground transportation companies, Airport Transportation is a free way to get more bookings: providers set their own zones and prices, receive confirmed reservations and pay a commission only when they get a ride. We also work with travel agencies and affiliates, who earn a commission on every booking they send. Airport Transportation. We take you to your destination.",
			'reasons'     => "Fixed price per vehicle with no surprises\nFree cancellation up to 24 hours before\nFlight tracking at over 380 airports worldwide",
			'colors'      => "Orange #F9A849 (Pantone 1375 PC, RGB 249/168/73)\nGray #6C6C70 (Pantone Cool Gray 9, RGB 108/108/112)",
			'fonts'       => 'Avant Garde MD (bold and regular) as the main font; a script font for decorative words only. The website uses Manrope.',
			'logo_rules'  => "Horizontal (arrow left of the name) and stacked (arrow above the name), with and without \".com\".\nBackgrounds: color logo on white; white text with orange arrow on dark; all gray on white; all white on orange.\nKeep clear space around the logo. Arrow alone no smaller than 1 cm, full logo no smaller than 5 cm.\nFor square logo boxes in listings: the stacked logo without \".com\" (500 px PNG for forms that ask for it).",
			'maps_url'    => '',
			'same_as'     => implode(
				"\n",
				array(
					'https://www.facebook.com/airporttransportationcom/',
					'https://www.instagram.com/airporttransportation_/',
					'https://www.youtube.com/@AirportTransportationCom',
					'https://www.linkedin.com/company/airport-transportation-com/',
					'https://www.tiktok.com/@airporttransportation',
					'https://x.com/AirportTransp',
					'https://www.pinterest.com/airporttransportationcom/',
					'https://www.reddit.com/user/airportransportation/',
					'https://www.trustpilot.com/review/airporttransportation.com',
					'https://www.tripadvisor.com/Attraction_Review-g34438-d32908924-Reviews-Airport_Transportation-Miami_Florida.html',
					'https://www.bbb.org/us/fl/miami/profile/airport-transportation/airport-transportation-0633-92047861',
					'https://www.crunchbase.com/organization/airport-transportation',
					'https://www.provenexpert.com/airport-transportation/',
				)
			),
		);
	}

	public static function details(): array {
		$saved = get_option( self::OPT, array() );
		$out   = self::defaults();
		foreach ( (array) $saved as $k => $v ) {
			if ( array_key_exists( $k, $out ) ) {
				$out[ $k ] = (string) $v;
			}
		}
		return $out;
	}

	/** Profile links, one per line → clean list of https URLs (the Google Maps listing included). */
	public static function profiles( ?array $d = null ): array {
		$d    = $d ?? self::details();
		$list = preg_split( '/\s+/', $d['same_as'] . "\n" . $d['maps_url'] );
		$out  = array();
		foreach ( (array) $list as $u ) {
			$u = esc_url_raw( trim( $u ) );
			if ( $u && 0 === strpos( $u, 'https://' ) && ! in_array( $u, $out, true ) ) {
				$out[] = $u;
			}
		}
		return $out;
	}

	/** Files the site already has, always in the kit. */
	private static function builtin(): array {
		$rest = rest_url( 'atc/v1/brand/logo.svg' );
		$out  = array(
			array( 'label' => 'Logo, horizontal, SVG (gray words, for light backgrounds)', 'url' => $rest, 'type' => 'image/svg+xml', 'preview' => $rest, 'dark' => false ),
			array( 'label' => 'Logo, horizontal, SVG (light words, for dark backgrounds)', 'url' => add_query_arg( 'dark', 1, $rest ), 'type' => 'image/svg+xml', 'preview' => add_query_arg( 'dark', 1, $rest ), 'dark' => true ),
		);
		$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 512 ) : '';
		if ( $icon ) {
			$out[] = array( 'label' => 'Arrow alone (site icon), PNG 512 px', 'url' => $icon, 'type' => 'image/png', 'preview' => $icon, 'dark' => false );
		}
		return $out;
	}

	private static function file_rows(): array {
		$out = array();
		foreach ( (array) get_option( self::FILES, array() ) as $f ) {
			$id  = (int) ( $f['id'] ?? 0 );
			$url = $id ? wp_get_attachment_url( $id ) : '';
			if ( ! $url ) {
				continue;
			}
			$type = (string) get_post_mime_type( $id );
			$meta = wp_get_attachment_metadata( $id );
			$file = get_attached_file( $id );
			$out[] = array(
				'id'      => $id,
				'label'   => (string) ( $f['label'] ?? '' ),
				'url'     => $url,
				'type'    => $type,
				'preview' => 0 === strpos( $type, 'image/' ) ? $url : '',
				'width'   => (int) ( $meta['width'] ?? 0 ),
				'height'  => (int) ( $meta['height'] ?? 0 ),
				'size'    => $file && file_exists( $file ) ? (int) filesize( $file ) : 0,
				'name'    => wp_basename( $url ),
			);
		}
		return $out;
	}

	private static function payload(): array {
		$d = self::details();
		return array(
			'details'  => $d,
			'profiles' => self::profiles( $d ),
			'builtin'  => self::builtin(),
			'files'    => self::file_rows(),
			'locations'=> class_exists( 'ATC_Locations' ) ? ATC_Locations::all() : array(),
		);
	}

	public static function routes(): void {
		$can = static fn() => current_user_can( 'atc_manage' );
		register_rest_route(
			'atc/v1',
			'/control/brand',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static fn() => rest_ensure_response( self::payload() ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$b     = (array) $r->get_json_params();
						$saved = (array) get_option( self::OPT, array() );
						$multi = array( 'long', 'reasons', 'colors', 'logo_rules', 'same_as', 'fonts', 'short' );
						foreach ( self::defaults() as $k => $unused ) {
							if ( ! array_key_exists( $k, $b ) ) {
								continue;
							}
							$v           = (string) $b[ $k ];
							$saved[ $k ] = in_array( $k, $multi, true ) ? sanitize_textarea_field( $v ) : sanitize_text_field( $v );
						}
						update_option( self::OPT, $saved, false );
						if ( isset( $b['locations'] ) && is_array( $b['locations'] ) && class_exists( 'ATC_Locations' ) ) {
							ATC_Locations::save( $b['locations'] );
						}
						return rest_ensure_response( self::payload() );
					},
				),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/brand/files',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => array( __CLASS__, 'upload' ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/brand/files/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'DELETE',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$id    = (int) $r['id'];
						$files = array_values( array_filter( (array) get_option( self::FILES, array() ), static fn( $f ) => (int) ( $f['id'] ?? 0 ) !== $id ) );
						update_option( self::FILES, $files, false );
						return rest_ensure_response( self::payload() );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					// Rename: {label}
					'callback'            => static function ( WP_REST_Request $r ) {
						$id    = (int) $r['id'];
						$label = sanitize_text_field( (string) ( $r->get_json_params()['label'] ?? '' ) );
						$files = (array) get_option( self::FILES, array() );
						foreach ( $files as &$f ) {
							if ( (int) ( $f['id'] ?? 0 ) === $id ) {
								$f['label'] = $label;
							}
						}
						unset( $f );
						update_option( self::FILES, $files, false );
						return rest_ensure_response( self::payload() );
					},
				),
			)
		);
	}

	/** A logo (PNG, JPG, WebP) or a document (PDF) up to 20 MB, into the media library. */
	public static function upload( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
			return new WP_Error( 'atc_brand_file', 'The upload did not arrive. Try again.', array( 'status' => 400 ) );
		}
		if ( (int) $file['size'] > 20 * MB_IN_BYTES ) {
			return new WP_Error( 'atc_brand_file', 'Use a file up to 20 MB.', array( 'status' => 400 ) );
		}
		$check = wp_check_filetype_and_ext(
			$file['tmp_name'],
			(string) $file['name'],
			array( 'png' => 'image/png', 'jpg|jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'pdf' => 'application/pdf' )
		);
		if ( empty( $check['type'] ) ) {
			return new WP_Error( 'atc_brand_file', 'Use a PNG, JPG, WebP image or a PDF.', array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$base         = sanitize_file_name( pathinfo( (string) $file['name'], PATHINFO_FILENAME ) );
		$file['name'] = ( $base ?: 'airport-transportation-brand' ) . '.' . $check['ext'];
		$label        = sanitize_text_field( (string) $r->get_param( 'label' ) );
		$att          = media_handle_sideload( $file, 0, $label ?: $base );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$list   = (array) get_option( self::FILES, array() );
		$list[] = array( 'id' => (int) $att, 'label' => $label ?: $base );
		update_option( self::FILES, $list, false );
		return rest_ensure_response( self::payload() );
	}

	/** schema.org Organization + WebSite on the homepage (every language). */
	public static function organization(): void {
		if ( ! is_front_page() ) {
			return;
		}
		$d    = self::details();
		$home = home_url( '/' );
		$logo = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 512 ) : '';
		// The homepage had no meta description of its own; Google made one from "For over 20 years…".
		// English only: the translated homepages get their text from the translator.
		$lang = class_exists( 'ATC_I18N' ) ? ATC_I18N::lang() : 'en';
		if ( 'en' === $lang || '' === $lang ) {
			echo '<meta name="description" content="' . esc_attr( 'Private airport transfers, shuttles and taxi rides at 380+ airports worldwide, one fixed price. Founded in 2023 by a team with over 20 years in tourism.' ) . '">' . "\n";
		}
		$org  = array(
			'@type'         => 'Organization',
			'@id'           => $home . '#organization',
			'name'          => $d['name'],
			'alternateName' => $d['alt_name'],
			'url'           => $home,
			'description'   => $d['short'],
			'email'         => $d['email'],
			'telephone'     => $d['phone'],
			'foundingDate'  => $d['founded'],
			'address'       => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $d['street'],
				'addressLocality' => $d['city'],
				'addressRegion'   => $d['region'],
				'postalCode'      => $d['postal'],
				'addressCountry'  => $d['country'],
			),
			'contactPoint'  => array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer service',
				'telephone'         => $d['phone'],
				'email'             => $d['email'],
				'availableLanguage' => array( 'English', 'Spanish', 'French', 'German', 'Portuguese' ),
			),
			'sameAs'        => self::profiles( $d ),
		);
		if ( class_exists( 'ATC_Locations' ) && ATC_Locations::active() ) {
			$org['subOrganization'] = array_map( static fn( $l ) => ATC_Locations::schema( $l, false ), ATC_Locations::active() );
		}
		if ( $logo ) {
			$org['logo'] = array( '@type' => 'ImageObject', 'url' => $logo, 'width' => 512, 'height' => 512 );
		}
		$ld = array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$org,
				array(
					'@type'     => 'WebSite',
					'@id'       => $home . '#website',
					'url'       => $home,
					'name'      => $d['name'],
					'publisher' => array( '@id' => $home . '#organization' ),
				),
			),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n"; // phpcs:ignore
	}
}
