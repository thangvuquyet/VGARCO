<?php

error_reporting( E_ALL );
define( 'ROOT', dirname( __DIR__, 2 ) );

$pass = 0;
$fail = array();

function check( string $label, bool $condition ): void {
	global $pass, $fail;
	$condition ? ++$pass : $fail[] = $label;
}

function same( string $label, $expected, $actual ): void {
	check( $label . ' — mong đợi ' . var_export( $expected, true ) . ', nhận ' . var_export( $actual, true ), $expected === $actual );
}

function render( string $template, bool $empty = false, string $lang = 'vi', array $env = array() ): DOMXPath {
	$names  = array( 'index' => 'frame', 'front-page' => 'home' );
	$suffix = ( ! empty( $env['VG_FX_TERM'] ) ? '-' . $env['VG_FX_TERM'] : '' ) . ( ! empty( $env['VG_FX_ID'] ) ? '-' . $env['VG_FX_ID'] : '' );
	$file   = ROOT . '/tests/out/' . str_replace( '/', '-', $names[ $template ] ?? $template ) . $suffix . '.html';
	@unlink( $file );

	$cmd = sprintf(
		'%s -d extension_dir=%s -d extension=mbstring %s %s %s',
		escapeshellarg( PHP_BINARY ),
		escapeshellarg( ini_get( 'extension_dir' ) ),
		escapeshellarg( ROOT . '/tests/php/render.php' ),
		escapeshellarg( $lang ),
		escapeshellarg( $template )
	);
	$vars = array_merge( array( 'VG_FX_EMPTY' => $empty ? '1' : '' ), $env );
	foreach ( $vars as $name => $value ) {
		putenv( "{$name}={$value}" );
	}
	$output = shell_exec( $cmd . ' 2>&1' );
	foreach ( array_keys( $vars ) as $name ) {
		putenv( $name );
	}

	check( "render {$template}" . ( $env ? ' ' . http_build_query( $env, '', ' ' ) : '' ) . ( $empty ? ' (rỗng)' : '' ) . ': chạy không lỗi — ' . trim( (string) $output ), is_file( $file ) && ! str_contains( (string) $output, 'Fatal' ) && ! str_contains( (string) $output, 'Warning' ) );

	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . (string) @file_get_contents( $file ) );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}

function q( DOMXPath $x, string $expr ): DOMNodeList {
	return $x->query( $expr );
}

function cls( string $c ): string {
	return "contains(concat(' ', normalize-space(@class), ' '), ' {$c} ')";
}

function common_checks( DOMXPath $x, string $name ): void {
	same( "{$name}: đúng một H1", 1, q( $x, '//h1' )->length );

	$ids = array();
	foreach ( q( $x, '//*[@id]' ) as $n ) {
		$ids[] = $n->getAttribute( 'id' );
	}
	same( "{$name}: không trùng id", array(), array_keys( array_filter( array_count_values( $ids ), static fn( $c ) => $c > 1 ) ) );

	$bad_img = 0;
	foreach ( q( $x, '//img[not(ancestor::dialog)]' ) as $img ) {
		if ( ! $img->hasAttribute( 'alt' ) || ! $img->hasAttribute( 'width' ) || ! $img->hasAttribute( 'height' ) ) {
			++$bad_img;
		}
	}
	same( "{$name}: mọi ảnh có alt, width, height (không nhảy bố cục — CLS)", 0, $bad_img );

	$broken = array();
	foreach ( q( $x, '//a[starts-with(@href, "#") and string-length(@href) > 1]' ) as $a ) {
		$target = substr( $a->getAttribute( 'href' ), 1 );
		if ( 0 === q( $x, '//*[@id="' . $target . '"]' )->length ) {
			$broken[] = $target;
		}
	}
	same( "{$name}: liên kết neo đều có đích", array(), $broken );

	$nameless = 0;
	foreach ( q( $x, '//button' ) as $b ) {
		if ( '' === trim( $b->textContent ) && '' === $b->getAttribute( 'aria-label' ) ) {
			++$nameless;
		}
	}
	same( "{$name}: nút không chữ đều có aria-label", 0, $nameless );

	$level = 0;
	$skips = array();
	foreach ( q( $x, '//main//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][not(ancestor::dialog)]' ) as $h ) {
		$n = (int) substr( $h->nodeName, 1 );
		if ( $level > 0 && $n > $level + 1 ) {
			$skips[] = 'h' . $level . ' → h' . $n . ' (' . mb_substr( trim( $h->textContent ), 0, 30 ) . ')';
		}
		$level = $n;
	}
	same( "{$name}: tiêu đề không nhảy cấp", array(), $skips );

	$notice = q( $x, '//main/div[@data-lang-notice]' );
	check( "{$name}: khung thông báo chuyển ngôn ngữ ẩn sẵn, có role=status, có chữ và nút đóng có tên", 1 === $notice->length && $notice->item( 0 )->hasAttribute( 'hidden' ) && 'status' === $notice->item( 0 )->getAttribute( 'role' ) && '' !== trim( $notice->item( 0 )->textContent ) && 1 === q( $x, '//main/div[@data-lang-notice]/button[@data-lang-notice-close and string-length(@aria-label) > 0]' )->length );

	same( "{$name}: tối đa một thẻ canonical", true, q( $x, '//link[@rel="canonical"]' )->length <= 1 );
	same( "{$name}: tối đa một meta description", true, q( $x, '//meta[@name="description"]' )->length <= 1 );
	$bad_ld = 0;
	foreach ( q( $x, '//script[@type="application/ld+json"]' ) as $ld ) {
		$data = json_decode( $ld->textContent, true );
		if ( ! is_array( $data ) || 'https://schema.org' !== ( $data['@context'] ?? '' ) ) {
			++$bad_ld;
		}
	}
	same( "{$name}: mọi khối JSON-LD là JSON hợp lệ", 0, $bad_ld );

	$opener = q( $x, '//header//a[@data-vg-search-open]' );
	check( "{$name}: nút tìm kiếm là liên kết có địa chỉ và tên đọc được", 1 === $opener->length && '' !== $opener->item( 0 )->getAttribute( 'href' ) && '' !== $opener->item( 0 )->getAttribute( 'aria-label' ) );
	$dialog = q( $x, '//dialog[@id="search-dialog"]' );
	same( "{$name}: đúng một hộp thoại tìm kiếm", 1, $dialog->length );
	if ( 1 === $dialog->length ) {
		$d = $dialog->item( 0 );
		same( "{$name}: hộp thoại tìm kiếm nằm ngoài <main>", 0, q( $x, '//main//dialog[@id="search-dialog"]' )->length );
		check( "{$name}: hộp thoại có tên (aria-labelledby trỏ tới tiêu đề)", 1 === q( $x, '//*[@id="' . $d->getAttribute( 'aria-labelledby' ) . '" and self::h2]' )->length );
		check( "{$name}: địa chỉ REST và ngôn ngữ", str_contains( $d->getAttribute( 'data-endpoint' ), 'vgarco/v1/search' ) && in_array( $d->getAttribute( 'data-lang' ), array( 'vi', 'de' ), true ) && '3' === $d->getAttribute( 'data-min' ) );
		$missing = array_filter( array( 'hint', 'empty', 'error', 'loading', 'one', 'many' ), static fn( $m ) => '' === $d->getAttribute( 'data-msg-' . $m ) );
		same( "{$name}: đủ thông báo đã dịch cho JS", array(), array_values( $missing ) );
		check( "{$name}: thông báo nhiều kết quả có %d", str_contains( $d->getAttribute( 'data-msg-many' ), '%d' ) );
		check( "{$name}: ô nhập có nhãn, kiểu search, mô tả bằng dòng trạng thái", 1 === q( $x, '//dialog[@id="search-dialog"]//label[@for="search-input"]' )->length && 1 === q( $x, '//dialog[@id="search-dialog"]//input[@id="search-input" and @type="search" and @aria-describedby="search-status"]' )->length );
		check( "{$name}: dòng trạng thái là vùng thông báo (role=status), danh sách kết quả ẩn sẵn", 1 === q( $x, '//dialog[@id="search-dialog"]//*[@id="search-status" and @role="status"]' )->length && 1 === q( $x, '//dialog[@id="search-dialog"]//ul[@id="search-results" and @hidden]' )->length );
		check( "{$name}: nút đóng có tên đọc được", 1 === q( $x, '//dialog[@id="search-dialog"]//button[@data-search-close and string-length(@aria-label) > 0]' )->length );
	}
}

$x = render( 'front-page' );
common_checks( $x, 'trang chủ' );

$slides = q( $x, '//*[' . cls( 'showcase-images' ) . ']/img' );
same( 'hero: 3 ảnh (3 dự án nổi bật)', 3, $slides->length );
check( 'hero: ảnh đầu là ảnh LCP — eager + fetchpriority=high', 3 === $slides->length && 'eager' === $slides->item( 0 )->getAttribute( 'loading' ) && 'high' === $slides->item( 0 )->getAttribute( 'fetchpriority' ) );
check( 'hero: ảnh sau lazy, không fetchpriority', 3 === $slides->length && 'lazy' === $slides->item( 1 )->getAttribute( 'loading' ) && ! $slides->item( 1 )->hasAttribute( 'fetchpriority' ) && 'lazy' === $slides->item( 2 )->getAttribute( 'loading' ) );
same( 'hero: đúng một ảnh đang hiển thị', 1, q( $x, '//*[' . cls( 'showcase-image' ) . ' and ' . cls( 'is-active' ) . ']' )->length );
check( 'hero: ảnh đang hiển thị là ảnh đầu', 3 === $slides->length && str_contains( $slides->item( 0 )->getAttribute( 'class' ), 'is-active' ) );
check( 'hero: alt của ảnh nêu loại ảnh và tên dự án', 3 === $slides->length && str_starts_with( $slides->item( 0 )->getAttribute( 'alt' ), 'Phối cảnh thiết kế — ' ) );
same( 'hero: 3 chú thích', 3, q( $x, '//*[' . cls( 'showcase-caption' ) . ']' )->length );
same( 'hero: đúng một chú thích hiển thị', 1, q( $x, '//*[' . cls( 'showcase-caption' ) . ' and ' . cls( 'is-active' ) . ']' )->length );
check( 'hero: liên kết chú thích trỏ tới dự án', q( $x, '//a[' . cls( 'hero-project-link' ) . ']' )->item( 0 )->getAttribute( 'href' ) === '/du-an/101/' );
check( 'hero: nhãn đường dẫn "Từ bản vẽ" trỏ tới #du-an', 1 === q( $x, '//a[' . cls( 'hero-process-rail' ) . ' and @href="#du-an"]' )->length );

$dots = q( $x, '//*[@data-hero-dots]//button[@data-hero-dot]' );
same( 'hero: mỗi ảnh một chấm chọn', 3, $dots->length );
same( 'hero: nhóm chấm có nhãn đọc được và vai trò group', array( 'group', 'Chọn ảnh trình chiếu' ), array( q( $x, '//*[@data-hero-dots]' )->item( 0 )->getAttribute( 'role' ), q( $x, '//*[@data-hero-dots]' )->item( 0 )->getAttribute( 'aria-label' ) ) );
check( 'hero: nhóm chấm ẩn sẵn (không JS thì bấm không làm gì nên không hiện) và nằm trong khung ảnh', 1 === q( $x, '//*[' . cls( 'showcase-media' ) . ']/*[@data-hero-dots and @hidden]' )->length );
same( 'hero: đúng một chấm đang chọn, là chấm đầu (khớp ảnh đang hiện)', array( 'true', '', '' ), 3 === $dots->length ? array( $dots->item( 0 )->getAttribute( 'aria-current' ), $dots->item( 1 )->getAttribute( 'aria-current' ), $dots->item( 2 )->getAttribute( 'aria-current' ) ) : array() );
check( 'hero: nhãn chấm nêu số thứ tự, tổng số và tên dự án (không chỉ "chấm 1")', 3 === $dots->length && str_starts_with( $dots->item( 0 )->getAttribute( 'aria-label' ), 'Ảnh 1 / 3: ' ) && str_starts_with( $dots->item( 2 )->getAttribute( 'aria-label' ), 'Ảnh 3 / 3: ' ) && strlen( $dots->item( 0 )->getAttribute( 'aria-label' ) ) > strlen( 'Ảnh 1 / 3: ' ) );
check( 'hero: chấm là nút type=button (không gửi biểu mẫu)', 3 === $dots->length && 'button' === $dots->item( 0 )->getAttribute( 'type' ) );
check( 'hero: nhóm chấm khai báo on-dark để vòng tiêu điểm đổi sang trắng trên ảnh', 1 === q( $x, '//*[@data-hero-dots and ' . cls( 'on-dark' ) . ']' )->length );
$one = render( 'front-page', false, 'vi', array( 'VG_FX_ONE_FEATURED' => '1' ) );
same( 'hero một ảnh: có 1 ảnh', 1, q( $one, '//*[' . cls( 'showcase-images' ) . ']/img' )->length );
same( 'hero một ảnh: không có chấm chọn ảnh (không có gì để chọn)', 0, q( $one, '//*[@data-hero-dots]' )->length );

$toggle = q( $x, '//button[' . cls( 'motion-toggle' ) . ']' )->item( 0 );
check( 'nút dừng: có aria-pressed=false ban đầu', null !== $toggle && 'false' === $toggle->getAttribute( 'aria-pressed' ) );
check( 'nút dừng: nhãn dừng/tiếp tục lấy từ data-* (dịch được)', null !== $toggle && '' !== $toggle->getAttribute( 'data-label-pause' ) && '' !== $toggle->getAttribute( 'data-label-play' ) && $toggle->getAttribute( 'aria-label' ) === $toggle->getAttribute( 'data-label-pause' ) );

same( 'dải chữ: 2 nhóm (nhân đôi để chạy liền mạch)', 2, q( $x, '//*[' . cls( 'marquee-group' ) . ']' )->length );
same( 'dải chữ: nhóm nhân đôi ẩn khỏi trình đọc màn hình', 1, q( $x, '//*[' . cls( 'marquee-group' ) . ' and @aria-hidden="true"]' )->length );

same( 'chỉ số: 3 mục', 3, q( $x, '//*[' . cls( 'home-facts' ) . ']/p' )->length );
same( 'chỉ số: mục đầu là 13 và hậu tố +', '13+', trim( q( $x, '//*[' . cls( 'home-facts' ) . ']/p[1]/strong' )->item( 0 )->textContent ) );
same( 'nguyên tắc làm việc: 3 mục', 3, q( $x, '//*[' . cls( 'home-methods' ) . ']/article' )->length );

same( 'dự án tiêu biểu: 3 thẻ', 3, q( $x, '//*[' . cls( 'project-card' ) . ']' )->length );
check( 'dự án tiêu biểu: đúng 3 dự án được đánh dấu (không phải 3 dự án bất kỳ)', array( 'Đài kiểm soát không lưu Đồng Hới', 'Học viện Kỹ thuật và Công nghệ An ninh', 'Bảo tàng Lịch sử Quân đội nhân dân Lào' ) === array_map( static fn( $n ) => $n->textContent, iterator_to_array( q( $x, '//*[' . cls( 'project-card' ) . ']//h3' ) ) ) );
check( 'thẻ dự án: nhãn loại ảnh phân biệt thiết kế và công trình', 'Ảnh công trình' === trim( q( $x, '(//*[' . cls( 'image-label' ) . '])[3]' )->item( 0 )->textContent ) && 'Phối cảnh thiết kế' === trim( q( $x, '(//*[' . cls( 'image-label' ) . '])[1]' )->item( 0 )->textContent ) );
check( 'thẻ dự án: dòng thông tin ghép "năm / loại"', str_contains( q( $x, '(//*[' . cls( 'project-meta' ) . '])[1]' )->item( 0 )->textContent, '2025 / Công nghiệp & hạ tầng' ) );

same( 'chuyên môn: 3 dòng', 3, q( $x, '//*[' . cls( 'service-preview-list' ) . ']/a' )->length );
check( 'chuyên môn: liên kết dẫn tới đúng neo trên trang Lĩnh vực (UC-01 → UC-03)', str_ends_with( q( $x, '//*[' . cls( 'service-preview-list' ) . ']/a' )->item( 0 )->getAttribute( 'href' ), '/linh-vuc-hoat-dong/#thiet-ke-kien-truc' ) );

same( 'đối tác: 2 nhóm × 5 đơn vị', array( 5, 5 ), array_map( static fn( $g ) => q( $x, './/*[' . cls( 'partner-logo' ) . ']' )->length ? $x->query( './/*[' . cls( 'partner-logo' ) . ']', $g )->length : 0, iterator_to_array( q( $x, '//*[' . cls( 'partner-group' ) . ']' ) ) ) );
check( 'đối tác: biến --n khớp số đơn vị', str_contains( q( $x, '//*[' . cls( 'partner-group' ) . ']' )->item( 0 )->getAttribute( 'style' ), '--n: 5' ) );
same( 'đối tác: nhóm nhân đôi ẩn khỏi trình đọc màn hình', 1, q( $x, '//*[' . cls( 'partner-group' ) . ' and @aria-hidden="true"]' )->length );
same( 'đối tác: chưa có logo thì mỗi đơn vị là vòng tròn viết tắt kèm tên, không có ảnh logo', array( 10, 0, 0 ), array( q( $x, '//*[' . cls( 'partner-monogram' ) . ']' )->length, q( $x, '//*[' . cls( 'partner-logo-img' ) . ']' )->length, q( $x, '//*[' . cls( 'has-logo' ) . ']' )->length ) );
$pl = render( 'front-page', false, 'vi', array( 'VG_FX_PARTNER_LOGO' => '1' ) );
$pl_imgs = iterator_to_array( q( $pl, '//img[' . cls( 'partner-logo-img' ) . ']' ) );
same( 'đối tác: có logo thì hiện ảnh (mô tả ảnh là tên đơn vị, sizes 176px) thay cho vòng tròn viết tắt và tên, ở cả hai nhóm', array( 2, array( 'AVITYCO', 'AVITYCO' ), array( '176px', '176px' ), 8, 0 ), array( q( $pl, '//*[' . cls( 'has-logo' ) . ']' )->length, array_map( static fn( $n ) => $n->getAttribute( 'alt' ), $pl_imgs ), array_map( static fn( $n ) => $n->getAttribute( 'sizes' ), $pl_imgs ), q( $pl, '//*[' . cls( 'partner-monogram' ) . ']' )->length, q( $pl, '//*[' . cls( 'has-logo' ) . ']//*[' . cls( 'partner-monogram' ) . ' or ' . cls( 'partner-name' ) . ']' )->length ) );

same( 'tin tức: 3 thẻ mới nhất', 3, q( $x, '//*[' . cls( 'home-news-card' ) . ']' )->length );
check( 'tin tức: mới nhất trước', str_contains( q( $x, '(//*[' . cls( 'home-news-card' ) . '])[1]' )->item( 0 )->getAttribute( 'href' ), '/tin-tuc/' ) );
check( 'CTA: nền đỏ khai báo on-dark để vòng tiêu điểm đổi sang trắng', 1 === q( $x, '//section[' . cls( 'page-cta' ) . ' and ' . cls( 'on-dark' ) . ']' )->length );
check( 'CTA: hai liên kết tới trang Liên hệ', 2 === q( $x, '//section[' . cls( 'page-cta' ) . ']//a[@href="/lien-he/"]' )->length );

