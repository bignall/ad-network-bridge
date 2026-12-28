<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Templates\Renderer;
use Brain\Monkey\Functions;

final class RendererTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\stubEscapeFunctions();
	}

	/** @param array<string, string> $values */
	private function render( string $template, array $values = array(), array $measure = array(), bool $new_tab = false ): string {
		return Renderer::render( $template, $values, $measure + array( 'foot_full' => true ), array( 'accent' => '#fb3f03', 'panel' => '#e7f7f6', 'label' => '#028a84' ), $new_tab );
	}

	public function test_values_are_escaped(): void {
		$this->assertSame( '<b>Tom &amp; Jerry&#039;s &lt;b&gt;</b>', $this->render( '<b>{title}</b>', array( 'title' => "Tom & Jerry's <b>" ) ) );
	}

	public function test_ad_networks_url_token_is_left_alone(): void {
		$this->assertSame( '<a href="{{url}}">Hi</a>', $this->render( '<a href="{{url}}">{title}</a>', array( 'title' => 'Hi' ) ) );
	}

	public function test_unknown_tokens_are_kept(): void {
		$this->assertSame( 'x {nope} y', $this->render( 'x {nope} y' ) );
	}

	public function test_measurements_and_colours_are_filled(): void {
		$this->assertSame( 'width:300px;color:#fb3f03', $this->render( 'width:{w}px;color:{accent}', array(), array( 'w' => 300 ) ) );
	}

	public function test_if_else(): void {
		$tpl = '{if image}<img src="{image}">{else}<i>none</i>{/if}';
		$this->assertSame( '<img src="https://example.com/a.jpg">', $this->render( $tpl, array( 'image' => 'https://example.com/a.jpg' ) ) );
		$this->assertSame( '<i>none</i>', $this->render( $tpl, array( 'image' => '' ) ) );
		$this->assertSame( '', $this->render( '{if short}<p>{short}</p>{/if}', array( 'short' => '' ) ) );
	}

	public function test_an_if_inside_another(): void {
		$tpl = '{if image}A{if short}B{else}C{/if}D{else}E{if short}F{/if}{/if}';
		$this->assertSame( 'ABD', $this->render( $tpl, array( 'image' => 'x', 'short' => 'y' ) ) );
		$this->assertSame( 'ACD', $this->render( $tpl, array( 'image' => 'x', 'short' => '' ) ) );
		$this->assertSame( 'EF', $this->render( $tpl, array( 'image' => '', 'short' => 'y' ) ) );
	}

	public function test_foot_is_the_whole_line_or_just_the_site(): void {
		$values = array( 'source' => 'From Example.com · answer it there', 'site' => 'Example.com' );
		$this->assertSame( 'From Example.com · answer it there', $this->render( '{foot}', $values, array( 'foot_full' => true ) ) );
		$this->assertSame( 'Example.com', Renderer::render( '{foot}', $values, array( 'foot_full' => false ), array() ) );
	}

	public function test_target_only_when_new_tab(): void {
		$this->assertSame( '<a>', $this->render( '<a{target}>' ) );
		$this->assertSame( '<a target="_blank">', $this->render( '<a{target}>', array(), array(), true ) );
	}
}
