<?php
/**
 * Matcher — normalization plus compiled postcode lists/ranges/wildcards.
 *
 * Normalization (I22): trim, casefold, whitespace-collapse, digit-folding of
 * fullwidth and Arabic-Indic digits to ASCII. Full transliteration is out.
 * Pattern lists compile once per request (static cache by content hash) so
 * the 5k-entry budget (I21) holds across recalcs.
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalize a token for comparison.
 *
 * @param string $value Raw input.
 * @return string
 */
function codrb_normalize_token( $value ) {
	$value = (string) $value;
	$value = trim( $value );
	// Digit folding before casefold: fullwidth, Arabic-Indic, Extended Arabic-Indic.
	static $digit_map = null;
	if ( null === $digit_map ) {
		$digit_map = array();
		$groups    = array(
			array( 0xFF10, 10 ), // Fullwidth ０-９.
			array( 0x0660, 10 ), // Arabic-Indic ٠-٩.
			array( 0x06F0, 10 ), // Extended Arabic-Indic ۰-۹.
		);
		foreach ( $groups as $group ) {
			for ( $i = 0; $i < $group[1]; $i++ ) {
				$digit_map[ codrb_codepoint_to_utf8( $group[0] + $i ) ] = (string) $i;
			}
		}
	}
	$value = strtr( $value, $digit_map );
	if ( function_exists( 'mb_strtolower' ) ) {
		$value = mb_strtolower( $value, 'UTF-8' );
	} else {
		$value = strtolower( $value );
	}
	$value = preg_replace( '/\s+/u', ' ', $value );
	return null === $value ? '' : $value;
}

/**
 * Encode one codepoint as UTF-8 (avoids the intl/mbstring dependency).
 *
 * @param int $codepoint Unicode codepoint.
 * @return string
 */
function codrb_codepoint_to_utf8( $codepoint ) {
	if ( $codepoint < 0x80 ) {
		return chr( $codepoint );
	}
	if ( $codepoint < 0x800 ) {
		return chr( 0xC0 | ( $codepoint >> 6 ) ) . chr( 0x80 | ( $codepoint & 0x3F ) );
	}
	return chr( 0xE0 | ( $codepoint >> 12 ) ) . chr( 0x80 | ( ( $codepoint >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $codepoint & 0x3F ) );
}

/**
 * Compile postcode patterns into exact set + wildcard regexes + sorted numeric ranges.
 *
 * Malformed entries (bad ranges, empty after normalization) are dropped:
 * at runtime an unusable pattern matches nothing (I20).
 *
 * @param array $patterns Raw pattern strings.
 * @return array{exact: array, wildcards: array, ranges: array}
 */
function codrb_compile_postcodes( $patterns ) {
	$compiled = array(
		'exact'     => array(),
		'wildcards' => array(),
		'ranges'    => array(),
	);
	if ( ! is_array( $patterns ) ) {
		return $compiled;
	}
	foreach ( $patterns as $pattern ) {
		$norm = codrb_normalize_token( $pattern );
		if ( '' === $norm ) {
			continue;
		}
		if ( false !== strpos( $norm, '*' ) ) {
			$compiled['wildcards'][] = '/^' . str_replace( '\\*', '.*', preg_quote( $norm, '/' ) ) . '$/u';
			continue;
		}
		if ( preg_match( '/^([0-9]+)\s*-\s*([0-9]+)$/', $norm, $m ) ) {
			$lo = (int) $m[1];
			$hi = (int) $m[2];
			if ( $lo <= $hi ) {
				$compiled['ranges'][] = array( $lo, $hi );
			}
			continue;
		}
		$compiled['exact'][ $norm ] = true;
	}
	usort(
		$compiled['ranges'],
		function ( $a, $b ) {
			return $a[0] - $b[0];
		}
	);
	// Merge overlapping/adjacent ranges so binary search stays correct.
	$merged = array();
	foreach ( $compiled['ranges'] as $range ) {
		$last = count( $merged ) - 1;
		if ( $last >= 0 && $range[0] <= $merged[ $last ][1] + 1 ) {
			$merged[ $last ][1] = max( $merged[ $last ][1], $range[1] );
		} else {
			$merged[] = $range;
		}
	}
	$compiled['ranges'] = $merged;
	return $compiled;
}

/**
 * Match a postcode against compiled patterns (binary search over ranges).
 *
 * @param array  $compiled Output of codrb_compile_postcodes().
 * @param string $value    Raw customer postcode.
 * @return bool
 */
function codrb_compiled_postcode_matches( $compiled, $value ) {
	$norm = codrb_normalize_token( $value );
	if ( '' === $norm ) {
		return false;
	}
	if ( isset( $compiled['exact'][ $norm ] ) ) {
		return true;
	}
	foreach ( $compiled['wildcards'] as $regex ) {
		if ( preg_match( $regex, $norm ) ) {
			return true;
		}
	}
	if ( ctype_digit( $norm ) && ! empty( $compiled['ranges'] ) ) {
		$num  = (int) $norm;
		$lo   = 0;
		$hi   = count( $compiled['ranges'] ) - 1;
		$last = -1;
		while ( $lo <= $hi ) {
			$mid = (int) ( ( $lo + $hi ) / 2 );
			if ( $compiled['ranges'][ $mid ][0] <= $num ) {
				$last = $mid;
				$lo   = $mid + 1;
			} else {
				$hi = $mid - 1;
			}
		}
		if ( $last >= 0 && $num <= $compiled['ranges'][ $last ][1] ) {
			return true;
		}
	}
	return false;
}

/**
 * Match a postcode against raw patterns with per-request compile caching.
 *
 * @param array  $patterns Raw pattern strings.
 * @param string $value    Raw customer postcode.
 * @return bool
 */
function codrb_match_postcode( $patterns, $value ) {
	static $cache = array();
	$hash         = md5( (string) wp_json_encode( $patterns ) );
	if ( ! isset( $cache[ $hash ] ) ) {
		if ( count( $cache ) > 64 ) {
			$cache = array();
		}
		$cache[ $hash ] = codrb_compile_postcodes( $patterns );
	}
	return codrb_compiled_postcode_matches( $cache[ $hash ], $value );
}
