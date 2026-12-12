<?php
/**
 * /destinations/unused-images: a report of media library images that nothing on the site points to.
 * Read only: it never deletes anything. Team only (editors and admins), noindex, not linked anywhere.
 *
 * An image counts as used when any of these mention it:
 * - a post's featured image or a numeric meta value (logos and the like),
 * - the site icon, custom logo or a theme setting,
 * - its file name (any size) in the text of any post, page, meta value, option or ATCOM table
 *   (vehicle photos, provider photos, settings),
 * - its id in a block, gallery or wp-image-123 class,
 * - its address in a theme file.
 * Images uploaded in the last 7 days are shown apart: they may be waiting to be used.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Media_Report {

	const PATH = 'destinations/unused-images';
	const FILE = '#uploads/((?:\d{4}/\d{2}/)?[^"\'\s?)<>\\\\]+?)(?:-\d+x\d+)?(?:-scaled|-rotated)?\.(?:jpe?g|png|webp|gif|avif|svg)#i';

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	private static function is_here(): bool {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		return self::PATH === $path;
	}

	/** Normalized key of a file: "2026/11/name" without size suffix or extension, lowercase. */
	private static function key( string $file ): string {
		$file = strtolower( ltrim( $file, '/' ) );
		$file = preg_replace( '/\.(?:jpe?g|png|webp|gif|avif|svg)$/i', '', $file );
		return (string) preg_replace( '/(?:-\d+x\d+)?(?:-scaled|-rotated)?$/', '', $file );
	}

	private static function scan_text( string $text, array &$files, array &$ids ): void {
		if ( '' === $text ) {
			return;
		}
		if ( false !== stripos( $text, 'uploads/' ) && preg_match_all( self::FILE, str_replace( '\\/', '/', $text ), $m ) ) {
			foreach ( $m[1] as $f ) {
				$files[ self::key( $f ) ] = true;
			}
		}
		if ( preg_match_all( '/wp-image-(\d+)|"(?:id|mediaId|imageId|attachment_id)"\s*:\s*"?(\d+)|\bids="([\d,\s]+)"/', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $x ) {
				foreach ( preg_split( '/[\s,]+/', trim( ( $x[1] ?? '' ) . ( $x[2] ?? '' ) . ' ' . ( $x[3] ?? '' ) ) ) as $id ) {
					if ( (int) $id > 0 ) {
						$ids[ (int) $id ] = true;
					}
				}
			}
		}
	}

	/** @return array{rows: array, total: int, scanned: int, at: string} */
	public static function build(): array {
		global $wpdb;
		@set_time_limit( 120 ); // phpcs:ignore
		$files = array();
		$ids   = array();
		$att   = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_date, p.post_parent, m.meta_value AS file FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'", ARRAY_A ); // phpcs:ignore
		$all   = array();
		foreach ( $att as $a ) {
			$all[ (int) $a['ID'] ] = true;
		}

		// Numeric meta values that are attachment ids (featured images, logos…).
		foreach ( $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_value REGEXP '^[0-9]+$' AND meta_key NOT IN ('_wp_attached_file','_edit_lock','_edit_last','_wp_old_date') AND meta_key NOT LIKE '\\_oembed%'" ) as $v ) { // phpcs:ignore
			if ( isset( $all[ (int) $v ] ) ) {
				$ids[ (int) $v ] = true;
			}
		}
		foreach ( array( 'site_icon', 'site_logo' ) as $o ) {
			$ids[ (int) get_option( $o ) ] = true;
		}
		foreach ( (array) get_theme_mods() as $v ) {
			if ( is_numeric( $v ) ) {
				$ids[ (int) $v ] = true;
			}
		}

		// Text of every post (except attachments and revisions), in chunks.
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('attachment','revision') AND post_status NOT IN ('auto-draft','trash') ORDER BY ID LIMIT 500", $last ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				$last = (int) $r['ID'];
				self::scan_text( $r['post_content'] . ' ' . $r['post_excerpt'], $files, $ids );
			}
		} while ( count( $rows ) === 500 );

		// Meta values that mention uploads (photo lists, builder data…), in chunks.
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes') AND (meta_value LIKE %s OR meta_value LIKE %s) ORDER BY meta_id LIMIT 1000", $last, '%uploads%', '%"id"%' ), ARRAY_A ); // phpcs:ignore
			foreach ( $rows as $r ) {
				$last = (int) $r['meta_id'];
				self::scan_text( (string) $r['meta_value'], $files, $ids );
			}
		} while ( count( $rows ) === 1000 );

		foreach ( array( $wpdb->options => 'option_value', $wpdb->termmeta => 'meta_value', $wpdb->usermeta => 'meta_value', $wpdb->comments => 'comment_content' ) as $table => $col ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT {$col} FROM {$table} WHERE {$col} LIKE %s", '%uploads/%' ) ) as $v ) { // phpcs:ignore
				self::scan_text( (string) $v, $files, $ids );
			}
		}

		// ATCOM tables: every text column that mentions uploads.
		$like = $wpdb->esc_like( $wpdb->prefix . 'atc_' ) . '%';
		$cols = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s AND DATA_TYPE IN ('text','mediumtext','longtext','varchar','json')", $like ), ARRAY_A ); // phpcs:ignore
		foreach ( $cols as $c ) {
			$t = '`' . str_replace( '`', '', $c['t'] ) . '`';
			$k = '`' . str_replace( '`', '', $c['c'] ) . '`';
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT {$k} FROM {$t} WHERE {$k} LIKE %s LIMIT 20000", '%uploads%' ) ) as $v ) { // phpcs:ignore
				self::scan_text( (string) $v, $files, $ids );
			}
		}

		// Image ids stored as plain numbers (vehicle photo lists "[7441,7442]", driver photos, ids in our settings and page data).
		// Any number that matches an image id counts as a use: it may protect a few unused images, never delete a used one.
		$num = static function ( string $text ) use ( &$ids, $all ): void {
			if ( '' !== $text && preg_match_all( '/(?<![\d.])(\d{2,7})(?![\d.])/', $text, $m ) ) {
				foreach ( $m[1] as $n ) {
					if ( isset( $all[ (int) $n ] ) ) {
						$ids[ (int) $n ] = true;
					}
				}
			}
		};
		// Only where image ids are really kept: columns, settings and meta named after photos, images, logos or galleries
		// (vehicle photos "[7441,7442]", driver photo_id, atc_home_customer_photos, _atc_logo_id…). Not booking data,
		// whose prices and flight numbers often look like image ids. _atc_img keeps the replaced image only as history.
		$icol = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s AND ( COLUMN_NAME LIKE %s OR COLUMN_NAME LIKE %s OR COLUMN_NAME LIKE %s OR COLUMN_NAME LIKE %s )", $like, '%photo%', '%logo%', '%image%', '%gallery%' ), ARRAY_A ); // phpcs:ignore
		foreach ( $icol as $c ) {
			$t = '`' . str_replace( '`', '', $c['t'] ) . '`';
			$k = '`' . str_replace( '`', '', $c['c'] ) . '`';
			foreach ( (array) $wpdb->get_col( "SELECT {$k} FROM {$t} WHERE {$k} IS NOT NULL LIMIT 50000" ) as $v ) { // phpcs:ignore
				$num( (string) $v );
			}
		}
		$named = "( %K LIKE '%%photo%%' OR %K LIKE '%%image%%' OR %K LIKE '%%logo%%' OR %K LIKE '%%gallery%%' OR %K LIKE '%%thumbnail%%' )";
		foreach ( $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND ( option_name LIKE 'theme\\_mods\\_%' OR " . str_replace( '%K', 'option_name', str_replace( '%%', '%', $named ) ) . ' )' ) as $v ) { // phpcs:ignore
			$num( (string) $v );
		}
		foreach ( array( $wpdb->postmeta, $wpdb->termmeta, $wpdb->usermeta ) as $mt ) {
			foreach ( $wpdb->get_col( "SELECT meta_value FROM {$mt} WHERE meta_key NOT IN ('_atc_img','_wp_attachment_image_alt','_wp_attachment_metadata','_wp_attached_file','_wp_attachment_backup_sizes') AND " . str_replace( '%K', 'meta_key', str_replace( '%%', '%', $named ) ) ) as $v ) { // phpcs:ignore
				$num( (string) $v );
			}
		}

		// Theme files (hard-coded image addresses in templates, CSS or JSON).
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() && preg_match( '/\.(php|css|js|json|html)$/', $f->getFilename() ) && $f->getSize() < 2 * MB_IN_BYTES ) {
					self::scan_text( (string) file_get_contents( $f->getPathname() ), $files, $ids ); // phpcs:ignore
				}
			}
		}

		$up    = wp_get_upload_dir();
		$out   = array();
		$total = 0;
		foreach ( $att as $a ) {
			$id = (int) $a['ID'];
			if ( isset( $ids[ $id ] ) || ( '' !== (string) $a['file'] && isset( $files[ self::key( (string) $a['file'] ) ] ) ) ) {
				continue;
			}
			$path  = '' !== (string) $a['file'] ? trailingslashit( $up['basedir'] ) . $a['file'] : '';
			$bytes = $path && file_exists( $path ) ? (int) filesize( $path ) : 0;
			$meta  = wp_get_attachment_metadata( $id );
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) {
				$bytes += (int) ( $s['filesize'] ?? 0 );
			}
			if ( ! empty( $meta['original_image'] ) && $path ) {
				$orig   = dirname( $path ) . '/' . $meta['original_image'];
				$bytes += file_exists( $orig ) ? (int) filesize( $orig ) : 0;
			}
			$total += $bytes;
			$thumb  = wp_get_attachment_image_src( $id, 'thumbnail' );
			$out[]  = array(
				'id'     => $id,
				'title'  => html_entity_decode( (string) $a['post_title'], ENT_QUOTES, 'UTF-8' ),
				'file'   => (string) $a['file'],
				'thumb'  => $thumb ? (string) $thumb[0] : '',
				'url'    => (string) wp_get_attachment_url( $id ),
				'edit'   => admin_url( 'post.php?post=' . $id . '&action=edit' ),
				'date'   => substr( (string) $a['post_date'], 0, 10 ),
				'recent' => strtotime( (string) $a['post_date'] ) > time() - 7 * DAY_IN_SECONDS,
				'parent' => (int) $a['post_parent'] ? html_entity_decode( (string) get_the_title( (int) $a['post_parent'] ), ENT_QUOTES, 'UTF-8' ) : '',
				'kb'     => (int) round( $bytes / 1024 ),
			);
		}
		$res = array( 'rows' => $out, 'total' => (int) round( $total / 1024 ), 'scanned' => count( $att ), 'at' => current_time( 'Y-m-d H:i' ) );
		set_transient( 'atc_media_report', $res, 6 * HOUR_IN_SECONDS );
		return $res;
	}

	/**
	 * Control: delete images for good, but only those a fresh scan still finds unused and older than 7 days.
	 * Anything that is used, recent or not an image is skipped and reported back.
	 */
	public static function delete( array $want ): array {
		$want = array_slice( array_values( array_unique( array_filter( array_map( 'intval', $want ) ) ) ), 0, 200 );
		$res  = self::build();
		$ok   = array();
		foreach ( $res['rows'] as $r ) {
			if ( ! $r['recent'] ) {
				$ok[ (int) $r['id'] ] = $r;
			}
		}
		$done = array();
		$skip = array();
		$kb   = 0;
		foreach ( $want as $id ) {
			if ( ! isset( $ok[ $id ] ) ) {
				$skip[] = $id;
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				$done[] = $id;
				$kb    += (int) $ok[ $id ]['kb'];
			} else {
				$skip[] = $id;
			}
		}
		if ( $done ) {
			ATC_Install::log( 'media', 0, 'unused_deleted', array( 'ids' => $done, 'kb' => $kb ) );
		}
		delete_transient( 'atc_media_report' );
		return array( 'deleted' => $done, 'skipped' => $skip, 'freed_mb' => round( $kb / 1024, 1 ) );
	}

	/** Control: ids of the unused images older than 7 days, with sizes. */
	public static function list_unused(): array {
		$res  = self::build();
		$rows = array_values( array_filter( $res['rows'], static fn( $r ) => ! $r['recent'] ) );
		return array(
			'count'   => count( $rows ),
			'mb'      => round( array_sum( array_column( $rows, 'kb' ) ) / 1024, 1 ),
			'scanned' => $res['scanned'],
			'rows'    => array_map( static fn( $r ) => array( $r['id'], $r['file'], $r['kb'], $r['parent'] ), $rows ),
		);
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
		$res = isset( $_GET['refresh'] ) ? false : get_transient( 'atc_media_report' ); // phpcs:ignore
		$res = is_array( $res ) ? $res : self::build();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$json = str_replace( '<', '<', (string) wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Unused images – Airport Transportation</title>
<style>
:root{--bg:#F6F4F0;--ink:#15171C;--muted:#6D6D71;--line:#E3DFD8;--acc:#FBA53E;--new:#E8F0FB}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:13px/1.4 Manrope,Segoe UI,Helvetica,Arial,sans-serif}
header{position:sticky;top:0;z-index:3;background:#fff;border-bottom:1px solid var(--line);padding:12px 16px;display:flex;flex-wrap:wrap;gap:10px;align-items:center}
h1{font-size:16px;margin:0 12px 0 0}
input,select,button,a.b{font:inherit;padding:6px 10px;border:1px solid var(--line);border-radius:8px;background:#fff;color:inherit;text-decoration:none}
button{cursor:pointer;background:var(--acc);border-color:var(--acc);font-weight:700}
.sum{color:var(--muted)}
.note{margin:12px 16px;color:var(--muted)}
.wrap{overflow:auto;max-height:calc(100vh - 110px);margin:0 16px 16px;border:1px solid var(--line);border-radius:8px}
table{border-collapse:separate;border-spacing:0;min-width:100%}
th,td{border-bottom:1px solid var(--line);padding:6px 8px;background:#fff;text-align:left;vertical-align:middle}
thead th{position:sticky;top:0;z-index:2;background:#15171C;color:#fff;cursor:pointer}
td img{width:64px;height:48px;object-fit:cover;border-radius:6px;display:block;background:#eee}
tr.recent td{background:var(--new)}
td.n{text-align:right;white-space:nowrap}
td small{display:block;color:var(--muted);word-break:break-all}
</style></head><body>
<header>
<h1>Unused images</h1>
<input id="q" type="search" placeholder="Filter by title, file or page" size="28">
<select id="age"><option value="">All</option><option value="old">Older than 7 days</option><option value="new">Last 7 days</option></select>
<button id="csv" type="button">Download CSV</button>
<a class="b" href="?refresh=1">Scan again</a>
<span class="sum" id="sum"></span>
</header>
<p class="note">Images in the media library that no page, post, setting, provider photo or vehicle photo points to. This report deletes nothing. Blue rows were uploaded in the last 7 days and may be waiting to be used.</p>
<div class="wrap"><table><thead><tr><th></th><th data-k="title">Image</th><th data-k="date">Uploaded</th><th data-k="parent">Uploaded to</th><th data-k="kb">Size</th><th data-k="id">ID</th></tr></thead><tbody id="bd"></tbody></table></div>
<script>
(function(){
var D=<?php echo $json; // phpcs:ignore ?>;
var $=function(i){return document.getElementById(i)},sortK='kb',sortDir=-1;
function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function kb(n){return n>=1024?(n/1024).toFixed(1)+' MB':n+' KB'}
function shown(){var q=$('q').value.toLowerCase(),a=$('age').value;
 return D.rows.filter(function(r){if(a==='old'&&r.recent)return false;if(a==='new'&&!r.recent)return false;return !q||(r.title+' '+r.file+' '+r.parent).toLowerCase().indexOf(q)>-1})
 .sort(function(x,y){var u=x[sortK],v=y[sortK];if(typeof u==='string'){u=u.toLowerCase();v=v.toLowerCase()}return (u>v?1:u<v?-1:0)*sortDir})}
function draw(){var r=shown(),o='',t=0;
 r.forEach(function(x){t+=x.kb});
 r.slice(0,2000).forEach(function(x){o+='<tr class="'+(x.recent?'recent':'')+'"><td>'+(x.thumb?'<a href="'+esc(x.url)+'" target="_blank" rel="noopener"><img loading="lazy" src="'+esc(x.thumb)+'" alt=""></a>':'')+'</td><td><a href="'+esc(x.edit)+'" target="_blank" rel="noopener">'+esc(x.title||'(no title)')+'</a><small>'+esc(x.file)+'</small></td><td>'+esc(x.date)+'</td><td>'+esc(x.parent)+'</td><td class="n">'+kb(x.kb)+'</td><td class="n">'+x.id+'</td></tr>'});
 $('bd').innerHTML=o;
 $('sum').textContent=r.length+' unused of '+D.scanned+' images · '+kb(t)+' · scanned '+D.at;}
$('q').addEventListener('input',draw);$('age').addEventListener('input',draw);
document.querySelector('thead').addEventListener('click',function(e){var th=e.target.closest('th[data-k]');if(!th)return;var k=th.getAttribute('data-k');sortDir=(sortK===k)?-sortDir:1;sortK=k;draw()});
$('csv').addEventListener('click',function(){var l=[['ID','Title','File','Uploaded','Uploaded to','KB','URL'].join(',')];
 shown().forEach(function(x){l.push([x.id,x.title,x.file,x.date,x.parent,x.kb,x.url].map(function(v){return '"'+String(v).replace(/"/g,'""')+'"'}).join(','))});
 var a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['﻿'+l.join('\n')],{type:'text/csv'}));a.download='unused-images.csv';a.click()});
draw();
})();
</script>
</body></html>
		<?php
		exit;
	}
}