$hp = static fn( DOMXPath $d ): DOMNodeList => q( $d, '//header[@id="top"]/a[' . cls( 'header-partner' ) . ']' );
$hp_a = $hp( $x )->item( 0 );
same( 'đối tác đầu trang: mặc định FBN Studio, đứng ngay sau logo VGARCO, mở thẻ mới', array( 1, 'https://fbnstudio.de/', '_blank', 'noopener', 'brand' ), array( $hp( $x )->length, $hp_a ? $hp_a->getAttribute( 'href' ) : '', $hp_a ? $hp_a->getAttribute( 'target' ) : '', $hp_a ? $hp_a->getAttribute( 'rel' ) : '', $hp_a ? trim( $x->query( 'preceding-sibling::a[1]', $hp_a )->item( 0 )?->getAttribute( 'class' ) ?? '' ) : '' ) );
same( 'đối tác đầu trang: dòng chữ nhỏ, chưa có logo thì hiện tên, mũi tên ẩn khỏi trình đọc màn hình, báo mở thẻ mới', array( 'Trụ sở tại CHLB Đức', 'FBN Studio', 1, '(mở ở thẻ mới)' ), array( trim( q( $x, '//*[' . cls( 'header-partner-label' ) . ']' )->item( 0 )?->textContent ?? '' ), trim( q( $x, '//*[' . cls( 'header-partner-name' ) . ']' )->item( 0 )?->textContent ?? '' ), q( $x, '//a[' . cls( 'header-partner' ) . ']//svg[' . cls( 'header-partner-arrow' ) . ' and @aria-hidden="true"]' )->length, trim( q( $x, '//a[' . cls( 'header-partner' ) . ']/span[' . cls( 'sr-only' ) . ']' )->item( 0 )?->textContent ?? '' ) ) );
$hp_logo = render( 'front-page', false, 'vi', array( 'VG_FX_HP_LOGO' => '1' ) );
$hp_img  = q( $hp_logo, '//a[' . cls( 'header-partner' ) . ']//img[' . cls( 'header-partner-logo' ) . ']' );
same( 'đối tác đầu trang: chưa chọn logo riêng thì lấy logo của đối tác cùng tên, ảnh tải ngay (không lazy), sizes 96px, không còn chữ tên', array( 1, 'FBN Studio', 'eager', '96px', 0 ), array( $hp_img->length, $hp_img->item( 0 )?->getAttribute( 'alt' ), $hp_img->item( 0 )?->getAttribute( 'loading' ), $hp_img->item( 0 )?->getAttribute( 'sizes' ), q( $hp_logo, '//*[' . cls( 'header-partner-name' ) . ']' )->length ) );
$hp_de = render( 'front-page', false, 'de', array( 'VG_FX_HP_LOGO' => '1' ) );
same( 'đối tác đầu trang tiếng Đức: dòng chữ dịch, vẫn lấy logo của đối tác cùng tên ở bản gốc', array( 1, 'FBN Studio' ), array( q( $hp_de, '//a[' . cls( 'header-partner' ) . ']//img[' . cls( 'header-partner-logo' ) . ']' )->length, q( $hp_de, '//img[' . cls( 'header-partner-logo' ) . ']' )->item( 0 )?->getAttribute( 'alt' ) ) );
same( 'đối tác đầu trang: chọn Ẩn thì không hiện', 0, $hp( render( 'front-page', false, 'vi', array( 'VG_FX_HP_HIDE' => '1' ) ) )->length );
same( 'đối tác đầu trang: địa chỉ không phải http/https (javascript:) thì không hiện', 0, $hp( render( 'front-page', false, 'vi', array( 'VG_FX_HP_URL' => 'javascript:alert(1)' ) ) )->length );
$hp_own = render( 'front-page', false, 'vi', array( 'VG_FX_HP_URL' => 'https://example.org/a', 'VG_FX_HP_NAME' => 'Đơn vị khác', 'VG_FX_HP_LABEL' => 'Đối tác <b>mới</b>' ) );
same( 'đối tác đầu trang: dùng địa chỉ, tên, dòng chữ đã nhập (chữ được thoát HTML), tên khác thì không lấy logo FBN', array( 'https://example.org/a', 'Đơn vị khác', 'Đối tác <b>mới</b>', 0 ), array( $hp( $hp_own )->item( 0 )?->getAttribute( 'href' ), trim( q( $hp_own, '//*[' . cls( 'header-partner-name' ) . ']' )->item( 0 )?->textContent ?? '' ), trim( q( $hp_own, '//*[' . cls( 'header-partner-label' ) . ']' )->item( 0 )?->textContent ?? '' ), q( $hp_own, '//*[' . cls( 'header-partner-label' ) . ']/b' )->length ) );
check( 'đối tác đầu trang: điện thoại chỉ hiện logo (ẩn dòng chữ dưới 701 px, ẩn hẳn dưới 360 px), có vạch ngăn từ 701 px', 1 === preg_match( '/\.header-partner \{\s*display: none;.*@media \(min-width: 360px\) \{\s*display: flex;.*@include up\(\$bp-md\) \{[^}]*border-left: 1px solid var\(--c-line\);/s', (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/components/_header.scss' ) ) && 1 === preg_match( '/\.header-partner-label \{\s*display: none;.*?@include up\(\$bp-md\) \{\s*display: block;/s', (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/components/_header.scss' ) ) );

$hp_css = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/components/_header.scss' );
check( 'đối tác đầu trang: cao bằng khối chữ VGARCO ở mọi khổ, logo nằm đáy ngang dòng TƯ VẤN XÂY DỰNG, dòng chữ nhỏ sát ngay trên logo', str_contains( $hp_css, 'justify-content: flex-end;' ) && 1 === preg_match( '/\.header-partner-label \{\s*display: none;\s*margin-bottom: 0\.125rem;/', $hp_css ) && 5 === preg_match_all( '/height: calc\(\d[\d.]*rem \+ 0\.\d+rem \+ 0\.\d+rem \* 1\.3\);/', $hp_css ) );

$de = render( 'front-page', false, 'de' );
common_checks( $de, 'trang chủ tiếng Đức' );
same( 'trang chủ tiếng Đức: hộp thoại tìm kiếm gửi lang=de', 'de', q( $de, '//dialog[@id="search-dialog"]' )->item( 0 )->getAttribute( 'data-lang' ) );
check( 'trang chủ tiếng Đức: vẫn đủ nội dung (chuỗi chưa dịch giữ tiếng Việt)', 1 === q( $de, '//h1' )->length && q( $de, '//h1' )->item( 0 )->textContent !== '' );

$e = render( 'front-page', true );
common_checks( $e, 'trang chủ rỗng' );
same( 'rỗng: không có khung ảnh hero (UC-01 3c)', 0, q( $e, '//*[' . cls( 'hero-frame' ) . ']' )->length );
same( 'rỗng: ẩn khối dự án tiêu biểu', 0, q( $e, '//*[' . cls( 'projects-section' ) . ']' )->length );
same( 'rỗng: ẩn khối chuyên môn', 0, q( $e, '//*[' . cls( 'home-services' ) . ']' )->length );
same( 'rỗng: ẩn khối đối tác', 0, q( $e, '//*[' . cls( 'partners-strip' ) . ']' )->length );
same( 'rỗng: ẩn khối tin tức (UC-01 8a)', 0, q( $e, '//*[' . cls( 'home-news' ) . ']' )->length );
check( 'rỗng: các khối còn lại vẫn có (giới thiệu, dải chữ, CTA)', 1 === q( $e, '//*[' . cls( 'home-about' ) . ']' )->length && 1 === q( $e, '//*[' . cls( 'marquee' ) . ']' )->length && 1 === q( $e, '//*[' . cls( 'page-cta' ) . ']' )->length );
check( 'rỗng: chỉ số dùng mặc định trong mã (13+, 03, 06)', 3 === q( $e, '//*[' . cls( 'home-facts' ) . ']/p' )->length );

$c = render( 'archive-du_an' );
common_checks( $c, 'danh mục' );
same( 'danh mục: 19 thẻ dự án', 19, q( $c, '//*[' . cls( 'catalogue-grid' ) . ']/article' )->length );
same( 'danh mục: lưới không ở chế độ lọc', 0, q( $c, '//*[' . cls( 'catalogue-grid' ) . ' and ' . cls( 'is-filtered' ) . ']' )->length );
same( 'danh mục: tiêu đề "Tất cả dự án"', 'Tất cả dự án', trim( q( $c, '//h1' )->item( 0 )->textContent ) );
check( 'danh mục: số lượng "19 dự án"', 1 === q( $c, '//*[' . cls( 'project-head-meta' ) . ']//span[contains(., "19 dự án")]' )->length );
same( 'danh mục: dòng trạng thái "Đang hiển thị 19 dự án." (UC-04 bước 3), chỉ dành cho trình đọc màn hình', array( 'Đang hiển thị 19 dự án.', 1 ), array( trim( q( $c, '//p[' . cls( 'sr-only' ) . ' and @role="status"]' )->item( 0 )->textContent ), q( $c, '//p[' . cls( 'sr-only' ) . ' and @role="status"]' )->length ) );
same( 'danh mục: đường dẫn vị trí Trang chủ / Dự án', array( 'Trang chủ', 'Dự án' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $c, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) );
same( 'danh mục: mục cuối của đường dẫn có aria-current và không có liên kết', 1, q( $c, '//nav[' . cls( 'breadcrumb' ) . ']//li[@aria-current="page"][not(.//a)]' )->length );
same( 'danh mục: vòng tròn mũi tên ở mọi thẻ là trang trí, ẩn khỏi trình đọc màn hình', 19, q( $c, '//*[' . cls( 'circle-arrow' ) . ' and @aria-hidden="true"]' )->length );
same( 'danh mục: nhãn loại ảnh ở mọi thẻ', 19, q( $c, '//*[' . cls( 'catalogue-grid' ) . ']//*[' . cls( 'image-label' ) . ']' )->length );
same( 'danh mục: thẻ không có địa điểm và năm chỉ có một ô meta (không ô trống) — "Nhà Đại sứ"', 1, q( $c, '//article[.//h3[.="Nhà Đại sứ"]]//*[' . cls( 'project-meta' ) . ']/span' )->length );
$card_years = array_map( static fn( $a ) => preg_match( '/\b(19|20)\d{2}\b/', $a->textContent, $m ) ? (int) $m[0] : PHP_INT_MAX, iterator_to_array( q( $c, '//*[' . cls( 'catalogue-grid' ) . ']//article' ) ) );
$sorted     = $card_years;
sort( $sorted );
same( 'danh mục: xếp theo năm từ cũ đến mới (góp ý khách 14/12)', $sorted, $card_years );
$card_names = array_map( static fn( $h ) => trim( $h->textContent ), iterator_to_array( q( $c, '//*[' . cls( 'catalogue-grid' ) . ']//h3' ) ) );
check( 'danh mục: dự án không ghi năm (Nhà Đại sứ) đứng sau mọi dự án có năm', false !== array_search( 'Nhà Đại sứ', $card_names, true ) && array_search( 'Nhà Đại sứ', $card_names, true ) > max( array_keys( array_filter( $card_years, static fn( $y ) => PHP_INT_MAX !== $y ) ) ) );
same( 'danh mục: ảnh thẻ đầu là ảnh LCP (eager + fetchpriority=high), ảnh các thẻ sau lazy', array( 1, 18 ), array( q( $c, '//*[' . cls( 'catalogue-grid' ) . ']/article[1]//img[@loading="eager" and @fetchpriority="high"]' )->length, q( $c, '//*[' . cls( 'catalogue-grid' ) . ']/article[position() > 1]//img[@loading="lazy" and not(@fetchpriority)]' )->length ) );
same( 'danh mục: mọi thẻ liên kết tới trang dự án', 19,q( $c, '//*[' . cls( 'catalogue-grid' ) . ']//a[starts-with(@href, "/du-an/")]' )->length );
same( 'menu Dự án: mục đầu là "Tất cả dự án" trỏ tới danh mục, đang chọn khi ở danh mục', array( 'Tất cả dự án', 1 ), array( trim( q( $c, '(//*[' . cls( 'nav-panel' ) . ']//a[contains(@href, "/du-an")])[1]' )->item( 0 )->textContent ), q( $c, '//*[' . cls( 'nav-panel' ) . ']//a[.="Tất cả dự án" and @aria-current="page"]' )->length ) );
same( 'danh mục: trang thuộc module "projects" (data-vg-page)', 1, q( $c, '//body[@data-vg-page="projects"]' )->length );

same( 'câu chuyện: có đúng một khối', 1, q( $c, '//section[' . cls( 'project-story' ) . ']' )->length );
same( 'câu chuyện: nền đỏ khai báo on-dark (vòng tiêu điểm trắng)', 1, q( $c, '//section[' . cls( 'project-story' ) . ' and ' . cls( 'on-dark' ) . ']' )->length );
same( 'câu chuyện: tiêu đề h2 có ngắt dòng và cụm nhấn <em>', 1, q( $c, '//section[' . cls( 'project-story' ) . ']//h2[count(br)=1 and count(em)=1]' )->length );
same( 'câu chuyện: hai ảnh (phối cảnh và công trình)', 2, q( $c, '//img[' . cls( 'story-image' ) . ']' )->length );
same( 'câu chuyện: chỉ ảnh phối cảnh đang hiển thị', 1, q( $c, '//img[' . cls( 'story-image' ) . ' and ' . cls( 'is-active' ) . ']' )->length );
same( 'câu chuyện: ảnh còn lại ẩn khỏi trình đọc màn hình', 1, q( $c, '//img[' . cls( 'story-image' ) . ' and not(' . cls( 'is-active' ) . ') and @aria-hidden="true"]' )->length );
same( 'câu chuyện: hai nút chuyển, nút đầu đang nhấn', array( 'true', 'false' ), array_map( static fn( $b ) => $b->getAttribute( 'aria-pressed' ), iterator_to_array( q( $c, '//*[' . cls( 'story-switch' ) . ']/button' ) ) ) );
same( 'câu chuyện: nút chuyển mang nhãn chú thích (dịch được) trong data-caption', 2, q( $c, '//*[' . cls( 'story-switch' ) . ']/button[@data-caption != ""]' )->length );
same( 'câu chuyện: liên kết "Khám phá" trỏ tới trang dự án được chọn (Bảo tàng)', 1, q( $c, '//section[' . cls( 'project-story' ) . ']//a[' . cls( 'story-link' ) . ' and @href="/du-an/106/"]' )->length );
check( 'câu chuyện: dòng nhãn ghép "Câu chuyện một công trình / năm"', str_contains( q( $c, '//section[' . cls( 'project-story' ) . ']//p[' . cls( 'eyebrow' ) . ']' )->item( 0 )->textContent, 'Câu chuyện một công trình / 2019–2020' ) );

$bl     = render( 'archive-du_an', false, 'vi', array( 'VG_FX_BLANK' => '108' ) );
$bl_art = '//*[' . cls( 'catalogue-grid' ) . ']/article[.//a[@href="/du-an/108/"]]';
same( 'danh mục có dự án chưa có ảnh: vẫn đủ 19 thẻ', 19, q( $bl, '//*[' . cls( 'catalogue-grid' ) . ']/article' )->length );
same( 'danh mục có dự án chưa có ảnh: thẻ trống không có ảnh và không có nhãn loại ảnh', array( 0, 0 ), array( q( $bl, $bl_art . '//img' )->length, q( $bl, $bl_art . '//*[' . cls( 'image-label' ) . ']' )->length ) );
same( 'danh mục có dự án chưa có ảnh: thẻ trống vẫn có tiêu đề và vùng ảnh (giữ nhịp lưới)', array( 1, 1 ), array( q( $bl, $bl_art . '//h3' )->length, q( $bl, $bl_art . '//*[' . cls( 'project-photo' ) . ']' )->length ) );
same( 'danh mục có dự án chưa có ảnh: 18 thẻ còn lại giữ nhãn loại ảnh', 18, q( $bl, '//*[' . cls( 'catalogue-grid' ) . ']//*[' . cls( 'image-label' ) . ']' )->length );

$nb =render( 'archive-du_an', false, 'vi', array( 'VG_FX_NO_BUILT' => '1' ) );
same( 'câu chuyện thiếu ảnh công trình: một ảnh', 1, q( $nb, '//img[' . cls( 'story-image' ) . ']' )->length );
same( 'câu chuyện thiếu ảnh công trình: ẩn nút chuyển', 0, q( $nb, '//*[' . cls( 'story-switch' ) . ']' )->length );

$dr = render( 'archive-du_an', false, 'vi', array( 'VG_FX_STORY_DRAFT' => '1' ) );
same( 'câu chuyện: dự án chưa xuất bản thì ẩn cả khối', 0, q( $dr, '//section[' . cls( 'project-story' ) . ']' )->length );

$f = render( 'taxonomy-loai_cong_trinh', false, 'vi', array( 'VG_FX_TERM' => 'giao-duc' ) );
common_checks( $f, 'danh mục theo loại' );
same( 'theo loại: 7 thẻ (chỉ các dự án của loại đó)', 7, q( $f, '//*[' . cls( 'catalogue-grid' ) . ']/article' )->length );
same( 'theo loại: dòng trạng thái đếm đúng 7 dự án của loại đó', 'Đang hiển thị 7 dự án.', trim( q( $f, '//p[' . cls( 'sr-only' ) . ' and @role="status"]' )->item( 0 )->textContent ) );
same( 'theo loại: lưới ở chế độ lọc (đều, không có dòng danh sách)', 1, q( $f, '//*[' . cls( 'catalogue-grid' ) . ' and ' . cls( 'is-filtered' ) . ']' )->length );
same( 'theo loại: tiêu đề là tên loại', 'Giáo dục & đào tạo', trim( q( $f, '//h1' )->item( 0 )->textContent ) );
same( 'theo loại: số lượng có số 0 đứng đầu ("07 dự án")', 1, q( $f, '//*[' . cls( 'project-head-meta' ) . ']//span[contains(., "07 dự án")]' )->length );
same( 'theo loại: không có khối câu chuyện', 0, q( $f, '//section[' . cls( 'project-story' ) . ']' )->length );
same( 'theo loại: đường dẫn 3 cấp', array( 'Trang chủ', 'Dự án', 'Giáo dục & đào tạo' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $f, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) );
same( 'theo loại: cấp giữa của đường dẫn là liên kết về /du-an/', 1, q( $f, '//nav[' . cls( 'breadcrumb' ) . ']//a[@href="/du-an/"]' )->length );
same( 'theo loại: mọi thẻ đều thuộc loại giáo dục (dòng meta)', 7, q( $f, '//*[' . cls( 'catalogue-grid' ) . ']//*[' . cls( 'project-meta' ) . ']/span[contains(., "Giáo dục & đào tạo")]' )->length );

$z = render( 'taxonomy-loai_cong_trinh', false, 'vi', array( 'VG_FX_TERM' => 'y-te' ) );
common_checks( $z, 'loại rỗng' );
same( 'loại rỗng: không có dòng "Đang hiển thị" (đã có thông báo rỗng)', 0, q( $z, '//p[' . cls( 'sr-only' ) . ' and @role="status"]' )->length );
same( 'loại rỗng: không có lưới', 0, q( $z, '//*[' . cls( 'catalogue-grid' ) . ']' )->length );
same( 'loại rỗng: có thông báo', 1, q( $z, '//*[' . cls( 'catalogue-empty' ) . ']' )->length );
same( 'loại rỗng: liên kết "Xem tất cả dự án" về /du-an/', 1, q( $z, '//*[' . cls( 'catalogue-empty' ) . ']//a[@href="/du-an/"]' )->length );
same( 'loại rỗng: không hiện số lượng "0 dự án"', 0, q( $z, '//*[' . cls( 'project-head-meta' ) . ']//span' )->length );

$ce = render( 'archive-du_an', true );
common_checks( $ce, 'danh mục rỗng' );
same( 'danh mục rỗng: có thông báo, không có lưới', array( 1, 0 ), array( q( $ce, '//*[' . cls( 'catalogue-empty' ) . ']' )->length, q( $ce, '//*[' . cls( 'catalogue-grid' ) . ']' )->length ) );
same( 'danh mục rỗng: không có liên kết "Xem tất cả" (đang ở trang tất cả)', 0, q( $ce, '//*[' . cls( 'catalogue-empty' ) . ']//a' )->length );
same( 'danh mục rỗng: không có khối câu chuyện', 0, q( $ce, '//section[' . cls( 'project-story' ) . ']' )->length );

$d = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '106' ) );
common_checks( $d, 'chi tiết dự án' );
same( 'chi tiết: h1 là tên dự án', 'Bảo tàng Lịch sử Quân đội nhân dân Lào', trim( q( $d, '//h1' )->item( 0 )->textContent ) );
check( 'chi tiết: nhãn loại công trình là liên kết tới trang loại', 1 === q( $d, '//*[' . cls( 'project-detail-head' ) . ']//a[' . cls( 'eyebrow' ) . ' and starts-with(@href, "/du-an/loai/")]' )->length );
same( 'chi tiết: đường dẫn 3 cấp', array( 'Trang chủ', 'Dự án', 'Bảo tàng Lịch sử Quân đội nhân dân Lào' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) );
check( 'chi tiết: trang thuộc module "project" (data-vg-page)', 1 === q( $d, '//body[@data-vg-page="project"]' )->length );

