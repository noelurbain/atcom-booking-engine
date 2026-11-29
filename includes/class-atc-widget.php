<?php
/**
 * Booking widget for affiliates' own sites.
 *
 * The affiliate pastes two lines:
 *   <div class="atc-widget" data-ref="CODE" data-airport="CUN"></div>
 *   <script src="https://airporttransportation.com/widget.js" async></script>
 * widget.js puts an iframe of /widget/ in the div. The iframe holds our normal search box; a search opens
 * our results page in a new tab with ?ref=CODE, so the click is counted and the 30-day cookie is set.
 *
 * @package ATCOM_Booking_Engine
 */

defined( 'ABSPATH' ) || exit;

class ATC_Widget {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'atc_widget' ) ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^widget/?$', 'index.php?atc_widget=box', 'top' );
		add_rewrite_rule( '^widget\.js$', 'index.php?atc_widget=js', 'top' );
	}

	public static function maybe_render(): void {
		$view = get_query_var( 'atc_widget' );
		if ( 'js' === $view ) {
			self::loader();
		}
		if ( 'box' === $view ) {
			self::box();
		}
	}

	/** Options from the query string, cleaned. */
	public static function options( array $in ): array {
		$accent = strtoupper( preg_replace( '/[^0-9A-Fa-f]/', '', (string) ( $in['accent'] ?? '' ) ) );
		$code   = strtoupper( substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $in['ref'] ?? '' ) ), 0, 40 ) );
		return array(
			'ref'     => ( $code && ATC_Affiliates::by_code( $code ) ) ? $code : '',
			'airport' => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $in['airport'] ?? '' ) ), 0, 4 ) ),
			'to'      => mb_substr( sanitize_text_field( (string) ( $in['to'] ?? '' ) ), 0, 120 ),
			'accent'  => 6 === strlen( $accent ) ? '#' . $accent : '#FBA53E',
			'style'   => in_array( $in['style'] ?? '', array( 'card', 'flat' ), true ) ? $in['style'] : 'card',
			'title'   => mb_substr( sanitize_text_field( (string) ( $in['title'] ?? '' ) ), 0, 80 ),
		);
	}

	/** Text color that reads on the accent (dark on light accents, white on dark ones). */
	private static function on_accent( string $hex ): string {
		$r = hexdec( substr( $hex, 1, 2 ) );
		$g = hexdec( substr( $hex, 3, 2 ) );
		$b = hexdec( substr( $hex, 5, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 150 ? '#15171C' : '#FFFFFF';
	}

	/** The page inside the iframe. */
	private static function box(): void {
		// phpcs:ignore WordPress.Security.NonceVerification -- public widget.
		$o = self::options( wp_unslash( $_GET ) );
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header_remove( 'X-Frame-Options' );
		header( 'Content-Security-Policy: frame-ancestors *' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Cache-Control: public, max-age=600' );

		$form = ATC_Book::search_box( array( 'airport' => $o['airport'], 'to' => $o['to'] ) );
		// Searches open our results page in a new tab, with the affiliate's code.
		$form = preg_replace( '/<form class="ab-search/', '<form target="_blank" class="ab-search', $form, 1 );
		if ( $o['ref'] ) {
			$form = str_replace( '</form>', '<input type="hidden" name="ref" value="' . esc_attr( $o['ref'] ) . '"><input type="hidden" name="src" value="widget"></form>', $form );
		}
		$home = $o['ref'] ? add_query_arg( 'ref', $o['ref'], home_url( '/' ) ) : home_url( '/' );
		$on   = self::on_accent( $o['accent'] );

		// Only our search box's own styles and script, without the theme.
		$css = ATC_URL . 'assets/book.css?v=' . rawurlencode( ATC_VERSION );
		$js  = ATC_URL . 'assets/book.js?v=' . rawurlencode( ATC_VERSION );
		$cfg = array(
			'airports' => esc_url_raw( rest_url( 'atc/v1/airports/search' ) ),
			'places'   => esc_url_raw( rest_url( 'atc/v1/places/suggest' ) ),
			'mapsKey'  => ATC_Settings::maps_browser_key(),
			'pages'    => esc_url_raw( rest_url( 'wp/v2/pages' ) ),
			'api'      => esc_url_raw( rest_url( 'atc/v1/' ) ),
			'nonce'    => '',
		);
		?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title>Airport transfers · Airport Transportation</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
<style>
html,body{margin:0;padding:0;background:transparent}
body{font-family:'Manrope',system-ui,sans-serif;padding:2px 2px 6px}
.ab-search{--accent:<?php echo esc_html( $o['accent'] ); ?>}
.ab-btn.is-accent{color:<?php echo esc_html( $on ); ?>}
<?php if ( 'flat' === $o['style'] ) : ?>.ab-search{box-shadow:none;border-color:transparent;background:transparent;padding:0}<?php endif; ?>
.atcw-head{display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin:0 0 2px}
.atcw-head strong{font-size:17px;color:#15171C}
.atcw-by{font-size:12px;color:#6D6D71;text-decoration:none}
.atcw-by:hover{text-decoration:underline}
</style>
</head><body>
<?php
		$head = '<div class="atcw-head"><strong>' . esc_html( $o['title'] ? $o['title'] : 'Book your airport transfer' ) . '</strong><a class="atcw-by" href="' . esc_url( $home ) . '" target="_blank" rel="noopener">Powered by Airport Transportation</a></div>';
		echo preg_replace( '/(<form[^>]*>)/', '$1' . $head, $form, 1 ); // phpcs:ignore -- built from escaped parts.
		?>
<script>window.ATCBook = <?php echo wp_json_encode( $cfg ); ?>;</script>
<script src="<?php echo esc_url( $js ); ?>"></script>
<script>
(function () {
  var last = 0, id = new URLSearchParams(location.search).get('wid') || '';
  function send() {
    var h = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight);
    if (Math.abs(h - last) > 2) { last = h; parent.postMessage({ atcw: id, h: h }, '*'); }
  }
  window.addEventListener('load', send);
  setInterval(send, 300);
})();
</script>
</body></html>
		<?php
		exit;
	}

	/** widget.js: turns every .atc-widget div into the booking box. */
	private static function loader(): void {
		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'Access-Control-Allow-Origin: *' );
		$base = home_url( '/widget/' );
		echo '/* Airport Transportation booking widget · ' . esc_html( home_url( '/' ) ) . " */\n"; // phpcs:ignore
		echo '(function(){var B=' . wp_json_encode( $base ) . ",O=new URL(B).origin,n=0;\n"; // phpcs:ignore
		?>
function mount(el){
  if(el.getAttribute('data-atc-ready'))return; el.setAttribute('data-atc-ready','1');
  var id='w'+(++n)+Math.random().toString(36).slice(2,6), q=new URLSearchParams();
  ['ref','airport','to','accent','style','title'].forEach(function(k){var v=el.getAttribute('data-'+k); if(v) q.set(k,v);});
  q.set('wid',id);
  var f=document.createElement('iframe');
  f.src=B+'?'+q.toString(); f.title='Book your airport transfer'; f.loading='lazy';
  f.setAttribute('scrolling','no');
  f.style.cssText='width:100%;border:0;display:block;overflow:hidden;height:240px;min-height:200px;background:transparent';
  f.setAttribute('allowtransparency','true');
  el.innerHTML=''; el.appendChild(f);
  window.addEventListener('message',function(e){ if(e.origin!==O||!e.data||e.data.atcw!==id)return; f.style.height=Math.ceil(+e.data.h||240)+'px'; });
}
function run(){ var els=document.querySelectorAll('.atc-widget,[data-atc-widget]'); for(var i=0;i<els.length;i++) mount(els[i]); }
if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',run); else run();
window.ATCWidget={mount:mount,run:run};
})();
		<?php
		exit;
	}

	/** The two lines an affiliate pastes on their site. */
	public static function snippet( string $code, array $opts = array() ): string {
		$attrs = ' data-ref="' . esc_attr( $code ) . '"';
		foreach ( array( 'airport', 'accent', 'style', 'title' ) as $k ) {
			if ( ! empty( $opts[ $k ] ) ) {
				$attrs .= ' data-' . $k . '="' . esc_attr( (string) $opts[ $k ] ) . '"';
			}
		}
		return '<div class="atc-widget"' . $attrs . '></div>' . "\n" . '<script src="' . esc_url( home_url( '/widget.js' ) ) . '" async></script>';
	}
}
