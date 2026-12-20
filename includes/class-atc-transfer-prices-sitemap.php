<?php
/**
 * Sitemap of the public data pages: /airport-transfer-prices/ (wp-sitemap-atcdata-1.xml).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Transfer_Prices_Sitemap extends WP_Sitemaps_Provider {

	public function __construct() {
		$this->name        = 'atcdata';
		$this->object_type = 'atcdata';
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		if ( 1 !== (int) $page_num ) {
			return array();
		}
		$d = get_option( ATC_Transfer_Prices::OPT );
		$u = array( 'loc' => ATC_Transfer_Prices::url() );
		if ( is_array( $d ) && ! empty( $d['updated'] ) ) {
			$u['lastmod'] = $d['updated'];
		}
		return array( $u );
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return 1;
	}
}
