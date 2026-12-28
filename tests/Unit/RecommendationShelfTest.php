<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Integrations\PulseQuestion;
use AdNetworkBridge\Integrations\RecommendationShelf;
use AdNetworkBridge\Settings;
use AdNetworkBridge\Templates\Layouts;
use AdNetworkBridge\Templates\Renderer;
use Brain\Monkey\Functions;

final class RecommendationShelfTest extends TestCase {

	public function test_store_line(): void {
		$this->assertSame( '', RecommendationShelf::storeLine( array() ) );
		$this->assertSame( 'At Chewy', RecommendationShelf::storeLine( array( 'Chewy' ) ) );
		$this->assertSame( '3 places to get it', RecommendationShelf::storeLine( array( 'Chewy', 'Amazon', 'Target' ) ) );
	}

	public function test_left_out_categories_are_read_from_a_list(): void {
		Functions\when( 'sanitize_title' )->alias( static fn ( string $s ): string => trim( (string) preg_replace( '/[^a-z0-9]+/', '-', str_replace( "'", '', strtolower( $s ) ) ), '-' ) );
		$this->assertSame( array( 'rosinas-gifts', 'sale' ), RecommendationShelf::skipped( "Rosina's Gifts, , Sale," ) );
		$this->assertSame( array(), RecommendationShelf::skipped( '' ) );
		$this->assertSame( array( 'rosinas-gifts', 'sale' ), RecommendationShelf::skipped( array( 'rosinas-gifts', 'sale', 'sale', array( 'x' ) ) ) );
	}

	public function test_only_questions_have_a_rolling_ad(): void {
		$this->assertTrue( Integrations::hasToday( new PulseQuestion() ) );
		$this->assertFalse( Integrations::hasToday( new RecommendationShelf() ) );
	}

	public function test_every_integrations_settings_have_defaults(): void {
		$defaults = Settings::defaults();
		$this->assertSame( 'Questions', $defaults['pq_category'] );
		$this->assertSame( 'Recommendations', $defaults['rs_category'] );
		$this->assertArrayNotHasKey( 'rs_today', $defaults );
	}

	public function test_a_small_image_takes_the_marks_place(): void {
		Functions\stubEscapeFunctions();
		foreach ( array( 'banner_slim' => array( 320, 50 ), 'banner' => array( 728, 90 ), 'rectangle_small' => array( 200, 200 ) ) as $layout => $size ) {
			foreach ( array( '', 'https://example.com/t.jpg' ) as $thumb ) {
				$html = Renderer::render(
					Layouts::template( $layout ),
					array( 'title' => 'Blue harness', 'mark' => '★', 'thumb' => $thumb, 'image_alt' => 'Blue harness', 'fit' => 'contain' ),
					Layouts::measure( $layout, $size[0], $size[1], '' !== $thumb, 12, '' !== $thumb ),
					array()
				);
				$this->assertSame( '' !== $thumb, str_contains( $html, 'src="https://example.com/t.jpg"' ), $layout );
				$this->assertSame( '' === $thumb, str_contains( $html, '★' ), $layout );
				$this->assertStringNotContainsString( '{if', $html, $layout );
			}
		}
	}
}
