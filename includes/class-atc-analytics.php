<?php
/**
 * Tracking, once the ids are in Booking Engine → Settings → Analytics:
 * - PostHog: page views from the browser (no cookies: kept in memory, same visitor id as the server), and
 *   from the server the events ads can't hide: atcom_transfer_searched, atcom_booking_placed,
 *   atcom_payment_captured. No names, emails or phones, only the booking reference.
 * - GA4 and the Google Ads conversion: page views, and one purchase per booking (value in USD, the
 *   reservation number as transaction id) on the first view of the confirmation.
 * Our team signed in is never tracked, nor visitors from the countries in "Don't track visitors from" (bots).
 *
 * Ads-ready (0.90.0):
 * - Where the visitor came from: the browser keeps the ad click ids (gclid, gbraid, wbraid) and utm_ values of
 *   the landing address in a first-party cookie (atc_src, 90 days, the last paid or tagged visit wins), plus the
 *   outside site that sent them. Saved on the booking and on the quote (snap.src), shown in Control.
 * - GA4 funnel: view_item_list (prices shown), begin_checkout (checkout opened), generate_lead (quote sent),
 *   purchase (paid), refund (refunded in Stripe).
 * - With the GA4 API secret set, purchase and refund go from the server (Measurement Protocol), on the visitor's
 *   own GA client id, with our margin: quote bookings paid later on another device are counted too.
 * - Google Ads: the AW conversion on the confirmation page, and Control → Settings → "Ads conversions (CSV)" for
 *   the offline import of paid bookings that came with a click id.
 * - Consent Mode v2 (setting "consent_mode"): ads and analytics storage denied by default in the EEA, the UK and
 *   Switzerland until the visitor accepts in a small bar; granted elsewhere.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Analytics {

	public static function init(): void {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 5 );
		add_action( 'atc_booking_confirmed', array( __CLASS__, 'paid' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'consent_bar' ), 50 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** EEA + UK + Switzerland: where Consent Mode defaults to denied. */
	const CONSENT_REGIONS = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH' );

	/** Keys the browser keeps from the landing address. */
	const SRC_KEYS = array( 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );

	/** Where this visitor came from (cookie set in the browser) and their GA client id. */
	public static function source(): array {
		$raw = isset( $_COOKIE['atc_src'] ) ? json_decode( rawurldecode( wp_unslash( (string) $_COOKIE['atc_src'] ) ), true ) : null; // phpcs:ignore
		$out = array();
		foreach ( array_merge( self::SRC_KEYS, array( 'ref', 'landing', 'at' ) ) as $k ) {
			if ( is_array( $raw ) && isset( $raw[ $k ] ) && '' !== (string) $raw[ $k ] ) {
				$out[ $k ] = mb_substr( sanitize_text_field( (string) $raw[ $k ] ), 0, 'landing' === $k ? 300 : 150 );
			}
		}
		$ga = isset( $_COOKIE['_ga'] ) ? (string) $_COOKIE['_ga'] : ''; // phpcs:ignore
		if ( preg_match( '/^GA\d\.\d+\.(\d+\.\d+)$/', $ga, $m ) ) {
			$out['cid'] = $m[1];
		}
		$out['channel'] = self::label( $out );
		return $out;
	}

	/** "google ads", "google / cpc", "facebook.com", "direct". */
	public static function label( array $s ): string {
		if ( ! empty( $s['gclid'] ) || ! empty( $s['gbraid'] ) || ! empty( $s['wbraid'] ) ) {
			return 'google ads';
		}
		if ( ! empty( $s['utm_source'] ) ) {
			return strtolower( $s['utm_source'] . ( ! empty( $s['utm_medium'] ) ? ' / ' . $s['utm_medium'] : '' ) );
		}
		if ( ! empty( $s['ref'] ) ) {
			$h = (string) wp_parse_url( (string) $s['ref'], PHP_URL_HOST );
			return '' !== $h ? preg_replace( '/^www\./', '', strtolower( $h ) ) : 'referral';
		}
		return 'direct';
	}

	private static function skip(): bool {
		return is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	private static function host(): string {
		return 'eu' === ATC_Settings::get( 'posthog_region' ) ? 'https://eu.i.posthog.com' : 'https://us.i.posthog.com';
	}

	public static function head(): void {
		if ( is_admin() || self::skip() ) {
			return;
		}
		$ph  = (string) ATC_Settings::get( 'posthog_key' );
		$ga  = (string) ATC_Settings::get( 'ga4_id' );
		$ads = (string) ATC_Settings::get( 'ads_id' );
		$ah  = (string) ATC_Settings::get( 'ahrefs_key' );
		if ( '' === $ph && '' === $ga && '' === $ads && '' === $ah ) {
			return;
		}
		self::gate();
		if ( '' !== $ah ) {
			?>
<script>window.atcTrack.push(function(){var s=document.createElement('script');s.async=true;s.src='https://analytics.ahrefs.com/analytics.js';s.setAttribute('data-key',<?php echo wp_json_encode( $ah ); ?>);document.head.appendChild(s);});</script>
			<?php
		}
		if ( '' !== $ph ) {
			$cfg = array( 'api_host' => self::host(), 'persistence' => 'memory', 'person_profiles' => 'identified_only', 'capture_pageleave' => true, 'bootstrap' => array( 'distinctID' => ATC_Insights::visitor() ) );
			?>
<script>!function(t,e){var o,n,p,r;e.__SV||(window.posthog=e,e._i=[],e.init=function(i,s,a){function g(t,e){var o=e.split(".");2==o.length&&(t=t[o[0]],e=o[1]),t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}}(p=t.createElement("script")).type="text/javascript",p.crossOrigin="anonymous",p.async=!0,p.src=s.api_host.replace(".i.posthog.com","-assets.i.posthog.com")+"/static/array.js",(r=t.getElementsByTagName("script")[0]).parentNode.insertBefore(p,r);var u=e;for(void 0!==a?u=e[a]=[]:a="posthog",u.people=u.people||[],u.toString=function(t){var e="posthog";return"posthog"!==a&&(e+="."+a),t||(e+=" (stub)"),e},u.people.toString=function(){return u.toString(1)+".people (stub)"},o="init capture register register_once unregister opt_out_capturing has_opted_out_capturing opt_in_capturing reset isFeatureEnabled onFeatureFlags getFeatureFlag identify alias set_config".split(" "),n=0;n<o.length;n++)g(u,o[n]);e._i.push([i,s,a])},e.__SV=1)}(document,window.posthog||[]);
window.atcTrack.push(function(){posthog.init(<?php echo wp_json_encode( $ph ); ?>,<?php echo wp_json_encode( $cfg ); ?>);posthog.register({site:<?php echo wp_json_encode( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>});});</script>
			<?php
		}
		$tag = $ga ?: $ads;
		self::capture_script();
		if ( '' !== $tag && ATC_Settings::get( 'consent_mode' ) ) {
			?>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}(function(){var c=null;try{c=localStorage.getItem('atc_consent');}catch(e){}var d={ad_storage:'denied',analytics_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',wait_for_update:500,region:<?php echo wp_json_encode( self::CONSENT_REGIONS ); ?>};gtag('consent','default',d);gtag('consent','default',{ad_storage:'granted',analytics_storage:'granted',ad_user_data:'granted',ad_personalization:'granted'});if(c==='granted'||c==='denied'){var v=c;gtag('consent','update',{ad_storage:v,analytics_storage:v,ad_user_data:v,ad_personalization:v});}})();</script>
			<?php
		}
		if ( '' !== $tag ) {
			?>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}window.atcTrack.push(function(){var s=document.createElement('script');s.async=true;s.src=<?php echo wp_json_encode( 'https://www.googletagmanager.com/gtag/js?id=' . $tag ); ?>;document.head.appendChild(s);});gtag('js',new Date());<?php echo $ga ? "gtag('config'," . wp_json_encode( $ga ) . ');' : ''; ?><?php echo $ads ? "gtag('config'," . wp_json_encode( $ads ) . ');' : ''; ?></script>
			<?php
		}
	}

	/**
	 * Keeps the ad click ids and utm_ values of the landing address (and the outside site that sent the visitor)
	 * in a first-party cookie for 90 days. Runs in the browser, so it works on cached pages. A new tagged visit
	 * replaces the old one; a plain visit keeps it.
	 */
	private static function capture_script(): void {
		?>
<script>(function(){try{var p=new URLSearchParams(location.search),k=<?php echo wp_json_encode( self::SRC_KEYS ); ?>,o={},n=0;k.forEach(function(x){var v=p.get(x);if(v){o[x]=v.slice(0,150);n++;}});var r=document.referrer,h=location.hostname.replace(/^www\./,'');var ext=r&&r.indexOf(h)<0&&!/(stripe|paypal)\.com/.test(r);var has=document.cookie.indexOf('atc_src=')>-1;if(!n&&(!ext||has))return;if(ext)o.ref=r.slice(0,150);o.landing=(location.pathname+location.search).slice(0,300);o.at=new Date().toISOString().slice(0,10);document.cookie='atc_src='+encodeURIComponent(JSON.stringify(o))+';path=/;max-age=7776000;SameSite=Lax;Secure';}catch(e){}})();</script>
		<?php
	}

	/** A GA4 event from the page (once the tracker is allowed to load). */
	public static function event_tag( string $name, array $params ): string {
		if ( self::skip() || ( '' === (string) ATC_Settings::get( 'ga4_id' ) ) ) {
			return '';
		}
		return '<script>window.atcTrack&&atcTrack.push(function(){window.gtag&&gtag(\'event\',' . wp_json_encode( $name ) . ',' . wp_json_encode( $params ) . ');});</script>';
	}

	/** The small consent bar, only for visitors in the regions above (country from Cloudflare, checked in the browser). */
	public static function consent_bar(): void {
		if ( is_admin() || self::skip() || ! ATC_Settings::get( 'consent_mode' ) || '' === (string) ( ATC_Settings::get( 'ga4_id' ) ?: ATC_Settings::get( 'ads_id' ) ) ) {
			return;
		}
		?>
<div id="atc-consent" hidden style="position:fixed;left:12px;bottom:12px;z-index:9999;max-width:360px;background:#15171C;color:#fff;border-radius:14px;padding:14px 16px;font:14px/1.45 Manrope,system-ui,sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.25)">
	<p style="margin:0 0 10px">We use cookies to measure visits and improve our service. <a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>" style="color:#F9A849">Privacy</a></p>
	<div style="display:flex;gap:8px"><button type="button" data-c="granted" style="flex:1;border:0;border-radius:10px;padding:8px 10px;background:#F9A849;color:#15171C;font-weight:700;cursor:pointer">Accept</button><button type="button" data-c="denied" style="flex:1;border:1px solid #555;border-radius:10px;padding:8px 10px;background:transparent;color:#fff;cursor:pointer">Decline</button></div>
</div>
<script>(function(){var b=document.getElementById('atc-consent');if(!b)return;var c=null;try{c=localStorage.getItem('atc_consent');}catch(e){}if(c)return;var R=<?php echo wp_json_encode( self::CONSENT_REGIONS ); ?>;function show(cc){if(R.indexOf(cc)>-1)b.hidden=false;}var cc=null;try{cc=sessionStorage.getItem('atc_cc');}catch(e){}if(cc){show(cc);}else{fetch('/cdn-cgi/trace').then(function(r){return r.text();}).then(function(t){var m=t.match(/^loc=([A-Z]{2})/m);if(m){try{sessionStorage.setItem('atc_cc',m[1]);}catch(e){}show(m[1]);}}).catch(function(){});}b.addEventListener('click',function(e){var v=e.target.getAttribute('data-c');if(!v)return;try{localStorage.setItem('atc_consent',v);}catch(x){}window.gtag&&gtag('consent','update',{ad_storage:v,analytics_storage:v,ad_user_data:v,ad_personalization:v});b.hidden=true;});})();</script>
		<?php
	}

	/** Control: paid bookings with a Google click id, in the Google Ads offline-conversion CSV format. */
	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/control/analytics/ads-conversions',
			array(
				'methods'             => 'GET',
				'permission_callback' => static fn() => current_user_can( 'atc_manage' ),
				'callback'            => array( __CLASS__, 'ads_csv' ),
			)
		);
	}

	public static function ads_csv( WP_REST_Request $r ) {
		global $wpdb;
		$days = max( 1, min( 90, (int) ( $r['days'] ?: 90 ) ) );
		$name = (string) ( $r['conversion'] ?: 'Booking paid' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'bookings' ) . " WHERE status IN ('confirmed','completed') AND created_at >= %s ORDER BY id", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		$out  = array( array( 'Parameters:TimeZone=+0000' ), array( 'Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency', 'Order ID' ) );
		foreach ( (array) $rows as $row ) {
			$b   = ATC_Checkout::find( '', (int) $row['id'] );
			$src = (array) ( $b['snap']['src'] ?? array() );
			$id  = (string) ( $src['gclid'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$paid  = (string) ( $b['snap']['paid_at'] ?? $b['updated_at'] );
			$out[] = array( $id, $name, gmdate( 'Y-m-d H:i:s', strtotime( $paid . ' UTC' ) ), number_format( (int) $b['total_cents'] / 100, 2, '.', '' ), 'USD', $b['number'] );
		}
		$fh = fopen( 'php://temp', 'w+' );
		foreach ( $out as $line ) {
			fputcsv( $fh, $line );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="google-ads-conversions.csv"' );
		echo $csv; // phpcs:ignore
		exit;
	}

	/** Countries whose visitors we don't track (bot farms). */
	private static function skip_countries(): array {
		return array_values( array_filter( explode( ',', (string) ATC_Settings::get( 'analytics_skip_countries' ) ) ) );
	}

	/**
	 * Pages are cached at the edge, so the country is checked in the browser: Cloudflare's /cdn-cgi/trace says
	 * where the visitor is (remembered for the session). Trackers queue in window.atcTrack and start only
	 * when the country is not on the list. If the check fails, we track.
	 */
	private static function gate(): void {
		$skip = self::skip_countries();
		?>
<script>(function(){var q=[],go=null;window.atcTrack={push:function(f){go===true?f():q.push(f);}};function run(ok){go=ok;if(ok){q.forEach(function(f){try{f();}catch(e){}});}q=[];}var skip=<?php echo wp_json_encode( $skip ); ?>;if(!skip.length){run(true);return;}var c=null;try{c=sessionStorage.getItem('atc_cc');}catch(e){}if(c){run(skip.indexOf(c)<0);return;}fetch('/cdn-cgi/trace').then(function(r){return r.text();}).then(function(t){var m=t.match(/^loc=([A-Z]{2})/m);c=m?m[1]:'';try{sessionStorage.setItem('atc_cc',c);}catch(e){}run(skip.indexOf(c)<0);}).catch(function(){run(true);});})();</script>
		<?php
	}

	/** Server events: Cloudflare tells the country in a header, when it is there. */
	private static function from_skipped_country(): bool {
		$cc = strtoupper( (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ); // phpcs:ignore
		return '' !== $cc && in_array( $cc, self::skip_countries(), true );
	}

	/** An event from the server (search, booking placed, payment): can't be blocked or faked in the browser. */
	public static function server_event( string $event, string $distinct, array $props ): void {
		$ph = (string) ATC_Settings::get( 'posthog_key' );
		if ( '' === $ph || self::skip() ) {
			return;
		}
		// Searches come from the visitor's own request; payments come from Stripe's webhook, so only searches are filtered.
		if ( 'atcom_transfer_searched' === $event && self::from_skipped_country() ) {
			return;
		}
		wp_remote_post(
			self::host() . '/capture/',
			array(
				'blocking' => false,
				'timeout'  => 2,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'api_key' => $ph, 'event' => $event, 'distinct_id' => $distinct ?: 'server', 'properties' => $props + array( 'site' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), '$process_person_profile' => false ), 'timestamp' => gmdate( 'c' ) ) ),
			)
		);
	}

	private static function props( array $b ): array {
		$snap = (array) $b['snap'];
		return array(
			'booking'   => $b['number'],
			'airport'   => (string) ( $snap['iata'] ?? '' ),
			'zone'      => (string) ( $snap['zone'] ?? '' ),
			'vehicle'   => (string) ( $snap['vehicle'] ?? '' ),
			'trip'      => (string) $b['trip_type'],
			'channel'   => (string) $b['channel'],
			'affiliate' => (string) ( $snap['affiliate']['code'] ?? '' ),
			'coupon'    => (string) $b['coupon_code'],
			'currency'  => 'USD',
			'value'     => round( (int) $b['total_cents'] / 100, 2 ),
		);
	}

	/** Stripe confirmed the payment (webhook or return page). */
	public static function paid( int $booking_id ): void {
		$b = ATC_Checkout::find( '', $booking_id );
		if ( ! $b ) {
			return;
		}
		global $wpdb;
		$aff = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount_cents),0) FROM ' . ATC_Schema::table( 'ledger' ) . " WHERE booking_id = %d AND role IN ('affiliate','referrer') AND status <> 'cancelled'", $booking_id ) );
		$prv = array_sum( array_map( static fn( $l ) => (int) $l['provider_cents'], $b['legs'] ) );
		$margin = round( ( (int) $b['total_cents'] - $prv - $aff ) / 100, 2 );
		self::server_event( 'atcom_payment_captured', (string) ( $b['snap']['visitor'] ?? '' ), self::props( $b ) + array( 'margin' => $margin, 'affiliate_share' => round( $aff / 100, 2 ), 'source' => (string) ( $b['snap']['src']['channel'] ?? '' ) ) );
		// GA4 from the server: counted even when the confirmation page is never opened (payment link on another phone).
		if ( empty( $b['snap']['ga_mp'] ) && empty( $b['snap']['ga_sent'] ) && self::mp( $b, 'purchase', array( 'transaction_id' => $b['number'], 'value' => round( (int) $b['total_cents'] / 100, 2 ), 'currency' => 'USD', 'coupon' => (string) $b['coupon_code'], 'margin' => $margin, 'items' => array( self::item( $b ) ) ) ) ) {
			$fresh                  = ATC_Checkout::find( '', $booking_id );
			$fresh['snap']['ga_mp'] = current_time( 'mysql', true );
			ATC_Checkout::snapshot( $booking_id, $fresh['snap'] );
		}
	}

	private static function item( array $b ): array {
		$s = (array) $b['snap'];
		return array(
			'item_id'        => (string) ( $s['slug'] ?? '' ),
			'item_name'      => (string) ( $s['vehicle'] ?? '' ),
			'item_category'  => (string) ( $s['iata'] ?? '' ),
			'item_category2' => (string) ( $s['zone'] ?? '' ),
			'item_variant'   => (string) $b['trip_type'],
			'price'          => round( (int) $b['total_cents'] / 100, 2 ),
			'quantity'       => 1,
		);
	}

	/** GA4 Measurement Protocol: one event for this booking's visitor. False when not set up. */
	private static function mp( array $b, string $name, array $params ): bool {
		$ga  = (string) ATC_Settings::get( 'ga4_id' );
		$key = (string) ATC_Settings::get( 'ga4_api_secret' );
		if ( '' === $ga || '' === $key ) {
			return false;
		}
		$src = (array) ( $b['snap']['src'] ?? array() );
		$cid = (string) ( $src['cid'] ?? '' );
		if ( '' === $cid ) {
			$cid = wp_rand( 100000000, 999999999 ) . '.' . time(); // no GA cookie (blocked, or another device): still counted
		}
		$r = wp_remote_post(
			'https://www.google-analytics.com/mp/collect?measurement_id=' . rawurlencode( $ga ) . '&api_secret=' . rawurlencode( $key ),
			array(
				'timeout' => 4,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'client_id' => $cid, 'events' => array( array( 'name' => $name, 'params' => $params + array( 'engagement_time_msec' => 1 ) ) ) ) ),
			)
		);
		return ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) < 300;
	}

	/** A refund went through in Stripe ($refunded = total refunded so far on that payment): GA4 refund for the new part. */
	public static function refunded( array $b, string $pi, int $refunded ): void {
		$done = (array) ( $b['snap']['ga_refunds'] ?? array() );
		$new  = $refunded - (int) ( $done[ $pi ] ?? 0 );
		if ( $new <= 0 ) {
			return;
		}
		$full = $new >= (int) $b['total_cents'];
		$sent = self::mp( $b, 'refund', array( 'transaction_id' => $b['number'], 'value' => round( $new / 100, 2 ), 'currency' => 'USD' ) + ( $full ? array() : array( 'items' => array( array( 'item_id' => (string) ( $b['snap']['slug'] ?? '' ), 'price' => round( $new / 100, 2 ), 'quantity' => 1 ) ) ) ) );
		if ( $sent ) {
			$done[ $pi ]                = $refunded;
			$b['snap']['ga_refunds']    = $done;
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		}
	}

	/** Checkout started: the booking exists, before payment. */
	public static function placed( array $b ): void {
		$ev = empty( $b['snap']['event'] ) && class_exists( 'ATC_Events' ) ? ATC_Events::for_booking( $b ) : 0;
		if ( empty( $b['snap']['src'] ) || $ev ) {
			if ( empty( $b['snap']['src'] ) ) {
				$b['snap']['src'] = self::source();
			}
			if ( $ev ) {
				$b['snap']['event'] = $ev; // the group event it came through (Control → Events)
			}
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		}
		self::server_event( 'atcom_booking_placed', ATC_Insights::visitor(), self::props( $b ) + array( 'source' => (string) ( $b['snap']['src']['channel'] ?? '' ) ) );
	}

	/** The confirmation page, first time after paying: GA4 purchase and the Google Ads conversion, once. */
	public static function purchase_tag( array $b ): string {
		$ga  = (string) ATC_Settings::get( 'ga4_id' );
		$ads = (string) ATC_Settings::get( 'ads_id' );
		$lab = (string) ATC_Settings::get( 'ads_label' );
		if ( ( '' === $ga && '' === $ads ) || ! empty( $b['snap']['ga_sent'] ) || self::skip() || ! in_array( $b['status'], array( 'confirmed', 'completed' ), true ) ) {
			return '';
		}
		$b['snap']['ga_sent'] = current_time( 'mysql', true );
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		$val  = round( (int) $b['total_cents'] / 100, 2 );
		$out  = '<script>window.gtag&&(function(){';
		if ( $ga && empty( $b['snap']['ga_mp'] ) ) { // the server already sent it: don't count it twice
			$out .= "gtag('event','purchase'," . wp_json_encode( array( 'transaction_id' => $b['number'], 'value' => $val, 'currency' => 'USD', 'coupon' => (string) $b['coupon_code'], 'items' => array( array( 'item_id' => (string) ( $b['snap']['slug'] ?? '' ), 'item_name' => (string) ( $b['snap']['vehicle'] ?? '' ), 'item_category' => (string) ( $b['snap']['iata'] ?? '' ), 'price' => $val, 'quantity' => 1 ) ) ) ) . ');';
		}
		if ( $ads && $lab ) {
			$out .= "gtag('event','conversion'," . wp_json_encode( array( 'send_to' => $ads . '/' . $lab, 'value' => $val, 'currency' => 'USD', 'transaction_id' => $b['number'] ) ) . ');';
		}
		return $out . '})();</script>';
	}
}
