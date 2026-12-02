<?php
/**
 * Sitemaps of the translated pages (/es/, /de/, /fr/…), one per language switched on in Google.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_I18n_Sitemap extends WP_Sitemaps_Provider {

	public function __construct() {
		$this->name        = 'atclang';
		$this->object_type = 'atclang';
	}

	public function get_object_subtypes() {
		$out = array();
		foreach ( array_keys( ATC_I18n::LANGS ) as $l ) {
			if ( ATC_I18n::indexed( $l ) ) {
				$out[ $l ] = (object) array( 'name' => $l );
			}
		}
		return $out;
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		return 1 === (int) $page_num ? ATC_I18n::sitemap_urls( (string) $object_subtype ) : array();
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return ATC_I18n::sitemap_urls( (string) $object_subtype ) ? 1 : 0;
	}
}
