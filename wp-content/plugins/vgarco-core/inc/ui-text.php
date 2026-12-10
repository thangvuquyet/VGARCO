<?php

defined( 'ABSPATH' ) || exit;

const VGARCO_UI_TEXT_OPTION = 'vgarco_ui_text';
const VGARCO_UI_TEXT_CAP    = 'edit_others_pages';
const VGARCO_UI_TEXT_SLUG   = 'vgarco-chu-giao-dien';

function vgarco_ui_sources(): array {
	return array(
		'vgarco'      => array(
			'pot' => get_template_directory() . '/languages/vgarco.pot',
			'mo'  => get_template_directory() . '/languages/',
		),
		'vgarco-core' => array(
			'pot' => VGARCO_CORE_DIR . 'languages/vgarco-core.pot',
			'mo'  => VGARCO_CORE_DIR . 'languages/vgarco-core-',
		),
	);
}

function vgarco_ui_catalog(): array {
	static $catalog = null;
	if ( null !== $catalog ) {
		return $catalog;
	}
	$catalog = array();
	foreach ( vgarco_ui_sources() as $domain => $source ) {
		$pot = is_readable( $source['pot'] ) ? (string) file_get_contents( $source['pot'] ) : '';
		foreach ( vgarco_ui_parse_pot( $pot ) as $entry ) {
			$entry['domain'] = $domain;
			$entry['group']  = vgarco_ui_group( $entry['refs'] );
			$catalog[ md5( $domain . "\x04" . $entry['msgid'] ) ] = $entry;
			if ( '' !== $entry['plural'] && $entry['plural'] !== $entry['msgid'] ) {
				$plural          = $entry;
				$plural['msgid'] = $entry['plural'];
				$plural['plural'] = '';
				$catalog[ md5( $domain . "\x04" . $entry['plural'] ) ] = $plural;
			}
		}
	}
	return $catalog;
}

function vgarco_ui_languages(): array {
	$langs = array( 'vi' => 'Tiếng Việt' );
	if ( function_exists( 'pll_languages_list' ) && in_array( 'de', (array) pll_languages_list(), true ) ) {
		$langs['de'] = 'Tiếng Đức';
	}
	return $langs;
}

function vgarco_ui_lang_of_locale( string $locale ): string {
	return str_starts_with( $locale, 'de' ) ? 'de' : 'vi';
}

function vgarco_ui_overrides( string $lang ): array {
	static $cache = array();
	if ( ! isset( $cache[ $lang ] ) ) {
		$all            = get_option( VGARCO_UI_TEXT_OPTION, array() );
		$cache[ $lang ] = is_array( $all[ $lang ] ?? null ) ? $all[ $lang ] : array();
	}
	return $cache[ $lang ];
}

function vgarco_ui_default( array $entry, string $lang ): string {
	if ( 'vi' === $lang ) {
		return $entry['msgid'];
	}
	static $mo = array();
	$key = $entry['domain'] . $lang;
	if ( ! isset( $mo[ $key ] ) ) {
		$mo[ $key ] = new MO();
		$sources    = vgarco_ui_sources();
		$file       = $sources[ $entry['domain'] ]['mo'] . 'de_DE.mo';
		if ( is_readable( $file ) ) {
			$mo[ $key ]->import_from_file( $file );
		}
	}
	return (string) $mo[ $key ]->translate( $entry['msgid'] );
}

function vgarco_ui_lookup( string $text, string $domain ): ?string {
	$overrides = vgarco_ui_overrides( vgarco_ui_lang_of_locale( (string) get_locale() ) );
	if ( ! $overrides ) {
		return null;
	}
	$value = $overrides[ md5( $domain . "\x04" . $text ) ] ?? '';
	return '' !== $value ? $value : null;
}

foreach ( array( 'vgarco', 'vgarco-core' ) as $vgarco_ui_domain ) {
	add_filter(
		"gettext_{$vgarco_ui_domain}",
		static function ( $translation, $text, $domain ) {
			return vgarco_ui_lookup( (string) $text, (string) $domain ) ?? $translation;
		},
		20,
		3
	);
	add_filter(
		"ngettext_{$vgarco_ui_domain}",
		static function ( $translation, $single, $plural, $number, $domain ) {
			return vgarco_ui_lookup( 1 === (int) $number ? (string) $single : (string) $plural, (string) $domain ) ?? $translation;
		},
		20,
		5
	);
}

