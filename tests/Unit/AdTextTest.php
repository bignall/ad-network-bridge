<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Ai\AdWriter;
use AdNetworkBridge\Integrations\RecommendationShelf;
use Brain\Monkey\Functions;

final class AdTextTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_textarea_field' )->alias( static fn ( string $s ): string => trim( strip_tags( $s ) ) );
	}

	public function test_ad_text_is_one_plain_line(): void {
		$this->assertSame( "Tom's best find", RecommendationShelf::cleanText( "  <b>Tom's</b>\n\n best   find " ) );
		$this->assertSame( '', RecommendationShelf::cleanText( " \n " ) );
	}

	public function test_long_ad_text_is_cut_at_a_word(): void {
		$text = RecommendationShelf::cleanText( str_repeat( 'Crunchy and gluten free, ', 20 ) );
		$this->assertLessThanOrEqual( RecommendationShelf::TEXT_MAX + 1, mb_strlen( $text ) );
		$this->assertMatchesRegularExpression( '/(Crunchy|and|gluten|free)…$/u', $text );
	}

	public function test_text_at_the_limit_is_kept_whole(): void {
		$text = str_repeat( 'é', RecommendationShelf::TEXT_MAX );
		$this->assertSame( $text, RecommendationShelf::cleanText( $text ) );
	}

	public function test_the_prompt_has_what_the_item_says(): void {
		$item   = array( 'title' => 'Rice Chex', 'description' => 'Crispy squares.', 'notes' => '', 'review' => 'I like it a lot.', 'text' => 'My idea' );
		$prompt = AdWriter::userPrompt( $item, array() );
		foreach ( array( 'Rice Chex', 'Crispy squares.', 'I like it a lot.', 'My idea' ) as $part ) {
			$this->assertStringContainsString( $part, $prompt );
		}
		$this->assertStringNotContainsString( 'Full description', $prompt );
		$this->assertStringNotContainsString( 'web_fetch', $prompt );
		$this->assertStringContainsString( 'https://example.com/p', AdWriter::userPrompt( $item, array( 'https://example.com/p' ) ) );
	}

	public function test_no_ai_without_affiliate_tools(): void {
		$this->assertFalse( AdWriter::available() );
		$this->assertFalse( AdWriter::ready() );
	}
}
