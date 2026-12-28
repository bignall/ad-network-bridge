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

	/** The same for the widest of the fallback fonts, used when wrapping the text's own words. */
	private const WORD_WIDTH = 0.6;

	/** Extra length allowed for words that wrap early. */
	private const WRAP_SLACK = 1.1;

	/**
	 * The font size for a text in a box.
	 *
	 * @param int|string $text   The text, or only its length in characters. With the text, long words
	 *                           that leave a line short are counted too.
	 * @param int        $width  Box width in px.
	 * @param int        $height Box height in px.
	 * @param int        $base   Largest size to try.
	 * @param int        $min    Smallest size to use, even if it doesn't fit.
	 * @return array{size: int, max_height: int, fits: bool} The size, the height to clip the text at
	 *                                                       (whole lines), and whether all of it fits.
	 */
	public static function size( int|string $text, int $width, int $height, int $base, int $min ): array {
		$length = is_string( $text ) ? mb_strlen( $text ) : $text;
		$width  = max( 1, $width );
		$height = max( 1, $height );
		$min    = max( 1, min( $min, $base ) );
		$size   = $min;
		$fits   = false;
		for ( $fs = $base; $fs >= $min; $fs-- ) {
			$per_line = max( 1, (int) floor( $width / ( $fs * self::CHAR_WIDTH ) ) );
			$lines    = (int) ceil( max( 1, $length ) * self::WRAP_SLACK / $per_line );
			if ( is_string( $text ) ) {
				$lines = max( $lines, self::lines( $text, max( 1, (int) floor( $width / ( $fs * self::WORD_WIDTH ) ) ) ) );
			}
			if ( $lines * $fs * self::LINE_HEIGHT <= $height ) {
				$size = $fs;
				$fits = true;
				break;
			}
		}
		// Clip at whole lines: as many as the box holds at this size (at least one).
		$line  = $size * self::LINE_HEIGHT;
		$lines = max( 1, (int) floor( $height / $line ) );
		return array(
			'size'       => $size,
			'max_height' => (int) ceil( $lines * $line ),
			'fits'       => $fits,
		);
	}

	/** How many lines a text takes when it wraps between words, at $per_line characters a line. */
	public static function lines( string $text, int $per_line ): int {
		$lines = 1;
		$used  = 0;
		foreach ( preg_split( '/\s+/u', trim( $text ) ) ?: array() as $word ) {
			$length = mb_strlen( $word );
			if ( $used > 0 && $used + 1 + $length > $per_line ) {
				++$lines;
				$used = $length;
			} else {
				$used += ( $used > 0 ? 1 : 0 ) + $length;
			}
		}
		return $lines;
	}

	/** The text, or as many whole words of it as fit in $lines lines, ending in "…". */
	public static function trim( string $text, int $per_line, int $lines ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( self::lines( $text, $per_line ) <= $lines ) {
			return $text;
		}
		$words = explode( ' ', $text );
		do {
			array_pop( $words );
			$short = rtrim( implode( ' ', $words ), ' .,;:!?-–—…' ) . '…';
		} while ( count( $words ) > 1 && self::lines( $short, $per_line ) > $lines );
		return $short;
	}
}
