<?php
/**
 * Our local offices (Google Business Profiles), 7 Dec 2026: each one shown on its airport booking page
 * ("Our office in {city}", with LocalBusiness data that points at the Google profile), listed on the contact
 * page under the Miami main office, and named in the homepage Organization data. Name, address and phone
 * exactly as on the Google profile: a local profile helps its page only when both say the same thing.
 *
 * @package ATCOM
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Locations {

	const OPT = 'atc_locations';

	public static function init(): void {
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 21 );
	}

	/** Noel confirmed on 7 Dec 2026 that these addresses are ours to show. */
	public static function defaults(): array {
		return array(
			array(
				'key'     => 'cancun',
				'city'    => 'Cancún',
				'iata'    => 'CUN',
				'name'    => 'Airport Transportation',
				'street'  => 'SM 307, Mz 404, Lote 07, Sergio Butrón Casas',
				'locality'=> 'Alfredo V. Bonfil',
				'region'  => 'Q.R.',
				'postal'  => '77560',
				'country' => 'MX',
				'phone'   => '+52 998 500 2133',
				'maps'    => '',
				'page'    => '/cancun-airport-transportation/',
				'type'    => 'LocalBusiness',
				'hours'   => '',
				'on'      => true,
			),
			array(
				'key'     => 'bordeaux',
				'city'    => 'Bordeaux',
				'iata'    => 'BOD',
				'name'    => 'Airport Transportation',
				'street'  => '41 Rue Judaïque',
				'locality'=> 'Bordeaux',
				'region'  => '',
				'postal'  => '33000',
				'country' => 'FR',
				'phone'   => '+33 5 25 35 66 94',
				'maps'    => '',
				'page'    => '/bordeaux-airport-transportation/',
				'type'    => 'TravelAgency',
				'hours'   => '24h',
				'on'      => true,
			),
			array(
				'key'     => 'punta-cana',
				'city'    => 'Punta Cana',
				'iata'    => 'PUJ',
				'name'    => 'Airport Transportation',
				'street'  => 'Blvd. Turístico del Este',
				'locality'=> 'Punta Cana',
				'region'  => '',
				'postal'  => '23000',
				'country' => 'DO',
				'phone'   => '+1 786 943 8732',
				'maps'    => '',
				'page'    => '/punta-cana-airport-transportation/',
				'type'    => 'LocalBusiness',
				'hours'   => '',
				'on'      => true,
			),
		);
	}

	public static function all(): array {
		$saved = get_option( self::OPT, null );
		return is_array( $saved ) ? $saved : self::defaults();
	}

	public static function active(): array {
		return array_values( array_filter( self::all(), static fn( $l ) => ! empty( $l['on'] ) ) );
	}

	public static function save( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$r = (array) $r;
			$c = sanitize_text_field( (string) ( $r['city'] ?? '' ) );
			if ( '' === $c ) {
				continue;
			}
			$maps = esc_url_raw( trim( (string) ( $r['maps'] ?? '' ) ) );
			$page = '/' . trim( (string) wp_parse_url( (string) ( $r['page'] ?? '' ), PHP_URL_PATH ), '/' ) . '/';
			$out[] = array(
				'key'      => sanitize_title( (string) ( $r['key'] ?? '' ) ?: $c ),
				'city'     => $c,
				'iata'     => strtoupper( sanitize_text_field( (string) ( $r['iata'] ?? '' ) ) ),
				'name'     => sanitize_text_field( (string) ( $r['name'] ?? '' ) ) ?: 'Airport Transportation',
				'street'   => sanitize_text_field( (string) ( $r['street'] ?? '' ) ),
				'locality' => sanitize_text_field( (string) ( $r['locality'] ?? '' ) ),
				'region'   => sanitize_text_field( (string) ( $r['region'] ?? '' ) ),
				'postal'   => sanitize_text_field( (string) ( $r['postal'] ?? '' ) ),
				'country'  => strtoupper( substr( sanitize_text_field( (string) ( $r['country'] ?? '' ) ), 0, 2 ) ),
				'phone'    => sanitize_text_field( (string) ( $r['phone'] ?? '' ) ),
				'maps'     => 0 === strpos( $maps, 'https://' ) ? $maps : '',
				'page'     => '//' === $page ? '' : $page,
				'type'     => in_array( ( $r['type'] ?? '' ), array( 'LocalBusiness', 'TravelAgency' ), true ) ? $r['type'] : 'LocalBusiness',
				'hours'    => '24h' === ( $r['hours'] ?? '' ) ? '24h' : '',
				'on'       => ! empty( $r['on'] ),
			);
		}
		update_option( self::OPT, $out, false );
		return $out;
	}

	public static function address( array $l ): string {
		$parts = array_filter( array( $l['street'], trim( $l['postal'] . ' ' . $l['locality'] ), $l['region'], self::country( $l['country'] ) ) );
		return implode( ', ', $parts );
	}

	private static function country( string $cc ): string {
		$n = array( 'MX' => 'México', 'FR' => 'France', 'DO' => 'República Dominicana', 'US' => 'United States' );
		return $n[ $cc ] ?? $cc;
	}

	/** Google Maps link: the profile's own link when we have it, else a search for the name and address. */
	public static function maps( array $l ): string {
		return '' !== $l['maps'] ? $l['maps'] : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $l['name'] . ', ' . self::address( $l ) );
	}

	public static function url( array $l ): string {
		return '' !== $l['page'] ? home_url( $l['page'] ) : home_url( '/' );
	}

	/** schema.org LocalBusiness / TravelAgency for one office. */
	public static function schema( array $l, bool $full = true ): array {
		$home = home_url( '/' );
		$d    = array(
			'@type'     => $l['type'],
			'@id'       => self::url( $l ) . '#office',
			'name'      => $l['name'],
			'url'       => self::url( $l ),
			'telephone' => $l['phone'],
			'address'   => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $l['street'],
					'addressLocality' => $l['locality'],
					'addressRegion'   => $l['region'],
					'postalCode'      => $l['postal'],
					'addressCountry'  => $l['country'],
				)
			),
		);
		if ( ! $full ) {
			return $d;
		}
		$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 512 ) : '';
		if ( $icon ) {
			$d['image'] = $icon;
		}
		$d['hasMap'] = self::maps( $l );
		if ( '' !== $l['maps'] ) {
			$d['sameAs'] = array( $l['maps'] );
		}
		if ( '24h' === $l['hours'] ) {
			$d['openingHoursSpecification'] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ), 'opens' => '00:00', 'closes' => '23:59' );
		}
		$d['parentOrganization'] = array( '@id' => $home . '#organization' );
		return $d;
	}

	/** The office whose booking page is being shown (the English page and its translations). */
	private static function current(): ?array {
		if ( ! is_singular( 'atc_booking' ) ) {
			return null;
		}
		$slug = (string) get_post_field( 'post_name', get_queried_object_id() );
		foreach ( self::active() as $l ) {
			if ( '' !== $l['page'] && trim( $l['page'], '/' ) === $slug ) {
				return $l;
			}
		}
		return null;
	}

	private static function is_contact(): bool {
		return is_page( 'contact' );
	}

	public static function footer(): void {
		$l = self::current();
		if ( $l ) {
			$tel = preg_replace( '/[^0-9+]/', '', $l['phone'] );
			?>
<section class="atc-band atc-office-local" id="atc-office" style="padding-top:8px;padding-bottom:8px"><div class="atc-wrap atc-narrow" style="margin:0 auto"><div style="border:1px solid var(--line-2,#D9D4CA);border-radius:18px;padding:20px 24px;background:#fff;display:flex;flex-wrap:wrap;gap:10px 28px;align-items:center;justify-content:space-between">
<div><h2 style="font-size:20px;margin:0 0 6px"><?php echo esc_html( 'Our office in ' . $l['city'] ); ?></h2>
<p style="margin:0"><strong translate="no"><?php echo esc_html( $l['name'] ); ?></strong><br><span translate="no"><?php echo esc_html( self::address( $l ) ); ?></span><br><a href="tel:<?php echo esc_attr( $tel ); ?>" translate="no"><?php echo esc_html( $l['phone'] ); ?></a><?php echo '24h' === $l['hours'] ? ' · ' . esc_html( 'Open 24 hours' ) : ''; ?></p></div>
<a class="atc-btn" href="<?php echo esc_url( self::maps( $l ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( 'See us on Google Maps' ); ?></a>
</div></div></section>
<script>(function(){var b=document.getElementById('atc-office');if(!b)return;var hs=document.querySelectorAll('main h2'),t=null;for(var i=0;i<hs.length;i++){if(/FAQ|preguntas|questions|Fragen|perguntas/i.test(hs[i].textContent)&&hs[i]!==b.querySelector('h2')){t=hs[i].closest('section');break;}}if(!t){var ss=document.querySelectorAll('main > section');t=ss.length?ss[ss.length-1]:null;}if(t&&t.parentNode){t.parentNode.insertBefore(b,t);}})();</script>
<script type="application/ld+json"><?php echo wp_json_encode( array( '@context' => 'https://schema.org' ) + self::schema( $l ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ); // phpcs:ignore ?></script>
			<?php
			return;
		}
		if ( self::is_contact() && self::active() ) {
			?>
<div id="atc-locations" class="atc-talk" style="margin-top:0"><h3 style="margin:0 0 4px"><?php echo esc_html( 'Local offices' ); ?></h3>
<?php foreach ( self::active() as $l ) : ?>
<p style="margin:0 0 10px"><strong><?php echo esc_html( $l['city'] ); ?></strong><br><span translate="no"><?php echo esc_html( self::address( $l ) ); ?></span><br><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $l['phone'] ) ); ?>" translate="no"><?php echo esc_html( $l['phone'] ); ?></a> · <a href="<?php echo esc_url( self::url( $l ) ); ?>"><?php echo esc_html( $l['city'] . ' airport transfers' ); ?></a> · <a href="<?php echo esc_url( self::maps( $l ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( 'Map' ); ?></a></p>
<?php endforeach; ?>
</div>
<script>(function(){var b=document.getElementById('atc-locations'),o=document.querySelector('.atc-office');if(b&&o&&o.parentNode){o.parentNode.insertBefore(b,o.nextSibling);var h=o.querySelector('h3');if(h&&/offices/i.test(h.textContent))h.textContent='Main office';}})();</script>
			<?php
		}
	}
}
