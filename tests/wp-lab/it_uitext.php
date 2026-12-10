<?php
require __DIR__ . '/lib.php';

$fetch = static function ( string $path ): string {
	$ctx = stream_context_create( array( 'http' => array( 'ignore_errors' => true, 'timeout' => 30 ) ) );
	return (string) @file_get_contents( 'http://localhost:8080' . $path, false, $ctx );
};
if ( '' === $fetch( '/' ) ) {
	echo "BỎ QUA: máy chủ thử chưa chạy ở localhost:8080\n";
	exit( 0 );
}

delete_option( VGARCO_UI_TEXT_OPTION );
$catalog = vgarco_ui_catalog();
$key     = static fn( string $msgid, string $domain = 'vgarco' ): string => md5( $domain . "\x04" . $msgid );

check( 'danh mục chữ: trên 330 chữ từ theme và plugin', count( $catalog ) > 330 );
check( 'danh mục chữ: có chữ của plugin (loại hình công việc)', isset( $catalog[ $key( 'Toàn thời gian', 'vgarco-core' ) ] ) );
same( 'chữ mặc định tiếng Đức lấy từ bản dịch', 'Alle Projekte', vgarco_ui_default( $catalog[ $key( 'Tất cả dự án' ) ], 'de' ) );

$admin  = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
$editor = wp_insert_user( array( 'user_login' => 'lab_bientap_' . wp_rand(), 'user_pass' => wp_generate_password( 24 ), 'role' => 'editor', 'user_email' => 'bientap' . wp_rand() . '@example.test' ) );
check( 'quyền: biên tập viên vào được trang Chữ trên giao diện', user_can( $editor, VGARCO_UI_TEXT_CAP ) );
$author = wp_insert_user( array( 'user_login' => 'lab_tacgia_' . wp_rand(), 'user_pass' => wp_generate_password( 24 ), 'role' => 'author', 'user_email' => 'tacgia' . wp_rand() . '@example.test' ) );
check( 'quyền: tác giả không vào được', ! user_can( $author, VGARCO_UI_TEXT_CAP ) );

$r = vgarco_ui_save( 'vi', array( $key( 'Danh mục dự án' ) => 'Danh sách công trình', $key( 'Các công trình trong hồ sơ VGARCO.' ) => 'Các công trình <script>x</script>tiêu biểu.' ) );
same( 'lưu: 2 thay đổi, không lỗi', array( 2, array() ), array( $r['changed'], $r['errors'] ) );
$vi = $fetch( '/du-an/' );
check( 'trang Dự án hiện chữ mới "DANH SÁCH CÔNG TRÌNH"', str_contains( $vi, 'Danh sách công trình' ) && ! str_contains( $vi, '>Danh mục dự án<' ) );
check( 'chữ mới đã được làm sạch (không có script)', str_contains( $vi, 'Các công trình xtiêu biểu.' ) && ! str_contains( $vi, '<script>x' ) );
$de = $fetch( '/de/du-an/' );
check( 'bản tiếng Đức không bị đổi theo bản Việt', ! str_contains( $de, 'Danh sách công trình' ) );

$r = vgarco_ui_save( 'de', array( $key( 'Tất cả dự án' ) => 'Unsere Projekte' ) );
same( 'lưu bản Đức: 1 thay đổi', 1, $r['changed'] );
check( 'trang /de/du-an/ hiện chữ Đức mới', str_contains( $fetch( '/de/du-an/' ), 'Unsere Projekte' ) );
check( 'trang tiếng Việt vẫn là "Tất cả dự án"', str_contains( $fetch( '/du-an/' ), 'Tất cả dự án' ) );

$r = vgarco_ui_save( 'vi', array( $key( '%s dự án' ) => 'Nhiều dự án' ) );
check( 'lưu: thiếu %s thì báo lỗi và không lưu', isset( $r['errors'][ $key( '%s dự án' ) ] ) && ! isset( vgarco_ui_overrides( 'vi' )[ $key( '%s dự án' ) ] ) );
$r = vgarco_ui_save( 'vi', array( $key( '%s dự án' ) => '%s công trình' ) );
check( 'lưu: giữ %s thì lưu được và số dự án vẫn hiện', 1 === $r['changed'] && (bool) preg_match( '/\d+ công trình/', $fetch( '/du-an/' ) ) );

$r = vgarco_ui_save( 'vi', array( $key( 'Danh mục dự án' ) => '', $key( 'Các công trình trong hồ sơ VGARCO.' ) => 'Các công trình trong hồ sơ VGARCO.', $key( '%s dự án' ) => '' ) );
same( 'về mặc định: xóa trắng hoặc nhập lại đúng chữ gốc thì bỏ chữ đã sửa', array( 3, array() ), array( $r['changed'], get_option( VGARCO_UI_TEXT_OPTION )['vi'] ) );
check( 'trang Dự án trở lại chữ gốc', str_contains( $fetch( '/du-an/' ), 'Danh mục dự án' ) );

wp_set_current_user( $editor );
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
vgarco_ui_render_page();
$html = (string) ob_get_clean();
same( 'trang quản trị: mỗi chữ một ô nhập', count( $catalog ), preg_match_all( '/data-vg-ui-row/', $html ) );
check( 'trang quản trị: ô đã điền sẵn chữ hiện tại', str_contains( $html, 'value="Danh mục dự án"' ) );
check( 'trang quản trị: có mã chống giả mạo (nonce)', str_contains( $html, 'name="_wpnonce"' ) );
check( 'trang quản trị: có nhóm Trang chủ và nhóm Tuyển dụng', str_contains( $html, '>Trang chủ</span>' ) && str_contains( $html, '>Tuyển dụng</span>' ) );

$gt = vgarco_ui_field_default_text( 'field_vg_home_gt_tieu_de' );
same( 'ô Tiêu đề khối Về VGARCO (trang chủ): chữ mờ là chữ mặc định', "Thiết kế tốt bắt đầu\ntừ việc <em>thấu hiểu.</em>", $gt );
vgarco_ui_save( 'vi', array( $key( "Thiết kế tốt bắt đầu\ntừ việc <em>thấu hiểu.</em>" ) => "Thiết kế đẹp bắt đầu\ntừ việc <em>lắng nghe.</em>" ) );
check( 'trang chủ hiện tiêu đề mới khi ô của trang để trống', str_contains( $fetch( '/' ), 'từ việc <em>lắng nghe.</em>' ) );
delete_option( VGARCO_UI_TEXT_OPTION );

wp_delete_user( $editor );
wp_delete_user( $author );
finish();
