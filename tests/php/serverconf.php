<?php

define( 'ROOT', dirname( __DIR__, 2 ) );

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

$prov = (string) file_get_contents( ROOT . '/scripts/ops/provision.sh' );

preg_match( '/security-headers\.inc [^\n]*<<\'EOF\'[^\n]*\n(.*?)\nEOF/s', $prov, $block );
check( 'có tệp tiêu đề bảo mật do provision.sh sinh', ! empty( $block[1] ) );
preg_match_all( '/^add_header (\S+) (?:"(.*)"|(\$vg_csp)) always;$/m', $block[1] ?? '', $found, PREG_SET_ORDER );
$headers = array();
foreach ( $found as $h ) {
	$headers[ $h[1] ] = '' !== ( $h[3] ?? '' ) ? '$vg_csp' : $h[2];
}
foreach ( array( 'Strict-Transport-Security', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy', 'Content-Security-Policy' ) as $name ) {
	check( "tiêu đề {$name} có mặt và luôn gửi (always)", isset( $headers[ $name ] ) );
}
check( 'HSTS tối thiểu 1 năm', 1 === preg_match( '/max-age=(\d+)/', $headers['Strict-Transport-Security'] ?? '', $m ) && (int) $m[1] >= 31536000 );
same( 'nosniff', 'nosniff', $headers['X-Content-Type-Options'] ?? '' );
check( 'CSP lấy từ biến $vg_csp', '$vg_csp' === ( $headers['Content-Security-Policy'] ?? '' ) );

preg_match( '/map "([^"]*)" \$vg_csp \{\n\s*default "(.*?)";\n(.*?)\n\}/s', $prov, $map );
check( 'có bảng map $vg_csp', ! empty( $map[2] ) );
$csp = $map[2] ?? '';
$dirs = array();
foreach ( explode( ';', $csp ) as $part ) {
	$bits = preg_split( '/\s+/', trim( $part ) );
	if ( $bits && '' !== $bits[0] ) {
		$dirs[ array_shift( $bits ) ] = $bits;
	}
}
same( 'CSP: mặc định chỉ cùng nguồn', array( "'self'" ), $dirs['default-src'] ?? array() );
check( 'CSP: script chỉ cùng nguồn (không unsafe-inline, không unsafe-eval, không miền ngoài)', isset( $dirs['script-src'] ) && ! array_intersect( array( "'unsafe-inline'", "'unsafe-eval'", '*', 'https:' ), $dirs['script-src'] ) );
check( 'CSP: cho phép speculation rules của WordPress', in_array( "'inline-speculation-rules'", $dirs['script-src'] ?? array(), true ) );
check( 'CSP: ảnh cho phép data: (ảnh mã bảo mật)', in_array( 'data:', $dirs['img-src'] ?? array(), true ) );
same( 'CSP: không nhúng được vào trang khác', array( "'self'" ), $dirs['frame-ancestors'] ?? array() );
same( 'CSP: biểu mẫu chỉ gửi về chính site', array( "'self'" ), $dirs['form-action'] ?? array() );
same( 'CSP: không cho plugin/đối tượng', array( "'none'" ), $dirs['object-src'] ?? array() );
same( 'CSP: base-uri chỉ cùng nguồn', array( "'self'" ), $dirs['base-uri'] ?? array() );

preg_match_all( '/"~(.*?)"\s+"";/', $map[3] ?? '', $skips );
$skip = static function ( string $uri, string $cookie = '' ) use ( $skips ): bool {
	foreach ( $skips[1] as $pattern ) {
		if ( preg_match( '~' . str_replace( '~', '\~', $pattern ) . '~', $uri . '|' . $cookie ) ) {
			return true;
		}
	}
	return false;
};
same( 'CSP không áp dụng ở /wp-admin/', true, $skip( '/wp-admin/post.php' ) );
same( 'CSP không áp dụng ở /wp-admin/admin-ajax.php', true, $skip( '/wp-admin/admin-ajax.php' ) );
same( 'CSP không áp dụng ở trang đăng nhập', true, $skip( '/wp-login.php' ) );
same( 'CSP không áp dụng cho người đã đăng nhập (thanh quản trị)', true, $skip( '/index.php', 'a=1; wordpress_logged_in_abc=xyz' ) );
same( 'CSP áp dụng cho khách ở trang chủ', false, $skip( '/index.php', 'pll_language=vi' ) );
same( 'CSP áp dụng cho khách ở trang dự án', false, $skip( '/index.php' ) );
same( 'CSP áp dụng cho khách ở REST', false, $skip( '/index.php', '' ) );
same( 'đường dẫn giống /wp-admin nhưng không phải thì vẫn áp dụng CSP', false, $skip( '/du-an/wp-admin-case/' ) );

preg_match( '/ghi_tep "\/etc\/nginx\/conf\.d\/\$\{SITE\}\.conf".*?\nEOF/s', $prov, $vhost );
$vh = $vhost[0] ?? '';
check( 'khối vhost đọc được', '' !== $vh );
same( 'vhost nạp tệp tiêu đề bảo mật ở cấp server và ở hai khối tệp tĩnh (có mã băm; ảnh tải lên và ảnh của theme)', 3, substr_count( $vh, 'include /etc/nginx/vgarco/security-headers.inc;' ) );
check( 'ảnh tải lên và ảnh của theme cache 30 ngày (max-age=2592000) cùng tệp tiêu đề', 1 === preg_match( '/location ~\* \^\/wp-content\/\(uploads\|themes\/vgarco\/assets\)\/\.\+\\\\\.\(avif\|webp\|jpe\?g\|png\|gif\|svg\|ico\|woff2\?\)\\\\\$ \{\s*expires 30d;\s*add_header Cache-Control "public, max-age=2592000";\s*include \/etc\/nginx\/vgarco\/security-headers\.inc;/', $vh ) );
check( 'khối tệp có mã băm đặt Cache-Control immutable cùng tệp tiêu đề (add_header trong location thay thế tiêu đề thừa kế)', 1 === preg_match( '/location ~\* \^\/wp-content\/themes\/vgarco\/dist\/.*?add_header Cache-Control.*?security-headers\.inc;/s', $vh ) );
check( 'tải ảnh lớn có đủ thời gian: pool PHP-FPM đặt max_execution_time 90 và Nginx fastcgi_read_timeout 90s (dưới giới hạn 100 giây của Cloudflare)', str_contains( $prov, 'php_admin_value[max_execution_time] = 90' ) && 1 === preg_match( '/fastcgi_read_timeout 90s;\s*fastcgi_pass/', $vh ) );
check( 'chỉ nghe cổng 443, không mở 80',! str_contains( $vh, 'listen 80' ) );

$pos_origin = strpos( $prov, 'ORIGIN_PEM" && -s "$ORIGIN_KEY"' );
$pos_le     = strpos( $prov, 'elif [[ -f "${CERT_DIR}/fullchain.pem" ]]' );
$pos_self   = strpos( $prov, 'selfsigned.pem' );
check( 'thứ tự chọn chứng chỉ: Origin CA, rồi Let\'s Encrypt, rồi tự ký', false !== $pos_origin && false !== $pos_le && false !== $pos_self && $pos_origin < $pos_le && $pos_le < $pos_self );
check( 'cổng 80 đóng nên lời nhắc hướng tới Origin CA', str_contains( $prov, 'Origin CA' ) && str_contains( $prov, 'Cổng 80 đóng' ) );
check( 'không đặt khóa Origin CA trong Git (đường dẫn trên máy chủ, không có khóa trong kịch bản)', ! str_contains( $prov, 'BEGIN PRIVATE KEY' ) );

check( 'packages: cài cron (ảnh Ubuntu tối giản của nhà cung cấp VPS không có sẵn; thiếu thì WP-Cron không bao giờ chạy vì DISABLE_WP_CRON)', 1 === preg_match( '/PKGS=\([^)]*\bcron\b/', $prov ) );
check( 'cron: bật dịch vụ cron trước khi ghi lịch', str_contains( $prov, "phase_on cron && {\n  log \"cron: WP-Cron thật mỗi 5 phút, làm mới IP Cloudflare hằng tuần\"\n  run systemctl enable --now cron\n" ) );
check( 'packages: bật tự cài bản vá (ảnh của nhà cung cấp để 20auto-upgrades bằng 0)', str_contains( $prov, "ghi_tep /etc/apt/apt.conf.d/20auto-upgrades 0644 root:root <<'EOF' || true\nAPT::Periodic::Update-Package-Lists \"1\";\nAPT::Periodic::Unattended-Upgrade \"1\";\nEOF" ) );
check( 'danh sách bước của provision.sh có backup, đứng sau cron', str_contains( $prov, 'PHASE_LIST="packages,users,ssh,firewall,php,mariadb,redis,nginx,cron,backup"' ) );
preg_match( '/phase_on backup && \{(.*?)\n\}\n/s', $prov, $bk );
$bk = $bk[1] ?? '';
check( 'bước backup tồn tại', '' !== $bk );
check( 'backup: lịch 19:30 UTC (02:30 giờ Việt Nam; cron của Ubuntu bỏ qua CRON_TZ trong /etc/cron.d), chạy bằng root', str_contains( $bk, '30 19 * * * root /usr/local/sbin/vgarco-backup' ) && ! str_contains( $bk, 'CRON_TZ' ) );
check( 'backup: cài tệp cạnh provision.sh với quyền 0750 root', str_contains( $bk, 'install -m 0750 -o root -g root "$SCRIPT_DIR/backup.sh" /usr/local/sbin/vgarco-backup' ) );
check( 'backup: tệp khóa riêng 0600 và chỉ tạo khi chưa có (không ghi đè khóa đã điền)', str_contains( $bk, 'if [[ ! -f "${SECRETS_DIR}/backup.env" ]]' ) && str_contains( $bk, 'backup.env" 0600 root:root' ) );
check( 'backup: mẫu không khai báo khóa rỗng (chỉ dòng chú thích)', ! preg_match( '/^(RESTIC_PASSWORD|RESTIC_REPOSITORY|AWS_ACCESS_KEY_ID|AWS_SECRET_ACCESS_KEY|HEARTBEAT_URL)=/m', $bk ) );
check( 'backup: xoay vòng nhật ký', str_contains( $bk, '/etc/logrotate.d/vgarco-backup' ) );
check( 'gói restic được cài ở bước packages', 1 === preg_match( '/PKGS=\(.*?\brestic\b/s', $prov ) );
check( 'gói libheif-plugin-aomenc được cài (Ubuntu tách bộ mã hóa AV1 khỏi libheif; --no-install-recommends bỏ nó, thiếu thì Imagick không ghi được AVIF)', 1 === preg_match( '/PKGS=\([^)]*\blibheif-plugin-aomenc\b/', $prov ) );
check( 'gói rsyslog được cài ở bước packages (ảnh Ubuntu tối giản của nhà cung cấp VPS không có; thiếu thì bước firewall dừng ở "invalid user syslog")', 1 === preg_match( '/PKGS=\([^)]*\brsyslog\b/', $prov ) );
check( 'bước packages ghi thử AVIF bằng Imagick, thoát mã 1 nếu không ghi được (queryFormats không chứng tỏ có bộ mã hóa)', str_contains( $prov, 'setImageFormat("avif"); exit(strlen($i->getImageBlob()) > 0 ? 0 : 1);\' 2>/dev/null; then' . "\n" . '    echo "DỪNG: Imagick không ghi được AVIF' ) && str_contains( $prov, 'cho ảnh tải lên." >&2' . "\n    exit 1\n  fi\n" ) );

$backup = (string) file_get_contents( ROOT . '/scripts/ops/backup.sh' );
check( 'backup.sh: kho giữ 7 ngày, 4 tuần, 3 tháng', str_contains( $backup, '--keep-daily 7 --keep-weekly 4 --keep-monthly 3 --prune' ) );
check( 'backup.sh: thứ tự thực hiện mysqldump trước restic backup', strpos( $backup, 'mysqldump' ) < strpos( $backup, 'restic backup' ) );
check( 'backup.sh: umask 077 (bản sao CSDL không đọc được bởi người khác)', str_contains( $backup, 'umask 077' ) );
check( 'backup.sh: báo /fail khi lỗi', str_contains( $backup, 'ping_heartbeat /fail' ) );
check( 'backup.sh: không có mật khẩu viết cứng', ! preg_match( '/RESTIC_PASSWORD=[^$"\s]/', $backup ) );

if ( $fail ) {
	foreach ( $fail as $line ) {
		echo "  ✗ {$line}\n";
	}
	echo 'THẤT BẠI ' . count( $fail ) . ' / ' . ( $pass + count( $fail ) ) . "\n";
	exit( 1 );
}
echo "ĐẠT {$pass}/{$pass}\n";