function vgarco_ui_save( string $lang, array $posted ): array {
	$catalog = vgarco_ui_catalog();
	$all     = get_option( VGARCO_UI_TEXT_OPTION, array() );
	$all     = is_array( $all ) ? $all : array();
	$current = is_array( $all[ $lang ] ?? null ) ? $all[ $lang ] : array();
	$errors  = array();
	$changed = 0;

	foreach ( $posted as $key => $raw ) {
		if ( ! is_string( $key ) || ! isset( $catalog[ $key ] ) || ! is_string( $raw ) ) {
			continue;
		}
		$entry    = $catalog[ $key ];
		$default  = vgarco_ui_default( $entry, $lang );
		$value    = vgarco_ui_clean( wp_unslash( $raw ), $entry['msgid'] );
		$previous = $current[ $key ] ?? '';
		if ( '' === $value || $value === $default ) {
			if ( '' !== $previous ) {
				unset( $current[ $key ] );
				++$changed;
			}
			continue;
		}
		$problem = vgarco_ui_problem( $value, $entry['msgid'] );
		if ( '' !== $problem ) {
			$errors[ $key ] = $problem;
			continue;
		}
		if ( $value !== $previous ) {
			$current[ $key ] = $value;
			++$changed;
		}
	}

	$all[ $lang ] = $current;
	update_option( VGARCO_UI_TEXT_OPTION, $all, true );
	if ( $changed > 0 && function_exists( 'vgarco_cache_schedule_purge' ) ) {
		vgarco_cache_schedule_purge();
	}
	return array(
		'changed' => $changed,
		'errors'  => $errors,
	);
}

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page(
			'Chữ trên giao diện',
			'Chữ trên giao diện',
			VGARCO_UI_TEXT_CAP,
			VGARCO_UI_TEXT_SLUG,
			'vgarco_ui_render_page',
			'dashicons-editor-textcolor',
			59
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'toplevel_page_' . VGARCO_UI_TEXT_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'vgarco-ui-text', plugins_url( 'assets/ui-text.js', VGARCO_CORE_FILE ), array(), (string) filemtime( VGARCO_CORE_DIR . 'assets/ui-text.js' ), true );
		wp_enqueue_style( 'vgarco-ui-text', plugins_url( 'assets/ui-text.css', VGARCO_CORE_FILE ), array(), (string) filemtime( VGARCO_CORE_DIR . 'assets/ui-text.css' ) );
	}
);

function vgarco_ui_current_lang(): string {
	$lang = isset( $_GET['ngon_ngu'] ) ? sanitize_key( wp_unslash( $_GET['ngon_ngu'] ) ) : 'vi';
	return isset( vgarco_ui_languages()[ $lang ] ) ? $lang : 'vi';
}

