<?php
/**
 * Affiliate link tracking (?ref, ?invite) without WordPress. Run: php tests/affiliate-visit-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
ob_start(); // setcookie() needs headers not sent yet

class WP_REST_Request { public function __construct( private $p ) {} public function get_json_params() { return $this->p; } }
class WP_REST_Response { public array $h = array(); public function __construct( public $data, public int $status ) {} public function header( $k, $v ) { $this->h[ $k ] = $v; } }
class ATC_Schema { public static function table( $n ) { return 'wp_atc_' . $n; } }
class ATC_Partner { public static bool $ok = true; public static function rate_ok( $b, $m ) { return self::$ok; } }
class FakeDB {
	public array $clicks = array();
	public function prepare( $q, ...$a ) { return array( $q, $a ); }
	public function get_row( $q ) { return in_array( $q[1][0], array( 'AFF-AAA', 'AFF-BBB' ), true ) ? array( 'id' => 'AFF-AAA' === $q[1][0] ? 1 : 2, 'ref_code' => $q[1][0] ) : null; }
	public function query( $q ) { $this->clicks[] = $q[1]; }
}
const ARRAY_A = 'ARRAY_A';
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return trim( strip_tags( $v ) ); }
function is_admin() { return false; }
function wp_doing_cron() { return false; }
function is_ssl() { return true; }
function rest_url( $p ) { return 'https://example.com/wp-json/' . $p; }
function wp_make_link_relative( $u ) { return preg_replace( '#^https?://[^/]+#', '', $u ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
require __DIR__ . '/../includes/class-atc-affiliates.php';

$wpdb  = new FakeDB();
$fails = 0;
$lines = '';
function check( string $name, $got, $want ): void {
	global $fails, $lines;
	$ok     = $got === $want;
	$fails += $ok ? 0 : 1;
	$lines .= ( $ok ? 'ok   ' : 'FAIL ' ) . $name . ( $ok ? '' : ': got ' . var_export( $got, true ) ) . "\n";
}
function fresh( string $ua = 'Mozilla/5.0 Chrome/140' ): void {
	global $wpdb;
	$wpdb->clicks = array(); $_COOKIE = array(); $_GET = array(); $_SERVER['HTTP_USER_AGENT'] = $ua; ATC_Partner::$ok = true;
}
function server( string $uri ): void { $_SERVER['REQUEST_URI'] = $uri; parse_str( (string) parse_url( $uri, PHP_URL_QUERY ), $_GET ); ATC_Affiliates::track(); }
function beacon( $p ) { return ATC_Affiliates::visit( new WP_REST_Request( $p ) ); }

fresh(); server( '/search/?airport=PVR&ref=aff-aaa' );
check( 'search: cookie set by the server', $_COOKIE, array( 'atc_ref' => 'AFF-AAA' ) );
check( 'search: the server does not count', $wpdb->clicks, array() );
fresh(); server( '/widget/?ref=AFF-AAA' );
check( 'widget shown: no cookie, no click', array( $_COOKIE, $wpdb->clicks ), array( array(), array() ) );
fresh(); server( '/miami-airport-transportation/?ref=AFF-AAA' );
check( 'storable page: the server sets no cookie', $_COOKIE, array() );
fresh(); $r = beacon( array( 'ref' => 'AFF-AAA', 'path' => '/miami-airport-transportation/' ) );
check( 'visit: cookie', $_COOKIE, array( 'atc_ref' => 'AFF-AAA' ) );
check( 'visit: one click on that page', $wpdb->clicks, array( array( 1, gmdate( 'Y-m-d' ), '/miami-airport-transportation/' ) ) );
check( 'visit: answer', array( $r->status, $r->h['Cache-Control'] ), array( 204, 'no-store' ) );
beacon( array( 'ref' => 'AFF-BBB', 'path' => '/' ) );
check( 'last click wins', $_COOKIE['atc_ref'], 'AFF-BBB' );
beacon( array( 'ref' => 'NOPE', 'path' => '/' ) );
check( 'unknown code changes nothing', array( $_COOKIE['atc_ref'], count( $wpdb->clicks ) ), array( 'AFF-BBB', 2 ) );
fresh(); beacon( array( 'invite' => 'AFF-AAA', 'path' => '/partners/affiliate/' ) );
check( 'invite: cookie, no click', array( $_COOKIE, $wpdb->clicks ), array( array( 'atc_invite' => 'AFF-AAA' ), array() ) );
fresh( 'Googlebot/2.1' ); beacon( array( 'ref' => 'AFF-AAA', 'path' => '/' ) );
check( 'robot: nothing', array( $_COOKIE, $wpdb->clicks ), array( array(), array() ) );
fresh(); ATC_Partner::$ok = false; beacon( array( 'ref' => 'AFF-AAA', 'path' => '/' ) );
check( 'over the limit: credit kept, not counted', array( $_COOKIE, $wpdb->clicks ), array( array( 'atc_ref' => 'AFF-AAA' ), array() ) );
fresh(); foreach ( array( null, array( 'ref' => array( 'x' ) ), array( 'ref' => 5 ) ) as $bad ) { beacon( $bad ); }
check( 'broken input: nothing', array( $_COOKIE, $wpdb->clicks ), array( array(), array() ) );
check( 'path cleaned', ATC_Affiliates::clean_path( '//evil.com/<script>?a=1#b' ), '/evil.com/script' );
ob_start(); ATC_Affiliates::visit_script(); $js = ob_get_clean();
check( 'script has the same-site address and no code in it', false !== strpos( $js, '"\/wp-json\/atc\/v1\/visit"' ) && false === strpos( $js, 'AFF-' ), true );
ob_end_clean();
echo $lines . ( $fails ? "$fails failed\n" : "all passed\n" );
exit( $fails ? 1 : 0 );
