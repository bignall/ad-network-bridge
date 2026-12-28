<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Templates\Layouts;

final class LayoutsTest extends TestCase {

	/** @return array<string, array{int, int, string, string|null}> */
	public static function sizes(): array {
		return array(
			'leaderboard'         => array( 728, 90, 'banner', 'banner' ),
			'large leaderboard'   => array( 970, 90, 'banner', 'banner' ),
			'billboard'           => array( 970, 250, 'banner', 'billboard' ),
			'mobile banner'       => array( 320, 50, 'banner', 'banner_slim' ),
			'large mobile banner' => array( 320, 100, 'banner', 'banner_small' ),
			'medium rectangle'    => array( 300, 250, 'rectangle', 'rectangle' ),
			'square'              => array( 250, 250, 'rectangle', 'rectangle' ),
			'small square'        => array( 200, 200, 'rectangle', 'rectangle_small' ),
			'half page'           => array( 300, 600, 'vertical', 'vertical' ),
			'wide skyscraper'     => array( 160, 600, 'vertical', 'vertical_narrow' ),
			'popup'               => array( 600, 500, 'popup', null ),
			'too small'           => array( 100, 30, 'banner', null ),
		);
	}

	/** @dataProvider sizes */
	public function test_each_size_gets_its_layout( int $w, int $h, string $format, ?string $layout ): void {
		$this->assertSame( $layout, Layouts::forSize( array( 'width' => $w, 'height' => $h, 'format' => $format ) ) );
	}

	public function test_built_in_templates_survive_cleaning_on_other_sites(): void {
		foreach ( Layouts::keys() as $layout ) {
			$html = Layouts::template( $layout );
			$this->assertStringContainsString( 'href="{{url}}"', $html, $layout );
			$this->assertDoesNotMatchRegularExpression( '/<\s*(script|style|iframe)\b/i', $html, $layout );
			preg_match_all( '/style="([^"]*)"/', $html, $m );
			foreach ( $m[1] as $style ) {
				// wp_kses drops a whole declaration that has "(" in it (rgba(), url(), calc()...).
				$this->assertStringNotContainsString( '(', $style, $layout );
				$this->assertStringNotContainsString( 'box-sizing', $style, $layout );
			}
		}
	}

	/** @dataProvider sizes */
	public function test_measurements_are_usable( int $w, int $h, string $format, ?string $layout ): void {
		if ( null === $layout ) {
			$this->assertNull( $layout );
			return;
		}
		foreach ( array( true, false ) as $image ) {
			foreach ( array( 10, 82, 160 ) as $length ) {
				$m = Layouts::measure( $layout, $w, $h, $image, $length );
				$this->assertGreaterThan( 0, $m['fs'] );
				$this->assertGreaterThan( 0, $m['qh'] );
				$this->assertSame( $w - 2, $m['w'] );
				$this->assertLessThan( $h, $m['qh'], "{$layout} {$w}x{$h}" );
			}
		}
	}

	public function test_settings_defaults_do_not_translate_anything(): void {
		// They're read while plugins load; translating then makes WordPress print a notice.
		foreach ( array( '__', '_x', '_n', 'esc_html__' ) as $function ) {
			\Brain\Monkey\Functions\expect( $function )->never();
		}
		$this->assertArrayHasKey( 'tpl_banner', \AdNetworkBridge\Settings::defaults() );
	}

	public function test_every_layout_has_a_label(): void {
		$this->assertSame( array_keys( Layouts::labels() ), Layouts::keys() );
	}

	public function test_the_description_shows_only_when_the_title_leaves_room(): void {
		$blurb = 'Gluten free, light and crunchy, and good for snack mix as well as breakfast.';
		$this->assertGreaterThan( 0, Layouts::measure( 'banner', 728, 90, true, 'Rice Chex', true, $blurb )['blurb_lines'] );
		$this->assertGreaterThan( 0, Layouts::measure( 'rectangle', 300, 250, true, 'Rice Chex', true, $blurb )['blurb_lines'] );
		$this->assertSame( 0, Layouts::measure( 'banner', 728, 90, true, 'Rice Chex', true )['blurb_lines'] );
		$this->assertSame( 0, Layouts::measure( 'banner', 728, 90, true, str_repeat( 'long title ', 12 ), true, $blurb )['blurb_lines'] );
	}

	public function test_built_in_template_counts_as_not_changed(): void {
		$this->assertTrue( Layouts::sameAsBuiltIn( 'banner', "  \n" . Layouts::template( 'banner' ) . "\n" ) );
		$this->assertTrue( Layouts::sameAsBuiltIn( 'banner', '' ) );
		$this->assertFalse( Layouts::sameAsBuiltIn( 'banner', '<a href="{{url}}">{title}</a>' ) );
	}
}