function vgarco_ui_render_page(): void {
	if ( ! current_user_can( VGARCO_UI_TEXT_CAP ) ) {
		wp_die( esc_html__( 'Bạn không có quyền xem trang này.' ) );
	}
	$lang   = vgarco_ui_current_lang();
	$result = null;
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['vg_ui_text'] ) ) {
		check_admin_referer( 'vgarco_ui_text_' . $lang );
		$result = vgarco_ui_save( $lang, is_array( $_POST['vg_ui_text'] ) ? $_POST['vg_ui_text'] : array() );
	}

	$overrides = (array) ( get_option( VGARCO_UI_TEXT_OPTION, array() )[ $lang ] ?? array() );
	$groups    = array_fill_keys( vgarco_ui_group_order(), array() );
	foreach ( vgarco_ui_catalog() as $key => $entry ) {
		$groups[ $entry['group'] ][ $key ] = $entry;
	}
	$groups = array_filter( $groups );
	$posted = $result && $result['errors'] ? (array) wp_unslash( $_POST['vg_ui_text'] ) : array();
	$base   = admin_url( 'admin.php?page=' . VGARCO_UI_TEXT_SLUG );

	echo '<div class="wrap vg-ui-text">';
	echo '<h1>Chữ trên giao diện</h1>';
	echo '<p class="vg-ui-intro">Sửa các chữ cố định trên website: nhãn, nút bấm, tiêu đề khối, thông báo, chữ ở chân trang… Mỗi ô đang hiện chữ website dùng hiện tại. '
		. 'Sửa xong bấm <strong>Lưu thay đổi</strong> ở cuối trang; website cập nhật sau khoảng 1 phút. Xóa trắng một ô (hoặc bấm <em>Về mặc định</em>) để dùng lại chữ gốc. '
		. 'Giữ nguyên các ký hiệu như <code>%s</code>, <code>%d</code>, <code>{ten}</code>: đó là chỗ hệ thống tự điền số hoặc tên. '
		. 'Nếu trang có ô nhập riêng cho cùng nội dung (ví dụ tiêu đề trong mục Trang → Trang chủ) thì ô của trang được ưu tiên.</p>';

	if ( count( vgarco_ui_languages() ) > 1 ) {
		echo '<nav class="nav-tab-wrapper">';
		foreach ( vgarco_ui_languages() as $code => $name ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $code === $lang ? ' nav-tab-active' : '', esc_url( add_query_arg( 'ngon_ngu', $code, $base ) ), esc_html( $name ) );
		}
		echo '</nav>';
	}

	if ( $result ) {
		if ( $result['errors'] ) {
			printf( '<div class="notice notice-error"><p>Có %d ô chưa lưu được vì sai ký hiệu hoặc thẻ (đánh dấu đỏ bên dưới). Các ô khác đã lưu.</p></div>', count( $result['errors'] ) );
		} else {
			printf( '<div class="notice notice-success"><p>Đã lưu %d thay đổi.</p></div>', (int) $result['changed'] );
		}
	}

	echo '<div class="vg-ui-tools"><label>Tìm chữ: <input type="search" class="regular-text" data-vg-ui-search placeholder="Gõ vài chữ cần tìm, ví dụ: Xem tất cả"></label> '
		. '<label><input type="checkbox" data-vg-ui-changed> Chỉ hiện chữ đã sửa</label> <span data-vg-ui-count></span></div>';

	printf( '<form method="post" action="%s">', esc_url( add_query_arg( 'ngon_ngu', $lang, $base ) ) );
	wp_nonce_field( 'vgarco_ui_text_' . $lang );

	foreach ( $groups as $title => $entries ) {
		$edited = count( array_intersect_key( $entries, array_filter( $overrides ) ) );
		printf( '<details class="vg-ui-group" data-vg-ui-group><summary><span class="vg-ui-group-title">%s</span> <span class="vg-ui-group-meta">%d chữ%s</span></summary>', esc_html( $title ), count( $entries ), $edited ? ' · ' . (int) $edited . ' đã sửa' : '' );
		echo '<table class="widefat striped vg-ui-table"><tbody>';
		foreach ( $entries as $key => $entry ) {
			$default = vgarco_ui_default( $entry, $lang );
			$saved   = (string) ( $overrides[ $key ] ?? '' );
			$value   = array_key_exists( $key, $posted ) ? (string) $posted[ $key ] : ( '' !== $saved ? $saved : $default );
			$error   = $result['errors'][ $key ] ?? '';
			$long    = str_contains( $default, "\n" ) || mb_strlen( $default ) > 70;
			$name    = 'vg_ui_text[' . $key . ']';
			$id      = 'vg-ui-' . $key;
			printf( '<tr data-vg-ui-row%s%s>', '' !== $saved ? ' data-vg-ui-edited' : '', $error ? ' class="vg-ui-error"' : '' );
			printf( '<th scope="row"><label for="%s">%s</label>', esc_attr( $id ), esc_html( $default ) );
			if ( 'de' === $lang ) {
				printf( '<span class="vg-ui-source">Bản tiếng Việt: %s</span>', esc_html( $entry['msgid'] ) );
			}
			echo '</th><td>';
			if ( $long ) {
				printf( '<textarea id="%s" name="%s" rows="%d" class="large-text" data-vg-ui-default="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), max( 2, min( 12, substr_count( $default, "\n" ) + 2 ) ), esc_attr( $default ), esc_textarea( $value ) );
			} else {
				printf( '<input type="text" id="%s" name="%s" class="large-text" value="%s" data-vg-ui-default="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( $default ) );
			}
			if ( $error ) {
				printf( '<p class="vg-ui-problem">%s</p>', esc_html( $error ) );
			}
			echo '<button type="button" class="button-link vg-ui-reset" data-vg-ui-reset>Về mặc định</button>';
			echo '</td></tr>';
		}
		echo '</tbody></table></details>';
	}

	echo '<p class="submit"><button type="submit" class="button button-primary">Lưu thay đổi</button></p>';
	echo '</form></div>';
}

function vgarco_ui_field_default_text( string $key ): string {
	static $files = array();
	$target = vgarco_ui_field_target( $key );
	if ( ! $target ) {
		return '';
	}
	[ $file, $name ] = $target;
	if ( ! isset( $files[ $file ] ) ) {
		$path           = get_template_directory() . '/' . $file;
		$files[ $file ] = is_readable( $path ) ? vgarco_ui_field_defaults( (string) file_get_contents( $path ) ) : array();
	}
	$msgid = $files[ $file ][ $name ] ?? '';
	if ( '' === $msgid ) {
		return '';
	}
	$lang = 'vi';
	$post = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	if ( $post && function_exists( 'pll_get_post_language' ) && 'de' === pll_get_post_language( $post ) ) {
		$lang = 'de';
	}
	$entry = array(
		'domain' => 'vgarco',
		'msgid'  => $msgid,
	);
	$saved = (string) ( vgarco_ui_overrides( $lang )[ md5( "vgarco\x04" . $msgid ) ] ?? '' );
	return '' !== $saved ? $saved : vgarco_ui_default( $entry, $lang );
}

add_filter(
	'acf/load_field',
	static function ( $field ) {
		if ( ! is_admin() || ! is_array( $field ) || ! in_array( $field['type'] ?? '', array( 'text', 'textarea' ), true ) ) {
			return $field;
		}
		$text = vgarco_ui_field_default_text( (string) ( $field['key'] ?? '' ) );
		if ( '' !== $text ) {
			$field['placeholder']  = $text;
			$field['instructions'] = trim( ( $field['instructions'] ?? '' ) . ' Để trống thì website dùng chữ đang hiện mờ trong ô (sửa chữ này ở mục Chữ trên giao diện).' );
		}
		return $field;
	}
);
