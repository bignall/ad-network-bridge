<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Templates\Fit;

final class FitTest extends TestCase {

	public function test_short_text_gets_the_starting_size(): void {
		$this->assertSame( 28, Fit::size( 28, 264, 150, 28, 15 )['size'] );
	}

	public function test_longer_text_gets_smaller_type(): void {
		$short = Fit::size( 28, 264, 100, 28, 12 )['size'];
		$long  = Fit::size( 82, 264, 100, 28, 12 )['size'];
		$this->assertLessThan( $short, $long );
	}

	public function test_never_goes_below_the_floor(): void {
		$this->assertSame( 14, Fit::size( 500, 100, 20, 30, 14 )['size'] );
	}

	public function test_fitted_lines_stay_inside_the_box(): void {
		foreach ( array( 10, 28, 55, 82, 140 ) as $length ) {
			$fit = Fit::size( $length, 214, 74, 21, 13 );
			$this->assertLessThanOrEqual( 75, $fit['max_height'], "length {$length}" );
		}
	}

	public function test_long_words_that_wrap_early_get_smaller_type(): void {
		$text = 'Extra-long name of a really comfortable orthopedic memory foam bed for large dogs';
		$this->assertLessThan( Fit::size( mb_strlen( $text ), 298, 64, 21, 13 )['size'], Fit::size( $text, 298, 64, 21, 13 )['size'] );
	}

	public function test_says_whether_the_text_fits(): void {
		$this->assertTrue( Fit::size( 'Blue harness', 264, 100, 28, 12 )['fits'] );
		$this->assertFalse( Fit::size( 500, 100, 20, 30, 14 )['fits'] );
	}

	public function test_trim_keeps_whole_words(): void {
		$this->assertSame( 'Soft and sturdy.', Fit::trim( 'Soft and sturdy.', 20, 1 ) );
		$this->assertSame( 'Soft and sturdy…', Fit::trim( 'Soft and sturdy, for a dog who wriggles', 20, 1 ) );
		$this->assertLessThanOrEqual( 2, Fit::lines( Fit::trim( str_repeat( 'wriggly dogs ', 20 ), 30, 2 ), 30 ) );
	}

	public function test_clip_height_is_whole_lines(): void {
		$fit  = Fit::size( 30, 300, 50, 20, 12 );
		$line = $fit['size'] * Fit::LINE_HEIGHT;
		$this->assertEqualsWithDelta( round( $fit['max_height'] / $line ), $fit['max_height'] / $line, 0.06 );
	}
}