$cover = q( $d, '//figure[' . cls( 'project-detail-cover' ) . ']/img' )->item( 0 );
check( 'ảnh bìa: là ảnh LCP — eager + fetchpriority=high', null !== $cover && 'eager' === $cover->getAttribute( 'loading' ) && 'high' === $cover->getAttribute( 'fetchpriority' ) );
check( 'ảnh bìa: alt nêu loại ảnh và tên dự án', null !== $cover && 'Ảnh công trình — Bảo tàng Lịch sử Quân đội nhân dân Lào' === $cover->getAttribute( 'alt' ) );
same( 'ảnh bìa: chú thích gồm loại ảnh và địa điểm', array( 'Ảnh công trình', 'Viêng Chăn, Lào' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//figure[' . cls( 'project-detail-cover' ) . ']/figcaption/span' ) ) ) );
check( 'vị trí: đọc được cho trình đọc màn hình, số hiển thị thì ẩn', str_contains( q( $d, '//p[' . cls( 'project-detail-index' ) . ']/span[' . cls( 'sr-only' ) . ']' )->item( 0 )->textContent, 'Dự án thứ 6 trong 19 dự án' ) && 2 === q( $d, '//p[' . cls( 'project-detail-index' ) . ']/*[@aria-hidden="true"]' )->length );
same( 'vị trí: "06" và "/ 19"', array( '06', '/ 19' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//p[' . cls( 'project-detail-index' ) . ']/*[@aria-hidden="true"]' ) ) ) );

same( 'thông tin: đúng các dòng có dữ liệu (không ô trống)', array( 'Địa điểm', 'Thời gian', 'Vai trò VGARCO' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//aside//dt' ) ) ) );
same( 'thông tin: mỗi tên có một giá trị, không rỗng', array( 'Viêng Chăn, Lào', '2019–2020', 'Tư vấn thiết kế cải tạo' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//aside//dd' ) ) ) );
check( 'mô tả: nội dung biên tập nằm trong .entry-content', 1 === q( $d, '//*[' . cls( 'project-detail-copy' ) . ']/div[' . cls( 'entry-content' ) . ']/p' )->length );
same( 'mô tả: h2 có ngắt dòng và cụm nhấn', 1, q( $d, '//*[' . cls( 'project-detail-copy' ) . ']/h2[count(br)=1 and count(em)=1]' )->length );
same( 'phạm vi tham gia: có khối khi có dữ liệu', 'Tư vấn thiết kế cải tạo', trim( q( $d, '//*[' . cls( 'project-scope' ) . ']/strong' )->item( 0 )->textContent ) );

$g = q( $d, '//section[' . cls( 'project-detail-gallery' ) . ']' );
same( 'thư viện: có đúng một khối', 1, $g->length );
$slides = q( $d, '//figure[@data-gallery-slide]' );
same( 'thư viện: 2 ảnh (ngoài ảnh bìa)', 2, $slides->length );
check( 'thư viện: chỉ ảnh đầu hiển thị, ảnh sau có hidden', 2 === $slides->length && ! $slides->item( 0 )->hasAttribute( 'hidden' ) && $slides->item( 1 )->hasAttribute( 'hidden' ) );
check( 'ảnh bìa và ảnh thư viện mang kích thước thật (--img-w/--img-h) để không bị phóng quá cỡ', (bool) preg_match( '/^--img-w:\d+px;--img-h:\d+px$/', (string) $cover?->getAttribute( 'style' ) ) && $slides->length === q( $d, '//figure[@data-gallery-slide]/img[starts-with(@style, "--img-w:")]' )->length );
same( 'thẻ dự án không mang kích thước thật (thẻ luôn lấp đầy khung 4:3)', 0, q( $c, '//*[' . cls( 'catalogue-grid' ) . ']//img[@style]' )->length );
same( 'thư viện: đúng một ảnh đang chọn', 1, q( $d, '//figure[' . cls( 'gallery-slide' ) . ' and ' . cls( 'is-active' ) . ']' )->length );
same( 'thư viện: ảnh lazy (ảnh cuối trang, không tranh băng thông với ảnh bìa)', 2, q( $d, '//figure[@data-gallery-slide]/img[@loading="lazy"]' )->length );
check( 'thư viện: alt là chú thích + tên dự án', 'Ảnh công trình — Bảo tàng Lịch sử Quân đội nhân dân Lào' === q( $d, '(//figure[@data-gallery-slide]/img)[1]' )->item( 0 )->getAttribute( 'alt' ) );
same( 'thư viện: mỗi ảnh mang địa chỉ ảnh lớn cho phóng to', 2, q( $d, '//figure[@data-gallery-slide and string-length(@data-full) > 0]' )->length );
same( 'thư viện: nút chuyển ẩn cho tới khi JS sẵn sàng (không có JS thì không có nút chết)', array( 1, 1 ), array( q( $d, '//*[@data-gallery-controls and @hidden]' )->length, q( $d, '//button[@data-gallery-open and @hidden]' )->length ) );
same( 'thư viện: 2 chấm tiến độ, chấm đầu đang nhấn', array( 'true', 'false' ), array_map( static fn( $b ) => $b->getAttribute( 'aria-pressed' ), iterator_to_array( q( $d, '//button[@data-gallery-dot]' ) ) ) );
same( 'thư viện: ảnh nhỏ là liên kết thật tới tệp ảnh (dùng được khi không có JS)', 2, q( $d, '//ul[' . cls( 'project-gallery-thumbs' ) . ']//a[starts-with(@href, "/img/")]' )->length );
check( 'thư viện: ảnh nhỏ đầu có aria-current, ảnh sau thì không', 1 === q( $d, '//a[@data-gallery-thumb and @aria-current="true"]' )->length && '0' === q( $d, '//a[@data-gallery-thumb and @aria-current="true"]' )->item( 0 )->getAttribute( 'data-gallery-thumb' ) );
same( 'thư viện: ảnh nhỏ có alt rỗng (nhãn nằm ở chữ bên cạnh, tránh đọc hai lần)', 2, q( $d, '//a[@data-gallery-thumb]/img[@alt=""]' )->length );
check( 'thư viện: khung trình chiếu focus được bằng bàn phím và có nhãn', 1 === q( $d, '//*[@data-gallery-stage and @tabindex="0" and @aria-label != ""]' )->length );
same( 'thư viện: có vùng thông báo cho trình đọc màn hình khi đổi ảnh', 1, q( $d, '//*[@data-gallery-status and @aria-live="polite"]' )->length );
check( 'thư viện: định dạng thông báo lấy từ thuộc tính (dịch được)', str_contains( q( $d, '//section[@data-gallery]' )->item( 0 )->getAttribute( 'data-status' ), '%1$d' ) );
check( 'thư viện: hộp xem ảnh lớn là <dialog> có nhãn; mọi nút trong đó có tên (đóng, trước, sau)', 1 === q( $d, '//dialog[@data-gallery-lightbox and @aria-label != ""]' )->length && 3 === q( $d, '//dialog[@data-gallery-lightbox]//button[@aria-label != ""]' )->length && 0 === q( $d, '//dialog[@data-gallery-lightbox]//button[not(@aria-label) or @aria-label = ""]' )->length );
$toggle = q( $d, '//*[@data-gallery-stage]/button[@data-gallery-toggle]' );
same( 'thư viện: có đúng một nút tạm dừng tự chạy trong khung trình chiếu (WCAG 2.2.2)', 1, $toggle->length );
check( 'thư viện: nút tạm dừng ẩn tới khi JS sẵn sàng, aria-pressed=false, type=button', 1 === $toggle->length && $toggle->item( 0 )->hasAttribute( 'hidden' ) && 'false' === $toggle->item( 0 )->getAttribute( 'aria-pressed' ) && 'button' === $toggle->item( 0 )->getAttribute( 'type' ) );
check( 'thư viện: nút tạm dừng có nhãn cho cả hai trạng thái (dịch được) và hai biểu tượng dừng/chạy', 1 === $toggle->length && '' !== $toggle->item( 0 )->getAttribute( 'data-label-pause' ) && '' !== $toggle->item( 0 )->getAttribute( 'data-label-play' ) && $toggle->item( 0 )->getAttribute( 'data-label-pause' ) === $toggle->item( 0 )->getAttribute( 'aria-label' ) && 1 === q( $d, '//button[@data-gallery-toggle]//svg[' . cls( 'icon-pause' ) . ']' )->length && 1 === q( $d, '//button[@data-gallery-toggle]//svg[' . cls( 'icon-play' ) . ']' )->length );
check( 'thư viện: máy chủ không tự đặt thuộc tính chạy (chạy hay không do JS quyết theo giảm chuyển động, rê chuột, tiêu điểm)', 0 === q( $d, '//*[@data-autoplay or @data-interval]' )->length );

$n = q( $d, '//section[' . cls( 'project-detail-next' ) . ']' );
same( 'dự án tiếp theo: có khối, nền tối khai báo on-dark', 1, q( $d, '//section[' . cls( 'project-detail-next' ) . ' and ' . cls( 'on-dark' ) . ']' )->length );
check( 'dự án tiếp theo: dự án kế trong danh mục (Biệt thự Niedernhausen)', 1 === q( $d, '//a[' . cls( 'project-next-link' ) . ' and @href="/du-an/107/"]' )->length );
same( 'dự án tiếp theo: dòng meta gồm loại và địa điểm', array( 'Nhà ở & công trình dân dụng', 'Niedernhausen, CHLB Đức' ), array_map( static fn( $x ) => trim( $x->textContent ), iterator_to_array( q( $d, '//*[' . cls( 'project-next-meta' ) . ']/span' ) ) ) );

$last = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '119' ) );
check( 'dự án cuối: "tiếp theo" quay về dự án đầu tiên', 1 === q( $last, '//a[' . cls( 'project-next-link' ) . ' and @href="/du-an/101/"]' )->length );
check( 'dự án cuối: vị trí 19 / 19', str_contains( q( $last, '//p[' . cls( 'project-detail-index' ) . ']/span[' . cls( 'sr-only' ) . ']' )->item( 0 )->textContent, 'Dự án thứ 19 trong 19 dự án' ) );

$t = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '104' ) );
common_checks( $t, 'chi tiết không thư viện' );
same( 'không thư viện: ẩn cả khối (UC-05 4a)', 0, q( $t, '//section[' . cls( 'project-detail-gallery' ) . ']' )->length );
same( 'công bố chủ đầu tư: hiện đủ 5 dòng thông tin', array( 'Địa điểm', 'Thời gian', 'Chủ đầu tư', 'Đối tác', 'Vai trò VGARCO' ), array_map( static fn( $x ) => trim( $x->textContent ), iterator_to_array( q( $t, '//aside//dt' ) ) ) );
$np = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '104', 'VG_FX_HIDE_PARTIES' => '1' ) );
same( 'chưa công bố chủ đầu tư: ẩn Chủ đầu tư và Đối tác (mục 3.2 #8)', array( 'Địa điểm', 'Thời gian', 'Vai trò VGARCO' ), array_map( static fn( $x ) => trim( $x->textContent ), iterator_to_array( q( $np, '//aside//dt' ) ) ) );
check( 'chưa công bố chủ đầu tư: tên đơn vị không lọt vào HTML ở bất kỳ chỗ nào', ! str_contains( (string) file_get_contents( ROOT . '/tests/out/single-du_an-104.html' ), 'Quản lý bay Miền Bắc' ) );

$b = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '109' ) );
common_checks( $b, 'chi tiết thiếu thông tin' );
same( 'thiếu thông tin: không có cột thông tin dự án', 0, q( $b, '//aside' )->length );
same( 'thiếu thông tin: không có khối phạm vi tham gia', 0, q( $b, '//*[' . cls( 'project-scope' ) . ']' )->length );
same( 'thiếu thông tin: vẫn có phần mô tả', 1, q( $b, '//*[' . cls( 'project-detail-copy' ) . ']/div[' . cls( 'entry-content' ) . ']' )->length );
same( 'thiếu thông tin: ảnh bìa không có địa điểm thì chú thích dùng tên loại công trình', 'Văn hóa & di tích', trim( q( $b, '//figure[' . cls( 'project-detail-cover' ) . ']/figcaption/span[2]' )->item( 0 )->textContent ) );

$one = render( 'single-du_an', false, 'vi', array( 'VG_FX_ID' => '111' ) );
common_checks( $one, 'chi tiết một ảnh' );
same( 'một ảnh: đúng 1 ảnh trong thư viện', 1, q( $one, '//figure[@data-gallery-slide]' )->length );
same( 'một ảnh: không có nút trước/sau, chấm, số đếm, ảnh nhỏ', array( 0, 0, 0, 0 ), array( q( $one, '//*[@data-gallery-controls]' )->length, q( $one, '//button[@data-gallery-dot]' )->length, q( $one, '//*[' . cls( 'gallery-head-meta' ) . ']' )->length, q( $one, '//ul[' . cls( 'project-gallery-thumbs' ) . ']' )->length ) );
same( 'một ảnh: không có nút tạm dừng (không có gì để chạy)', 0, q( $one, '//*[@data-gallery-toggle]' )->length );
same( 'một ảnh: vẫn có nút phóng to và hộp xem ảnh lớn', array( 1, 1 ), array( q( $one, '//button[@data-gallery-open]' )->length, q( $one, '//dialog[@data-gallery-lightbox]' )->length ) );
same( 'một ảnh: hộp xem ảnh lớn không có nút trước/sau', 0, q( $one, '//dialog//button[@data-lightbox-prev or @data-lightbox-next]' )->length );
same( 'một ảnh: chú thích không có số thứ tự "01"', 0, q( $one, '//*[' . cls( 'gallery-caption-index' ) . ']' )->length );

$a = render( 'templates/about', false, 'vi', array( 'VG_FX_ID' => '501' ) );
common_checks( $a, 'về công ty' );
check( 'về công ty: trang thuộc module "about" (data-vg-page)', 1 === q( $a, '//body[@data-vg-page="about"]' )->length );
same( 'về công ty: đường dẫn Trang chủ / Về công ty', array( 'Trang chủ', 'Về công ty' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $a, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) );
same( 'về công ty: h1 có ngắt dòng và cụm nhấn', 1, q( $a, '//h1[count(br)=1 and count(em)=1]' )->length );
same( 'về công ty: nhãn đầu trang mặc định', 'Về công ty / Est. 2013', trim( q( $a, '//*[' . cls( 'about-masthead' ) . ']/p[' . cls( 'eyebrow' ) . ']' )->item( 0 )->textContent ) );
check( 'về công ty: nút cuộn xuống có tên và trỏ tới "Chúng tôi là ai"', 1 === q( $a, '//a[' . cls( 'about-scroll' ) . ' and @href="#cau-chuyen-cong-ty" and @aria-label != ""]' )->length && 1 === q( $a, '//section[@id="cau-chuyen-cong-ty"]' )->length );
same( 'về công ty: chưa chọn ảnh bìa thì ẩn khối ảnh bìa', 0, q( $a, '//figure[' . cls( 'about-cover' ) . ']' )->length );
$story_text = q( $a, '//section[' . cls( 'about-story' ) . ']' )->item( 0 )->textContent;
check( 'về công ty: nêu đúng ngày thành lập 19/08/2013 và tên cũ 3SEVEN, đổi tên 05/12/2023', str_contains( $story_text, '19/08/2013' ) && str_contains( $story_text, '3SEVEN' ) && str_contains( $story_text, '05/12/2023' ) );
same( 'về công ty: 4 chỉ số, số đầu là "13+"', array( 4, '13+' ), array( q( $a, '//section[' . cls( 'about-metrics' ) . ']/div' )->length, trim( q( $a, '//section[' . cls( 'about-metrics' ) . ']/div[1]/strong' )->item( 0 )->textContent ) ) );
same( 'về công ty: 4 mốc thời gian', 4, q( $a, '//ol[' . cls( 'timeline' ) . ']/li' )->length );
same( 'về công ty: mốc có ngày thật dùng thẻ <time datetime>', array( '2013-08-19', '2023-12-05' ), array_map( static fn( $n ) => $n->getAttribute( 'datetime' ), iterator_to_array( q( $a, '//ol[' . cls( 'timeline' ) . ']//time' ) ) ) );
same( 'về công ty: mốc có địa điểm dùng <span> (không giả làm ngày)', 2, q( $a, '//ol[' . cls( 'timeline' ) . ']//span[' . cls( 'timeline-meta' ) . ']' )->length );
check( 'về công ty: khối hành trình có nhãn (aria-labelledby trỏ tới tiêu đề)', 1 === q( $a, '//section[' . cls( 'about-timeline' ) . ' and @aria-labelledby="timeline-title"]//h2[@id="timeline-title"]' )->length && 1 === q( $a, '//section[' . cls( 'about-timeline' ) . ' and ' . cls( 'on-dark' ) . ']' )->length );
same( 'về công ty: 3 nguyên tắc, số thứ tự ẩn khỏi trình đọc màn hình', array( 3, 3 ), array( q( $a, '//div[' . cls( 'approach-list' ) . ']/article' )->length, q( $a, '//div[' . cls( 'approach-list' ) . ']/article/span[@aria-hidden="true"]' )->length ) );
same( 'về công ty: 3 quốc gia', array( 'Việt Nam', 'Lào', 'CHLB Đức' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $a, '//ul[' . cls( 'reach-countries' ) . ']/li' ) ) ) );
same( 'về công ty: chưa nhập thì ẩn khối "Sự ghi nhận" (UC-02 2c)', 0, q( $a, '//section[' . cls( 'recognition' ) . ']' )->length );
same( 'về công ty: không ảnh nào trên trang khi chưa chọn ảnh', 0, q( $a, '//main//img' )->length );

$f2 = render( 'templates/about', false, 'vi', array( 'VG_FX_ID' => '501', 'VG_FX_PAGE_FULL' => '1' ) );
common_checks( $f2, 'về công ty đủ ảnh' );
$cover2 = q( $f2, '//figure[' . cls( 'about-cover' ) . ']/img' )->item( 0 );
check( 'ảnh bìa: là ảnh LCP — eager + fetchpriority=high', null !== $cover2 && 'eager' === $cover2->getAttribute( 'loading' ) && 'high' === $cover2->getAttribute( 'fetchpriority' ) );
check( 'ảnh bìa: alt là tên công trình', null !== $cover2 && 'Trường THCS chất lượng cao Bắc Từ Liêm' === $cover2->getAttribute( 'alt' ) );
same( 'ảnh bìa: năm ở góc "2013" và nhãn "Năm khởi đầu"', array( '2013', 'Năm khởi đầu' ), array( trim( q( $f2, '//*[' . cls( 'cover-year' ) . ']/strong' )->item( 0 )->textContent ), trim( q( $f2, '//*[' . cls( 'cover-year' ) . ']/span' )->item( 0 )->textContent ) ) );
same( 'ảnh bìa: chú thích 2 phần', 2, q( $f2, '//figure[' . cls( 'about-cover' ) . ']/figcaption/span' )->length );
same( 'cách làm việc: ảnh lazy có alt = chú thích', array( 'lazy', 'Niedernhausen, Đức / Phối cảnh thiết kế' ), array( q( $f2, '//section[' . cls( 'about-approach' ) . ']//img' )->item( 0 )->getAttribute( 'loading' ), q( $f2, '//section[' . cls( 'about-approach' ) . ']//img' )->item( 0 )->getAttribute( 'alt' ) ) );
same( 'ghi nhận: có khối, tiêu đề nhiều dòng', 1, q( $f2, '//section[@id="ghi-nhan"]//h2[count(br)=1]' )->length );
check( 'ghi nhận: nút "Xem tư liệu ghi nhận" dẫn tới bài viết đã chọn (UC-02 2b)', 1 === q( $f2, '//section[@id="ghi-nhan"]//a[' . cls( 'text-link' ) . ' and @href="/tin-tuc/301/"]' )->length );
check( 'ghi nhận: ảnh tư liệu có mô tả', str_contains( q( $f2, '//section[@id="ghi-nhan"]//img' )->item( 0 )->getAttribute( 'alt' ), 'Bằng khen' ) );
check( 'ghi nhận: khối gắn nhãn bằng tiêu đề của nó', 1 === q( $f2, '//section[@id="ghi-nhan" and @aria-labelledby="recognition-title"]//h2[@id="recognition-title"]' )->length );

$f3 = render( 'templates/about', false, 'vi', array( 'VG_FX_ID' => '501', 'VG_FX_PAGE_FULL' => '1', 'VG_FX_NO_AWARD_POST' => '1' ) );
same( 'ghi nhận: không chọn bài viết thì ẩn nút nhưng giữ khối', array( 1, 0 ), array( q( $f3, '//section[@id="ghi-nhan"]' )->length, q( $f3, '//section[@id="ghi-nhan"]//a' )->length ) );

$o = render( 'templates/about', false, 'vi', array( 'VG_FX_ID' => '501', 'VG_FX_PAGE_OVERRIDE' => '1' ) );
check( 'ghi đè: tiêu đề do biên tập viên nhập thắng bản mặc định, giữ cụm nhấn', str_contains( trim( q( $o, '//h1' )->item( 0 )->textContent ), 'Tiêu đề do biên tập viên nhập.' ) && 1 === q( $o, '//h1/em' )->length );
same( 'ghi đè: dòng lặp trống hoàn toàn bị bỏ — chỉ còn 1 mốc (không lẫn 4 mốc mặc định)', 1, q( $o, '//ol[' . cls( 'timeline' ) . ']/li' )->length );
same( 'ghi đè: danh sách quốc gia bỏ dòng trống và dòng chỉ có khoảng trắng', array( 'Việt Nam', 'Lào', 'Đức', 'Áo' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $o, '//ul[' . cls( 'reach-countries' ) . ']/li' ) ) ) );
same( 'an toàn: <img onerror> trong tiêu đề bị loại', 0, q( $o, '//img[@onerror]' )->length );
same( 'an toàn: <script> trong ô chữ bị thoát, không thành thẻ script trong trang', 0, q( $o, '//main//script' )->length );
check( 'an toàn: chữ "<b>đậm</b>" trong ô chữ hiển thị nguyên văn, không thành thẻ', 0 === q( $o, '//main//b' )->length && str_contains( q( $o, '//*[' . cls( 'masthead-bottom' ) . ']/p[1]' )->item( 0 )->textContent, '<b>đậm</b>' ) );

$l = render( 'templates/leadership', false, 'vi', array( 'VG_FX_ID' => '502' ) );
common_checks( $l, 'ban lãnh đạo' );
same( 'lãnh đạo: h1 chỉ dành cho trình đọc màn hình ("Ban lãnh đạo")', array( 'Ban lãnh đạo', 1 ), array( trim( q( $l, '//h1' )->item( 0 )->textContent ), q( $l, '//h1[' . cls( 'sr-only' ) . ']' )->length ) );
same( 'lãnh đạo: một thành viên mặc định là người đứng đầu, tên ở h2, chưa có hàng dưới', array( 1, 'Vũ Duy Hùng', 0 ), array( q( $l, '//article[' . cls( 'leader-head' ) . ']' )->length, trim( q( $l, '//article[' . cls( 'leader-head' ) . ']//h2' )->item( 0 )->textContent ), q( $l, '//div[' . cls( 'leader-tree' ) . ']' )->length ) );
same( 'lãnh đạo: chưa có ảnh thì hiện chữ cái đầu "VH", ẩn khỏi trình đọc màn hình', array( 'VH', 'true' ), array( substr( trim( q( $l, '//div[' . cls( 'leader-monogram' ) . ']' )->item( 0 )->textContent ), 0, 2 ), q( $l, '//div[' . cls( 'leader-monogram' ) . ']' )->item( 0 )->getAttribute( 'aria-hidden' ) ) );
check( 'lãnh đạo: đơn vị lấy từ Cấu hình (tên công ty)', 'Công ty TNHH Tư vấn Xây dựng VGARCO' === trim( q( $l, '//p[' . cls( 'leadership-company' ) . ']' )->item( 0 )->textContent ) );
same( 'lãnh đạo: có vai trò và trọng tâm điều hành', array( 1, 1 ), array( q( $l, '//p[' . cls( 'leadership-note' ) . ']' )->length, q( $l, '//div[' . cls( 'leader-statement' ) . ']' )->length ) );
same( 'lãnh đạo: 4 nguyên tắc đánh số 01–04, số ẩn khỏi trình đọc màn hình', array( '01', '02', '03', '04' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $l, '//div[' . cls( 'leadership-principle-grid' ) . ']/article/span[@aria-hidden="true"]' ) ) ) );

$lo = render( 'templates/leadership', false, 'vi', array( 'VG_FX_ID' => '502', 'VG_FX_PAGE_OVERRIDE' => '1', 'VG_FX_PAGE_FULL' => '1' ) );
common_checks( $lo, 'ban lãnh đạo nhiều thành viên' );
same( 'lãnh đạo: nhiều thành viên đúng thứ tự đã nhập (UC-02 4a): người đầu ở h2 trên cùng, người sau ở h3 hàng dưới', array( 'Nguyễn Văn An', 'Trần Thị <b>Bình</b>' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $lo, '//article[' . cls( 'leader-head' ) . ']//h2 | //div[' . cls( 'leader-tree' ) . ']/article[' . cls( 'leader-node' ) . ']//h3' ) ) ) );
same( 'lãnh đạo: hàng dưới biết số người để dàn cột và vẽ đường nối; đường nối ẩn khỏi trình đọc màn hình', array( '1', 3 ), array( q( $lo, '//div[' . cls( 'leader-tree' ) . ']' )->item( 0 )->getAttribute( 'data-count' ), q( $lo, '//div[' . cls( 'leader-tree' ) . ']/span[@aria-hidden="true"]' )->length ) );
same( 'lãnh đạo: có ảnh thì dùng ảnh (lazy, alt là chức danh + tên), không có chữ cái đầu', array( 1, 1, 'lazy' ), array( q( $lo, '//figure[' . cls( 'leader-photo' ) . ']/img' )->length, q( $lo, '//div[' . cls( 'leader-monogram' ) . ']' )->length, q( $lo, '//figure[' . cls( 'leader-photo' ) . ']/img' )->item( 0 )->getAttribute( 'loading' ) ) );
same( 'lãnh đạo: đơn vị nhập riêng thắng tên công ty', 'Đơn vị khác', trim( q( $lo, '(//p[' . cls( 'leadership-company' ) . '])[2]' )->item( 0 )->textContent ) );
same( 'lãnh đạo: thành viên không có vai trò/trọng tâm thì ẩn khối đó (không ô trống)', array( 1, 1 ), array( q( $lo, '//article[' . cls( 'leader-card' ) . ']//p[' . cls( 'leadership-note' ) . ']' )->length, q( $lo, '//article[' . cls( 'leader-card' ) . ']//div[' . cls( 'leader-statement' ) . ']' )->length ) );
same( 'an toàn: <b> trong họ tên hiển thị nguyên văn, không thành thẻ', 0, q( $lo, '//main//b' )->length );
same( 'lãnh đạo: nhập một nguyên tắc thì chỉ hiện một', 1, q( $lo, '//div[' . cls( 'leadership-principle-grid' ) . ']/article' )->length );
same( 'lãnh đạo: lưới nguyên tắc biết số mục để dàn đều (3 mục thành 3 cột)', '1', q( $lo, '//div[' . cls( 'leadership-principle-grid' ) . ']' )->item( 0 )->getAttribute( 'data-count' ) );
check( 'SCSS: Hành trình và Nguyên tắc có 3 mục thì 3 cột ở màn rộng; năm dài thì xếp chồng ở điện thoại', str_contains( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/pages/_about.scss' ), "&[data-count=\"3\"] {\n      grid-template-columns: repeat(3, minmax(0, 1fr));" ) && str_contains( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/pages/_about.scss' ), '&.has-long li {' ) && str_contains( (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/pages/_leadership.scss' ), "&[data-count=\"3\"] {\n      grid-template-columns: repeat(3, minmax(0, 1fr));" ) );

$d2 = render( 'templates/departments', false, 'vi', array( 'VG_FX_ID' => '503' ) );
common_checks( $d2, 'phòng ban' );
same( 'phòng ban: h1 có ngắt dòng và cụm nhấn', 1, q( $d2, '//h1[count(br)=1 and count(em)=1]' )->length );
same( 'phòng ban: 4 nhãn (UC-02)', array( 'Thiết kế', 'Kỹ thuật', 'Chi phí', 'Triển khai' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d2, '//ul[' . cls( 'department-tags' ) . ']/li' ) ) ) );
same( 'phòng ban: 6 bộ môn đánh số 01–06', array( 6, '01', '06' ), array( q( $d2, '//div[' . cls( 'discipline-matrix' ) . ']/article' )->length, trim( q( $d2, '(//div[' . cls( 'discipline-matrix' ) . ']/article/span)[1]' )->item( 0 )->textContent ), trim( q( $d2, '(//div[' . cls( 'discipline-matrix' ) . ']/article/span)[6]' )->item( 0 )->textContent ) ) );
check( 'phòng ban: trang thuộc module "departments" (data-vg-page)', 1 === q( $d2, '//body[@data-vg-page="departments"]' )->length );

