<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ROOT', dirname( __DIR__, 2 ) );
require_once ROOT . '/wp-content/themes/vgarco/inc/models-lib.php';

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

same( 'năm: một năm', array( 2016, 2016 ), vgarco_years_key( '2016' ) );
same( 'năm: khoảng đầy đủ, gạch ngang dài', array( 2019, 2020 ), vgarco_years_key( '2019–2020' ) );
same( 'năm: khoảng rút gọn 2019–20', array( 2019, 2020 ), vgarco_years_key( '2019–20' ) );
same( 'năm: khoảng rút gọn gạch thường, có khoảng trắng', array( 2025, 2026 ), vgarco_years_key( ' 2025 - 26 ' ) );
same( 'năm: kèm chữ', array( 2024, 2024 ), vgarco_years_key( '2024 đến nay' ) );
same( 'năm: trống hoặc không có số năm thì xếp cuối', array( array( PHP_INT_MAX, PHP_INT_MAX ), array( PHP_INT_MAX, PHP_INT_MAX ) ), array( vgarco_years_key( '' ), vgarco_years_key( 'đang cập nhật' ) ) );

$items  = array(
	array( 'id' => 'a', 'years' => '2023' ),
	array( 'id' => 'b', 'years' => '2019–2020' ),
	array( 'id' => 'c', 'years' => '' ),
	array( 'id' => 'd', 'years' => '2016' ),
	array( 'id' => 'e', 'years' => '2019' ),
	array( 'id' => 'f', 'years' => '2017–2018' ),
	array( 'id' => 'g', 'years' => '2019' ),
	array( 'id' => 'h', 'years' => '2025–26' ),
);
same( 'xếp dự án: năm cũ trước; cùng năm bắt đầu thì xong sớm trước; cùng năm giữ thứ tự cũ; không có năm xếp cuối', array( 'd', 'f', 'e', 'g', 'b', 'a', 'h', 'c' ), array_column( vgarco_sort_by_years( $items ), 'id' ) );
same( 'xếp dự án: danh sách rỗng', array(), vgarco_sort_by_years( array() ) );
same( 'xếp dự án: khóa tùy chọn', array( 'y', 'x' ), array_column( vgarco_sort_by_years( array( array( 'n' => 'x', 'nam' => '2020' ), array( 'n' => 'y', 'nam' => '2010' ) ), 'nam' ), 'n' ) );

same( 'chỉ số: thêm số 0 đầu cho số một chữ số', array( '03', '06', '20', '113', '00' ), array( vgarco_metric_number( 3 ), vgarco_metric_number( 6 ), vgarco_metric_number( 20 ), vgarco_metric_number( 113 ), vgarco_metric_number( -2 ) ) );

$at = static fn( string $d ): int => strtotime( $d . ' 12:00:00 UTC' );
same( 'số năm: trước ngày kỷ niệm', 12, vgarco_years_since( '2013-08-19', $at( '2026-08-18' ) ) );
same( 'số năm: đúng ngày kỷ niệm', 13, vgarco_years_since( '2013-08-19', $at( '2026-08-19' ) ) );
same( 'số năm: tháng 12/2026', 13, vgarco_years_since( '2013-08-19', $at( '2026-12-15' ) ) );
same( 'số năm: ngày trong tương lai hoặc sai thì 0', array( 0, 0 ), array( vgarco_years_since( '2030-01-01', $at( '2026-12-15' ) ), vgarco_years_since( 'không phải ngày', $at( '2026-12-15' ) ) ) );

if ( $fail ) {
	foreach ( $fail as $line ) {
		echo "  ✗ {$line}\n";
	}
	echo 'THẤT BẠI ' . count( $fail ) . ' / ' . ( $pass + count( $fail ) ) . "\n";
	exit( 1 );
}
echo "ĐẠT {$pass}/{$pass}\n";
