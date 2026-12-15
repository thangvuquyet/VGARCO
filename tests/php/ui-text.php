<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ROOT', dirname( __DIR__, 2 ) );

require_once ROOT . '/wp-content/plugins/vgarco-core/inc/ui-text-lib.php';

$pass = 0;
$fail = array();

function check( string $label, bool $condition ): void {
	global $pass, $fail;
	if ( $condition ) {
		++$pass;
	} else {
		$fail[] = $label;
	}
}

function same( string $label, $expected, $actual ): void {
	check( $label . ' — mong đợi ' . var_export( $expected, true ) . ', nhận ' . var_export( $actual, true ), $expected === $actual );
}

$theme   = vgarco_ui_parse_pot( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/languages/vgarco.pot' ) );
$core    = vgarco_ui_parse_pot( (string) file_get_contents( ROOT . '/wp-content/plugins/vgarco-core/languages/vgarco-core.pot' ) );
$msgids  = array_column( $theme, 'msgid' );
$heading = "Thiết kế tốt bắt đầu\ntừ việc <em>thấu hiểu.</em>";

check( 'pot theme: đọc được trên 300 chữ', count( $theme ) > 300 );
same( 'pot theme: không bỏ sót chữ nào so với số msgid trong tệp', preg_match_all( '/^msgid "/m', (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/languages/vgarco.pot' ) ) - 1, count( $theme ) );
check( 'pot theme: đọc đúng chữ nhiều dòng có thẻ em', in_array( $heading, $msgids, true ) );
check( 'pot theme: đọc đúng chữ có dấu nháy kép và liên kết', in_array( 'Nếu ứng dụng email không mở, hãy gửi nội dung dưới đây tới <a href="mailto:%1$s">%1$s</a>.', $msgids, true ) );
$plural = array_values( array_filter( $theme, static fn( $e ) => '%s dự án' === $e['msgid'] ) );
same( 'pot theme: chữ số nhiều giữ msgid_plural', '%s dự án', $plural[0]['plural'] ?? null );
same( 'pot theme: nguồn là tệp (bỏ số dòng)', array( 'wp-content/themes/vgarco/template-parts/catalogue.php' ), $plural[0]['refs'] ?? null );
check( 'pot core: đọc được chữ thư gửi ứng viên', in_array( 'VGARCO đã nhận hồ sơ ứng tuyển của bạn — {vi_tri}', array_column( $core, 'msgid' ), true ) );

$unknown = array_filter( $theme, static fn( $e ) => 'Dùng chung nhiều trang' === vgarco_ui_group( $e['refs'] ) && ! str_ends_with( $e['refs'][0] ?? '', 'template-tags.php' ) );
same( 'nhóm: mọi chữ đều thuộc một nhóm có tên trang', array(), array_values( array_map( static fn( $e ) => $e['refs'][0] ?? '', $unknown ) ) );
same( 'nhóm: chữ của trang chủ vào nhóm Trang chủ', 'Trang chủ', vgarco_ui_group( array( 'wp-content/themes/vgarco/front-page.php' ) ) );
check( 'nhóm: mọi nhóm đều có trong thứ tự hiển thị', ! array_diff( array_unique( array_map( static fn( $e ) => vgarco_ui_group( $e['refs'] ), array_merge( $theme, $core ) ) ), vgarco_ui_group_order() ) );

same( 'ký hiệu: lấy %s, %1$d, {ten}', array( '%1$d', '%s', '{ten}' ), vgarco_ui_placeholders( 'Có %s người, %1$d hồ sơ của {ten}' ) );
same( 'kiểm: giữ đủ ký hiệu thì không lỗi', '', vgarco_ui_problem( 'Hiện %s công trình', '%s dự án' ) );
check( 'kiểm: thiếu ký hiệu %s thì báo lỗi', '' !== vgarco_ui_problem( 'Nhiều dự án', '%s dự án' ) );
check( 'kiểm: thêm ký hiệu lạ thì báo lỗi', '' !== vgarco_ui_problem( 'Dự án %d', 'Dự án' ) );
check( 'kiểm: bỏ thẻ em khi chữ gốc có thì báo lỗi', '' !== vgarco_ui_problem( "Thiết kế tốt\nbắt đầu từ thấu hiểu.", $heading ) );
same( 'kiểm: đổi chữ trong thẻ em thì không lỗi', '', vgarco_ui_problem( "Thiết kế đẹp\nbắt đầu từ <em>lắng nghe.</em>", $heading ) );

same( 'làm sạch: bỏ thẻ script', 'Xin chào alert(1)', vgarco_ui_clean( 'Xin chào <script>alert(1)</script>', 'Xin chào' ) );
same( 'làm sạch: bỏ thẻ không có trong chữ gốc, giữ chữ', 'Xem dự án', vgarco_ui_clean( '<b>Xem</b> dự án', 'Xem tất cả dự án' ) );
same( 'làm sạch: bỏ thẻ mở dở dang', 'Xem', vgarco_ui_clean( 'Xem <img src=x onerror=alert(1)', 'Xem' ) );
same( 'làm sạch: giữ thẻ em khi chữ gốc có', "Mới\n<em>hơn.</em>", vgarco_ui_clean( "Mới\r\n<em>hơn.</em>", $heading ) );
same( 'làm sạch: em có thuộc tính không được giữ', 'Mới hơn.', vgarco_ui_clean( 'Mới <em onclick="x()">hơn.</em', 'Mới <em>hơn.</em>' ) );
same( 'làm sạch: giữ liên kết mailto đúng như chữ gốc', 'Gửi tới <a href="mailto:%1$s">%1$s</a>.', vgarco_ui_clean( 'Gửi tới <a href="mailto:%1$s">%1$s</a>.', 'Nếu không mở, gửi tới <a href="mailto:%1$s">%1$s</a>.' ) );
check( 'làm sạch + kiểm: liên kết bị đổi đích thì bị bỏ thẻ mở và bị báo lỗi', ! str_contains( vgarco_ui_clean( 'Gửi tới <a href="https://x.example">%1$s</a>.', 'Gửi tới <a href="mailto:%1$s">%1$s</a>.' ), 'x.example' ) && '' !== vgarco_ui_problem( vgarco_ui_clean( 'Gửi tới <a href="https://x.example">%1$s</a>.', 'Gửi tới <a href="mailto:%1$s">%1$s</a>.' ), 'Gửi tới <a href="mailto:%1$s">%1$s</a>.' ) );
same( 'làm sạch: chữ gốc một dòng thì gộp xuống dòng', 'Một hai', vgarco_ui_clean( "Một\n hai", 'Một dòng' ) );
same( 'làm sạch: giữ dấu < không phải thẻ', 'Dưới < 5 MB', vgarco_ui_clean( 'Dưới < 5 MB', 'Dưới 5 MB' ) );
same( 'làm sạch: cắt ở 2000 ký tự', 2000, mb_strlen( vgarco_ui_clean( str_repeat( 'ă', 2100 ), 'x' ) ) );

$about_php = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/templates/about.php' );
$rows_about = vgarco_ui_row_defaults( $about_php );
same( 'chữ mẫu của bảng lặp: nhận đúng ô nhập của từng chữ (Hành trình ở Về công ty, Nguyên tắc ở Ban lãnh đạo)', array( 'hanh_trinh_moc', 'hanh_trinh_moc', 'nguyen_tac' ), array( $rows_about['Khởi đầu với 3SEVEN'] ?? '', $rows_about['Viêng Chăn, Lào'] ?? '', in_array( 'nguyen_tac', vgarco_ui_row_defaults( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/templates/leadership.php' ) ), true ) ? 'nguyen_tac' : '' ) );
check( 'chữ mẫu của bảng lặp: không lẫn chữ ngoài bảng (tiêu đề khối Hành trình)', ! isset( $rows_about['Hành trình'] ) && ! isset( $rows_about['Từng bước phát triển, qua những công trình và những lần cộng tác.'] ) );
same( 'chữ mẫu của bảng lặp: dấu ngoặc trong chuỗi không làm lệch phần đếm ngoặc', array( 'a_b' => 'x' ), array_map( static fn() => 'x', array_flip( array_values( vgarco_ui_row_defaults( "<?php vgarco_field_rows( 'a_b', array( 'k' ), array( array( 'k' => __( 'Có (ngoặc mở', 'vgarco' ) ) ) ); \$z = __( 'Ngoài', 'vgarco' );" ) ) ) ) );
$opt_core = vgarco_ui_option_defaults( (string) file_get_contents( ROOT . '/wp-content/plugins/vgarco-core/inc/helpers.php' ) );
same( 'chữ mẫu của Cấu hình: nhận đúng tùy chọn gốc (chỉ số, đối tác đầu trang)', array( 'chi_so_gioi_thieu', 'doi_tac_dau_trang' ), array( $opt_core['Quốc gia có dự án'] ?? '', $opt_core['Đối tác tại CHLB Đức'] ?? '' ) );
$about_all = vgarco_ui_strings_in( $about_php, 'vgarco' );
check( 'mọi chữ mẫu của bảng lặp đều có trong danh mục chữ (pot)', array() === array_diff( array_keys( $rows_about ), $msgids ) && count( $rows_about ) >= 8 && count( $about_all ) > count( $rows_about ) );

$front = vgarco_ui_field_defaults( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/front-page.php' ) );
same( 'ô trang chủ: tìm được chữ mặc định của tiêu đề Về VGARCO', $heading, $front['gt_tieu_de'] ?? null );
check( 'ô trang chủ: chữ mặc định nào cũng có trong pot', ! array_diff( $front, $msgids ) );
foreach ( vgarco_ui_field_prefixes() as $prefix => $file ) {
	$defaults = vgarco_ui_field_defaults( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/' . $file ) );
	check( "ô trang {$file}: chữ mặc định đều nằm trong pot", ( $defaults || 'templates/leadership.php' === $file ) && ! array_diff( $defaults, $msgids ) );
}
same( 'khóa trường: tách đúng tiền tố dài hơn (lien_he_trang trước lien)', array( 'templates/contact.php', 'nhan' ), vgarco_ui_field_target( 'field_vg_lien_he_trang_nhan' ) );
same( 'khóa trường: trang chủ', array( 'front-page.php', 'gt_tieu_de' ), vgarco_ui_field_target( 'field_vg_home_gt_tieu_de' ) );
same( 'khóa trường: không phải trường của trang thì bỏ qua', null, vgarco_ui_field_target( 'field_vg_du_an_ma' ) );

$fields_src = (string) file_get_contents( ROOT . '/wp-content/plugins/vgarco-core/inc/fields/trang.php' );
preg_match_all( "/vgarco_field_builder\\( '([a-z_]+)' \\)/", $fields_src, $m );
$page_prefixes = array_values( array_filter( $m[1], static fn( $p ) => in_array( $p, array( 'home', 'about', 'lanh_dao', 'phong_ban', 'lv_trang', 'lien_he_trang', 'tuyen_dung' ), true ) ) );
same( 'khóa trường: đủ 7 trang có ô nhập', 7, count( array_intersect( array_keys( vgarco_ui_field_prefixes() ), $page_prefixes ) ) );

if ( $fail ) {
	foreach ( $fail as $line ) {
		echo "  ✗ {$line}\n";
	}
	echo 'THẤT BẠI ' . count( $fail ) . ' / ' . ( $pass + count( $fail ) ) . "\n";
	exit( 1 );
}
echo "ĐẠT {$pass} / {$pass} phép kiểm\n";