$d3 = render( 'templates/departments', false, 'vi', array( 'VG_FX_ID' => '503', 'VG_FX_PAGE_OVERRIDE' => '1' ) );
same( 'phòng ban: bản nhập thắng — nhãn bỏ dòng trống và khoảng trắng', array( 'Thiết kế', 'Kỹ thuật' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d3, '//ul[' . cls( 'department-tags' ) . ']/li' ) ) ) );
same( 'phòng ban: dòng bộ môn trống hoàn toàn bị bỏ, số thứ tự liền nhau', array( 'Bộ môn A', '01', 'Bộ môn B', '02' ), array( trim( q( $d3, '(//div[' . cls( 'discipline-matrix' ) . ']/article/h3)[1]' )->item( 0 )->textContent ), trim( q( $d3, '(//div[' . cls( 'discipline-matrix' ) . ']/article/span)[1]' )->item( 0 )->textContent ), trim( q( $d3, '(//div[' . cls( 'discipline-matrix' ) . ']/article/h3)[2]' )->item( 0 )->textContent ), trim( q( $d3, '(//div[' . cls( 'discipline-matrix' ) . ']/article/span)[2]' )->item( 0 )->textContent ) ) );

$s = render( 'templates/services', false, 'vi', array( 'VG_FX_ID' => '504' ) );
common_checks( $s, 'lĩnh vực' );
check( 'lĩnh vực: trang thuộc module "services" (data-vg-page)', 1 === q( $s, '//body[@data-vg-page="services"]' )->length );
same( 'lĩnh vực: 6 nhóm đúng thứ tự, mỗi nhóm có neo (UC-03)', array( 'thiet-ke-kien-truc', 'thiet-ke-ket-cau', 'ha-tang-canh-quan-co-dien', 'lap-du-an-quan-ly-du-an', 'giam-sat-thi-cong', 'tham-tra-khao-sat' ), array_map( static fn( $n ) => $n->getAttribute( 'id' ), iterator_to_array( q( $s, '//details[' . cls( 'service-item' ) . ']' ) ) ) );
same( 'lĩnh vực: chỉ nhóm đầu mở sẵn', array( 1, 'thiet-ke-kien-truc' ), array( q( $s, '//details[@open]' )->length, q( $s, '//details[@open]' )->item( 0 )->getAttribute( 'id' ) ) );
same( 'lĩnh vực: mọi nhóm có mô tả', 6, q( $s, '//details[' . cls( 'service-item' ) . ']/div[' . cls( 'service-body' ) . ']/p' )->length );
same( 'lĩnh vực: số thứ tự ở tiêu đề nhóm ẩn khỏi trình đọc màn hình', 6, q( $s, '//summary/span[' . cls( 'num' ) . ' and @aria-hidden="true"]' )->length );
$fig = q( $s, '//figure[' . cls( 'service-image' ) . ']' );
same( 'lĩnh vực: khung ảnh hiển thị sẵn dự án tham khảo của nhóm đầu, ghi rõ là ảnh tham khảo', array( 1, 'Phối cảnh thiết kế — Biệt thự tại Niedernhausen', 'Hình ảnh dự án tham khảo' ), array( $fig->length, q( $s, '//figure[' . cls( 'service-image' ) . ']/img' )->item( 0 )->getAttribute( 'alt' ), trim( q( $s, '//figure[' . cls( 'service-image' ) . ']//small' )->item( 0 )->textContent ) ) );
check( 'lĩnh vực: nhóm có dự án tham khảo mang địa chỉ ảnh, tên và số thứ tự cho JS', 6 === q( $s, '//details[@data-image and @data-alt and @data-ref and @data-number]' )->length );
check( 'lĩnh vực: liên kết từ trang chủ (#neo) trỏ tới đúng nhóm có mặt trên trang', 3 === count( array_filter( array( 'thiet-ke-kien-truc', 'lap-du-an-quan-ly-du-an', 'giam-sat-thi-cong' ), static fn( $a ) => 1 === q( $x, '//section[' . cls( 'service-preview-list' ) . ' or ' . cls( 'home-services' ) . ']//a[substring(@href, string-length(@href) - string-length("#' . $a . '") + 1) = "#' . $a . '"]' )->length ) ) );

same( 'lĩnh vực: khung ảnh theo đúng tỷ lệ ảnh (hiện trọn ảnh), mỗi nhóm mang tỷ lệ cho JS', array( '--ratio:1.8', 6 ), array( q( $s, '//figure[' . cls( 'service-image' ) . ']' )->item( 0 )->getAttribute( 'style' ), q( $s, '//details[@data-ratio="1.8"]' )->length ) );
$si  = render( 'templates/services', false, 'vi', array( 'VG_FX_ID' => '504', 'VG_FX_SERVICE_IMG' => '1' ) );
$att = static fn( string $anchor, string $name ): string => (string) q( $si, '//details[@id="' . $anchor . '"]' )->item( 0 )?->getAttribute( $name );
check( 'lĩnh vực: ô Ảnh minh họa thay ảnh của dự án tham khảo, chú thích lấy tên dự án chứa ảnh', '' !== $att( 'thiet-ke-ket-cau', 'data-image' ) && $att( 'thiet-ke-ket-cau', 'data-image' ) === $att( 'ha-tang-canh-quan-co-dien', 'data-image' ) && $att( 'thiet-ke-ket-cau', 'data-ref' ) === $att( 'ha-tang-canh-quan-co-dien', 'data-ref' ) && $att( 'thiet-ke-ket-cau', 'data-ref' ) !== $att( 'thiet-ke-ket-cau', 'id' ) );
check( 'lĩnh vực: nhóm không chọn Ảnh minh họa giữ ảnh dự án tham khảo', $att( 'thiet-ke-kien-truc', 'data-image' ) !== $att( 'thiet-ke-ket-cau', 'data-image' ) );

$sn = render( 'templates/services', false, 'vi', array( 'VG_FX_ID' => '504', 'VG_FX_NO_REF' => '1' ) );
same( 'lĩnh vực: không nhóm nào có dự án tham khảo thì ẩn khung ảnh, danh sách vẫn đủ', array( 0, 6 ), array( q( $sn, '//figure[' . cls( 'service-image' ) . ']' )->length, q( $sn, '//details[' . cls( 'service-item' ) . ']' )->length ) );
$se = render( 'templates/services', true, 'vi', array( 'VG_FX_ID' => '504' ) );
common_checks( $se, 'lĩnh vực rỗng' );
same( 'lĩnh vực: chưa có nhóm nào thì báo đang cập nhật, không có danh sách', array( 0, 1 ), array( q( $se, '//details' )->length, q( $se, '//*[' . cls( 'services-empty' ) . ']' )->length ) );

$c2 = render( 'templates/contact', false, 'vi', array( 'VG_FX_ID' => '505' ) );
common_checks( $c2, 'liên hệ' );
check( 'liên hệ: trang thuộc module "contact" (data-vg-page)', 1 === q( $c2, '//body[@data-vg-page="contact"]' )->length );
same( 'liên hệ: h1 có 2 chỗ ngắt dòng và cụm nhấn', 1, q( $c2, '//h1[count(br)=2 and count(em)=1]' )->length );
check( 'liên hệ: số điện thoại bấm để gọi (tel:) khớp Cấu hình', 1 === q( $c2, '//a[' . cls( 'contact-phone' ) . ' and @href="tel:+84988961666" and normalize-space(.)="0988 961 666"]' )->length );
check( 'liên hệ: email là liên kết mailto: khớp Cấu hình', 1 === q( $c2, '//a[' . cls( 'contact-email' ) . ' and @href="mailto:vgarco.cc@gmail.com"]' )->length );
same( 'liên hệ: Zalo và Facebook chưa có địa chỉ thì hiện "Đang cập nhật", không phải liên kết (yêu cầu 29)', array( 2, 0, array( 'Đang cập nhật', 'Đang cập nhật' ) ), array( q( $c2, '//span[' . cls( 'contact-channel' ) . ' and ' . cls( 'is-pending' ) . ']' )->length, q( $c2, '//span[' . cls( 'contact-channel' ) . ']//a' )->length, array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $c2, '//span[' . cls( 'is-pending' ) . ']//small' ) ) ) ) );
$form = q( $c2, '//form[@id="contact-form"]' );
same( 'liên hệ: biểu mẫu KHÔNG gửi về máy chủ — action là mailto:, không có địa chỉ http(s)', array( 1, true ), array( $form->length, str_starts_with( $form->item( 0 )->getAttribute( 'action' ), 'mailto:' ) ) );
same( 'liên hệ: 3 ô bắt buộc (họ tên, email, nội dung) + đồng ý; số điện thoại không bắt buộc', array( 'name', 'email', 'message', 'consent' ), array_map( static fn( $n ) => $n->getAttribute( 'name' ), iterator_to_array( q( $c2, '//form[@id="contact-form"]//*[@required and @aria-required="true"]' ) ) ) );
check( 'liên hệ: ô đồng ý không tích sẵn', 0 === q( $c2, '//input[@name="consent" and @checked]' )->length );
$controls = iterator_to_array( q( $c2, '//form[@id="contact-form"]//*[(self::input or self::textarea) and @id and not(@readonly)]' ) );
check( 'liên hệ: 5 ô nhập, mỗi ô có nhãn (for/id hoặc bọc trong label)', 5 === count( $controls ) && 0 === count( array_filter( $controls, static fn( $n ) => 0 === q( $c2, '//label[@for="' . $n->getAttribute( 'id' ) . '"]' )->length && 0 === q( $c2, '//label//*[@id="' . $n->getAttribute( 'id' ) . '"]' )->length ) ) );
check( 'liên hệ: ô bắt buộc trỏ tới vùng báo lỗi có thật (aria-describedby)', 0 === count( array_filter( iterator_to_array( q( $c2, '//form[@id="contact-form"]//*[@required]' ) ), static fn( $n ) => 1 !== q( $c2, '//*[@id="' . $n->getAttribute( 'aria-describedby' ) . '"]' )->length ) ) );
check( 'liên hệ: nội dung giới hạn 1.500 ký tự (kiểm thử mailto UC-11)', 1 === q( $c2, '//textarea[@name="message" and @maxlength="1500"]' )->length );
check( 'liên hệ: phương án dự phòng ẩn sẵn, có ô nội dung chỉ đọc và nút sao chép', 1 === q( $c2, '//*[@data-fallback and @hidden]//textarea[@readonly]' )->length && 1 === q( $c2, '//*[@data-fallback]//button[@data-copy]' )->length );
check( 'liên hệ: mẫu tiêu đề và nội dung email có chỗ điền và dịch được (data-*)', str_contains( $form->item( 0 )->getAttribute( 'data-subject' ), '%s' ) && str_contains( $form->item( 0 )->getAttribute( 'data-body' ), '%message%' ) && '' !== $form->item( 0 )->getAttribute( 'data-msg-required' ) );
check( 'liên hệ: có vùng trạng thái cho trình đọc màn hình', 1 === q( $c2, '//*[@data-status and @role="status"]' )->length );
same( 'liên hệ: không có thẻ script nội tuyến hay tài nguyên bên ngoài trong nội dung', 0, q( $c2, '//main//script | //main//*[starts-with(@src, "http") or starts-with(@href, "http")]' )->length );

$ad = render( 'templates/about', false, 'vi', array( 'VG_FX_ID' => '501', 'VG_FX_PAGE_FULL' => '1', 'VG_FX_AWARD_DRAFT' => '1' ) );
same( 'ghi nhận: bài tư liệu chưa xuất bản thì ẩn nút, giữ khối', array( 1, 0 ), array( q( $ad, '//section[@id="ghi-nhan"]' )->length, q( $ad, '//section[@id="ghi-nhan"]//a' )->length ) );
$rd = render( 'templates/services', false, 'vi', array( 'VG_FX_ID' => '504', 'VG_FX_REF_DRAFT' => '1' ) );
same( 'lĩnh vực: dự án tham khảo chưa xuất bản bị bỏ — nhóm đó không có ảnh, khung ảnh dùng dự án kế tiếp', array( 0, 5, 'Phối cảnh thiết kế — Đài kiểm soát không lưu Đồng Hới' ), array( q( $rd, '//details[@id="thiet-ke-kien-truc" and @data-image]' )->length, q( $rd, '//details[@data-image]' )->length, q( $rd, '//figure[' . cls( 'service-image' ) . ']/img' )->item( 0 )->getAttribute( 'alt' ) ) );

$titles = static fn( DOMXPath $d, string $expr ): array => array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, $expr ) ) );

$n1 = render( 'archive-tin_tuc' );
common_checks( $n1, 'tin tức' );
check( 'tin tức: trang thuộc module "news" (data-vg-page)', 1 === q( $n1, '//body[@data-vg-page="news"]' )->length );
same( 'tin tức: h1 là nhãn "Tin tức & hoạt động"', 'Tin tức & hoạt động', trim( q( $n1, '//h1' )->item( 0 )->textContent ) );
same( 'tin tức: bộ lọc là liên kết thật — Tất cả + 3 chuyên mục', array( 'Tất cả', 'Tin tức công ty', 'Khen thưởng, vinh danh', 'Sự kiện' ), $titles( $n1, '//nav[' . cls( 'news-filters' ) . ']//a' ) );
same( 'tin tức: đang xem "Tất cả" (aria-current)', array( 'Tất cả' ), $titles( $n1, '//nav[' . cls( 'news-filters' ) . ']//a[@aria-current="page"]' ) );
same( 'tin tức: mới nhất trước', array( 'Chia sẻ chuyên môn cùng đội ngũ VGARCO', 'Dấu ấn hợp tác trong các dự án quốc tế', 'Từ ý tưởng đến một công trình có thể vận hành' ), $titles( $n1, '//div[' . cls( 'news-list' ) . ']//h2' ) );
same( 'tin tức: dòng có ngày <time datetime> và nhãn chủ đề', array( '2026-09-03', 'Sự kiện' ), array( q( $n1, '(//div[' . cls( 'news-list' ) . ']//time)[1]' )->item( 0 )->getAttribute( 'datetime' ), trim( q( $n1, '(//div[' . cls( 'news-row-meta' ) . ']/small)[1]' )->item( 0 )->textContent ) ) );
same( 'tin tức: ảnh nhỏ alt rỗng (tiêu đề bên cạnh đã mô tả — tránh đọc hai lần); ảnh đầu là ảnh LCP (eager + fetchpriority=high), hai ảnh sau lazy', array( 2, 1, 3 ), array( q( $n1, '//figure//img[@loading="lazy" and @alt="" and not(@fetchpriority)]' )->length, q( $n1, '//figure//img[@loading="eager" and @fetchpriority="high" and @alt=""]' )->length, q( $n1, '//article[' . cls( 'news-row' ) . ']//img' )->length ) );
same( 'tin tức: ít bài thì không có phân trang', 0, q( $n1, '//nav[' . cls( 'pagination' ) . ']' )->length );
same( 'tin tức: mọi dòng là liên kết tới bài', 3, q( $n1, '//article[' . cls( 'news-row' ) . ']/a[starts-with(@href, "/tin-tuc/")]' )->length );

$p1 = render( 'archive-tin_tuc', false, 'vi', array( 'VG_FX_NEWS_MANY' => '1' ) );
same( 'phân trang: trang 1 có 9 bài', 9, q( $p1, '//article[' . cls( 'news-row' ) . ']' )->length );
same( 'phân trang: trang 1 — có 1,2,3 và "→", không có "←"; trang hiện tại là chữ, không là liên kết', array( '1', '2', '3', '→' ), $titles( $p1, '//nav[' . cls( 'pagination' ) . ']//li' ) );
same( 'phân trang: trang 1 đánh dấu aria-current và không có liên kết về chính nó', array( '1', 0 ), array( trim( q( $p1, '//nav[' . cls( 'pagination' ) . ']//span[@aria-current="page"]' )->item( 0 )->textContent ), q( $p1, '//nav[' . cls( 'pagination' ) . ']//a[.="1"]' )->length ) );
check( 'phân trang: số 2 và nút sau cùng trỏ tới trang 2; nút sau có nhãn cho trình đọc màn hình', 2 === q( $p1, '//nav[' . cls( 'pagination' ) . ']//a[@href="/tin-tuc/page/2/"]' )->length && 1 === q( $p1, '//nav[' . cls( 'pagination' ) . ']//a[@aria-label="Trang sau" and @href="/tin-tuc/page/2/"]' )->length );
$p2 = render( 'archive-tin_tuc', false, 'vi', array( 'VG_FX_NEWS_MANY' => '1', 'VG_FX_PAGED' => '2' ) );
same( 'phân trang: trang 2 — 9 bài, có cả "←" và "→"', array( 9, '←', '→' ), array( q( $p2, '//article[' . cls( 'news-row' ) . ']' )->length, $titles( $p2, '//nav[' . cls( 'pagination' ) . ']//li' )[0], $titles( $p2, '//nav[' . cls( 'pagination' ) . ']//li' )[4] ) );
$p3 = render( 'archive-tin_tuc', false, 'vi', array( 'VG_FX_NEWS_MANY' => '1', 'VG_FX_PAGED' => '3' ) );
same( 'phân trang: trang cuối — 5 bài, có "←", không có "→"', array( 5, '←', 0 ), array( q( $p3, '//article[' . cls( 'news-row' ) . ']' )->length, $titles( $p3, '//nav[' . cls( 'pagination' ) . ']//li' )[0], q( $p3, '//nav[' . cls( 'pagination' ) . ']//a[@aria-label="Trang sau"]' )->length ) );

$k = render( 'taxonomy-chuyen_muc', false, 'vi', array( 'VG_FX_TERM' => 'su-kien' ) );
common_checks( $k, 'tin tức theo chuyên mục' );
same( 'chuyên mục: chỉ bài của mục "Sự kiện"', array( 'Chia sẻ chuyên môn cùng đội ngũ VGARCO' ), $titles( $k, '//div[' . cls( 'news-list' ) . ']//h2' ) );
same( 'chuyên mục: nút của mục đang xem được đánh dấu', array( 'Sự kiện' ), $titles( $k, '//nav[' . cls( 'news-filters' ) . ']//a[@aria-current="page"]' ) );
same( 'chuyên mục: đường dẫn 3 cấp', array( 'Trang chủ', 'Tin tức', 'Sự kiện' ), $titles( $k, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) );
check( 'chuyên mục: bộ lọc trỏ tới địa chỉ các mục', 1 === q( $k, '//nav[' . cls( 'news-filters' ) . ']//a[@href="/tin-tuc/chuyen-muc/su-kien/"]' )->length );
$ke = render( 'taxonomy-chuyen_muc', true, 'vi', array( 'VG_FX_TERM' => 'khen-thuong-vinh-danh' ) );
common_checks( $ke, 'chuyên mục rỗng' );
same( 'chuyên mục rỗng: thông báo, giữ bộ lọc và mục đang chọn (UC-06 4a)', array( 1, 0, array( 'Khen thưởng, vinh danh' ) ), array( q( $ke, '//*[' . cls( 'news-empty' ) . ']' )->length, q( $ke, '//div[' . cls( 'news-list' ) . ']' )->length, $titles( $ke, '//nav[' . cls( 'news-filters' ) . ']//a[@aria-current="page"]' ) ) );

