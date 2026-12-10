<?php
/**
 * Sizes a headline to fit a box, so a long question gets smaller type instead of being cut off.
 *
 * Ads are plain HTML with no scripts, so this happens when the ad is built: from the text's length
 * and an average character width, it finds the largest font size, from a starting size down to a
 * floor, whose estimated lines fit the box. The estimate errs on the safe side (wider characters,
 * an extra 10% for word wrap), and the HTML also clips the text at the box's height.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Templates;

final class Fit {

	/** Line height the templates use for headlines. */
	public const LINE_HEIGHT = 1.18;

	/** Average character width, as a share of the font size, for a semibold serif. */
	private const CHAR_WIDTH = 0.55;

	/** Extra length allowed for words that wrap early. */
	private const WRAP_SLACK = 1.1;

	/**
	 * The font size for $length characters in a box.
	 *
	 * @param int $length Characters.
	 * @param int $width  Box width in px.
	 * @param int $height Box height in px.
	 * @param int $base   Largest size to try.
	 * @param int $min    Smallest size to use, even if it doesn't fit.
	 * @return array{size: int, max_height: int} The size, and the height to clip the text at (whole lines).
	 */
	public static function size( int $length, int $width, int $height, int $base, int $min ): array {
		$width  = max( 1, $width );
		$height = max( 1, $height );
		$min    = max( 1, min( $min, $base ) );
		$size   = $min;
		for ( $fs = $base; $fs >= $min; $fs-- ) {
			$per_line = max( 1, (int) floor( $width / ( $fs * self::CHAR_WIDTH ) ) );
			$lines    = (int) ceil( max( 1, $length ) * self::WRAP_SLACK / $per_line );
			if ( $lines * $fs * self::LINE_HEIGHT <= $height ) {
				$size = $fs;
				break;
			}
		}
		// Clip at whole lines: as many as the box holds at this size (at least one).
		$line  = $size * self::LINE_HEIGHT;
		$lines = max( 1, (int) floor( $height / $line ) );
		return array(
			'size'       => $size,
			'max_height' => (int) ceil( $lines * $line ),
		);
	}
}
