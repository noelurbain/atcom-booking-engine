<?php
/**
 * Traveler currencies (Noel, 7 Dec 2026): USD, EUR, GBP, CAD. The traveler picks one, sees prices in it and is
 * charged in it by Stripe. Everything inside stays in US dollars: prices, the ledger, what providers and
 * affiliates get, payouts, reports. Only the traveler-facing amount is converted.
 *
 * - Rates: European Central Bank reference rates, fetched once a day, plus a margin (Settings → "Currency
 *   margin", default 2%) for Stripe's conversion fee and the rate moving before Stripe settles in USD.
 * - Prices are rounded UP to whole units (€55, not €54.37), like our dollar prices.
 * - A booking keeps the currency and rate it was paid with (snap fx), so refunds go back in that currency at
 *   that rate, never more than was paid.
 * - Cash to the driver is always US dollars.
 * - Pages cached by the CDN show USD in the HTML; a small script switches the "USD 60" texts to the chosen
 *   currency in the browser. Search, checkout and booking pages are worked out on the server.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Fx {

	const CURRENCIES = array( 'USD', 'EUR', 'GBP', 'CAD' );
	const SIGN       = array( 'USD' => 'USD ', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'CA$' );
	const NAMES      = array( 'USD' => 'US dollars', 'EUR' => 'Euros', 'GBP' => 'British pounds', 'CAD' => 'Canadian dollars' );
	const COOKIE     = 'atc_cur';
	const OPT        = 'atc_fx_rates';
	const EURO       = array( 'AT', 'BE', 'HR', 'CY', 'EE', 'FI', 'FR', 'DE', 'GR', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PT', 'SK', 'SI', 'ES', 'MC', 'SM', 'VA', 'AD', 'ME', 'XK' );

	public static function init(): void {
		add_action( 'atc_hourly', array( __CLASS__, 'maybe_refresh' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 120 ); // after the translation (99)
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ---------- Rates ---------- */

	/** Units of each currency for 1 US dollar (no margin). Empty when we have never fetched them. */
	public static function rates(): array {
		$o = get_option( self::OPT, array() );
		return is_array( $o['rates'] ?? null ) ? $o['rates'] : array();
	}

	public static function maybe_refresh(): void {
		$o = get_option( self::OPT, array() );
		if ( time() - (int) ( $o['at'] ?? 0 ) > 20 * HOUR_IN_SECONDS ) {
			self::refresh();
		}
	}

	/** ECB daily reference rates (EUR base) → per USD. */
	public static function refresh(): array {
		$res = wp_remote_get( 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', array( 'timeout' => 12 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array( 'ok' => false, 'why' => is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) );
		}
		$xml = (string) wp_remote_retrieve_body( $res );
		$eur = array( 'EUR' => 1.0 );
		if ( preg_match_all( "/currency=['\"]([A-Z]{3})['\"]\\s+rate=['\"]([0-9.]+)['\"]/", $xml, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				$eur[ $x[1] ] = (float) $x[2];
			}
		}
		if ( empty( $eur['USD'] ) || empty( $eur['GBP'] ) || empty( $eur['CAD'] ) ) {
			return array( 'ok' => false, 'why' => 'rates missing in the ECB file' );
		}
		$per_usd = array( 'USD' => 1.0 );
		foreach ( self::CURRENCIES as $c ) {
			if ( 'USD' !== $c ) {
				$per_usd[ $c ] = round( $eur[ $c ] / $eur['USD'], 6 );
			}
		}
		preg_match( "/time=['\"]([0-9-]{10})['\"]/", $xml, $d );
		update_option( self::OPT, array( 'rates' => $per_usd, 'at' => time(), 'date' => $d[1] ?? '' ), false );
		return array( 'ok' => true, 'rates' => $per_usd, 'date' => $d[1] ?? '' );
	}

	/** Currencies on offer: on in Settings and rates fetched in the last 4 days (else USD only). */
	public static function enabled(): bool {
		$o = get_option( self::OPT, array() );
		return (bool) ATC_Settings::get( 'fx_on' ) && ! empty( $o['rates'] ) && time() - (int) ( $o['at'] ?? 0 ) < 4 * DAY_IN_SECONDS;
	}

	/** What we charge per US dollar in $cur: the reference rate plus our margin. */
	public static function rate( string $cur ): float {
		if ( 'USD' === $cur ) {
			return 1.0;
		}
		$r = (float) ( self::rates()[ $cur ] ?? 0 );
		return $r > 0 ? round( $r * ( 1 + max( 0, (int) ATC_Settings::get( 'fx_margin_bp' ) ) / 10000 ), 6 ) : 0.0;
	}

	/* ---------- The traveler's currency ---------- */

	public static function valid( string $c ): string {
		$c = strtoupper( $c );
		return in_array( $c, self::CURRENCIES, true ) ? $c : '';
	}

	/** The currency this visitor sees: their choice (cookie), else a guess from their country, else USD. */
	public static function current(): string {
		if ( ! self::enabled() ) {
			return 'USD';
		}
		$c = self::valid( (string) ( $_COOKIE[ self::COOKIE ] ?? '' ) ); // phpcs:ignore
		if ( '' !== $c ) {
			return $c;
		}
		return self::for_country( strtoupper( (string) ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ) ); // phpcs:ignore
	}

	public static function for_country( string $cc ): string {
		if ( 'GB' === $cc ) {
			return 'GBP';
		}
		if ( 'CA' === $cc ) {
			return 'CAD';
		}
		return in_array( $cc, self::EURO, true ) ? 'EUR' : 'USD';
	}

	/* ---------- Converting and showing ---------- */

	/** US cents → minor units of $cur, rounded up to a whole unit (USD is left exactly as is). */
	public static function minor( int $usd_cents, string $cur, ?float $rate = null ): int {
		if ( 'USD' === $cur || $usd_cents <= 0 ) {
			return $usd_cents;
		}
		$rate = $rate ?? self::rate( $cur );
		if ( $rate <= 0 ) {
			return $usd_cents;
		}
		// Same formula as the browser (ATC_FX.fmt): whole cents first, then up to a whole unit.
		return (int) ( ceil( round( $usd_cents * $rate ) / 100 ) * 100 );
	}

	public static function fmt( int $minor, string $cur ): string {
		$sign = self::SIGN[ $cur ] ?? ( $cur . ' ' );
		return ( $minor < 0 ? '−' : '' ) . $sign . number_format( abs( $minor ) / 100, abs( $minor ) % 100 ? 2 : 0 );
	}

	/** A price for the visitor, in their currency. */
	public static function show( int $usd_cents, string $cur = '' ): string {
		$cur = '' !== $cur ? $cur : self::current();
		return self::fmt( self::minor( $usd_cents, $cur ), $cur );
	}

	/* ---------- Bookings ---------- */

	/** The currency a booking is (or will be) paid in. */
	public static function of( array $b ): string {
		return (string) ( $b['snap']['fx']['cur'] ?? 'USD' );
	}

	private static function is_cash( array $b ): bool {
		return class_exists( 'ATC_Cash' ) && ATC_Cash::chosen( $b );
	}

	/**
	 * A booking amount (US cents) in the currency the booking is charged in: the exact amount charged for the
	 * total, the same rate for any other amount. For emails and the booking page after payment.
	 */
	public static function money( array $b, int $usd_cents ): string {
		$fx  = (array) ( $b['snap']['fx'] ?? array() );
		$cur = (string) ( $fx['cur'] ?? 'USD' );
		if ( 'USD' === $cur || self::is_cash( $b ) ) {
			return self::fmt( $usd_cents, 'USD' );
		}
		if ( $usd_cents === (int) ( $fx['usd'] ?? -1 ) ) {
			return self::fmt( (int) $fx['minor'], $cur );
		}
		return self::fmt( self::minor( $usd_cents, $cur, (float) $fx['rate'] ), $cur );
	}

	/**
	 * Fix the currency, rate and amount the booking will be charged in (called each time its PaymentIntent is
	 * made or brought up to date, so it always matches what the checkout page shows). Kept once paid.
	 */
	public static function lock( array $b, ?string $want = null ): array {
		if ( 'held' !== (string) ( $b['status'] ?? 'held' ) && ! empty( $b['snap']['fx'] ) ) {
			return (array) $b['snap']['fx']; // paid: what was charged stays
		}
		// $want: the traveler's choice on the checkout page; null (API, our team, cron) keeps what the booking has.
		$cur = self::is_cash( $b ) ? 'USD' : ( null !== $want ? ( self::valid( $want ) ?: 'USD' ) : (string) ( $b['snap']['fx']['cur'] ?? 'USD' ) );
		if ( ! self::enabled() ) {
			$cur = 'USD';
		}
		$old = (array) ( $b['snap']['fx'] ?? array() );
		$rate = self::rate( $cur ); // today's rate, the same the page showed
		if ( 'USD' !== $cur && $rate <= 0 ) {
			$cur  = 'USD';
			$rate = 1.0;
		}
		$fx = array(
			'cur'   => $cur,
			'rate'  => $rate,
			'usd'   => (int) $b['total_cents'],
			'minor' => self::minor( (int) $b['total_cents'], $cur, $rate ),
			'at'    => ( ( $old['cur'] ?? '' ) === $cur && (float) ( $old['rate'] ?? 0 ) === $rate ) ? (int) $old['at'] : time(),
		);
		if ( $fx !== $old ) {
			$b['snap']['fx'] = $fx;
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		}
		return $fx;
	}

	/** What the main PaymentIntent of this booking charges (minor units of its currency). */
	public static function charge_total( array $b ): int {
		$fx = (array) ( $b['snap']['fx'] ?? ( ATC_Checkout::find( '', (int) $b['id'] )['snap']['fx'] ?? array() ) );
		return ( $fx && 'USD' !== ( $fx['cur'] ?? 'USD' ) ) ? (int) $fx['minor'] : (int) $b['total_cents'];
	}

	/** Units of the booking currency per US cent, from what was actually charged. */
	private static function ratio( array $b ): float {
		$fx = (array) ( $b['snap']['fx'] ?? ( ATC_Checkout::find( '', (int) $b['id'] )['snap']['fx'] ?? array() ) );
		if ( ! $fx || 'USD' === ( $fx['cur'] ?? 'USD' ) || (int) ( $fx['usd'] ?? 0 ) <= 0 ) {
			return 1.0;
		}
		return (int) $fx['minor'] / (int) $fx['usd'];
	}

	/** Minor units charged on the main PaymentIntent → US cents (for refunds read from Stripe). */
	public static function to_usd( array $b, string $pi, int $minor ): int {
		if ( $pi !== (string) ( $b['stripe_payment_intent'] ?? '' ) ) {
			return $minor; // later payments (upgrades, changes) are in USD
		}
		$r = self::ratio( $b );
		return 1.0 === $r ? $minor : (int) round( $minor / $r );
	}

	/**
	 * Refund $usd_cents (null = all that is left) of one PaymentIntent of this booking, in the currency it was
	 * paid in. Returns the Stripe refund plus 'usd' (what it is worth in US cents), or WP_Error.
	 */
	public static function refund( array $b, string $pi, ?int $usd_cents, array $meta ) {
		$body = array( 'payment_intent' => $pi, 'reason' => 'requested_by_customer', 'metadata' => $meta );
		$main = $pi === (string) ( $b['stripe_payment_intent'] ?? '' );
		$r    = $main ? self::ratio( $b ) : 1.0;
		$fx   = (array) ( $b['snap']['fx'] ?? ( ATC_Checkout::find( '', (int) $b['id'] )['snap']['fx'] ?? array() ) );
		if ( null !== $usd_cents ) {
			$amount = 1.0 === $r ? $usd_cents : (int) round( $usd_cents * $r );
			if ( 1.0 !== $r ) {
				// The last refund of a payment sends back exactly what is left of it in its currency.
				$left_usd = (int) $fx['usd'] - (int) ( $b['snap']['pi_refunded'][ $pi ] ?? $b['snap']['refunded'] ?? 0 );
				if ( $usd_cents >= $left_usd ) {
					$amount = max( 0, (int) $fx['minor'] - (int) round( ( (int) $fx['usd'] - $left_usd ) * $r ) );
				}
			}
			$body['amount'] = $amount;
		}
		$res = ATC_Checkout::stripe( 'POST', 'refunds', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$got        = (int) ( $res['amount'] ?? 0 );
		$res['usd'] = 1.0 === $r ? $got : ( null !== $usd_cents && $got === (int) ( $body['amount'] ?? -1 ) ? $usd_cents : (int) round( $got / $r ) );
		return $res;
	}

	/* ---------- Picker and cached pages ---------- */

	public static function routes(): void {
		register_rest_route(
			'atc/v1',
			'/fx',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static fn() => array( 'on' => self::enabled(), 'rates' => self::enabled() ? array_combine( self::CURRENCIES, array_map( array( __CLASS__, 'rate' ), self::CURRENCIES ) ) : array( 'USD' => 1 ), 'date' => (string) ( get_option( self::OPT, array() )['date'] ?? '' ) ),
			)
		);
		register_rest_route(
			'atc/v1',
			'/control/fx/refresh',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn() => current_user_can( 'manage_options' ) || current_user_can( 'atc_manage' ),
				'callback'            => static fn() => self::refresh(),
			)
		);
	}

	/**
	 * On every traveler page: the currency picker in the top bar, and "USD 60" texts switched to the chosen
	 * currency (whole units, rounded up, same as checkout). Rates are those of the day the page was built.
	 */
	public static function footer(): void {
		if ( is_admin() || ! self::enabled() ) {
			return;
		}
		$rates = array();
		foreach ( self::CURRENCIES as $c ) {
			$rates[ $c ] = self::rate( $c );
		}
		$cfg = array( 'rates' => $rates, 'sign' => self::SIGN, 'cookie' => self::COOKIE, 'euro' => self::EURO );
		?>
<script data-no-i18n>(function(){var F=<?php echo wp_json_encode( $cfg ); ?>;
function ck(){var m=document.cookie.match(/(?:^|; )atc_cur=([A-Z]{3})/);return m?m[1]:'';}
var cur=ck();
if(!cur){var l=(navigator.language||'').toUpperCase(),r=l.split('-')[1]||'';cur=r==='GB'?'GBP':(r==='CA'?'CAD':(F.euro.indexOf(r)>-1||/^(DE|FR|IT|NL|FI|EL|SK|SL|ET|LV|LT)\b/.test(l)?'EUR':'USD'));document.cookie='atc_cur='+cur+';path=/;max-age=31536000;SameSite=Lax';}
if(!F.rates[cur])cur='USD';
window.ATC_FX={cur:cur,rate:F.rates[cur],sign:F.sign[cur],fmt:function(c){var v=cur==='USD'?c:Math.ceil(Math.round(c*F.rates[cur])/100)*100;return (v<0?'−':'')+F.sign[cur]+(Math.abs(v)%100?(Math.abs(v)/100).toFixed(2):String(Math.abs(v)/100));}};
function pick(){var b=document.querySelector('.atc-topbar span');if(!b||document.getElementById('atc-cur'))return;var s=document.createElement('select');s.id='atc-cur';s.className='atc-pick';s.setAttribute('aria-label','Currency');s.setAttribute('data-no-i18n','');s.style.cssText='margin-left:10px;background:transparent;border:0;color:inherit;font:inherit;cursor:pointer';Object.keys(F.rates).forEach(function(c){var o=document.createElement('option');o.value=c;o.textContent=c;if(c===cur)o.selected=true;s.appendChild(o);});s.onchange=function(){document.cookie='atc_cur='+s.value+';path=/;max-age=31536000;SameSite=Lax';location.reload();};var lg=document.getElementById('atc-lang');if(lg){lg.parentNode.insertBefore(s,lg.nextSibling);}else{b.parentNode.insertBefore(s,b.nextSibling);}}
function conv(root){if(cur==='USD'||!root)return;var w=document.createTreeWalker(root,NodeFilter.SHOW_TEXT,null),n,re=/USD\s?(\d[\d,]*(?:\.\d{2})?)/g;while((n=w.nextNode())){var p=n.parentNode;if(!p||p.closest('[data-no-fx],script,style,textarea'))continue;if(re.test(n.nodeValue)){re.lastIndex=0;n.nodeValue=n.nodeValue.replace(re,function(_,a){return window.ATC_FX.fmt(Math.round(parseFloat(a.replace(/,/g,''))*100));});}re.lastIndex=0;}}
function go(){pick();conv(document.body);if(cur!=='USD'&&window.MutationObserver&&document.body){new MutationObserver(function(l){l.forEach(function(m){m.addedNodes.forEach(function(x){conv(x.nodeType===1?x:x.parentNode);});});}).observe(document.body,{childList:true,subtree:true});}}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();})();</script>
		<?php
	}
}