$kw = render( 'taxonomy-chuyen_muc', false, 'vi', array( 'VG_FX_TERM' => 'khen-thuong-vinh-danh', 'VG_FX_AWARD_ITEM' => '1' ) );
common_checks( $kw, 'chuyên mục khen thưởng' );
same( 'khen thưởng: mục có ảnh bằng khen hiện dạng danh sách ảnh, bài thường trong cùng mục vẫn là dòng tin, không có câu giới thiệu khi chuyên mục chưa có mô tả', array( 1, 1, 0, 0 ), array( q( $kw, '//div[' . cls( 'award-list' ) . ']/article[' . cls( 'award' ) . ']' )->length, q( $kw, '//div[' . cls( 'award-list' ) . ']/article[' . cls( 'news-row' ) . ']' )->length, q( $kw, '//*[' . cls( 'news-empty' ) . ']' )->length, q( $kw, '//p[' . cls( 'award-intro' ) . ']' )->length ) );
same( 'khen thưởng: tên, tháng.năm, ghi chú', array( 'Giấy khen của Tổng cục Chính trị', '2025-01-13', '01.2025', 'Trao theo Quyết định số 137/TCCT ngày 10/01/2025.' ), array( trim( q( $kw, '//article[' . cls( 'award' ) . ']//h2' )->item( 0 )->textContent ), q( $kw, '//p[' . cls( 'award-date' ) . ']/time' )->item( 0 )->getAttribute( 'datetime' ), trim( q( $kw, '//p[' . cls( 'award-date' ) . ']' )->item( 0 )->textContent ), trim( q( $kw, '//p[' . cls( 'award-note' ) . ']' )->item( 0 )->textContent ) ) );
$card = q( $kw, '//a[' . cls( 'award-project' ) . ']' )->item( 0 );
check( 'khen thưởng: thẻ "Dự án được khen tặng" dẫn tới đúng dự án, có tên và năm', null !== $card && '/du-an/106/' === $card->getAttribute( 'href' ) && str_contains( $card->textContent, 'Dự án được khen tặng' ) && str_contains( $card->textContent, 'Bảo tàng Lịch sử Quân đội nhân dân Lào' ) );
same( 'khen thưởng: 3 ảnh (bỏ dòng thiếu ảnh), chú thích trống thì ghi "Ảnh 2", chữ được thoát', array( 'Bản gốc tiếng Lào', 'Ảnh 2', 'Xác nhận <bản dịch>' ), array_map( static fn( $a ) => $a->getAttribute( 'data-label' ), iterator_to_array( q( $kw, '//ul[' . cls( 'award-grid' ) . ']//a[@data-award-open]' ) ) ) );
check( 'khen thưởng: ảnh là liên kết tới ảnh lớn (xem được khi tắt JS), alt có tên bằng khen', 3 === q( $kw, '//ul[' . cls( 'award-grid' ) . ']//a[starts-with(@href, "/img/")]//img[contains(@alt, "Giấy khen của Tổng cục Chính trị")]' )->length );
same( 'khen thưởng: một ô xem ảnh lớn cho cả trang, có nút đóng và chuyển ảnh', array( 1, 1, 1 ), array( q( $kw, '//dialog[@data-award-lightbox]' )->length, q( $kw, '//dialog[@data-award-lightbox]//button[@data-lightbox-next]' )->length, q( $kw, '//dialog[@data-award-lightbox]//button[' . cls( 'lightbox-close' ) . ']' )->length ) );
$kd = render( 'taxonomy-chuyen_muc', false, 'vi', array( 'VG_FX_TERM' => 'khen-thuong-vinh-danh', 'VG_FX_AWARD_ITEM' => '1', 'VG_FX_STORY_DRAFT' => '1' ) );
same( 'khen thưởng: dự án chưa đăng thì ẩn thẻ dự án', array( 0, 1 ), array( q( $kd, '//a[' . cls( 'award-project' ) . ']' )->length, q( $kd, '//div[' . cls( 'award-head' ) . ' and ' . cls( 'no-project' ) . ']' )->length ) );
$kk = render( 'taxonomy-chuyen_muc', false, 'vi', array( 'VG_FX_TERM' => 'su-kien', 'VG_FX_AWARD_ITEM' => '1' ) );
same( 'khen thưởng: mục khác không bị đổi giao diện', array( 0, 1 ), array( q( $kk, '//*[@data-award]' )->length, q( $kk, '//div[' . cls( 'news-list' ) . ']' )->length ) );
$ka = render( 'archive-tin_tuc', false, 'vi', array( 'VG_FX_AWARD_ITEM' => '1' ) );
$krow = q( $ka, '//article[' . cls( 'news-row' ) . '][.//h2[normalize-space()="Giấy khen của Tổng cục Chính trị"]]' )->item( 0 );
check( 'khen thưởng: ở "Tất cả" là một dòng tin, ảnh nhỏ lấy ảnh bằng khen đầu, tóm tắt lấy ghi chú', null !== $krow && 1 === $ka->query( './/figure//img', $krow )->length && str_contains( $krow->textContent, 'Trao theo Quyết định số 137/TCCT' ) && 0 === q( $ka, '//*[@data-award]' )->length );
$ks = render( 'single-tin_tuc', false, 'vi', array( 'VG_FX_ID' => '304', 'VG_FX_AWARD_ITEM' => '1' ) );
common_checks( $ks, 'chi tiết khen thưởng' );
same( 'khen thưởng: trang riêng không có ảnh đầu bài, có ghi chú, thẻ dự án, 3 ảnh và ô xem ảnh lớn', array( 0, 1, 1, 3, 1, 0 ), array( q( $ks, '//figure[' . cls( 'news-article-cover' ) . ']' )->length, q( $ks, '//p[' . cls( 'article-lead' ) . ' and contains(., "137/TCCT")]' )->length, q( $ks, '//div[' . cls( 'award' ) . ' and ' . cls( 'is-single' ) . ']//a[' . cls( 'award-project' ) . ']' )->length, q( $ks, '//a[@data-award-open]' )->length, q( $ks, '//dialog[@data-award-lightbox]' )->length, q( $ks, '//div[' . cls( 'award' ) . ']//h2' )->length ) );

$a1 = render( 'single-tin_tuc', false, 'vi', array( 'VG_FX_ID' => '302' ) );
common_checks( $a1, 'chi tiết tin' );
check( 'chi tiết tin: trang thuộc module "article" (data-vg-page)', 1 === q( $a1, '//body[@data-vg-page="article"]' )->length );
same( 'chi tiết tin: h1 là tiêu đề, nhãn là chuyên mục', array( 'Dấu ấn hợp tác trong các dự án quốc tế', 'Khen thưởng, vinh danh' ), array( trim( q( $a1, '//h1' )->item( 0 )->textContent ), trim( q( $a1, '//header[' . cls( 'news-article-head' ) . ']/div/p[' . cls( 'eyebrow' ) . ']' )->item( 0 )->textContent ) ) );
same( 'chi tiết tin: đường dẫn Trang chủ / Tin tức / tiêu đề', array( 'Trang chủ', 'Tin tức', 'Dấu ấn hợp tác trong các dự án quốc tế' ), $titles( $a1, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) );
same( 'chi tiết tin: ngày và nhãn chủ đề', array( '2026-09-02', 'Khen thưởng, vinh danh' ), array( q( $a1, '//p[' . cls( 'news-article-meta' ) . ']/time' )->item( 0 )->getAttribute( 'datetime' ), trim( q( $a1, '//p[' . cls( 'news-article-meta' ) . ']/span' )->item( 0 )->textContent ) ) );
$cov = q( $a1, '//figure[' . cls( 'news-article-cover' ) . ']/img' )->item( 0 );
check( 'chi tiết tin: ảnh đầu bài là ảnh LCP — eager + fetchpriority=high, alt là chú thích', null !== $cov && 'eager' === $cov->getAttribute( 'loading' ) && 'high' === $cov->getAttribute( 'fetchpriority' ) && 'Chú thích ảnh 302' === $cov->getAttribute( 'alt' ) );
same( 'chi tiết tin: chú thích ảnh hiển thị dưới ảnh', 'Chú thích ảnh 302', trim( q( $a1, '//figure[' . cls( 'news-article-cover' ) . ']/figcaption' )->item( 0 )->textContent ) );
same( 'chi tiết tin: đoạn dẫn, tiêu đề phụ, trích dẫn, ảnh minh họa (UC-06)', array( 1, 2, 1, 1 ), array( q( $a1, '//p[' . cls( 'article-lead' ) . ']' )->length, q( $a1, '//div[' . cls( 'news-article-body' ) . ']/h2' )->length, q( $a1, '//div[' . cls( 'news-article-body' ) . ']/blockquote' )->length, q( $a1, '//div[' . cls( 'news-article-body' ) . ']//figure' )->length ) );
$fb = q( $a1, '//a[' . cls( 'share-facebook' ) . ']' )->item( 0 );
check( 'chia sẻ: Facebook là liên kết thật mở thẻ mới, có noopener, địa chỉ bài được mã hóa (6b)', null !== $fb && str_starts_with( $fb->getAttribute( 'href' ), 'https://www.facebook.com/sharer/sharer.php?u=%2Ftin-tuc%2F302%2F' ) && '_blank' === $fb->getAttribute( 'target' ) && str_contains( $fb->getAttribute( 'rel' ), 'noopener' ) && '' !== $fb->getAttribute( 'aria-label' ) );
check( 'chia sẻ: nút sao chép liên kết ẩn cho tới khi có JS (6a), mang địa chỉ bài và nhãn dịch được', 1 === q( $a1, '//button[@data-copy-link="/tin-tuc/302/" and @hidden and @data-done != "" and @aria-label != ""]' )->length && 1 === q( $a1, '//*[@data-copy-status and @role="status"]' )->length );
same( 'bài trước / sau: bài 302 có cả hai — trước là bài mới hơn (303), sau là bài cũ hơn (301)', array( '/tin-tuc/303/', '/tin-tuc/301/' ), array( q( $a1, '//nav[' . cls( 'news-article-nav' ) . ']/a[' . cls( 'nav-prev' ) . ']' )->item( 0 )->getAttribute( 'href' ), q( $a1, '//nav[' . cls( 'news-article-nav' ) . ']/a[' . cls( 'nav-next' ) . ']' )->item( 0 )->getAttribute( 'href' ) ) );
$af = render( 'single-tin_tuc', false, 'vi', array( 'VG_FX_ID' => '303' ) );
same( 'bài đầu danh sách: không có "Bài trước", còn "Bài tiếp theo" (UC-06 7a)', array( 0, 1 ), array( q( $af, '//a[' . cls( 'nav-prev' ) . ']' )->length, q( $af, '//a[' . cls( 'nav-next' ) . ']' )->length ) );
$al = render( 'single-tin_tuc', false, 'vi', array( 'VG_FX_ID' => '301' ) );
same( 'bài cuối danh sách: không có "Bài tiếp theo", còn "Bài trước" (UC-06 7a)', array( 1, 0 ), array( q( $al, '//a[' . cls( 'nav-prev' ) . ']' )->length, q( $al, '//a[' . cls( 'nav-next' ) . ']' )->length ) );

$card_titles = static fn( DOMXPath $d ): array => array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $d, '//article[' . cls( 'job-card' ) . ' and not(@hidden)]//h3' ) ) );

$j = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506' ) );
common_checks( $j, 'tuyển dụng' );
check( 'tuyển dụng: trang thuộc module "careers" (data-vg-page)', 1 === q( $j, '//body[@data-vg-page="careers"]' )->length );
same( 'tuyển dụng: h1 có ngắt dòng và cụm nhấn', 1, q( $j, '//h1[count(br)=1 and count(em)=1]' )->length );
same( 'tuyển dụng: chỉ vị trí ĐANG NHẬN — bỏ vị trí quá hạn và vị trí đã đóng; hạn nộp là hôm nay vẫn còn nhận', array( 'Kiến trúc sư thiết kế', 'Kỹ sư kết cấu', 'Kỹ sư giám sát' ), $card_titles( $j ) );
same( 'tuyển dụng: số lượng "03 vị trí"', array( '03', 'vị trí' ), array( trim( q( $j, '//p[@data-job-count]/strong' )->item( 0 )->textContent ), trim( q( $j, '//p[@data-job-count]/span' )->item( 0 )->textContent ) ) );
check( 'tuyển dụng: vùng số lượng báo cho trình đọc màn hình khi đổi (aria-live)', 1 === q( $j, '//p[@data-job-count and @aria-live="polite"]' )->length );
same( 'tuyển dụng: thẻ đánh số 01–03, số ẩn khỏi trình đọc màn hình', array( '01', '02', '03' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $j, '//article[' . cls( 'job-card' ) . ']/span[' . cls( 'job-number' ) . ' and @aria-hidden="true"]' ) ) ) );
same( 'tuyển dụng: dòng thông tin gồm nơi làm việc, phòng ban, loại hình', array( 'Hà Nội', 'Kiến trúc', 'Toàn thời gian' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $j, '(//article[' . cls( 'job-card' ) . ']//ul[' . cls( 'job-meta' ) . '])[1]/li' ) ) ) );
check( 'tuyển dụng: mỗi thẻ mang chuỗi tìm kiếm đã bỏ dấu và slug lọc cho JS', 'kien truc su thiet ke' === substr( q( $j, '(//article[' . cls( 'job-card' ) . '])[1]' )->item( 0 )->getAttribute( 'data-search' ), 0, 21 ) && 'ha-noi' === q( $j, '(//article[' . cls( 'job-card' ) . '])[1]' )->item( 0 )->getAttribute( 'data-location' ) && 'kien-truc' === q( $j, '(//article[' . cls( 'job-card' ) . '])[1]' )->item( 0 )->getAttribute( 'data-department' ) );
check( 'tuyển dụng: liên kết chi tiết có tên riêng cho từng vị trí (không 3 nút cùng chữ "Xem chi tiết")', 3 === q( $j, '//a[' . cls( 'job-detail-button' ) . ' and starts-with(@aria-label, "Xem chi tiết: ")]' )->length );
same( 'tuyển dụng: bộ lọc chỉ có nơi làm việc / phòng ban đang có vị trí', array( array( 'Tất cả địa điểm', 'Hà Nội', 'Nghệ An' ), array( 'Tất cả phòng ban', 'Kiến trúc', 'Xây dựng dân dụng', 'Giám sát thi công' ) ), array( array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $j, '//select[@name="noi-lam-viec"]/option' ) ) ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $j, '//select[@name="phong-ban"]/option' ) ) ) ) );
check( 'tuyển dụng: biểu mẫu tìm là GET, có role=search, mọi ô có nhãn (không JS vẫn lọc được)', 1 === q( $j, '//form[@role="search" and @method="get" and @data-job-form]' )->length && 3 === count( array_filter( array( 'job-keyword', 'job-location', 'job-department' ), static fn( $i ) => 1 === q( $j, '//label[@for="' . $i . '"]' )->length ) ) );
same( 'tuyển dụng: chưa lọc thì nút "Xóa bộ lọc" và thông báo rỗng đều ẩn', array( 1, 1 ), array( q( $j, '//a[@data-job-reset and ' . cls( 'job-reset' ) . ' and @hidden]' )->length, q( $j, '//div[@data-job-empty and @hidden]' )->length ) );
check( 'tuyển dụng: khối "Chưa thấy vị trí phù hợp?" có liên kết mailto tới email chung', 1 === q( $j, '//section[' . cls( 'career-connect' ) . ']//a[@href="mailto:vgarco.cc@gmail.com"]' )->length );

same( 'tuyển dụng: chưa chọn ảnh nền thì khối đầu trang không có ảnh (nền tối, chữ vẫn đọc được)', 0, q( $j, '//section[' . cls( 'career-intro' ) . ']//img' )->length );
$jp  = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_PAGE_FULL' => '1' ) );
$jbg = q( $jp, '//section[' . cls( 'career-intro' ) . ']/img[' . cls( 'career-intro-bg' ) . ']' )->item( 0 );
same( 'tuyển dụng: khối đầu trang mang phần ảnh theo chiều dọc, mặc định 70%', '--pos-y:70%', q( $jp, '//section[' . cls( 'career-intro' ) . ']' )->item( 0 )->getAttribute( 'style' ) );
common_checks( $jp, 'tuyển dụng có ảnh nền' );
check( 'tuyển dụng: ảnh nền nằm đầu khối đầu trang (trước khối chữ), là ảnh trang trí alt rỗng và là ảnh LCP (eager + fetchpriority=high)', null !== $jbg && '' === $jbg->getAttribute( 'alt' ) && 'eager' === $jbg->getAttribute( 'loading' ) && 'high' === $jbg->getAttribute( 'fetchpriority' ) && 1 === q( $jp, '//section[' . cls( 'career-intro' ) . ']/img[' . cls( 'career-intro-bg' ) . ']/following-sibling::div[' . cls( 'career-intro-inner' ) . ']' )->length );
same( 'tuyển dụng có ảnh nền: tiêu đề và câu góc phải vẫn đủ', array( 1, 1 ), array( q( $jp, '//section[' . cls( 'career-intro' ) . ']//h1[count(br)=1 and count(em)=1]' )->length, q( $jp, '//section[' . cls( 'career-intro' ) . ']//div[' . cls( 'career-intro-caption' ) . ']/strong[count(br)=1]' )->length ) );

$logo_svg = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/assets/images/logo.svg' );
$logo_tpl = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/template-parts/layout/logo.php' );
$logo_d   = static fn( string $s ): string => 1 === preg_match( '/<path fill="#c30000" d="([^"]+)"\/>/', $s, $m ) ? $m[1] : '';
check( 'logo: hình trong giao diện và tệp assets/images/logo.svg dùng đúng một đường vẽ', '' !== $logo_d( $logo_svg ) && $logo_d( $logo_svg ) === $logo_d( $logo_tpl ) );
check( 'logo: vector thật — hệ toạ độ vuông 1000, một path, không viền, không biến đổi, không style, không ảnh nhúng', 1 === substr_count( $logo_svg, '<path' ) && str_contains( $logo_svg, 'viewBox="0 0 1000 1000"' ) && 1 === preg_match( '/^<svg xmlns="http:\/\/www\.w3\.org\/2000\/svg" /', $logo_svg ) && ! preg_match( '/stroke|transform|<style|<image|<g[ >]|filter|data:/', $logo_svg ) && ! preg_match( '/stroke|transform|<style|<image|<g[ >]|filter|data:/', $logo_tpl ) );
check( 'logo: tệp có tiêu đề VGARCO cho trình đọc; bản nhúng trong trang ẩn khỏi trình đọc (liên kết đã có aria-label)', str_contains( $logo_svg, '<title>VGARCO</title>' ) && str_contains( $logo_tpl, 'aria-hidden="true" focusable="false"' ) );
check( 'logo: số liệu hình học khớp logo gốc đã đo ở 3197 px — đĩa ngoài r500, hình thoi nửa đường chéo 460,044, thanh ngang cao 52,736, vòng ngoài r273,849, trong r208,076', str_contains( $logo_svg, 'M0 500A500 500 0 1 1 1000 500' ) && str_contains( $logo_svg, 'M500 39.956L66.324 473.632' ) && str_contains( $logo_svg, 'M500 960.044L933.676 526.368' ) && 2 === substr_count( $logo_svg, 'A273.849 273.849 0 0 1' ) && 2 === substr_count( $logo_svg, 'A208.076 208.076 0 1 0' ) && str_contains( $logo_svg, 'H933.676Z' ) && str_contains( $logo_svg, 'H66.324Z' ) );
check( 'logo: đầu trang và chân trang đều dùng logo vector mới (vẽ bằng path)', 2 <= q( $j, '//a[' . cls( 'brand' ) . ']/svg[@viewbox="0 0 1000 1000" and ' . cls( 'brand-mark' ) . ']/path' )->length );

$jf = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=kien+truc&noi-lam-viec=ha-noi' ) );
same( 'lọc: "kien truc" (không dấu) + Hà Nội → chỉ Kiến trúc sư', array( 'Kiến trúc sư thiết kế' ), $card_titles( $jf ) );
same( 'lọc: số lượng cập nhật "01", số thứ tự tính lại, ô nhập giữ giá trị, nơi làm việc được chọn', array( '01', 'kien truc', 'ha-noi' ), array( trim( q( $jf, '//p[@data-job-count]/strong' )->item( 0 )->textContent ), q( $jf, '//input[@name="q"]' )->item( 0 )->getAttribute( 'value' ), q( $jf, '//select[@name="noi-lam-viec"]/option[@selected]' )->item( 0 )->getAttribute( 'value' ) ) );
same( 'lọc: hiện nút "Xóa bộ lọc" khi đang lọc', 0, q( $jf, '//a[' . cls( 'job-reset' ) . ' and @hidden]' )->length );
$jc = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=Ki%E1%BA%BFn+tr%C3%BAc' ) );
same( 'lọc: gõ có dấu "Kiến trúc" cho cùng kết quả', array( 'Kiến trúc sư thiết kế' ), $card_titles( $jc ) );
$jd = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'phong-ban=giam-sat-thi-cong' ) );
same( 'lọc: theo phòng ban', array( 'Kỹ sư giám sát' ), $card_titles( $jd ) );
same( 'lọc: số thứ tự của thẻ còn lại là "01" (đếm lại theo kết quả, không giữ số cũ "03")', '01', trim( q( $jd, '//article[' . cls( 'job-card' ) . ' and not(@hidden)]/span[' . cls( 'job-number' ) . ']' )->item( 0 )->textContent ) );
$jm = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=ky+su+ket+cau' ) );
same( 'lọc: nhiều từ khóa — mọi từ đều phải có ("ky su ket cau" chỉ khớp Kỹ sư kết cấu, không khớp Kỹ sư giám sát)', array( 'Kỹ sư kết cấu' ), $card_titles( $jm ) );
$jn = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=zzzz' ) );
same( 'lọc: không có kết quả → thông báo hiện, có liên kết "Xem tất cả vị trí", số lượng "00" (UC-07 5a/5b)', array( 0, 0, '00', 1 ), array( count( $card_titles( $jn ) ), q( $jn, '//div[@data-job-empty and @hidden]' )->length, trim( q( $jn, '//p[@data-job-count]/strong' )->item( 0 )->textContent ), q( $jn, '//div[@data-job-empty]//a[@data-job-reset]' )->length ) );
$ji = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'noi-lam-viec=khong-co&phong-ban=cung-khong-co' ) );
same( 'lọc: giá trị không có trong danh sách bị bỏ qua (không tin URL) — vẫn hiện đủ 3 vị trí', 3, count( $card_titles( $ji ) ) );
$jx = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=' . rawurlencode( '"><script>alert(1)</script>' ) ) );
same( 'an toàn: từ khóa độc hại trong URL không thành thẻ script', 0, q( $jx, '//main//script' )->length );
$jl = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_GET' => 'q=' . str_repeat( 'a', 300 ) ) );
same( 'lọc: từ khóa dài bị cắt ở 100 ký tự', 100, strlen( q( $jl, '//input[@name="q"]' )->item( 0 )->getAttribute( 'value' ) ) );

$j0 = render( 'templates/careers', false, 'vi', array( 'VG_FX_ID' => '506', 'VG_FX_NO_JOBS' => '1' ) );
common_checks( $j0, 'tuyển dụng rỗng' );
same( 'chưa có vị trí: thông báo, không có biểu mẫu tìm/thẻ, vẫn có khối "Chưa thấy vị trí phù hợp?" (3a, 3b)', array( 1, 0, 0, 1 ), array( q( $j0, '//*[' . cls( 'jobs-empty' ) . ']' )->length, q( $j0, '//form[@data-job-form]' )->length, q( $j0, '//article[' . cls( 'job-card' ) . ']' )->length, q( $j0, '//section[' . cls( 'career-connect' ) . ']' )->length ) );

