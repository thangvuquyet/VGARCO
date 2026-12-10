<?php
require __DIR__ . '/lib.php';

$probe = stream_context_create( array( 'http' => array( 'ignore_errors' => true, 'timeout' => 30 ) ) );
if ( '' === (string) @file_get_contents( 'http://localhost:8080/', false, $probe ) ) {
	echo "BỎ QUA: máy chủ thử chưa chạy ở localhost:8080
";
	exit( 0 );
}

$mark    = "\u{00A7}";
$catalog = vgarco_ui_catalog();
$all     = array();
foreach ( $catalog as $key => $entry ) {
	$all[ $key ] = $mark . vgarco_ui_default( $entry, 'vi' );
}
delete_option( VGARCO_UI_TEXT_OPTION );
$r = vgarco_ui_save( 'vi', $all );
same( 'đánh dấu được mọi chữ trong danh mục, không lỗi', array( count( $catalog ), array() ), array( $r['changed'], $r['errors'] ) );

global $wpdb;
$hay = array();
foreach ( $wpdb->get_col( "SELECT CONCAT_WS(' ', post_title, post_content, post_excerpt) FROM {$wpdb->posts} WHERE post_status IN ('publish','private','inherit')" ) as $v ) { $hay[] = $v; }
foreach ( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta}" ) as $v ) { $hay[] = $v; }
foreach ( $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_%' AND option_name <> 'vgarco_ui_text'" ) as $v ) { $hay[] = $v; }
foreach ( $wpdb->get_col( "SELECT CONCAT_WS(' ', t.name, tt.description) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id" ) as $v ) { $hay[] = $v; }
$norm = static function ( string $s ): string {
	$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $s ) );
};
$haystack = $norm( implode( "\n", array_map( static fn( $v ) => is_serialized( $v ) ? print_r( maybe_unserialize( $v ), true ) : (string) $v, $hay ) ) );

$paths = array( '/', '/gioi-thieu/', '/gioi-thieu/ban-lanh-dao/', '/gioi-thieu/phong-ban/', '/linh-vuc-hoat-dong/', '/du-an/', '/tin-tuc/', '/tuyen-dung/', '/ung-tuyen/', '/lien-he/', '/chinh-sach-bao-ve-du-lieu/', '/?s=bao+tang', '/khong-co-trang-nay/' );
foreach ( array( 'du_an', 'tin_tuc', 'vi_tri' ) as $pt ) {
	$p = get_posts( array( 'post_type' => $pt, 'posts_per_page' => 1, 'post_status' => 'publish' ) );
	if ( $p ) {
		$paths[] = wp_parse_url( get_permalink( $p[0] ), PHP_URL_PATH );
	}
}
$msgids   = $norm( implode( "\n", array_map( static fn( $e ) => $e['msgid'], $catalog ) ) );
$defaults = trim( preg_replace( '/\s+/u', ' ', str_replace( '\n', ' ', (string) file_get_contents( VGARCO_CORE_DIR . 'inc/helpers.php' ) ) ) );
$allow    = array( 'Vũ Duy Hùng', 'VH' );
$ctx      = stream_context_create( array( 'http' => array( 'ignore_errors' => true, 'timeout' => 60 ) ) );
$found    = array();
$total    = 0;
$marked   = 0;
foreach ( $paths as $path ) {
	$html = (string) file_get_contents( 'http://localhost:8080' . $path, false, $ctx );
	$doc  = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );
	$xp    = new DOMXPath( $doc );
	$texts = array();
	foreach ( $xp->query( '//body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::noscript) and not(ancestor::*[@id="wpadminbar"])]' ) as $n ) {
		$texts[] = $n->nodeValue;
	}
	foreach ( $xp->query( '//body//*[@aria-label or @placeholder or @title or @alt]' ) as $el ) {
		foreach ( array( 'aria-label', 'placeholder', 'title', 'alt' ) as $a ) {
			if ( $el->hasAttribute( $a ) ) {
				$texts[] = $el->getAttribute( $a );
			}
		}
	}
	foreach ( $xp->query( '//body//*[@*[starts-with(name(),"data-msg") or starts-with(name(),"data-label") or name()="data-done"]]' ) as $el ) {
		foreach ( $el->attributes as $at ) {
			if ( str_starts_with( $at->name, 'data-msg' ) || str_starts_with( $at->name, 'data-label' ) || 'data-done' === $at->name ) {
				$texts[] = $at->value;
			}
		}
	}
	foreach ( $texts as $t ) {
		$t = trim( preg_replace( '/\s+/u', ' ', $t ) );
		if ( '' === $t || ! preg_match( '/\p{L}{2,}/u', $t ) ) {
			continue;
		}
		++$total;
		if ( str_contains( $t, $mark ) ) {
			++$marked;
			continue;
		}
		$clean = trim( $t, " \u{00A0}·—–-/:|,." );
		$parts = array_filter( array_map( static fn( $x ) => trim( $x, "  ·—–-/:|,." ), preg_split( '~ / ~u', $clean ) ) );
		$ok = true;
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/\p{L}{2,}/u', $part ) || preg_match( '/^\d{4}(–\d{2,4})?$/u', $part ) ) { continue; }
			if ( str_contains( $haystack, $part ) ) { continue; }
			if ( str_contains( $msgids, $part ) ) { continue; }
			if ( str_contains( $defaults, $part ) || in_array( $part, $allow, true ) ) { continue; }
			$ok = false;
		}
		if ( $ok ) {
			continue;
		}
		$found[ $t ][] = $path;
	}
}
delete_option( VGARCO_UI_TEXT_OPTION );
check( 'mỗi trang thử có chữ và phần lớn chữ đến từ Chữ trên giao diện (' . $marked . '/' . $total . ')', $total > 1000 && $marked > $total / 2 );
same( 'mọi chữ hiện trên ' . count( $paths ) . ' trang đều sửa được (Chữ trên giao diện, nội dung, trường của trang hoặc Cấu hình VGARCO)', array(), array_map( static fn( $t, $ps ) => mb_substr( $t, 0, 80 ) . ' [' . implode( ' ', array_unique( $ps ) ) . ']', array_keys( $found ), $found ) );
finish();
