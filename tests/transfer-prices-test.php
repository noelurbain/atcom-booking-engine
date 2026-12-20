<?php
/**
 * Transfer prices page: zone prices, vehicle groups, main destination, facts, page and CSV. Run: php tests/transfer-prices-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
function remove_accents( $s ) { return iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $s ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $s ) ) ), '-' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function home_url( $p = '' ) { return 'https://airporttransportation.com' . $p; }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_date( $f, $t = null ) { return date( $f, $t ?? strtotime( '2026-12-20' ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
final class ATC_Live_Prices {
	public static function norm( string $s ): string {
		$s = strtolower( remove_accents( str_replace( '&', ' and ', $s ) ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}
}
final class ATC_Geo {
	public static function point_in_polygon( $lat, $lng, $p ): bool {
		$la = array_column( $p, 0 ); $ln = array_column( $p, 1 );
		return $lat >= min( $la ) && $lat <= max( $la ) && $lng >= min( $ln ) && $lng <= max( $ln );
	}
}
require __DIR__ . '/../includes/class-atc-transfer-prices.php';

$fails = 0;
function check( string $name, $got, $want ): void {
	global $fails;
	if ( $got === $want ) { echo "ok   $name\n"; } else { $fails++; echo "FAIL $name: got " . var_export( $got, true ) . ', want ' . var_export( $want, true ) . "\n"; }
}
$sq = static fn( $a, $b, $c, $d ) => json_encode( array( array( $a, $b ), array( $a, $d ), array( $c, $d ), array( $c, $b ) ) );

// Shared zone 1 (downtown, small), shared zone 2 (beach), provider 9's own zone 50 covering zone 1.
$zones = array(
	array( 'id' => 1, 'name' => 'Cancun Downtown', 'polygon' => $sq( 0, 0, 1, 1 ), 'party_id' => null, 'sort' => 10 ),
	array( 'id' => 2, 'name' => 'Tulum', 'polygon' => $sq( 5, 5, 6, 6 ), 'party_id' => null, 'sort' => 120 ),
	array( 'id' => 50, 'name' => '1', 'polygon' => $sq( -1, -1, 2, 2 ), 'party_id' => 9, 'sort' => 1000 ),
);
$rows = array(
	array( 'sid' => 1, 'pid' => 9, 'zid' => 50, 'slug' => 'standard-sedan', 'dir' => 'one_way', 'c' => 4400 ),
	array( 'sid' => 2, 'pid' => 9, 'zid' => 50, 'slug' => 'minivan', 'dir' => 'one_way', 'c' => 5050 ),
	array( 'sid' => 2, 'pid' => 9, 'zid' => 50, 'slug' => 'minivan', 'dir' => 'round_trip', 'c' => 9000 ),
	array( 'sid' => 3, 'pid' => 7, 'zid' => 1, 'slug' => 'executive-sedan', 'dir' => 'one_way', 'c' => 6000 ),
	array( 'sid' => 3, 'pid' => 7, 'zid' => 2, 'slug' => 'executive-sedan', 'dir' => 'one_way', 'c' => 12000 ),
);
$r = ATC_Transfer_Prices::resolve( $rows, $zones );
check( 'provider own zone prices the shared zone it covers', $r[1]['standard-sedan']['one_way'] ?? null, 4400 );
check( 'round trip defaults to twice one way', $r[1]['standard-sedan']['round_trip'] ?? null, 8800 );
check( 'own round trip kept', $r[1]['minivan']['round_trip'] ?? null, 9000 );
check( 'provider zone not listed itself', isset( $r[50] ), false );
check( 'zone 2 only from provider 7', $r[2]['executive-sedan']['one_way'] ?? null, 12000 );

$g = ATC_Transfer_Prices::groups( $r[1] );
check( 'sedan = cheapest sedan type', $g['sedan'], array( 44, 88 ) );
check( 'van rounded up', $g['van'], array( 51, 90 ) );
check( 'no SUV', isset( $g['suv'] ), false );

$d = array(
	array( 'name' => 'Merida', 'p' => array( 'sedan' => array( 300, 600 ) ), 'est' => false, 'hits' => 2234, 'sort' => 170 ),
	array( 'name' => 'Cancun Hotel Zone', 'p' => array( 'sedan' => array( 50, 100 ) ), 'est' => false, 'hits' => 1487, 'sort' => 20 ),
	array( 'name' => 'Cancun Downtown', 'p' => array( 'sedan' => array( 44, 88 ) ), 'est' => false, 'hits' => 1278, 'sort' => 10 ),
);
check( 'main = city + downtown', ATC_Transfer_Prices::main( $d, 'Cancún' )['name'], 'Cancun Downtown' );
check( 'main = city name', ATC_Transfer_Prices::main( array( array( 'name' => 'Disneyland Paris', 'p' => array(), 'est' => false, 'hits' => 711, 'sort' => 10 ), array( 'name' => 'Paris', 'p' => array(), 'est' => false, 'hits' => 5233, 'sort' => 20 ) ), 'Paris' )['name'], 'Paris' );
check( 'main = first in our order when no name matches', ATC_Transfer_Prices::main( array( array( 'name' => 'Jolly Harbour', 'p' => array(), 'est' => false, 'hits' => 0, 'sort' => 30 ), array( 'name' => "St. John's", 'p' => array(), 'est' => false, 'hits' => 0, 'sort' => 10 ) ), 'Antigua' )['name'], "St. John's" );
check( 'airport area is never the main destination', ATC_Transfer_Prices::main( array( array( 'name' => 'Málaga Airport area', 'p' => array(), 'est' => false, 'hits' => 50, 'sort' => 10 ), array( 'name' => 'Torremolinos', 'p' => array(), 'est' => false, 'hits' => 9, 'sort' => 20 ) ), 'Málaga' )['name'], 'Torremolinos' );
check( 'region', ATC_Transfer_Prices::region( 'DO' ), 'Caribbean' );

$a1   = array( 'iata' => 'CUN', 'name' => 'Cancún International Airport', 'city' => 'Cancún', 'cc' => 'MX', 'country_name' => 'Mexico', 'region' => 'Mexico & Central America', 'url' => 'https://airporttransportation.com/cancun-airport-transportation/', 'main' => array( 'name' => 'Cancun Downtown', 'p' => array( 'sedan' => array( 44, 88 ), 'van' => array( 51, 90 ) ), 'est' => false ), 'dests' => array( array( 'name' => 'Cancun Downtown', 'p' => array( 'sedan' => array( 44, 88 ), 'van' => array( 51, 90 ) ), 'est' => false ), array( 'name' => '=cmd', 'p' => array( 'van' => array( 70, 140 ) ), 'est' => true ) ) );
$a2   = array( 'iata' => 'CDG', 'name' => 'Paris CDG', 'city' => 'Paris', 'cc' => 'FR', 'country_name' => 'France', 'region' => 'Europe', 'url' => '', 'main' => array( 'name' => 'Paris', 'p' => array( 'sedan' => array( 100, 200 ), 'van' => array( 130, 260 ) ), 'est' => true ), 'dests' => array( array( 'name' => 'Paris', 'p' => array( 'sedan' => array( 100, 200 ), 'van' => array( 130, 260 ) ), 'est' => true ) ) );
$data = array( 'updated' => '2026-12-20', 'built' => 1, 'airports' => array( $a2, $a1 ) );
$f    = ATC_Transfer_Prices::facts( $data );
check( 'facts: airports', $f['airports'], 2 );
check( 'facts: average sedan', $f['avg'], 72 );
check( 'facts: cheapest', $f['low'][1]['iata'], 'CUN' );
check( 'facts: dearest', $f['high'][1]['iata'], 'CDG' );
// CUN: 2*44-51 = 37; CDG: 200-130 = 70 → 107/2/6 = 8.9 → 9; pct 107/288 = 37%.
check( 'facts: van saving per person', $f['save_pp'], 9 );
check( 'facts: van saving pct', $f['save_pct'], 37 );

$csv = ATC_Transfer_Prices::csv_rows( $data );
check( 'csv rows', count( $csv ), 1 + 2 + 2 + 1 );
check( 'csv estimated', $csv[ count( $csv ) - 1 ][10], 'estimated' );

$m    = new ReflectionMethod( 'ATC_Transfer_Prices', 'body' );
$html = $m->invoke( null, $data, $f, 2027 );
check( 'page: h1', (bool) strpos( $html, 'Airport transfer prices 2027: what a private transfer really costs' ), true );
check( 'page: country anchor', (bool) strpos( $html, 'id="mexico"' ), true );
check( 'page: city anchor', (bool) strpos( $html, 'id="cancun"' ), true );
check( 'page: airport anchor', (bool) strpos( $html, 'id="cun"' ), true );
check( 'page: booking link', (bool) strpos( $html, 'href="https://airporttransportation.com/cancun-airport-transportation/"' ), true );
check( 'page: estimated marked', substr_count( $html, 'class="tp-est"' ) >= 2, true );
check( 'page: updated date', (bool) strpos( $html, 'Updated 20 December 2026' ), true );
check( 'page: no unescaped destination', false === strpos( $html, '<cmd' ), true );
file_put_contents( __DIR__ . '/transfer-prices-sample.html', $html );

$l = ATC_Transfer_Prices::add_links( '<html><a href="https://airporttransportation.com/events/">Events and groups</a><section class="atc-band is-alt atc-reviews"></section><footer class="atc-footer"></footer></html>', true );
check( 'footer link', (bool) strpos( $l, '/events/">Events and groups</a><a href="https://airporttransportation.com/airport-transfer-prices/">Transfer prices</a>' ), true );
check( 'booking page link before reviews', strpos( $l, 'atc-tp-xlink' ) < strpos( $l, 'atc-reviews' ), true );
check( 'links added once', ATC_Transfer_Prices::add_links( $l, true ), $l );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