$v = render( 'single-vi_tri', false, 'vi', array( 'VG_FX_ID' => '401' ) );
common_checks( $v, 'chi tiết vị trí' );
same( 'chi tiết vị trí: h1, đường dẫn 3 cấp', array( 'Kiến trúc sư thiết kế', array( 'Trang chủ', 'Tuyển dụng', 'Kiến trúc sư thiết kế' ) ), array( trim( q( $v, '//h1' )->item( 0 )->textContent ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $v, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) ) );
check( 'chi tiết vị trí: nút "Ứng tuyển ngay" trỏ tới trang ứng tuyển kèm ID vị trí', 1 === q( $v, '//a[' . cls( 'job-apply-primary' ) . ' and @href="/ung-tuyen/?id=401"]' )->length && 0 === q( $v, '//*[' . cls( 'job-closed' ) . ']' )->length );
same( 'chi tiết vị trí: ba khối danh sách, dòng trống bị bỏ và cắt khoảng trắng', array( 3, 2, 1 ), array( q( $v, '//div[' . cls( 'job-detail-content' ) . ']/section[1]//li' )->length, q( $v, '//div[' . cls( 'job-detail-content' ) . ']/section[2]//li' )->length, q( $v, '//div[' . cls( 'job-detail-content' ) . ']/section[3]//li' )->length ) );
same( 'chi tiết vị trí: cột tóm tắt có địa điểm, phòng ban, loại hình, hạn nộp', array( 'Địa điểm', 'Phòng ban', 'Loại hình', 'Hạn nộp' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $v, '//aside//dt' ) ) ) );
same( 'chi tiết vị trí: hạn nộp dùng thẻ <time datetime> đúng ngày', array( date( 'Y-m-d', strtotime( '+30 days' ) ), date( 'd/m/Y', strtotime( '+30 days' ) ) ), array( q( $v, '//aside//time' )->item( 0 )->getAttribute( 'datetime' ), trim( q( $v, '//aside//time' )->item( 0 )->textContent ) ) );
$v2 = render( 'single-vi_tri', false, 'vi', array( 'VG_FX_ID' => '402' ) );
same( 'chi tiết vị trí: không có hạn nộp thì ẩn dòng "Hạn nộp"', array( 'Địa điểm', 'Phòng ban', 'Loại hình' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $v2, '//aside//dt' ) ) ) );
$v3 = render( 'single-vi_tri', false, 'vi', array( 'VG_FX_ID' => '403' ) );
same( 'chi tiết vị trí: hạn nộp là hôm nay vẫn nhận (có nút ứng tuyển)', 1, q( $v3, '//a[' . cls( 'job-apply-primary' ) . ']' )->length );
$v4 = render( 'single-vi_tri', false, 'vi', array( 'VG_FX_ID' => '404' ) );
same( 'chi tiết vị trí: quá hạn → hiện "Đã ngừng nhận hồ sơ", ẩn nút ứng tuyển (UC-07 7a)', array( 0, 1, 'Đã ngừng nhận hồ sơ' ), array( q( $v4, '//a[' . cls( 'job-apply-primary' ) . ']' )->length, q( $v4, '//p[' . cls( 'job-closed' ) . ' and @role="status"]' )->length, trim( q( $v4, '//p[' . cls( 'job-closed' ) . ']' )->item( 0 )->textContent ) ) );
$v5 = render( 'single-vi_tri', false, 'vi', array( 'VG_FX_ID' => '405' ) );
same( 'chi tiết vị trí: đóng thủ công → cũng ngừng nhận dù không có hạn', array( 0, 1 ), array( q( $v5, '//a[' . cls( 'job-apply-primary' ) . ']' )->length, q( $v5, '//p[' . cls( 'job-closed' ) . ']' )->length ) );

$a = render( 'templates/apply', false, 'vi', array( 'VG_FX_ID' => '507', 'VG_FX_GET' => 'id=401' ) );
common_checks( $a, 'ứng tuyển' );
check( 'ứng tuyển: trang thuộc module "apply" (data-vg-page)', 1 === q( $a, '//body[@data-vg-page="apply"]' )->length );
same( 'ứng tuyển: h1 là tên vị trí; đường dẫn 4 cấp', array( 'Kiến trúc sư thiết kế', array( 'Trang chủ', 'Tuyển dụng', 'Kiến trúc sư thiết kế', 'Ứng tuyển' ) ), array( trim( q( $a, '//h1' )->item( 0 )->textContent ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $a, '//nav[' . cls( 'breadcrumb' ) . ']//li' ) ) ) ) );
$af = q( $a, '//form[@id="job-apply-form"]' );
check( 'ứng tuyển: biểu mẫu ẩn cho tới khi JS sẵn sàng, gửi tới REST API, không phải trang thường', 1 === $af->length && $af->item( 0 )->hasAttribute( 'hidden' ) && '/wp-json/vgarco/v1/apply' === $af->item( 0 )->getAttribute( 'data-endpoint' ) && '/wp-json/vgarco/v1/apply/token' === $af->item( 0 )->getAttribute( 'data-token-endpoint' ) && '' === $af->item( 0 )->getAttribute( 'action' ) );
same( 'ứng tuyển: gửi kèm ID vị trí và ngôn ngữ; mã token để trống chờ JS cấp', array( '401', 'vi', '' ), array( q( $a, '//input[@name="job_id"]' )->item( 0 )->getAttribute( 'value' ), q( $a, '//input[@name="lang"]' )->item( 0 )->getAttribute( 'value' ), q( $a, '//input[@name="token"]' )->item( 0 )->getAttribute( 'value' ) ) );
same( 'ứng tuyển: bắt buộc họ tên, email, điện thoại, CV, mã bảo mật, đồng ý', array( 'name', 'email', 'phone', 'cv', 'captcha', 'consent' ), array_map( static fn( $n ) => $n->getAttribute( 'name' ), iterator_to_array( q( $a, '//form[@id="job-apply-form"]//*[@required and @aria-required="true"]' ) ) ) );
check( 'ứng tuyển: ô đồng ý không tích sẵn', 0 === q( $a, '//input[@name="consent" and @checked]' )->length );
$cv = q( $a, '//input[@name="cv"]' )->item( 0 );
check( 'ứng tuyển: ô CV chỉ nhận .pdf .doc .docx và có mô tả giới hạn 10 MB', '.pdf,.doc,.docx' === $cv->getAttribute( 'accept' ) && str_contains( trim( q( $a, '//small[@id="apply-cv-hint"]' )->item( 0 )->textContent ), '10 MB' ) && '10485760' === $af->item( 0 )->getAttribute( 'data-max-size' ) );
$hp = q( $a, '//div[' . cls( 'field-trap' ) . ']' );
check( 'ứng tuyển: trường bẫy ẩn khỏi người dùng (aria-hidden, tabindex=-1, không autocomplete) nhưng vẫn là ô nhập thật', 1 === $hp->length && 'true' === $hp->item( 0 )->getAttribute( 'aria-hidden' ) && 1 === q( $a, '//div[' . cls( 'field-trap' ) . ']/input[@name="website" and @tabindex="-1" and @autocomplete="off"]' )->length );
check( 'ứng tuyển: mọi ô có nhãn, ô bắt buộc trỏ tới vùng báo lỗi có thật', 0 === count( array_filter( iterator_to_array( q( $a, '//form[@id="job-apply-form"]//*[(self::input or self::textarea) and @id and not(@type="hidden") and not(ancestor::div[' . cls( 'field-trap' ) . '])]' ) ), static fn( $n ) => 0 === q( $a, '//label[@for="' . $n->getAttribute( 'id' ) . '"]' )->length && 0 === q( $a, '//label//*[@id="' . $n->getAttribute( 'id' ) . '"]' )->length ) ) && 0 === count( array_filter( iterator_to_array( q( $a, '//form[@id="job-apply-form"]//*[@required]' ) ), static fn( $n ) => 1 !== q( $a, '//*[@id="' . ( explode( ' ', $n->getAttribute( 'aria-describedby' ) )[ count( explode( ' ', $n->getAttribute( 'aria-describedby' ) ) ) - 1 ] ) . '"]' )->length ) ) );
check( 'ứng tuyển: ảnh mã bảo mật có mô tả, nút tạo mã mới có tên', 1 === q( $a, '//img[@data-captcha-image and @alt != ""]' )->length && 1 === q( $a, '//button[@data-captcha-refresh and @aria-label != ""]' )->length );
check( 'ứng tuyển: vùng báo lỗi chung có role=alert; mọi thông báo lỗi/thành công dịch được qua data-*', 1 === q( $a, '//p[@data-feedback and @role="alert"]' )->length && $af->item( 0 )->hasAttribute( 'data-msg-captcha' ) && $af->item( 0 )->hasAttribute( 'data-msg-success' ) && $af->item( 0 )->hasAttribute( 'data-msg-rate' ) && $af->item( 0 )->hasAttribute( 'data-msg-token-rate' ) &&$af->item( 0 )->hasAttribute( 'data-msg-closed' ) );
check( 'ứng tuyển: có <noscript> chỉ đường thay thế (email tuyển dụng) vì thiếu JS thì không nộp được', str_contains( (string) file_get_contents( ROOT . '/tests/out/templates-apply-507.html' ), '<noscript>' ) && str_contains( (string) file_get_contents( ROOT . '/tests/out/templates-apply-507.html' ), 'mailto:vgarco.cc@gmail.com' ) );
check( 'ứng tuyển: ô đồng ý có liên kết tới chính sách dữ liệu, mở thẻ mới có noopener', 1 === q( $a, '//label[' . cls( 'consent-label' ) . ']//a[@href="/chinh-sach-bao-ve-du-lieu/" and @target="_blank" and contains(@rel, "noopener")]' )->length );
same( 'ứng tuyển: cột tóm tắt có tên vị trí, địa điểm, phòng ban và liên kết xem lại mô tả', array( 'Kiến trúc sư thiết kế', array( 'Địa điểm', 'Phòng ban' ), '/tuyen-dung/401/' ), array( trim( q( $a, '//aside[' . cls( 'job-apply-summary' ) . ']/h2' )->item( 0 )->textContent ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $a, '//aside//dt' ) ) ), q( $a, '//aside[' . cls( 'job-apply-summary' ) . ']/a' )->item( 0 )->getAttribute( 'href' ) ) );

foreach ( array( '999' => 'không tồn tại', '404' => 'quá hạn', '405' => 'đã đóng', '506' => 'không phải vị trí (một trang)', '' => 'thiếu id' ) as $bad => $why ) {
	$ab = render( 'templates/apply', false, 'vi', array( 'VG_FX_ID' => '507', 'VG_FX_GET' => '' === $bad ? '' : 'id=' . $bad ) );
	same( "ứng tuyển ({$why}): không hiện biểu mẫu, có đường về danh sách vị trí", array( 0, 1 ), array( q( $ab, '//form[@id="job-apply-form"]' )->length, q( $ab, '//section[' . cls( 'job-apply-head' ) . ']//a[@href="/tuyen-dung/"]' )->length ) );
}
$ac = render( 'templates/apply', false, 'vi', array( 'VG_FX_ID' => '507', 'VG_FX_GET' => 'id=404' ) );
same( 'ứng tuyển (quá hạn): nói rõ đã ngừng nhận hồ sơ và nêu tên vị trí', array( 'Vị trí này đã ngừng nhận hồ sơ', 'Thực tập sinh kiến trúc' ), array( trim( q( $ac, '//h1' )->item( 0 )->textContent ), trim( q( $ac, '//section[' . cls( 'job-apply-head' ) . ']/p[2]' )->item( 0 )->textContent ) ) );

$ho = render( 'front-page', false, 'vi', array( 'VG_FX_ID' => '500', 'VG_FX_PAGE_OVERRIDE' => '1' ) );
common_checks( $ho, 'trang chủ (đã nhập chữ)' );
same( 'trang chủ nhập: nhãn ghi đè, thẻ HTML bị thoát thành chữ', array( 'Nhãn <b>ghi đè</b>', 0 ), array( trim( q( $ho, '//section[' . cls( 'hero' ) . ']//p[' . cls( 'eyebrow' ) . ']' )->item( 0 )->textContent ), q( $ho, '//section[' . cls( 'hero' ) . ']//p[' . cls( 'eyebrow' ) . ']/b' )->length ) );
$h1 = q( $ho, '//h1' )->item( 0 );
same( 'trang chủ nhập: khẩu hiệu ghi đè giữ <em>, không lọt <img>/onerror', array( 'Khẩu hiệu mới.', 'Của biên tập viên.', 0, false ), array( trim( $h1->childNodes->item( 0 )->textContent ), trim( q( $ho, '//h1/em' )->item( 0 )->textContent ), q( $ho, '//h1//img' )->length, str_contains( $ho->document->saveHTML(), 'onerror' ) ) );
same( 'trang chủ nhập: đoạn mô tả có <br> từ xuống dòng, không có <script>', array( 1, 0 ), array( q( $ho, '//p[' . cls( 'hero-description' ) . ']/br' )->length, q( $ho, '//p[' . cls( 'hero-description' ) . ']//script' )->length ) );
same( 'trang chủ nhập: nút ghi đè, dòng phụ giữ mặc định', array( 'Nút ghi đè', 'Dấu ấn VGARCO' ), array( trim( q( $ho, '//a[' . cls( 'hero-explore' ) . ']/span[2]/text()[1]' )->item( 0 )->textContent ), trim( q( $ho, '//a[' . cls( 'hero-explore' ) . ']//small' )->item( 0 )->textContent ) ) );
same( 'trang chủ nhập: dải chữ theo các dòng đã nhập (bỏ dòng trống, cắt khoảng trắng)', array( 'Cụm một', 'Cụm hai', 'Cụm ba', 'Cụm bốn' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $ho, '(//div[' . cls( 'marquee-group' ) . '])[1]/span' ) ) ) );
same( 'trang chủ nhập: đoạn 1 ghi đè, đoạn 2 giữ mặc định', array( 'Đoạn giới thiệu mới.', true ), array( trim( q( $ho, '//div[' . cls( 'home-about-copy' ) . ']/p[1]' )->item( 0 )->textContent ), str_starts_with( trim( q( $ho, '//div[' . cls( 'home-about-copy' ) . ']/p[2]' )->item( 0 )->textContent ), 'Chúng tôi theo đuổi' ) ) );
same( 'trang chủ nhập: nguyên tắc chỉ hiện dòng đã nhập, bỏ dòng trống, đánh số lại', array( array( '01', 'Nguyên tắc A', 'Mô tả A' ), array( '02', 'Nguyên tắc B', 'Mô tả B' ) ), array_map( static fn( $a ) => array( trim( $ho->query( './span', $a )->item( 0 )->textContent ), trim( $ho->query( './h3', $a )->item( 0 )->textContent ), trim( $ho->query( './p', $a )->item( 0 )->textContent ) ), iterator_to_array( q( $ho, '//div[' . cls( 'home-methods' ) . ']/article' ) ) ) );
same( 'trang chủ nhập: CTA ghi đè tiêu đề (có <em>) và liên kết', array( 'Kêu gọi mới', 'nhấn mạnh.', 'Liên hệ ngay' ), array( trim( q( $ho, '//section[' . cls( 'page-cta' ) . ']//h2' )->item( 0 )->childNodes->item( 0 )->textContent ), trim( q( $ho, '//section[' . cls( 'page-cta' ) . ']//h2/em' )->item( 0 )->textContent ), trim( q( $ho, '//section[' . cls( 'page-cta' ) . ']//a[' . cls( 'text-link' ) . ']' )->item( 0 )->textContent ) ) );
same( 'trang chủ nhập: ô không nhập vẫn là bản mặc định (nhãn CTA, liên kết Về công ty)', array( 'Bắt đầu một dự án', 'Về công ty' ), array( trim( q( $ho, '//section[' . cls( 'page-cta' ) . ']//p[' . cls( 'section-label' ) . ']' )->item( 0 )->textContent ), trim( q( $ho, '//div[' . cls( 'home-about-copy' ) . ']/a' )->item( 0 )->textContent ) ) );
$hb = render( 'front-page', false, 'vi', array( 'VG_FX_ID' => '500', 'VG_FX_PAGE_OVERRIDE' => '1', 'VG_FX_BAND_ONE' => '1' ) );
same( 'trang chủ nhập: dải chữ chỉ có 1 cụm thì dùng 3 cụm mặc định', array( 'Tư duy kiến trúc', 'Năng lực thực thi', 'Dấu ấn VGARCO' ), array_map( static fn( $n ) => trim( $n->textContent ), iterator_to_array( q( $hb, '(//div[' . cls( 'marquee-group' ) . '])[1]/span' ) ) ) );
$hd = render( 'front-page', false, 'vi', array( 'VG_FX_ID' => '500' ) );
same( 'trang chủ: có trang chủ tĩnh nhưng chưa nhập gì → đúng bản mặc định (3 nguyên tắc)', array( 3, 'Hiểu đúng bối cảnh' ), array( q( $hd, '//div[' . cls( 'home-methods' ) . ']/article' )->length, trim( q( $hd, '//div[' . cls( 'home-methods' ) . ']/article[1]/h3' )->item( 0 )->textContent ) ) );

$contexts = array(
	'/du-an/khong-co/'        => array( '/du-an/', 'Xem tất cả dự án', 'dự án' ),
	'/du-an/'                 => array( '/du-an/', 'Xem tất cả dự án', 'dự án' ),
	'/tin-tuc/bai-cu/'        => array( '/tin-tuc/', 'Xem tin tức', 'bài viết' ),
	'/tuyen-dung/vi-tri-cu/'  => array( '/tuyen-dung/', 'Xem vị trí đang tuyển', 'vị trí' ),
	'/gioi-thieu/khong-co/'   => null,
	'/du-an-khac/x/'          => null,
	'/'                       => null,
);
foreach ( $contexts as $uri => $expect ) {
	$n = render( '404', false, 'vi', array( 'VG_FX_URI' => $uri ) );
	common_checks( $n, "404 {$uri}" );
	same( "404 {$uri}: h1 và nhãn 404", array( 'Không tìm thấy trang này', '404' ), array( trim( q( $n, '//h1' )->item( 0 )->textContent ), trim( q( $n, '//section[' . cls( 'error-page' ) . ']/p[' . cls( 'eyebrow' ) . ']' )->item( 0 )->textContent ) ) );
	$primary = q( $n, '//*[' . cls( 'error-actions' ) . ']/a[' . cls( 'button-primary' ) . ']' );
	$lead    = trim( q( $n, '//p[' . cls( 'error-lead' ) . ']' )->item( 0 )->textContent );
	if ( $expect ) {
		same( "404 {$uri}: nút chính dẫn về mục tương ứng", array( $expect[0], $expect[1] ), array( $primary->item( 0 )->getAttribute( 'href' ), trim( $primary->item( 0 )->textContent ) ) );
		check( "404 {$uri}: lời nhắn nói đúng ngữ cảnh ({$expect[2]})", str_contains( $lead, $expect[2] ) );
		same( "404 {$uri}: vẫn có liên kết phụ về trang chủ", 1, q( $n, '//*[' . cls( 'error-actions' ) . ']/a[' . cls( 'text-link' ) . ']' )->length );
	} else {
		same( "404 {$uri}: không đoán được mục → nút chính là Về trang chủ", array( 1, 'Về trang chủ' ), array( $primary->length, trim( $primary->item( 0 )->textContent ) ) );
		check( "404 {$uri}: lời nhắn chung, không nhắc dự án/tin/vị trí", ! preg_match( '/dự án này|bài viết này|vị trí này/u', $lead ) );
	}
	same( "404 {$uri}: 4 liên kết mục chính (dự án, tin, tuyển dụng, liên hệ)", array( '/du-an/', '/tin-tuc/', '/tuyen-dung/', '/lien-he/' ), array_map( static fn( $a ) => $a->getAttribute( 'href' ), iterator_to_array( q( $n, '//nav[' . cls( 'error-links' ) . ']//a' ) ) ) );
	check( "404 {$uri}: đường dẫn bị lỗi không bị in ra trang (chống XSS phản chiếu)", ! str_contains( $n->document->saveHTML(), 'khong-co' ) );
}
$xss = render( '404', false, 'vi', array( 'VG_FX_URI' => '/du-an/"><script>alert(1)</script>/' ) );
same( '404: đường dẫn chứa <script> không lọt vào HTML', 0, q( $xss, '//script[contains(., "alert(1)")]' )->length );
$de404 = render( '404', false, 'de', array( 'VG_FX_URI' => '/du-an/x/' ) );
common_checks( $de404, '404 tiếng Đức' );

$contact_scss = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/pages/_contact.scss' );
$careers_scss = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/scss/pages/_careers.scss' );
check( 'SCSS: chữ trắng của ô đồng ý chỉ áp dụng trong biểu mẫu liên hệ (nền tối), không toàn cục — nếu không ô đồng ý ở biểu mẫu ứng tuyển (nền sáng) thành chữ trắng trên nền trắng', 1 === preg_match( '/^\.contact-form \.consent-label \{/m', $contact_scss ) && 0 === preg_match( '/^\.consent-label \{/m', $contact_scss ) );
check( 'SCSS: ô đồng ý ở biểu mẫu ứng tuyển có màu chữ tối tường minh', 1 === preg_match( '/\.job-apply-form \.consent-label \{[^}]*color: var\(--c-ink\);/s', $careers_scss ) );
check( 'SCSS: nền khối đầu trang Tuyển dụng — lớp phủ tối dần từ trái sang phải đúng bản thiết kế (82% → 66% → 28% → 16%)', str_contains( $careers_scss, 'linear-gradient(90deg, rgb(10 15 12 / 82%) 0%, rgb(10 15 12 / 66%) 42%, rgb(10 15 12 / 28%) 72%, rgb(10 15 12 / 16%) 100%)' ) );
check( 'SCSS: ảnh nền Tuyển dụng lấy phần ảnh theo chiều dọc từ ô quản trị (mặc định 70%), lệch 58% ngang ở điện thoại', 1 === preg_match( '/object-position: 58% var\(--pos-y, 70%\);\s*@include up\(\$bp-tablet\) \{\s*object-position: center var\(--pos-y, 70%\);/', $careers_scss ) );
check( 'SCSS: khối chữ đầu trang Tuyển dụng căn theo cột nội dung chung (.wrap), không ép sát mép màn hình', 1 === preg_match( '/\.career-intro-inner \{\s*position: relative;\s*z-index: 2;\s*\.eyebrow \{/', $careers_scss ) && 1 === preg_match( '/\.career-intro \{[^}]*padding-block: 1\.875rem 1\.5rem;/s', $careers_scss ) );
check( 'SCSS: chữ đầu trang Tuyển dụng có bóng chữ nhẹ để đọc được trên ảnh (tiêu đề 18%, câu góc phải 35%)', str_contains( $careers_scss, 'text-shadow: 0 2px 18px rgb(0 0 0 / 18%);' ) && str_contains( $careers_scss, 'text-shadow: 0 1px 12px rgb(0 0 0 / 35%);' ) );

