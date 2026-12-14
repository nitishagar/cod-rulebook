<?php
/**
 * Matcher tests: normalization, exact, wildcards, ranges, malformed input.
 */

use PHPUnit\Framework\TestCase;

final class Codrb_Matcher_Test extends TestCase {
	public function test_normalize_trims_casefolds_and_collapses() {
		$this->assertSame( 'new delhi 110001', codrb_normalize_token( "  New\tDELHI  110001\n" ) );
	}

	public function test_normalize_folds_fullwidth_digits() {
		$this->assertSame( '302001', codrb_normalize_token( '３０２００１' ) );
	}

	public function test_normalize_folds_arabic_indic_digits() {
		$this->assertSame( '302001', codrb_normalize_token( '٣٠٢٠٠١' ) );
		$this->assertSame( '302001', codrb_normalize_token( '۳۰۲۰۰۱' ) );
	}

	public function test_exact_match_case_insensitive() {
		$this->assertTrue( codrb_match_postcode( array( '110001' ), '110001' ) );
		$this->assertTrue( codrb_match_postcode( array( 'AB12' ), ' ab12 ' ) );
		$this->assertFalse( codrb_match_postcode( array( '110001' ), '110002' ) );
	}

	public function test_wildcards() {
		$this->assertTrue( codrb_match_postcode( array( '1234*' ), '123456' ) );
		$this->assertTrue( codrb_match_postcode( array( 'Al *' ), 'al qusais' ) );
		$this->assertFalse( codrb_match_postcode( array( '1234*' ), '123' ) );
		$this->assertFalse( codrb_match_postcode( array( '1234*' ), '999999' ) );
	}

	public function test_ranges() {
		$patterns = array( '302001-302020' );
		$this->assertTrue( codrb_match_postcode( $patterns, '302001' ) );
		$this->assertTrue( codrb_match_postcode( $patterns, '302010' ) );
		$this->assertTrue( codrb_match_postcode( $patterns, '302020' ) );
		$this->assertFalse( codrb_match_postcode( $patterns, '302021' ) );
		$this->assertFalse( codrb_match_postcode( $patterns, '302000' ) );
	}

	public function test_overlapping_ranges_merge() {
		$patterns = array( '1-100', '50-60' );
		$this->assertTrue( codrb_match_postcode( $patterns, '70' ) );
		$this->assertTrue( codrb_match_postcode( $patterns, '55' ) );
		$this->assertFalse( codrb_match_postcode( $patterns, '101' ) );
	}

	public function test_malformed_patterns_match_nothing() {
		$this->assertFalse( codrb_match_postcode( array( '', '   ', '99-10' ), '99' ) );
		$this->assertFalse( codrb_match_postcode( array( '302001-302020' ), '' ) );
		$this->assertFalse( codrb_match_postcode( array( '302001-302020' ), '   ' ) );
	}

	public function test_dashed_non_numeric_is_exact() {
		$this->assertTrue( codrb_match_postcode( array( 'abc-def' ), 'ABC-DEF' ) );
	}

	public function test_generated_range_cases() {
		for ( $i = 0; $i < 50; $i++ ) {
			$lo       = 10000 + ( $i * 7919 ) % 80000;
			$hi       = $lo + ( $i * 104729 ) % 501;
			$patterns = array( "$lo-$hi" );
			$this->assertTrue( codrb_match_postcode( $patterns, (string) $lo ), "lo edge $lo" );
			$this->assertTrue( codrb_match_postcode( $patterns, (string) $hi ), "hi edge $hi" );
			$this->assertFalse( codrb_match_postcode( $patterns, (string) ( $hi + 1 ) ), "above $hi" );
		}
	}

	public function test_five_thousand_entries_under_budget() {
		$patterns = array();
		for ( $i = 0; $i < 2500; $i++ ) {
			$patterns[] = (string) ( 100000 + $i );
		}
		for ( $i = 0; $i < 2500; $i++ ) {
			$lo         = 200000 + $i * 10;
			$patterns[] = "$lo-" . ( $lo + 5 );
		}
		$start = microtime( true );
		$this->assertTrue( codrb_match_postcode( $patterns, '100123' ) );
		$this->assertTrue( codrb_match_postcode( $patterns, (string) ( 200000 + 7 * 10 + 3 ) ) );
		$this->assertFalse( codrb_match_postcode( $patterns, '999999' ) );
		$elapsed_ms = ( microtime( true ) - $start ) * 1000;
		$this->assertLessThan( 100, $elapsed_ms, "matcher took {$elapsed_ms}ms over 5k patterns" );
	}
}
