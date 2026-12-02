<?php
/**
 * /destinations/languages: every English page in one spreadsheet-like table, with a column per language
 * (the ones live today and the ones planned). A cell shows whether the page has its own address in that
 * language (with a link), and how many of its texts are still missing there. Filter, sort, CSV download.
 * Team only (editors and admins), noindex, not linked anywhere.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_LangGrid {

	const PATH = 'destinations/languages';
	/** Languages we may add after Spanish, German and French: columns stay grey until they exist. */
	const PLANNED = array( 'pt' => 'Português', 'it' => 'Italiano', 'nl' => 'Nederlands', 'ja' => '日本語', 'zh' => '中文', 'ar' => 'العربية' );
	const TYPES   = array( 'page' => 'Page', 'atc_booking' => 'Booking page', 'atc_route' => 'Destination', 'atc_airport' => 'Airport', 'atc_airline' => 'Airline', 'post' => 'Blog' );

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	private static function is_here(): bool {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		return self::PATH === $path;
	}

	/** Rows: [ type, id, title, en_path, noindex ] for every published page of the types above. */
	private static function rows(): array {
		global $wpdb;
		$types = array_keys( self::TYPES );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) ORDER BY FIELD(post_type, " . $in . '), post_title', array_merge( $types, $types ) ), ARRAY_A ); // phpcs:ignore
		$home  = untrailingslashit( (string) get_option( 'home' ) );
		$out   = array();
		foreach ( $posts as $p ) {
			$url  = (string) get_permalink( (int) $p['ID'] );
			$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
			$out[] = array(
				'type'  => $p['post_type'],
				'id'    => (int) $p['ID'],
				'title' => html_entity_decode( (string) $p['post_title'], ENT_QUOTES, 'UTF-8' ),
				'path'  => $path,
				'url'   => $home . '/' . ( '' !== $path ? $path . '/' : '' ),
			);
		}
		return $out;
	}

	/** lang => post id => [done, missing] counted from the translation table (texts first seen on that page). */
	private static function counts(): array {
		global $wpdb;
		$t   = ATC_Schema::table( 'i18n' );
		$out = array();
		foreach ( (array) $wpdb->get_results( "SELECT lang, scope, status, COUNT(*) n FROM {$t} WHERE scope LIKE 'post:%' GROUP BY lang, scope, status", ARRAY_A ) as $r ) { // phpcs:ignore
			$id = (int) substr( (string) $r['scope'], 5 );
			$out[ $r['lang'] ][ $id ][ 'missing' === $r['status'] ? 1 : 0 ] = (int) $r['n'];
		}
		return $out;
	}

	public static function maybe_render(): void {
		if ( ! self::is_here() ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Team only.', 403 );
		}
		status_header( 200 );
		nocache_headers();
		$live    = ATC_I18n::LANGS;
		$langs   = $live + self::PLANNED;
		$rows    = self::rows();
		$counts  = self::counts();
		$home    = untrailingslashit( (string) get_option( 'home' ) );
		$data    = array();
		$totals  = array();
		foreach ( $langs as $l => $name ) {
			$totals[ $l ] = 0;
		}
		foreach ( $rows as $r ) {
			$cells = array();
			foreach ( $langs as $l => $name ) {
				if ( ! isset( $live[ $l ] ) ) {
					$cells[ $l ] = array( 's' => 'planned' );
					continue;
				}
				$loc = '' === $r['path'] ? '' : ATC_I18n::local_path( $r['path'], $l );
				$c   = $counts[ $l ][ $r['id'] ] ?? array();
				if ( null === $loc ) {
					$cells[ $l ] = array( 's' => 'no' );
					continue;
				}
				++$totals[ $l ];
				$cells[ $l ] = array(
					's'   => 'yes',
					'url' => $home . '/' . $l . '/' . ( '' !== $loc ? $loc . '/' : '' ),
					'm'   => (int) ( $c[1] ?? 0 ),
					'd'   => (int) ( $c[0] ?? 0 ),
				);
			}
			$data[] = array( 't' => $r['type'], 'title' => $r['title'], 'url' => $r['url'], 'path' => '/' . $r['path'], 'c' => $cells );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$json = wp_json_encode( array( 'rows' => $data, 'langs' => $langs, 'live' => array_keys( $live ), 'types' => self::TYPES, 'totals' => $totals, 'auto' => class_exists( 'ATC_I18n_Auto' ) ? ATC_I18n_Auto::status() : null ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$json = str_replace( '<', '\u003c', (string) $json );
		?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Languages grid – Airport Transportation</title>
<style>
:root{--bg:#F6F4F0;--ink:#15171C;--muted:#6D6D71;--line:#E3DFD8;--yes:#E3F3E8;--yesink:#1E6B3A;--no:#FFF1E6;--noink:#9A5605;--plan:#EEEDEA;--acc:#FBA53E}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:13px/1.4 Manrope,Segoe UI,Helvetica,Arial,sans-serif}
header{position:sticky;top:0;z-index:3;background:#fff;border-bottom:1px solid var(--line);padding:12px 16px;display:flex;flex-wrap:wrap;gap:10px;align-items:center}
h1{font-size:16px;margin:0 12px 0 0}
input,select,button{font:inherit;padding:6px 10px;border:1px solid var(--line);border-radius:8px;background:#fff}
button{cursor:pointer;background:var(--acc);border-color:var(--acc);font-weight:700}
.sum{color:var(--muted)}
.wrap{overflow:auto;max-height:calc(100vh - 64px)}
table{border-collapse:separate;border-spacing:0;min-width:100%}
th,td{border-bottom:1px solid var(--line);border-right:1px solid var(--line);padding:6px 8px;white-space:nowrap;background:#fff}
thead th{position:sticky;top:0;z-index:2;background:#15171C;color:#fff;cursor:pointer;font-weight:700}
thead th small{display:block;font-weight:400;color:#B9B6AF}
td.first,th.first{position:sticky;left:0;z-index:1;max-width:340px;overflow:hidden;text-overflow:ellipsis}
thead th.first{z-index:4}
td.type{color:var(--muted)}
td.c{text-align:center;min-width:86px}
td.yes{background:var(--yes);color:var(--yesink)}td.yes a{color:#0B57D0;font-weight:700;text-decoration:underline;text-underline-offset:2px;display:block}td.yes a:hover{color:#15171C}td.yes a small{color:#1E6B3A;font-weight:400;text-decoration:none}
td.no{background:var(--no);color:var(--noink)}
td.planned{background:var(--plan);color:#A9A6A0}
td small{display:block;font-size:11px}
a{color:inherit}
</style></head><body>
<header>
<h1>Languages grid</h1>
<input id="q" type="search" placeholder="Filter by title or address" size="28">
<select id="type"><option value="">All types</option></select>
<select id="lang"><option value="">Any language</option></select>
<select id="state"><option value="">Any state</option><option value="no">Missing in that language</option><option value="yes">Live in that language</option><option value="miss">Live, with missing texts</option></select>
<button id="csv" type="button">Download CSV</button>
<span class="sum" id="sum"></span>
</header>
<p id="auto" class="sum" style="margin:8px 16px"></p>
<div class="wrap"><table><thead><tr id="hd"></tr></thead><tbody id="bd"></tbody></table></div>
<script>
(function(){
var D=<?php echo $json; // phpcs:ignore ?>;
var L=Object.keys(D.langs), sortK=null, sortDir=1;
var $=function(i){return document.getElementById(i)};
function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
Object.keys(D.types).forEach(function(t){var o=document.createElement('option');o.value=t;o.textContent=D.types[t];$('type').appendChild(o)});
L.forEach(function(l){if(D.live.indexOf(l)<0)return;var o=document.createElement('option');o.value=l;o.textContent=l.toUpperCase()+' · '+D.langs[l];$('lang').appendChild(o)});
var h='<th class="first" data-k="title">English page<small>address</small></th><th data-k="t">Type</th>';
L.forEach(function(l){h+='<th data-k="'+l+'">'+l.toUpperCase()+'<small>'+esc(D.langs[l])+(D.live.indexOf(l)<0?' · planned':' · '+D.totals[l]+' live')+'</small></th>'});
$('hd').innerHTML=h;
function rank(c){return c.s==='yes'?(c.m?1:2):(c.s==='no'?0:-1)}
function shown(){
 var q=$('q').value.toLowerCase(),ty=$('type').value,lg=$('lang').value,st=$('state').value;
 var r=D.rows.filter(function(x){
  if(ty&&x.t!==ty)return false;
  if(q&&(x.title+' '+x.path).toLowerCase().indexOf(q)<0)return false;
  if(st){var ls=lg?[lg]:D.live;return ls.some(function(l){var c=x.c[l];return st==='no'?c.s==='no':st==='yes'?c.s==='yes':(c.s==='yes'&&c.m>0)})}
  return true});
 if(sortK){r=r.slice().sort(function(a,b){var va,vb;if(sortK==='title'){va=a.title.toLowerCase();vb=b.title.toLowerCase()}else if(sortK==='t'){va=a.t;vb=b.t}else{va=rank(a.c[sortK]);vb=rank(b.c[sortK])}return (va>vb?1:va<vb?-1:0)*sortDir})}
 return r}
function draw(){
 var r=shown(),out='';
 r.slice(0,3000).forEach(function(x){
  out+='<tr><td class="first" title="'+esc(x.path)+'"><a href="'+esc(x.url)+'" target="_blank" rel="noopener">'+esc(x.title)+'</a><small>'+esc(x.path)+'</small></td><td class="type">'+esc(D.types[x.t]||x.t)+'</td>';
  L.forEach(function(l){var c=x.c[l];
   if(c.s==='yes')out+='<td class="c yes"><a href="'+esc(c.url)+'" target="_blank" rel="noopener" title="Open '+esc(c.url)+'">Live ↗<small>'+esc(c.url.replace(/^https?:\/\/[^\/]+/,''))+'</small></a>'+(c.m?'<small>'+c.m+' missing</small>':'')+'</td>';
   else if(c.s==='no')out+='<td class="c no">—</td>';
   else out+='<td class="c planned">·</td>'});
  out+='</tr>'});
 $('bd').innerHTML=out;
 $('sum').textContent=r.length+' of '+D.rows.length+' English pages';
}
['q','type','lang','state'].forEach(function(i){$(i).addEventListener('input',draw)});
$('hd').addEventListener('click',function(e){var th=e.target.closest('th');if(!th)return;var k=th.getAttribute('data-k');sortDir=(sortK===k)?-sortDir:1;sortK=k;draw()});
$('csv').addEventListener('click',function(){
 var lines=[['English page','Address','Type'].concat(L.map(function(l){return l.toUpperCase()})).join(',')];
 shown().forEach(function(x){lines.push([x.title,x.path,D.types[x.t]||x.t].concat(L.map(function(l){var c=x.c[l];return c.s==='yes'?('live'+(c.m?' ('+c.m+' missing)':'')):(c.s==='no'?'no':'planned')})).map(function(v){return '"'+String(v).replace(/"/g,'""')+'"'}).join(','))});
 var a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['﻿'+lines.join('\n')],{type:'text/csv'}));a.download='languages-grid.csv';a.click()});
draw();
if(D.auto){var A=D.auto,c=Object.keys(A.count).map(function(l){var x=A.count[l];return l.toUpperCase()+' '+x.live+' live'+(x.staged?' + '+x.staged+' in progress':'')}).join(' · ');
 $('auto').textContent='Translator '+(A.on?'ON':'off')+' · '+c+' · USD '+A.spent.toFixed(2)+' of '+A.cap_usd+' spent'+(A.log&&A.log[0]?' · last: '+A.log[0]:'');}
})();
</script>
</body></html>
		<?php
		exit;
	}
}