$scss_dir = ROOT . '/wp-content/themes/vgarco/src/scss/';
$reset    = (string) file_get_contents( $scss_dir . '_reset.scss' );
$header   = (string) file_get_contents( $scss_dir . 'components/_header.scss' );
$navscss  = (string) file_get_contents( $scss_dir . 'components/_nav.scss' );
$section  = (string) file_get_contents( $scss_dir . 'components/_section.scss' );
$homescss = (string) file_get_contents( $scss_dir . 'pages/_home.scss' );
$navjs    = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/js/modules/nav.js' );
$homejs   = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/js/modules/home.js' );

$field_focus = (string) file_get_contents( $scss_dir . '_field-focus.scss' );
$main_scss   = (string) file_get_contents( $scss_dir . 'main.scss' );
check( 'ô nhập: nhận tiêu điểm thì bỏ khung outline ngoài (ô chữ, vùng văn bản, ô chọn), không bỏ ở nút, ô tích, ô tệp', 1 === preg_match( '/^input:not\(\[type=\'checkbox\'\], \[type=\'radio\'\], \[type=\'file\'\][^)]*\):focus-visible,\s*textarea:focus-visible,\s*select:focus-visible \{\s*outline: none;\s*\}/m', $field_focus ) );
check( 'ô nhập: thay khung bằng viền của chính ô đổi sang màu nhấn; ô đang báo lỗi giữ viền đỏ của trạng thái lỗi (loại trừ ở cả năm bộ chọn)', 5 === substr_count( $field_focus, "[aria-invalid='true']" ) && 1 === preg_match( '/\[aria-invalid=\'true\'\]\):focus-visible,[^{]*\{\s*border-color: var\(--c-focus\);\s*\}/', $field_focus ) );
check( 'ô nhập trên nền tối: gạch chân trắng dày 2 px thay cho khung', 1 === preg_match( '/\.on-dark \{.*border-color: var\(--c-focus-invert\);\s*box-shadow: 0 1px 0 0 var\(--c-focus-invert\);/s', $field_focus ) );
check( 'ô nhập: quy tắc nằm ở lớp utilities, sau lớp pages (nếu không, border của từng trang đè mất màu viền khi nhận tiêu điểm)', 1 === preg_match( '/@layer pages \{.*?\n\}\n\n@layer utilities \{\s*@include meta\.load-css\(\'field-focus\'\);\s*\}/s', $main_scss ) );

check( 'chuyển động: cuộn mượt khi bấm liên kết neo, chỉ khi KHÔNG bật giảm chuyển động', 1 === preg_match( '/@media \(prefers-reduced-motion: no-preference\) \{\s*html \{\s*scroll-behavior: smooth;/', $reset ) );
check( 'chuyển động: giảm chuyển động vẫn tắt cuộn mượt, chuyển cảnh và độ trễ chuyển cảnh', 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{.*scroll-behavior: auto;.*transition-duration: 0\.01ms !important;\s*transition-delay: 0s !important;/s', $reset ) );

check( 'đầu trang: có bóng đổ khi đã cuộn (is-stuck) và chuyển mềm 0,2 s', 1 === preg_match( '/\.header \{[^}]*transition: box-shadow 0\.2s ease;.*&\.is-stuck \{\s*box-shadow: var\(--shadow-header\);/s', $header ) );
check( 'đầu trang: KHÔNG thu nhỏ khi cuộn (chiều cao đã đo theo bản thiết kế, thu nhỏ làm nội dung bên dưới giật)', 0 === preg_match( '/is-stuck[^}]*\b(height|padding)\s*:/', $header ) );
check( 'đầu trang: cắt phần tràn ngang dưới điểm gãy menu ngang (menu đóng nằm ngoài màn hình không làm trang cuộn ngang)', 1 === preg_match( '/@media \(max-width: #\{\$bp-nav - 1px\}\) \{\s*overflow-x: clip;/', $header ) );
check( 'nút menu: mở thì hai vạch thành dấu X (xoay ±45°, dịch 3,5 px vào giữa), chuyển mềm', 1 === preg_match( '/transition:\s*transform 0\.2s ease,\s*background-color 0\.22s;.*&\[aria-expanded=\'true\'\] \{\s*span:first-child \{\s*transform: translateY\(3\.5px\) rotate\(45deg\);.*span:last-child \{\s*transform: translateY\(-3\.5px\) rotate\(-45deg\);/s', $header ) );
check( 'token: có --shadow-header', str_contains( (string) file_get_contents( $scss_dir . '_tokens.scss' ), '--shadow-header:' ) );

check( 'menu di động: đóng bằng visibility:hidden + nằm ngoài màn hình (không dùng display:none nên có chuyển động; vẫn ra khỏi thứ tự Tab)', 1 === preg_match( '/^\.nav \{(?:(?!\n\}).)*?visibility: hidden;\s*transform: translateX\(100%\);/ms', $navscss ) && 0 === preg_match( '/^\.nav \{(?:(?!\n\}).)*?display: none/ms', $navscss ) );
check( 'menu di động: visibility chỉ đổi sau khi trượt xong (trễ 0,25 s) để lúc đóng vẫn thấy menu trượt đi', 1 === preg_match( '/transform 0\.25s ease,\s*visibility 0s 0\.25s;/', $navscss ) );
check( 'menu di động: mở thì hiện, về vị trí cũ, trượt 0,25 s', 1 === preg_match( '/&\.open \{\s*visibility: visible;\s*transform: none;\s*transition: transform 0\.25s ease;/', $navscss ) );
check( 'menu ngang (từ 1181 px): luôn hiện, không dịch chuyển, không chuyển cảnh', 1 === preg_match( '/box-shadow: none;\s*visibility: visible;\s*transform: none;\s*transition: none;/', $navscss ) );
check( 'menu con: mở thì mờ dần và nhích lên 6 px trong 0,16 s (chỉ khi mở, hidden vẫn là cách ẩn)', 1 === preg_match( '/@keyframes nav-panel-in \{\s*from \{\s*opacity: 0;\s*transform: translateY\(6px\);/', $navscss ) && 1 === preg_match( '/&:not\(\[hidden\]\) \{\s*animation: nav-panel-in 0\.16s ease;/', $navscss ) );

check( 'thẻ dự án: rê chuột phóng ảnh 5,5%, vào nhanh dừng êm (0,5 s)', 1 === preg_match( '/transition: transform 0\.5s cubic-bezier\(0\.2, 0\.7, 0\.3, 1\);.*a:hover \.project-photo img \{\s*transform: scale\(1\.055\);/s', $section ) );
check( 'thẻ dự án: KHÔNG phủ màu đỏ lên ảnh khi rê chuột (ảnh phối cảnh kiến trúc không được đổi màu)', 0 === preg_match( '/\.project-photo[^{]*::after/', $section ) );

check( 'hero: ảnh và chú thích chuyển mờ 0,9 s (cùng nhịp, visibility trễ bằng thời gian mờ)', 1 === preg_match( '/\.showcase-image \{[^}]*?transition:\s*opacity 0\.9s ease,\s*transform 1\.1s cubic-bezier\(0\.2, 0\.72, 0\.2, 1\),\s*filter 0\.4s;/', $homescss ) && 1 === preg_match( '/opacity 0\.9s ease,\s*visibility 0s 0\.9s;\s*\n\s*&\.is-active \{\s*visibility: visible;\s*opacity: 1;\s*transition: opacity 0\.9s ease;/', $homescss ) );
check( 'hero: nút chấm có vùng bấm cao ≥ 44 px (2,75 rem), vạch nhìn thấy dày 3 px', 1 === preg_match( '/\.showcase-dot \{[^}]*width: 2\.5rem;\s*height: 2\.75rem;.*?height: 3px;/s', $homescss ) );

check( 'nav.js: đổ bóng khi cuộn quá 12 px, nghe cuộn ở chế độ passive, chỉ đổi lớp khi trạng thái thật sự đổi', 1 === preg_match( '/scrollY > 12;/', $navjs ) && str_contains( $navjs, "'scroll', update, { passive: true }" ) && str_contains( $navjs, 'if ( next !== stuck )' ) );
check( 'home.js: rê chuột chỉ tính với con trỏ CHUỘT (chạm trên cảm ứng không được làm trình chiếu đứng mãi)', 1 === preg_match( "/'pointerenter'.*?event\.pointerType === 'mouse'/s", $homejs ) );
check( 'home.js: tiêu điểm chỉ tính khi là tiêu điểm bàn phím (:focus-visible); rời khung thì chạy lại', str_contains( $homejs, "matches( ':focus-visible' )" ) && 1 === preg_match( "/'focusout'.*?focusing = false;\s*start\(\);/s", $homejs ) );
check( 'home.js: chỉ chạy khi không bị dừng bởi nút, rê chuột, tiêu điểm hoặc thẻ ẩn', 1 === preg_match( '/function start\(\) \{\s*if \( images\.length > 1 && ! timer && ! userPaused\(\) && ! hovering && ! focusing && ! document\.hidden \)/', $homejs ) );
check( 'home.js: bấm chấm đổi ảnh rồi đếm lại thời gian; chấm chỉ hiện khi có JS và từ 2 ảnh', 1 === preg_match( '/dot\.addEventListener\( \'click\', \(\) => \{\s*show\( i \);.*?stop\(\);\s*start\(\);/s', $homejs ) && str_contains( $homejs, 'dotsBox.hidden = false;' ) && str_contains( $homejs, 'dotsBox && images.length > 1' ) );
$projscss = (string) file_get_contents( $scss_dir . 'pages/_project.scss' );
$projjs   = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/src/js/modules/project.js' );

check( 'thư viện: thanh tiến độ của ảnh đang chọn chạy từ 0 → đầy trong --gallery-interval, chỉ khi khung có lớp is-counting', 1 === preg_match( '/\.is-counting &\.is-active span \{.*?animation: gallery-progress var\(--gallery-interval, 6\.5s\) linear forwards;/s', $projscss ) && 1 === preg_match( '/@keyframes gallery-progress \{\s*from \{\s*transform: scaleX\(0\);/', $projscss ) );
check( 'thư viện: nút tạm dừng ở góc trên trái, ≥ 44 px, biểu tượng đổi theo aria-pressed', 1 === preg_match( '/\.gallery-toggle \{\s*position: absolute;\s*top: 1rem;\s*left: 1rem;[^}]*width: 44px;\s*height: 44px;/s', $projscss ) && 1 === preg_match( '/\.gallery-toggle \{.*?&\[aria-pressed=\'true\'\] \{\s*\.icon-pause \{\s*display: none;/s', $projscss ) );
check( 'project.js: chu kỳ 6,5 s; chỉ chạy khi không có lý do dừng nào (nút/giảm chuyển động, rê chuột, tiêu điểm, ngoài khung nhìn, ảnh lớn, thẻ ẩn)', str_contains( $projjs, 'const INTERVAL = 6500;' ) && 1 === preg_match( '/const running = \(\) => total > 1 && ! document\.hidden && ! Object\.values\( holds \)\.some\( Boolean \);/', $projjs ) && 1 === preg_match( '/const holds = \{ user: reduced\.matches, hover: false, focus: false, away: true, lightbox: false \};/', $projjs ) );
check( 'project.js: ảnh tự chuyển KHÔNG đọc to (show(..., false)); ảnh do người dùng chọn đi qua go() có đọc to và đếm lại giờ', str_contains( $projjs, 'show( index + 1, false );' ) && 1 === preg_match( '/function go\( next \) \{\s*show\( next \);\s*startAuto\(\);/', $projjs ) && 0 === preg_match( '/addEventListener\( \'click\', \(\) => show\(/', $projjs ) );
check( 'project.js: rê chuột chỉ tính con trỏ chuột; tiêu điểm chỉ tính :focus-visible; rời thư viện thì chạy lại', 1 === preg_match( "/'pointerenter'.*?event\.pointerType === 'mouse'.*?setHold\( 'hover', true \)/s", $projjs ) && str_contains( $projjs, "matches( ':focus-visible' )" ) && str_contains( $projjs, "setHold( 'focus', false )" ) );
check( 'project.js: mở ảnh lớn thì dừng, đóng thì chạy lại; nút tạm dừng hiện khi có JS; giảm chuyển động bật thì khởi đầu ở trạng thái dừng', str_contains( $projjs, "setHold( 'lightbox', true );" ) && str_contains( $projjs, "lightbox.addEventListener( 'close', () => setHold( 'lightbox', false ) );" ) && str_contains( $projjs, 'toggle.hidden = false;' ) && str_contains( $projjs, 'user: reduced.matches' ) );
check( 'project.js: chỉ đặt lại đồng hồ khi một lý do thật sự đổi; thanh tiến độ chạy lại từ đầu (ép tính lại kiểu)', str_contains( $projjs, 'if ( holds[ name ] !== value ) {' ) && str_contains( $projjs, 'void root.offsetWidth;' ) );

$aboutscss   = (string) file_get_contents( $scss_dir . 'pages/_about.scss' );
$newsscss    = (string) file_get_contents( $scss_dir . 'pages/_news.scss' );
$careersscss = (string) file_get_contents( $scss_dir . 'pages/_careers.scss' );
$footerscss  = (string) file_get_contents( $scss_dir . 'components/_footer.scss' );
$crumbscss   = (string) file_get_contents( $scss_dir . 'components/_breadcrumb.scss' );
$contactscss = (string) file_get_contents( $scss_dir . 'pages/_contact.scss' );
$basescss    = (string) file_get_contents( $scss_dir . '_base.scss' );
$projectsscss = (string) file_get_contents( $scss_dir . 'pages/_projects.scss' );
$sectionscss = (string) file_get_contents( $scss_dir . 'components/_section.scss' );
$careers_tpl = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/templates/careers.php' );

check( 'nút/liên kết: chuyển cảnh chung 0,22 s cho màu chữ, nền, viền của mọi a, button, input, textarea, summary (bản thiết kế)', 1 === preg_match( '/^a,\s*button,\s*input,\s*textarea,\s*summary \{\s*transition:\s*color 0\.22s,\s*background-color 0\.22s,\s*border-color 0\.22s;/m', $basescss ) );
check( 'nút biểu tượng (tìm kiếm, menu): rê chuột đổi đỏ, hai vạch của nút menu theo màu chữ', 1 === preg_match( '/\.icon-button \{.*?&:hover \{\s*color: var\(--c-brand\);/s', $basescss ) && str_contains( $header, 'background: currentcolor;' ) );
check( 'menu: liên kết thường có gạch chân đỏ chạy ra khi rê chuột/tiêu điểm (nút có menu con thì không)', 1 === preg_match( '/\.nav > a:hover::after,\s*\.nav > a:focus-visible::after \{\s*transform: scaleX\(1\);/', $navscss ) );
check( 'nút "Khám phá công trình": vòng đen thành đỏ và xoay 45° trong 0,25 s', 1 === preg_match( '/transition:\s*background-color 0\.25s,\s*transform 0\.25s;/', $sectionscss ) && 1 === preg_match( '/&:hover \.round-arrow,\s*&:focus-visible \.round-arrow \{\s*background: var\(--c-brand\);\s*transform: rotate\(45deg\);/', $homescss ) );
check( 'nhãn "Từ bản vẽ → Đến công trình": mũi tên xoay 90° rồi dịch 6 px (0,32 s), chữ đổi màu mềm', 1 === preg_match( '/transform-origin: center;\s*transition: transform 0\.32s cubic-bezier\(0\.2, 0\.72, 0\.2, 1\);/', $homescss ) && 1 === preg_match( '/&:hover \.process-arrow,\s*&:focus-visible \.process-arrow \{\s*transform: rotate\(90deg\) translateX\(6px\);/', $homescss ) && 1 === preg_match( '/strong \{\s*transition: color 0\.22s;/', $homescss ) );
check( 'ảnh hero: rê chuột vào khung thì phóng 1,8% và đậm màu hơn (chỉ thiết bị có chuột)', 1 === preg_match( '/@media \(hover: hover\) \{\s*\.hero-frame:hover \.showcase-image \{\s*filter: saturate\(1\) contrast\(1\.035\);\s*transform: scale\(1\.018\);/', $homescss ) );
check( 'nút dừng chuyển động: rê chuột nền đen chữ trắng; đang dừng thì chữ đỏ', 1 === preg_match( '/\.motion-toggle \{.*?&:hover \{\s*color: #fff;\s*background: var\(--c-ink\);\s*border-color: var\(--c-ink\);\s*\}\s*&\[aria-pressed=\'true\'\] \{\s*color: var\(--c-brand\);/s', $homescss ) );
check( 'dải đối tác: rê chuột vào dải thì dừng chạy', 1 === preg_match( '/\.partner-marquee:hover \.partner-track \{\s*animation-play-state: paused;/', $homescss ) );
check( 'dải đối tác: hai mép mờ dần bằng mặt nạ gradient, ô không còn viền ngăn', 1 === preg_match( '/\.partner-marquee \{.*?-webkit-mask-image: linear-gradient\(90deg, transparent, #000 var\(--partner-fade\), #000 calc\(100% - var\(--partner-fade\)\), transparent\);\s*mask-image: linear-gradient\(90deg, transparent, #000 var\(--partner-fade\), #000 calc\(100% - var\(--partner-fade\)\), transparent\);/s', $homescss ) && ! preg_match( '/\.partner-logo \{[^}]*border-left/', $homescss ) );
check( 'dải đối tác: logo hiện đủ màu ngay từ đầu (không xám, không mờ); rê chuột thì phóng 6% trong 0,25 s', 1 === preg_match( '/\.partner-logo-img \{(?![^}]*(?:grayscale|opacity))[^}]*transition: transform 0\.25s;/s', $homescss ) && 1 === preg_match( '/&:hover \.partner-logo-img \{\s*transform: scale\(1\.06\);/', $homescss ) );
check( 'dải đối tác: logo to (cao tối đa 3,5 rem, từ cỡ tablet 4,75 rem; rộng tối đa 12 rem, từ cỡ tablet 15 rem)', 1 === preg_match( '/\.partner-logo-img \{.*?max-width: 12rem;\s*height: auto;\s*max-height: 3\.5rem;.*?@include up\(\$bp-md\) \{\s*max-width: 15rem;\s*max-height: 4\.75rem;/s', $homescss ) );
check( 'dải đối tác: vòng tròn viết tắt đổi nền đỏ thương hiệu chữ trắng, tên đổi đỏ nhạt khi rê chuột', 1 === preg_match( '/&:hover strong \{\s*color: var\(--c-label\);\s*\}\s*&:hover \.partner-monogram \{\s*color: #fff;\s*background: var\(--c-brand\);/', $homescss ) );
check( 'dải đối tác: bật giảm chuyển động thì bỏ mặt nạ, ẩn nhóm nhân đôi và xếp các đơn vị thành hàng xuống dòng', 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{\s*\.partner-marquee \{\s*-webkit-mask-image: none;\s*mask-image: none;\s*\}\s*\.partner-track \{\s*width: 100%;\s*\}\s*\.partner-group \{\s*flex-wrap: wrap;.*?&\[aria-hidden=\'true\'\] \{\s*display: none;/s', $homescss ) );
check( 'hàng lĩnh vực: chữ đổi đỏ nhạt của nhãn (không phải đỏ thương hiệu) như bản thiết kế', 1 === preg_match( '/&:hover \{\s*color: var\(--c-label\);\s*\}\s*&::after/', $homescss ) );
check( 'vòng tròn CTA: rê chuột/tiêu điểm thì nền trắng, chữ đỏ panel, xoay 45° và phóng 6% (0,28 s)', 1 === preg_match( '/transition:\s*transform 0\.28s,\s*background-color 0\.28s,\s*color 0\.28s,\s*border-color 0\.28s;\s*&:hover,\s*&:focus-visible \{\s*color: var\(--c-panel\);\s*background: #fff;\s*transform: rotate\(45deg\) scale\(1\.06\);/', $homescss ) );
check( 'vòng mũi tên ở góc ảnh thẻ dự án: rê chuột vào thẻ đổi nền đỏ, mũi tên trắng (0,2 s)', 1 === preg_match( '/transition:\s*background-color 0\.2s,\s*color 0\.2s;/', $projectsscss ) && 1 === preg_match( '/\.project-card a:hover \.circle-arrow,\s*\.project-card a:focus-visible \.circle-arrow \{\s*color: #fff;\s*background: var\(--c-brand\);/', $projectsscss ) );
check( 'chân trang: biểu tượng kết nối đổi đỏ và nhấc lên 2 px khi rê chuột', 1 === preg_match( '/> a \{\s*transition:\s*color 0\.22s,\s*border-color 0\.22s,\s*transform 0\.22s;\s*\}.*?> a:hover \{[^}]*transform: translateY\(-2px\);/s', $footerscss ) );
check( 'đường dẫn trang (breadcrumb) và nút cuộn xuống ở Về công ty: rê chuột đỏ như bản thiết kế (không phải đen)', 1 === preg_match( '/a:hover \{\s*color: var\(--c-brand\);/', $crumbscss ) && 1 === preg_match( '/\.about-scroll \{.*?&:hover \{\s*color: #fff;\s*background: var\(--c-brand\);\s*border-color: var\(--c-brand\);/s', $aboutscss ) );
check( 'bộ lọc tin: rê chuột có nền xám nhạt', 1 === preg_match( '/&:hover \{\s*color: var\(--c-ink\);\s*background: #f2f3ef;/', $newsscss ) );
check( 'nút "Xem chi tiết" vị trí tuyển dụng: có vòng tròn 45 px quanh mũi tên, rê chuột vòng đổ đỏ mũi tên trắng; markup có span.job-detail-arrow', 1 === preg_match( '/\.job-detail-arrow \{.*?width: 45px;\s*height: 45px;.*?border-radius: 50%;.*?\.job-detail-button:hover &,\s*\.job-detail-button:focus-visible & \{\s*color: #fff;\s*background: var\(--c-brand\);\s*border-color: var\(--c-brand\);/s', $careersscss ) && str_contains( $careers_tpl, '<span class="job-detail-arrow" aria-hidden="true">' ) );
check( 'nút gửi ở Liên hệ: rê chuột nền đen chữ trắng (không phải hồng nhạt)', 1 === preg_match( '/\.button-light \{.*?transition:\s*background-color 0\.2s ease,\s*color 0\.2s ease;.*?&:hover \{\s*color: #fff;\s*background: #202321;/s', $contactscss ) );

check( 'project.js: nút tạm dừng đảo trạng thái của người dùng; ra khỏi khung nhìn hoặc thẻ ẩn thì dừng, vào lại thì chạy', str_contains( $projjs, 'holds.user = ! holds.user;' ) && str_contains( $projjs, "setHold( 'away', ! entries[ entries.length - 1 ].isIntersecting )" ) && str_contains( $projjs, "document.addEventListener( 'visibilitychange', startAuto );" ) );
check( 'trang chủ: chữ H1 của hero hiện dần từ dưới lên 0,8 s, khung ảnh trượt 1 s trễ 0,1 s — chỉ khi KHÔNG bật giảm chuyển động', 1 === preg_match( '/@media \(prefers-reduced-motion: no-preference\) \{\s*\.hero-content h1 \{\s*animation: hero-arrive 0\.8s ease both;\s*\}\s*\.hero-frame \{\s*animation: hero-arrive-frame 1s ease 0\.1s both;/', $homescss ) );
check( 'trang chủ: khung ảnh hero (phần tử LCP) chỉ TRƯỢT, tuyệt đối không mờ dần (độ trong suốt 0 làm chậm LCP)', 1 === preg_match( '/@keyframes hero-arrive-frame \{\s*from \{\s*transform: translateY\(16px\);\s*\}\s*\}/', $homescss ) && 0 === preg_match( '/@keyframes hero-arrive-frame \{[^@]*opacity/', $homescss ) );
check( 'trang chủ: vòng nhấp nháy ở nút CTA lặp 2,7 s, toả 1 → 1,34 lần và mờ dần', 1 === preg_match( '/@keyframes cta-ring \{\s*0% \{\s*opacity: 0\.75;\s*transform: scale\(1\);\s*\}\s*70%,\s*100% \{\s*opacity: 0;\s*transform: scale\(1\.34\);/', $homescss ) && 1 === preg_match( '/animation: cta-ring 2\.7s ease-out infinite;/', $homescss ) );
check( 'trang chủ: vòng CTA ẩn hẳn khi bấm dừng chuyển động và khi bật giảm chuyển động (không để vòng đứng yên giữa chừng)', 1 === preg_match( '/\.is-paused \{\s*\.marquee-track,\s*\.partner-track \{\s*animation-play-state: paused;\s*\}\s*\.cta-circle::after \{\s*display: none;/', $homescss ) && 1 === preg_match( '/@media \(prefers-reduced-motion: reduce\) \{.*?\.cta-circle::after \{\s*display: none;/s', $homescss ) );
check( 'trang chủ: hàng lĩnh vực có đường kẻ đỏ quét từ trái khi rê chuột hoặc lấy tiêu điểm (transform, không đổi bố cục)', 1 === preg_match( '/\.service-preview-list \{.*?&::after \{[^}]*transform: scaleX\(0\);\s*transform-origin: left;\s*transition: transform 0\.3s ease;.*?&:hover::after,\s*&:focus-visible::after \{\s*transform: scaleX\(1\);/s', $homescss ) );

check( 'home.js: chấm đang chọn đánh dấu bằng aria-current khớp ảnh đang hiện', str_contains( $homejs, "dot.setAttribute( 'aria-current', 'true' )" ) && str_contains( $homejs, "dot.removeAttribute( 'aria-current' )" ) );

$de_link = static function ( DOMXPath $n ): array {
	$a = q( $n, '//div[' . cls( 'language-switch' ) . ']/a[@hreflang="de"]' );
	return $a->length ? array( $a->item( 0 )->getAttribute( 'href' ), $a->item( 0 )->hasAttribute( 'data-lang-missing' ) ) : array();
};
$switch_cases = array(
	'dự án'                  => array( 'single-du_an', array( 'VG_FX_ID' => '104' ), '/de/du-an/' ),
	'loại công trình'        => array( 'taxonomy-loai_cong_trinh', array( 'VG_FX_TERM' => 'giao-duc' ), '/de/du-an/' ),
	'tin'                    => array( 'single-tin_tuc', array( 'VG_FX_ID' => '301' ), '/de/tin-tuc/' ),
	'chuyên mục'             => array( 'taxonomy-chuyen_muc', array( 'VG_FX_TERM' => 'su-kien' ), '/de/tin-tuc/' ),
	'vị trí tuyển dụng'      => array( 'single-vi_tri', array( 'VG_FX_ID' => '401' ), '/de/tuyen-dung/' ),
	'ứng tuyển'              => array( 'templates/apply', array( 'VG_FX_ID' => '507', 'VG_FX_GET' => 'id=401' ), '/de/tuyen-dung/' ),
	'trang Về công ty'       => array( 'templates/about', array( 'VG_FX_ID' => '501' ), '/de/' ),
	'trang chủ'              => array( 'front-page', array(), '/de/' ),
);
foreach ( $switch_cases as $label => [ $template, $env, $fallback ] ) {
	$miss = render( $template, false, 'vi', array_merge( $env, array( 'VG_FX_MISSING' => 'de' ) ) );
	same( "chuyển ngôn ngữ ({$label}) chưa có bản dịch: DE trỏ tới {$fallback} và đánh dấu missing", array( $fallback, true ), $de_link( $miss ) );
	same( "chuyển ngôn ngữ ({$label}): ngôn ngữ đang xem (VI) không bị đánh dấu missing", 0, q( $miss, '//div[' . cls( 'language-switch' ) . ']/a[@hreflang="vi" and @data-lang-missing]' )->length );
	$have = render( $template, false, 'vi', $env );
	same( "chuyển ngôn ngữ ({$label}) đã có bản dịch: liên kết thẳng của WPML, không đánh dấu", array( '/de/', false ), $de_link( $have ) );
}
$de_miss = render( 'front-page', false, 'de', array( 'VG_FX_MISSING' => 'vi' ) );
same( 'chuyển ngôn ngữ: từ trang DE sang VI chưa có bản dịch cũng đánh dấu missing (đối xứng)', array( '/', true ), array( q( $de_miss, '//div[' . cls( 'language-switch' ) . ']/a[@hreflang="vi"]' )->item( 0 )->getAttribute( 'href' ), q( $de_miss, '//div[' . cls( 'language-switch' ) . ']/a[@hreflang="vi"]' )->item( 0 )->hasAttribute( 'data-lang-missing' ) ) );
same( 'chuyển ngôn ngữ: ngôn ngữ đang xem mang aria-current', 1, q( $de_miss, '//div[' . cls( 'language-switch' ) . ']/a[@hreflang="de" and @aria-current="true"]' )->length );

$abs = array( 'VG_FX_ABS' => '1' );
$meta = static fn( DOMXPath $n, string $q ): string => $n->query( $q )->length ? ( $n->query( $q )->item( 0 )->getAttribute( 'content' ) ?: $n->query( $q )->item( 0 )->getAttribute( 'href' ) ) : '';
$ld   = static function ( DOMXPath $n, string $type ): array {
	foreach ( $n->query( '//script[@type="application/ld+json"]' ) as $s ) {
		$d = json_decode( $s->textContent, true );
		if ( is_array( $d ) && $type === ( $d['@type'] ?? '' ) ) {
			return $d;
		}
	}
	return array();
};

$h = render( 'front-page', false, 'vi', $abs );
same( 'SEO trang chủ: tiêu đề "VGARCO — khẩu hiệu"', 'VGARCO — Tư vấn thiết kế, giám sát và quản lý dự án xây dựng', trim( q( $h, '//title' )->item( 0 )->textContent ) );
check( 'SEO trang chủ: có mô tả mặc định, không dài quá 160 ký tự', '' !== $meta( $h, '//meta[@name="description"]' ) && mb_strlen( $meta( $h, '//meta[@name="description"]' ) ) <= 160 );
same( 'SEO trang chủ: canonical là địa chỉ gốc website', 'https://vgarco.test/', $meta( $h, '//link[@rel="canonical"]' ) );
same( 'SEO trang chủ: og:title và og:url', array( 'VGARCO — Tư vấn thiết kế, giám sát và quản lý dự án xây dựng', 'https://vgarco.test/' ), array( $meta( $h, '//meta[@property="og:title"]' ), $meta( $h, '//meta[@property="og:url"]' ) ) );
same( 'SEO trang chủ: robots cho phép lập chỉ mục (production)', 'max-image-preview:large', $meta( $h, '//meta[@name="robots"]' ) );
$org = $ld( $h, 'Organization' );
same( 'SEO trang chủ: JSON-LD Organization có tên, điện thoại, địa chỉ, logo', array( 'Công ty TNHH Tư vấn Xây dựng VGARCO', '+84988961666', 'PostalAddress', 'https://vgarco.test/assets/images/logo.svg' ), array( $org['name'] ?? '', $org['telephone'] ?? '', $org['address']['@type'] ?? '', $org['logo'] ?? '' ) );
same( 'SEO trang chủ: không có BreadcrumbList', array(), $ld( $h, 'BreadcrumbList' ) );

$images = ROOT . '/wp-content/themes/vgarco/assets/images/';
foreach ( array( 'favicon-32.png' => array( 32, 32 ), 'apple-touch-icon.png' => array( 180, 180 ), 'icon-192.png' => array( 192, 192 ), 'icon-512.png' => array( 512, 512 ), 'share-default-vi.png' => array( 1200, 630 ), 'share-default-de.png' => array( 1200, 630 ) ) as $file => $dim ) {
	$info = is_file( $images . $file ) ? getimagesize( $images . $file ) : false;
	same( "biểu tượng/ảnh chia sẻ: {$file} là PNG {$dim[0]}×{$dim[1]}", array( $dim[0], $dim[1], IMAGETYPE_PNG ), $info ? array( $info[0], $info[1], $info[2] ) : array() );
}
$svg_path = static fn( string $f ): string => preg_match( '/<path fill="#c30000" d="([^"]+)"/', (string) @file_get_contents( $images . $f ), $m ) ? $m[1] : '';
check( 'favicon.svg: cùng đường nét với logo.svg, viewBox 1000, không chứa ảnh/script', '' !== $svg_path( 'favicon.svg' ) && $svg_path( 'favicon.svg' ) === $svg_path( 'logo.svg' ) && str_contains( (string) file_get_contents( $images . 'favicon.svg' ), 'viewBox="0 0 1000 1000"' ) && ! preg_match( '/<(image|script|style|text)\b/', (string) file_get_contents( $images . 'favicon.svg' ) ) );

$link_icons = static function ( DOMXPath $n ): array {
	$out = array();
	foreach ( $n->query( '//link[@rel="icon" or @rel="apple-touch-icon"]' ) as $l ) {
		$out[] = $l->getAttribute( 'rel' ) . '|' . $l->getAttribute( 'sizes' ) . '|' . $l->getAttribute( 'href' );
	}
	return $out;
};
same(
	'favicon: chưa chọn biểu tượng trang web thì dùng bộ của theme (SVG, 32, 192, apple-touch)',
	array( 'icon|any|/assets/images/favicon.svg', 'icon|32x32|/assets/images/favicon-32.png', 'icon|192x192|/assets/images/icon-192.png', 'apple-touch-icon||/assets/images/apple-touch-icon.png' ),
	$link_icons( $h )
);
same( 'favicon: SVG khai báo type image/svg+xml', 'image/svg+xml', (string) q( $h, '//link[@rel="icon" and @sizes="any"]' )->item( 0 )->getAttribute( 'type' ) );
$own_icon = render( 'front-page', false, 'vi', array_merge( $abs, array( 'VG_FX_SITE_ICON' => '1' ) ) );
same( 'favicon: quản trị đã chọn biểu tượng riêng thì giữ nguyên, theme không chèn SVG hay ghi đè', array( 'icon|32x32|/uploads/icon-rieng.png', 'icon|192x192|/uploads/icon-rieng.png', 'apple-touch-icon||/uploads/icon-rieng.png' ), $link_icons( $own_icon ) );

check( 'ảnh chia sẻ: có ảnh mặc định trong Cấu hình thì og:image lấy ảnh đó', str_contains( $meta( $h, '//meta[@property="og:image"]' ), 'ambassador-05' ) );
$no_hero = render( 'front-page', false, 'vi', array_merge( $abs, array( 'VG_FX_NO_HERO' => '1' ) ) );
same(
	'ảnh chia sẻ: chưa chọn ảnh mặc định thì dùng thẻ thương hiệu của theme (VI) 1200×630',
	array( 'https://vgarco.test/assets/images/share-default-vi.png', '1200', '630', 'VGARCO', 'summary_large_image' ),
	array( $meta( $no_hero, '//meta[@property="og:image"]' ), $meta( $no_hero, '//meta[@property="og:image:width"]' ), $meta( $no_hero, '//meta[@property="og:image:height"]' ), $meta( $no_hero, '//meta[@property="og:image:alt"]' ), $meta( $no_hero, '//meta[@name="twitter:card"]' ) )
);
$no_hero_de = render( 'front-page', false, 'de', array_merge( $abs, array( 'VG_FX_NO_HERO' => '1' ) ) );
same( 'ảnh chia sẻ: bản tiếng Đức dùng thẻ tiếng Đức', 'https://vgarco.test/assets/images/share-default-de.png', $meta( $no_hero_de, '//meta[@property="og:image"]' ) );
$no_hero_job = render( 'single-vi_tri', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '401', 'VG_FX_NO_HERO' => '1' ) ) );
same( 'ảnh chia sẻ: trang không có ảnh riêng (vị trí tuyển dụng) cũng có thẻ mặc định, mô tả ảnh là VGARCO', array( 'https://vgarco.test/assets/images/share-default-vi.png', 'VGARCO' ), array( $meta( $no_hero_job, '//meta[@property="og:image"]' ), $meta( $no_hero_job, '//meta[@property="og:image:alt"]' ) ) );

$pd = render( 'single-du_an', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '104' ) ) );
same( 'SEO dự án: tiêu đề "Tên — Dự án — VGARCO"', 'Đài kiểm soát không lưu Đồng Hới — Dự án — VGARCO', trim( q( $pd, '//title' )->item( 0 )->textContent ) );
check( 'SEO dự án: không có mo_ta_seo thì mô tả lấy từ nội dung', str_starts_with( $meta( $pd, '//meta[@name="description"]' ), 'Dự án đài kiểm soát không lưu' ) );
same( 'SEO dự án: canonical là địa chỉ dự án', 'https://vgarco.test/du-an/104/', $meta( $pd, '//link[@rel="canonical"]' ) );
check( 'SEO dự án: og:image tuyệt đối kèm kích thước và mô tả ảnh', str_starts_with( $meta( $pd, '//meta[@property="og:image"]' ), 'https://' ) && '1200' === $meta( $pd, '//meta[@property="og:image:width"]' ) && 'Đài kiểm soát không lưu Đồng Hới' === $meta( $pd, '//meta[@property="og:image:alt"]' ) );
$pd_avif = render( 'single-du_an', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '104', 'VG_FX_AVIF_SIZES' => '1' ) ) );
check( 'ảnh chia sẻ: cỡ 1200 là AVIF thì og:image dùng bản gốc JPEG (mạng xã hội không đọc chắc AVIF)', 1 === preg_match( '#^https://vgarco\.test/img/[^?]+\.jpe?g$#i', $meta( $pd_avif, '//meta[@property="og:image"]' ) ) );
$pd_avif_all = render( 'single-du_an', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '104', 'VG_FX_AVIF_ALL' => '1' ) ) );
same(
	'ảnh chia sẻ: mọi cỡ đều là AVIF thì dùng thẻ thương hiệu PNG 1200×630',
	array( 'https://vgarco.test/assets/images/share-default-vi.png', '1200', '630', 'VGARCO' ),
	array( $meta( $pd_avif_all, '//meta[@property="og:image"]' ), $meta( $pd_avif_all, '//meta[@property="og:image:width"]' ), $meta( $pd_avif_all, '//meta[@property="og:image:height"]' ), $meta( $pd_avif_all, '//meta[@property="og:image:alt"]' ) )
);
same( 'SEO dự án: og:type website, locale vi_VN với bản thay thế de_DE', array( 'website', 'vi_VN', 'de_DE' ), array( $meta( $pd, '//meta[@property="og:type"]' ), $meta( $pd, '//meta[@property="og:locale"]' ), $meta( $pd, '//meta[@property="og:locale:alternate"]' ) ) );
$bc = $ld( $pd, 'BreadcrumbList' );
same( 'SEO dự án: BreadcrumbList 3 mục, địa chỉ tuyệt đối', array( 3, 'https://vgarco.test/', 'https://vgarco.test/du-an/104/' ), array( count( $bc['itemListElement'] ?? array() ), $bc['itemListElement'][0]['item'] ?? '', $bc['itemListElement'][2]['item'] ?? '' ) );
same( 'SEO dự án: không có JSON-LD Organization (chỉ trang chủ)', array(), $ld( $pd, 'Organization' ) );
$pd2 = render( 'single-du_an', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '106' ) ) );
same( 'SEO dự án: có mo_ta_seo thì dùng mo_ta_seo', 'Mô tả SEO riêng của Bảo tàng Lịch sử Quân đội nhân dân Lào.', $meta( $pd2, '//meta[@name="description"]' ) );

