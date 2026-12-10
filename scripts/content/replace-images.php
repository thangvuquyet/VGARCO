<?php

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_CLI' ) ) {
	fwrite( STDERR, "Chạy bằng: wp eval-file scripts/content/replace-images.php <thư-mục-ảnh-cũ> <thư-mục-ảnh-mới> [chay-thu]\n" );
	exit( 2 );
}

$vg_args  = $args ?? array();
$vg_dry   = (bool) array_intersect( array( 'chay-thu', '--dry-run' ), $vg_args );
$vg_paths = array_values( array_filter( $vg_args, static fn( $a ) => ! str_starts_with( (string) $a, '--' ) && 'chay-thu' !== $a ) );
if ( 2 !== count( $vg_paths ) || ! is_dir( $vg_paths[0] ) || ! is_dir( $vg_paths[1] ) ) {
	WP_CLI::error( 'Cách dùng: wp eval-file scripts/content/replace-images.php <thư-mục-ảnh-cũ> <thư-mục-ảnh-mới> [chay-thu]' );
}
[ $vg_old_dir, $vg_new_dir ] = array_map( static fn( $p ) => rtrim( str_replace( '\\', '/', (string) $p ), '/' ), $vg_paths );

require_once ABSPATH . 'wp-admin/includes/image.php';

$vg_side_files = static function ( array $meta, string $dir ): array {
	$files = array();
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
		$files[] = $size['file'] ?? '';
		foreach ( (array) ( $size['sources'] ?? array() ) as $source ) {
			$files[] = $source['file'] ?? '';
		}
	}
	foreach ( (array) ( $meta['sources'] ?? array() ) as $source ) {
		$files[] = $source['file'] ?? '';
	}
	$files[] = $meta['original_image'] ?? '';
	$out     = array();
	foreach ( array_unique( array_filter( $files ) ) as $file ) {
		$out[] = $dir . '/' . basename( (string) $file );
	}
	return $out;
};

$vg_counts = array(
	'giong'    => 0,
	'thay'     => 0,
	'khong_co' => 0,
);

foreach ( glob( $vg_new_dir . '/*.jpg' ) ?: array() as $vg_new ) {
	$vg_name = basename( $vg_new );
	$vg_old  = $vg_old_dir . '/' . $vg_name;
	if ( ! is_file( $vg_old ) ) {
		WP_CLI::warning( "{$vg_name}: không có ảnh cũ cùng tên, bỏ qua." );
		continue;
	}
	$vg_old_sha = (string) sha1_file( $vg_old );
	$vg_new_sha = (string) sha1_file( $vg_new );
	if ( $vg_old_sha === $vg_new_sha ) {
		++$vg_counts['giong'];
		continue;
	}

	$vg_ids = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'meta_key'         => '_vg_import_sha1',
			'meta_value'       => $vg_old_sha,
		)
	);
	if ( ! $vg_ids ) {
		++$vg_counts['khong_co'];
		WP_CLI::log( "{$vg_name}: không thấy trên website (đã bị thay hoặc xóa), bỏ qua." );
		continue;
	}

	$vg_size = getimagesize( $vg_new );
	foreach ( $vg_ids as $vg_id ) {
		$vg_file = (string) get_attached_file( (int) $vg_id );
		$vg_meta = (array) wp_get_attachment_metadata( (int) $vg_id );
		WP_CLI::log( sprintf( '%s: ảnh #%d %dx%d → %dx%d%s', $vg_name, $vg_id, (int) ( $vg_meta['width'] ?? 0 ), (int) ( $vg_meta['height'] ?? 0 ), $vg_size[0], $vg_size[1], $vg_dry ? ' (chạy thử)' : '' ) );
		if ( $vg_dry ) {
			continue;
		}
		if ( '' === $vg_file || ! is_file( $vg_file ) ) {
			WP_CLI::warning( "Ảnh #{$vg_id}: không thấy tệp trên đĩa, bỏ qua." );
			continue;
		}
		foreach ( $vg_side_files( $vg_meta, dirname( $vg_file ) ) as $vg_side ) {
			if ( $vg_side !== $vg_file && is_file( $vg_side ) ) {
				wp_delete_file( $vg_side );
			}
		}
		if ( ! copy( $vg_new, $vg_file ) ) {
			WP_CLI::error( "Không ghi được {$vg_file}." );
		}
		wp_update_attachment_metadata( (int) $vg_id, wp_generate_attachment_metadata( (int) $vg_id, $vg_file ) );
		update_post_meta( (int) $vg_id, '_vg_import_sha1', $vg_new_sha );
		clean_attachment_cache( (int) $vg_id );
		++$vg_counts['thay'];
	}
}

WP_CLI::log( sprintf( 'Giữ nguyên: %d tệp · thay: %d ảnh · không thấy trên website: %d tệp', $vg_counts['giong'], $vg_counts['thay'], $vg_counts['khong_co'] ) );
if ( ! $vg_dry && $vg_counts['thay'] > 0 ) {
	wp_cache_flush();
	if ( function_exists( 'vgarco_cf_purge' ) ) {
		WP_CLI::log( vgarco_cf_purge() ? 'Đã xóa cache Cloudflare.' : 'Chưa xóa được cache Cloudflare: vào Cloudflare → Caching → Purge Everything.' );
	}
}
