<?php

defined( 'ABSPATH' ) || exit;

const VGARCO_UI_TEXT_MAX = 2000;

function vgarco_ui_unquote_po( string $line ): string {
	$body = substr( trim( $line ), 1, -1 );
	return strtr(
		$body,
		array(
			'\\\\' => '\\',
			'\\"'  => '"',
			'\\n'  => "\n",
			'\\t'  => "\t",
		)
	);
}

function vgarco_ui_parse_pot( string $pot ): array {
	$entries = array();
	$blocks  = preg_split( '/\r?\n\r?\n/', trim( $pot ) ) ?: array();
	foreach ( $blocks as $block ) {
		$refs    = array();
		$fields  = array();
		$current = null;
		foreach ( preg_split( '/\r?\n/', $block ) ?: array() as $line ) {
			if ( str_starts_with( $line, '#:' ) ) {
				foreach ( preg_split( '/\s+/', trim( substr( $line, 2 ) ) ) ?: array() as $ref ) {
					if ( '' !== $ref ) {
						$refs[] = (string) preg_replace( '/:\d+$/', '', $ref );
					}
				}
				continue;
			}
			if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+(".*")$/', $line, $m ) ) {
				$current            = $m[1];
				$fields[ $current ] = vgarco_ui_unquote_po( $m[2] );
				continue;
			}
			if ( null !== $current && str_starts_with( $line, '"' ) ) {
				$fields[ $current ] .= vgarco_ui_unquote_po( $line );
			}
		}
		$msgid = $fields['msgid'] ?? '';
		if ( '' === $msgid || isset( $fields['msgctxt'] ) ) {
			continue;
		}
		$entries[] = array(
			'msgid'  => $msgid,
			'plural' => $fields['msgid_plural'] ?? '',
			'refs'   => array_values( array_unique( $refs ) ),
		);
	}
	return $entries;
}

function vgarco_ui_placeholders( string $text ): array {
	preg_match_all( '/%(?:\d+\$)?[sd]|\{[a-z_]+\}/', $text, $m );
	$list = $m[0];
	sort( $list );
	return $list;
}

function vgarco_ui_tags( string $text ): array {
	preg_match_all( '/<\/?[a-z][a-z0-9]*(?:\s[^<>]*)?>/i', $text, $m );
	$list = $m[0];
	sort( $list );
	return $list;
}

function vgarco_ui_clean( string $value, string $original ): string {
	$value   = str_replace( array( "\r\n", "\r" ), "\n", $value );
	$allowed = array_unique( vgarco_ui_tags( $original ) );
	$value   = (string) preg_replace_callback(
		'/<\/?[a-z!][^<>]*>?/i',
		static fn( array $m ): string => in_array( $m[0], $allowed, true ) ? $m[0] : '',
		$value
	);
	$value = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
	if ( ! str_contains( $original, "\n" ) ) {
		$value = (string) preg_replace( '/\s*\n\s*/', ' ', $value );
	}
	$value = trim( (string) preg_replace( '/[ \t]+\n/', "\n", $value ) );
	return mb_substr( $value, 0, VGARCO_UI_TEXT_MAX );
}

function vgarco_ui_problem( string $value, string $original ): string {
	if ( '' === $value ) {
		return '';
	}
	if ( vgarco_ui_placeholders( $value ) !== vgarco_ui_placeholders( $original ) ) {
		$need = implode( ' ', array_unique( vgarco_ui_placeholders( $original ) ) );
		return '' === $need
			? 'Chữ mới có ký hiệu chèn số (%s, %d, {…}) mà chữ gốc không có. Bỏ các ký hiệu đó đi.'
			: 'Phải giữ đúng các ký hiệu ' . $need . ' như chữ gốc (đó là chỗ hệ thống tự điền số hoặc tên).';
	}
	if ( vgarco_ui_tags( $value ) !== vgarco_ui_tags( $original ) ) {
		return 'Phải giữ đúng các thẻ ' . implode( ' ', array_unique( vgarco_ui_tags( $original ) ) ) . ' như chữ gốc.';
	}
	return '';
}

function vgarco_ui_group( array $refs ): string {
	$file = basename( (string) ( $refs[0] ?? '' ), '.php' );
	$map  = array(
		'front-page'         => 'Trang chủ',
		'header'             => 'Đầu trang, menu, chân trang, tìm kiếm',
		'footer'             => 'Đầu trang, menu, chân trang, tìm kiếm',
		'menus'              => 'Đầu trang, menu, chân trang, tìm kiếm',
		'search-dialog'      => 'Đầu trang, menu, chân trang, tìm kiếm',
		'about'              => 'Giới thiệu — Về công ty',
		'leadership'         => 'Giới thiệu — Ban lãnh đạo',
		'departments'        => 'Giới thiệu — Phòng ban',
		'services'           => 'Lĩnh vực hoạt động',
		'catalogue'          => 'Dự án',
		'single-du_an'       => 'Dự án',
		'project-gallery'    => 'Dự án',
		'models'             => 'Dự án',
		'news-archive'       => 'Tin tức',
		'single-tin_tuc'     => 'Tin tức',
		'award'              => 'Tin tức',
		'award-lightbox'     => 'Tin tức',
		'careers'            => 'Tuyển dụng',
		'single-vi_tri'      => 'Tuyển dụng',
		'jobs'               => 'Tuyển dụng',
		'apply'              => 'Ứng tuyển (biểu mẫu và thư gửi đi)',
		'apply-wp'           => 'Ứng tuyển (biểu mẫu và thư gửi đi)',
		'contact'            => 'Liên hệ',
		'helpers'            => 'Giới thiệu — Về công ty',
		'seo'                => 'Tiêu đề tab và mô tả trên Google',
		'404'                => 'Trang không tìm thấy (404) và trang chung',
		'page'               => 'Trang không tìm thấy (404) và trang chung',
		'index'              => 'Trang không tìm thấy (404) và trang chung',
		'template-tags'      => 'Dùng chung nhiều trang',
	);
	return $map[ $file ] ?? 'Dùng chung nhiều trang';
}