$cat = render( 'archive-du_an', false, 'vi', $abs );
same( 'SEO danh mục: tiêu đề không lặp "Dự án — Dự án"', 'Dự án — VGARCO', trim( q( $cat, '//title' )->item( 0 )->textContent ) );
same( 'SEO danh mục: canonical là trang danh mục', 'https://vgarco.test/du-an/', $meta( $cat, '//link[@rel="canonical"]' ) );
$tax = render( 'taxonomy-loai_cong_trinh', false, 'vi', array_merge( $abs, array( 'VG_FX_TERM' => 'giao-duc' ) ) );
same( 'SEO loại công trình: tiêu đề "Loại — Dự án — VGARCO"', 'giao-duc — Dự án — VGARCO', trim( q( $tax, '//title' )->item( 0 )->textContent ) );

$nw = render( 'single-tin_tuc', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '301' ) ) );
check( 'SEO tin: og:type=article, có article:published_time', 'article' === $meta( $nw, '//meta[@property="og:type"]' ) && '' !== $meta( $nw, '//meta[@property="article:published_time"]' ) );
check( 'SEO tin: tiêu đề có mục "Tin tức"', str_ends_with( trim( q( $nw, '//title' )->item( 0 )->textContent ), '— Tin tức — VGARCO' ) );

$jo = render( 'single-vi_tri', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '401' ) ) );
$jp = $ld( $jo, 'JobPosting' );
same( 'SEO vị trí đang mở: có JobPosting (tiêu đề, loại hình, tổ chức)', array( 'Kiến trúc sư thiết kế', 'FULL_TIME', 'Công ty TNHH Tư vấn Xây dựng VGARCO' ), array( $jp['title'] ?? '', $jp['employmentType'] ?? '', $jp['hiringOrganization']['name'] ?? '' ) );
check( 'SEO vị trí đang mở: mô tả HTML có phần công việc, yêu cầu', str_contains( $jp['description'] ?? '', '<ul><li>' ) );
foreach ( array( '404' => 'quá hạn', '405' => 'đã đóng' ) as $closed => $why ) {
	$jc = render( 'single-vi_tri', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => $closed ) ) );
	same( "SEO vị trí {$why}: KHÔNG có JobPosting", array(), $ld( $jc, 'JobPosting' ) );
}
$cr = render( 'templates/careers', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '506' ) ) );
same( 'SEO trang Tuyển dụng: không có JobPosting (chỉ trang chi tiết mới có)', array(), $ld( $cr, 'JobPosting' ) );

$ap = render( 'templates/apply', false, 'vi', array_merge( $abs, array( 'VG_FX_ID' => '507', 'VG_FX_GET' => 'id=401' ) ) );
check( 'SEO trang Ứng tuyển: noindex (nhưng vẫn cho theo liên kết)', str_contains( $meta( $ap, '//meta[@name="robots"]' ), 'noindex' ) && ! str_contains( $meta( $ap, '//meta[@name="robots"]' ), 'nofollow' ) );
$nf = render( '404', false, 'vi', array_merge( $abs, array( 'VG_FX_URI' => '/x/' ) ) );
check( 'SEO 404: noindex và không có canonical', str_contains( $meta( $nf, '//meta[@name="robots"]' ), 'noindex' ) && 0 === q( $nf, '//link[@rel="canonical"]' )->length );
check( 'SEO 404: tiêu đề tiếng Việt, không phải "Page not found"', str_starts_with( trim( q( $nf, '//title' )->item( 0 )->textContent ), 'Không tìm thấy trang' ) );
$st = render( 'front-page', false, 'vi', array_merge( $abs, array( 'VG_FX_ENV' => 'staging' ) ) );
check( 'SEO staging: noindex VÀ nofollow (toàn bộ môi trường không phải production)', str_contains( $meta( $st, '//meta[@name="robots"]' ), 'noindex' ) && str_contains( $meta( $st, '//meta[@name="robots"]' ), 'nofollow' ) );
$dh = render( 'front-page', false, 'de', $abs );
same( 'SEO tiếng Đức: og:locale de_DE, bản thay thế vi_VN', array( 'de_DE', 'vi_VN' ), array( $meta( $dh, '//meta[@property="og:locale"]' ), $meta( $dh, '//meta[@property="og:locale:alternate"]' ) ) );

$p = render( 'page' );
common_checks( $p, 'trang chung' );
same( 'trang chung: h1 là tiêu đề trang', 'Bài thử', trim( q( $p, '//h1' )->item( 0 )->textContent ) );
check( 'trang chung: nội dung nằm trong .entry-content của bài viết .page-basic', 1 === q( $p, '//article[' . cls( 'page-basic' ) . ']/div[' . cls( 'entry-content' ) . ']/p[contains(., "Nội dung thử")]' )->length );
check( 'trang chung: đường dẫn vị trí kết thúc bằng tiêu đề, mục cuối là aria-current', 1 === q( $p, '//nav[' . cls( 'breadcrumb' ) . ']//li[@aria-current="page" and contains(., "Bài thử")]' )->length );

$enqueue_php = (string) file_get_contents( ROOT . '/wp-content/themes/vgarco/inc/enqueue.php' );
check( 'preload phông: in ở wp_head với mức ưu tiên 2 (mức 1 bị WordPress bỏ qua khi đang lặp)', 1 === preg_match( "/add_action\(\s*'wp_head',.*?printf\( '<link rel=\"preload\".*?\},\s*2\s*\);/s", $enqueue_php ) );
check( 'preload phông: thẻ có crossorigin (thiếu thì trình duyệt tải phông hai lần)', str_contains( $enqueue_php, 'as="font" type="font/woff2" crossorigin' ) );

echo "\n";
if ( $fail ) {
	echo 'THẤT BẠI ' . count( $fail ) . ' / ' . ( $pass + count( $fail ) ) . "\n";
	foreach ( $fail as $f ) {
		echo "  ✗ {$f}\n";
	}
	exit( 1 );
}
echo "ĐẠT {$pass} / {$pass} phép kiểm\n";
