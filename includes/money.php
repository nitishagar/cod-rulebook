<?php
/**
 * Money — fee arithmetic on the pre-fee base (I13).
 *
 * Order of operations is fixed: sum fixed + percent-of-base, clamp to
 * min/max, round to store decimals, drop zero/negative (no line).
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parse a numeric-ish setting to float. Non-numeric input becomes 0.
 *
 * @param mixed $value Raw setting value.
 * @return float
 */
function codrb_num( $value ) {
	if ( is_numeric( $value ) ) {
		return (float) $value;
	}
	return 0.0;
}

/**
 * Compute the fee amount.
 *
 * @param mixed $fixed    Fixed amount.
 * @param mixed $percent  Percentage of the pre-fee base.
 * @param float $base     Pre-fee total (I4).
 * @param mixed $min      Minimum clamp ('' = none).
 * @param mixed $max      Maximum clamp ('' = none).
 * @param int   $decimals Store currency decimals.
 * @return float Rounded amount, or 0.0 when no line should be added.
 */
function codrb_fee_amount( $fixed, $percent, $base, $min, $max, $decimals ) {
	$amount = codrb_num( $fixed ) + codrb_num( $percent ) / 100.0 * (float) $base;
	if ( '' !== $min && null !== $min && is_numeric( $min ) ) {
		$amount = max( $amount, (float) $min );
	}
	if ( '' !== $max && null !== $max && is_numeric( $max ) ) {
		$amount = min( $amount, (float) $max );
	}
	$decimals = (int) $decimals;
	if ( $decimals < 0 ) {
		$decimals = 0;
	}
	$amount = round( $amount, $decimals );
	return $amount > 0 ? $amount : 0.0;
}