function vgarco_ui_group_order(): array {
	return array(
		'Đầu trang, menu, chân trang, tìm kiếm',
		'Trang chủ',
		'Giới thiệu — Về công ty',
		'Giới thiệu — Ban lãnh đạo',
		'Giới thiệu — Phòng ban',
		'Lĩnh vực hoạt động',
		'Dự án',
		'Tin tức',
		'Tuyển dụng',
		'Ứng tuyển (biểu mẫu và thư gửi đi)',
		'Liên hệ',
		'Trang không tìm thấy (404) và trang chung',
		'Tiêu đề tab và mô tả trên Google',
		'Dùng chung nhiều trang',
	);
}

function vgarco_ui_unquote_php( string $quote, string $body ): string {
	if ( "'" === $quote ) {
		return strtr( $body, array( "\\'" => "'", '\\\\' => '\\' ) );
	}
	return strtr(
		$body,
		array(
			'\\n'  => "\n",
			'\\t'  => "\t",
			'\\"'  => '"',
			'\\$'  => '$',
			'\\\\' => '\\',
		)
	);
}

function vgarco_ui_field_defaults( string $php ): array {
	$out = array();
	preg_match_all( '/\(\s*\'([a-z0-9_]+)\',\s*(?:__|esc_html__)\(\s*(\'|")((?:\\\\.|(?!\2).)*)\2\s*,\s*\'vgarco\'\s*\)/s', $php, $m, PREG_SET_ORDER );
	foreach ( $m as $match ) {
		$out[ $match[1] ] = vgarco_ui_unquote_php( $match[2], $match[3] );
	}
	return $out;
}

function vgarco_ui_field_prefixes(): array {
	return array(
		'home'          => 'front-page.php',
		'about'         => 'templates/about.php',
		'lanh_dao'      => 'templates/leadership.php',
		'phong_ban'     => 'templates/departments.php',
		'lv_trang'      => 'templates/services.php',
		'lien_he_trang' => 'templates/contact.php',
		'tuyen_dung'    => 'templates/careers.php',
	);
}

function vgarco_ui_field_target( string $key ): ?array {
	if ( ! str_starts_with( $key, 'field_vg_' ) ) {
		return null;
	}
	$rest     = substr( $key, 9 );
	$prefixes = vgarco_ui_field_prefixes();
	uksort( $prefixes, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
	foreach ( $prefixes as $prefix => $file ) {
		if ( str_starts_with( $rest, $prefix . '_' ) ) {
			return array( $file, substr( $rest, strlen( $prefix ) + 1 ) );
		}
	}
	return null;
}

function vgarco_ui_balanced( string $php, int $open ): string {
	$depth = 0;
	$len   = strlen( $php );
	for ( $i = $open; $i < $len; $i++ ) {
		$c = $php[ $i ];
		if ( "'" === $c || '"' === $c ) {
			for ( ++$i; $i < $len && $php[ $i ] !== $c; $i++ ) {
				if ( '\\' === $php[ $i ] ) {
					++$i;
				}
			}
			continue;
		}
		if ( '(' === $c ) {
			++$depth;
		} elseif ( ')' === $c && 0 === --$depth ) {
			return substr( $php, $open, $i - $open + 1 );
		}
	}
	return '';
}

function vgarco_ui_strings_in( string $php, string $domain ): array {
	preg_match_all( '/(?:__|esc_html__|esc_attr__)\(\s*(\'|")((?:\\\\.|(?!\1).)*)\1\s*,\s*\'' . preg_quote( $domain, '/' ) . '\'\s*\)/s', $php, $m, PREG_SET_ORDER );
	return array_values( array_unique( array_map( static fn( $match ) => vgarco_ui_unquote_php( $match[1], $match[2] ), $m ) ) );
}

function vgarco_ui_row_defaults( string $php ): array {
	$out = array();
	preg_match_all( '/vgarco_field_rows\s*(\()\s*\'([a-z0-9_]+)\'/', $php, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	foreach ( $m as $match ) {
		foreach ( vgarco_ui_strings_in( vgarco_ui_balanced( $php, $match[1][1] ), 'vgarco' ) as $msgid ) {
			$out[ $msgid ] ??= $match[2][0];
		}
	}
	return $out;
}

function vgarco_ui_option_defaults( string $php ): array {
	$start = strpos( $php, 'function vgarco_option_defaults' );
	if ( false === $start ) {
		return array();
	}
	$body = vgarco_ui_balanced( $php, (int) strpos( $php, 'array(', $start ) + 5 );
	$out  = array();
	preg_match_all( '/^\t\t\'([a-z0-9_]+)\'\s*=>\s*array(\()/m', $body, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	foreach ( $m as $match ) {
		foreach ( vgarco_ui_strings_in( vgarco_ui_balanced( $body, $match[2][1] ), 'vgarco-core' ) as $msgid ) {
			$out[ $msgid ] ??= $match[1][0];
		}
	}
	return $out;
}
