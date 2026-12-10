<?php
/**
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Tests\Unit;

use AdNetworkBridge\Ads\Maker;

final class MakerTest extends TestCase {

	private function v( string $id, string $size, string $html = 'x' ): array {
		return array( 'id' => $id, 'size' => $size, 'type' => 'html', 'html' => $html );
	}

	public function test_version_ids_are_stable_and_valid(): void {
		$this->assertSame( Maker::versionId( 'leaderboard' ), Maker::versionId( 'leaderboard' ) );
		$this->assertNotSame( Maker::versionId( 'leaderboard' ), Maker::versionId( 'square' ) );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{1,16}$/', Maker::versionId( 'leaderboard' ) );
	}

	public function test_rebuild_replaces_ours_in_place_and_keeps_hand_made_ones(): void {
		$existing = array(
			$this->v( 'aaa', 'leaderboard', 'old' ),
			$this->v( 'hand1', 'square', 'mine' ),
			$this->v( 'bbb', 'square', 'old' ),
		);
		$built    = array( $this->v( 'aaa', 'leaderboard', 'new' ), $this->v( 'ccc', 'half_page', 'new' ) );
		$merged   = Maker::merge( $existing, array( 'aaa', 'bbb' ), $built );

		$this->assertSame( array( 'aaa', 'hand1', 'ccc' ), array_column( $merged['creatives'], 'id' ) );
		$this->assertSame( array( 'new', 'mine', 'new' ), array_column( $merged['creatives'], 'html' ) );
		$this->assertSame( array( 'aaa', 'ccc' ), $merged['owned'] );
	}

	public function test_parse_source(): void {
		$this->assertSame( array( 'integration' => 'pulse_question', 'post' => '12' ), Maker::parseSource( 'pulse_question:12' ) );
		$this->assertSame( array( 'integration' => 'pulse_question', 'post' => 'today' ), Maker::parseSource( 'pulse_question:today' ) );
		$this->assertNull( Maker::parseSource( 'pulse_question:' ) );
		$this->assertNull( Maker::parseSource( 'nonsense' ) );
	}
}
