<?php

defined( 'ABSPATH' ) || exit;

function vgarco_years_key( string $years ): array {
	if ( ! preg_match_all( '/\d{4}/', $years, $m ) ) {
		return array( PHP_INT_MAX, PHP_INT_MAX );
	}
	$start = (int) $m[0][0];
	$end   = (int) end( $m[0] );
	if ( preg_match( '/^\s*\d{4}\s*[–\-]\s*(\d{2})\s*$/u', $years, $short ) ) {
		$end = (int) ( intdiv( $start, 100 ) * 100 + (int) $short[1] );
	}
	return array( $start, max( $start, $end ) );
}

function vgarco_sort_by_years( array $items, string $key = 'years' ): array {
	$order = array();
	foreach ( array_values( $items ) as $i => $item ) {
		$order[] = array( vgarco_years_key( (string) ( $item[ $key ] ?? '' ) ), $i, $item );
	}
	usort(
		$order,
		static fn( array $a, array $b ): int => array( $a[0][0], $a[0][1], $a[1] ) <=> array( $b[0][0], $b[0][1], $b[1] )
	);
	return array_column( $order, 2 );
}

function vgarco_metric_number( int $value ): string {
	return str_pad( (string) max( 0, $value ), 2, '0', STR_PAD_LEFT );
}

function vgarco_years_since( string $date, int $now ): int {
	$start = strtotime( $date . ' 00:00:00 UTC' );
	if ( false === $start || $start > $now ) {
		return 0;
	}
	$y = (int) gmdate( 'Y', $now ) - (int) gmdate( 'Y', $start );
	if ( gmdate( 'md', $now ) < gmdate( 'md', $start ) ) {
		--$y;
	}
	return $y;
}
