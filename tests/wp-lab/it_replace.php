<?php
require __DIR__ . '/lib.php';

$old_dir = rtrim( str_replace( '\\', '/', (string) ( getenv( 'VG_DEMO_PHOTOS' ) ?: dirname( REPO ) . '/vgarco-demo-photos' ) ), '/' ) . '/masters';
$new_dir = rtrim( str_replace( '\\', '/', (string) ( getenv( 'VG_NATIVE_PHOTOS' ) ?: dirname( REPO ) . '/vgarco-photos-native' ) ), '/' ) . '/masters';
if ( ! is_dir( $old_dir ) || ! is_dir( $new_dir ) ) {
	echo "BỎ QUA: cần {$old_dir} và {$new_dir}\n";
	exit( 0 );
}

$find = static function ( string $file ): int {
	$ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'meta_key'         => '_vg_import_sha1',
			'meta_value'       => (string) sha1_file( $file ),
		)
	);
	return (int) ( $ids[0] ?? 0 );
};

$hero_name = 'khu-nghi-duong-hidumi-hoang-mai-hero.jpg';
$tv_name   = 'khu-nghi-duong-hidumi-hoang-mai-tv-01.jpg';
$hero_id   = $find( "$old_dir/$hero_name" );
$tv_id     = $find( "$old_dir/$tv_name" );
if ( ! $hero_id || ! $tv_id ) {
	echo "BỎ QUA: website thử chưa ở dạng minh họa (chạy kịch bản demo trước)\n";
	exit( 0 );
}
$project    = (int) wp_get_post_parent_id( $hero_id );
$rows_before = get_field( 'thu_vien', $project, false );
$hero_before = wp_get_attachment_metadata( $hero_id );

$run = static function ( array $args ): string {
	WP_CLI::$lines = array();
	try {
		( static function () use ( $args ) {
			include REPO . '/scripts/content/replace-images.php';
		} )();
	} catch ( RuntimeException $e ) {
		return 'LỖI: ' . $e->getMessage();
	}
	return implode( "\n", WP_CLI::$lines );
};

$dry = $run( array( $old_dir, $new_dir, '--dry-run' ) );
check( 'chạy thử: liệt kê ảnh Hidumi hero mà không đổi gì — ' . $dry, str_contains( $dry, $hero_name ) && wp_get_attachment_metadata( $hero_id ) === $hero_before );
check( 'chạy thử: 109 tệp giữ nguyên, không thay ảnh nào', str_contains( $dry, 'Giữ nguyên: 109 tệp · thay: 0 ảnh' ) );

$out = $run( array( $old_dir, $new_dir ) );
check( 'thay thật: không lỗi — ' . $out, ! str_contains( $out, 'LỖI' ) && str_contains( $out, 'Giữ nguyên: 109 tệp' ) );
$hero_after = wp_get_attachment_metadata( $hero_id );
$native     = getimagesize( "$new_dir/$hero_name" );
same( 'ảnh hero giữ nguyên mã đính kèm, kích thước về đúng ảnh gốc', array( $native[0], $native[1] ), array( (int) $hero_after['width'], (int) $hero_after['height'] ) );
same( 'tệp trên đĩa là ảnh mới', sha1_file( "$new_dir/$hero_name" ), sha1_file( get_attached_file( $hero_id ) ) );
same( 'mã SHA-1 nhập ảnh cập nhật theo ảnh mới', sha1_file( "$new_dir/$hero_name" ), get_post_meta( $hero_id, '_vg_import_sha1', true ) );
check( 'không còn cỡ ảnh lớn hơn ảnh gốc', ! array_filter( (array) $hero_after['sizes'], static fn( $s ) => (int) $s['width'] > $native[0] ) );
check( 'mọi tệp cỡ ảnh mới đều có trên đĩa', ! array_filter( (array) $hero_after['sizes'], static fn( $s ) => ! is_file( dirname( get_attached_file( $hero_id ) ) . '/' . $s['file'] ) ) );
same( 'thư viện ảnh của dự án không đổi (cùng mã ảnh, cùng chú thích, cùng thứ tự)', $rows_before, get_field( 'thu_vien', $project, false ) );
same( 'ảnh thư viện Hidumi 01 cũng về cỡ gốc', getimagesize( "$new_dir/$tv_name" )[0], (int) wp_get_attachment_metadata( $tv_id )['width'] );

$again = $run( array( $old_dir, $new_dir ) );
check( 'chạy lại: không thay thêm ảnh nào — ' . $again, str_contains( $again, 'thay: 0 ảnh' ) );

finish();
