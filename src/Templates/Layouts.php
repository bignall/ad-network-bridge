<?php
/**
 * The built-in ad layouts: which layout each ad size uses, the measurements each one needs, and
 * its template.
 *
 * A template is HTML with {tokens}, filled in by Renderer when the ad is built. Ads are cleaned with
 * wp_kses_post() on sites that import them, so templates use inline styles only, with properties
 * that cleaning keeps: no <style>, no scripts, and no "(" in a style (so no rgba() or url()). The
 * link is Ad Network's own {{url}}, which it fills in when the ad is shown, so clicks are counted.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Templates;

final class Layouts {

	/** Height of the source line along the bottom of an ad. */
	public const FOOT = 18;

	/** Smallest ad a layout is made for. */
	private const MIN_WIDTH  = 120;
	private const MIN_HEIGHT = 40;

	/** Every layout. Kept apart from labels(): the settings need these before translations can load. */
	private const KEYS = array( 'banner_slim', 'banner', 'banner_small', 'billboard', 'rectangle', 'rectangle_small', 'vertical', 'vertical_narrow' );

	/** @return list<string> */
	public static function keys(): array {
		return self::KEYS;
	}

	/**
	 * Layout => what it's for, for the settings page.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'banner_slim'     => __( 'Slim banner (up to 60px tall, e.g. 320×50)', 'ad-network-bridge' ),
			'banner'          => __( 'Banner (wide, up to 120px tall, e.g. 728×90)', 'ad-network-bridge' ),
			'banner_small'    => __( 'Small banner (up to 400px wide, e.g. 320×100)', 'ad-network-bridge' ),
			'billboard'       => __( 'Billboard (wide and tall, e.g. 970×250)', 'ad-network-bridge' ),
			'rectangle'       => __( 'Rectangle (e.g. 300×250, 250×250)', 'ad-network-bridge' ),
			'rectangle_small' => __( 'Small rectangle (200px wide and under)', 'ad-network-bridge' ),
			'vertical'        => __( 'Tall (e.g. 300×600)', 'ad-network-bridge' ),
			'vertical_narrow' => __( 'Tall and narrow (e.g. 160×600)', 'ad-network-bridge' ),
		);
	}

	/**
	 * The layout for an ad size, or null when no layout suits it (popups, and very small sizes).
	 *
	 * @param array{width: int, height: int, format: string} $size Size.
	 */
	public static function forSize( array $size ): ?string {
		$w = (int) $size['width'];
		$h = (int) $size['height'];
		if ( $w < self::MIN_WIDTH || $h < self::MIN_HEIGHT ) {
			return null;
		}
		switch ( (string) $size['format'] ) {
			case 'banner':
				if ( $h <= 60 ) {
					return 'banner_slim';
				}
				if ( $h <= 120 ) {
					return $w > 400 ? 'banner' : 'banner_small';
				}
				return $w >= 600 ? 'billboard' : 'rectangle';
			case 'rectangle':
				return $w <= 200 ? 'rectangle_small' : 'rectangle';
			case 'vertical':
				return $w < 200 ? 'vertical_narrow' : 'vertical';
		}
		return null;
	}

	/**
	 * Everything a layout needs measured for one ad: sizes in px inside its 1px border ({w}, {h}), the headline's fitted font size
	 * ({fs}) and clip height ({qh}), and whether the whole source line fits ("foot_full").
	 *
	 * @param string $layout    Layout.
	 * @param int    $w         Ad width.
	 * @param int    $h         Ad height.
	 * @param bool   $has_image Whether there's an image to show.
	 * @param int|string $text  The headline, or only its length in characters.
	 * @param bool   $has_thumb Whether there's a small image for the layouts that show one.
	 * @param string $blurb     The description, for the layouts that show it when the headline leaves room.
	 * @return array<string, int|bool> With "blurb_lines" (0 for no room), "blurb_chars" (a line), {bfs} and
	 *                                 {bh} for the description.
	 */
	public static function measure( string $layout, int $w, int $h, bool $has_image, int|string $text, bool $has_thumb = false, string $blurb = '' ): array {
		$full = $w; // The ad's own width, for which sizes the whole source line fits.
		// Everything inside the 1px border (style attributes can't use box-sizing).
		$w  -= 2;
		$h  -= 2;
		$ch  = $h - self::FOOT; // Height above the source line.
		$out = array(
			'w'         => $w,
			'h'         => $h,
			'ch'        => $ch,
			'pad'       => 18,
			'foot_size' => $full < 300 ? 10 : 11,
			'foot_full' => $full >= 300,
		);

		switch ( $layout ) {
			case 'banner_slim':
				$fit = Fit::size( $text, $w - ( $has_thumb ? 82 : 72 ), $h - 6, 15, 11 );
				break;

			case 'banner':
				$wide             = $full > 800;
				$out['foot_full'] = $wide;
				$fit              = self::fit( $text, $w - ( $has_thumb ? 138 : 112 ) - ( $wide ? 220 : 130 ), $h - 26, 22, 15, $blurb, 13, 2 );
				break;

			case 'banner_small':
				$out['foot_full'] = false;
				$fit              = self::fit( $text, $w - ( $has_thumb ? 192 : 120 ), $h - 12, 17, 12, $blurb, 12, 3 );
				break;

			case 'billboard':
				$out['iw'] = $has_image ? (int) round( $ch * 1.35 ) : $ch;
				$out['pad'] = 16;
				$fit        = Fit::size( $text, $w - $out['iw'] - 64 - 270, $ch - 40 - 18 - 56, 34, 20 );
				break;

			case 'rectangle':
				if ( $has_image ) {
					// A product's photo (one with a thumb) gets more room when its name leaves some.
					foreach ( $has_thumb ? array( 0.5, 0.43, 0.36 ) : array( 0.36 ) as $share ) {
						$out['ih']    = (int) round( $ch * $share );
						$out['inner'] = $ch - $out['ih'] - 24;
						$fit          = self::fit( $text, $w - 36, $out['inner'] - 18 - 42, $w > 300 ? 21 : 19, 13, $blurb, 13, 2 );
						if ( $fit['fits'] && $fit['size'] >= 16 && ( '' === $blurb || ! empty( $fit['blurb_whole'] ) || ( $fit['blurb_lines'] ?? 0 ) >= 2 ) ) {
							break;
						}
					}
				} else {
					$out['inner'] = $ch - 36;
					$fit          = self::fit( $text, $w - 36, $out['inner'] - 40 - 46, $w > 300 ? 28 : 25, 15, $blurb, 14, 4 );
				}
				break;

			case 'rectangle_small':
				$out['pad']   = 12;
				$out['inner'] = $ch - 24;
				$fit          = self::fit( $text, $w - 24, $out['inner'] - ( $has_thumb ? 56 : 30 ) - 38, 19, 12, $blurb, 12, 3 );
				break;

			case 'vertical':
				$out['pad'] = 22;
				$out['th']  = (int) round( $ch * ( $has_image ? 0.45 : 0.29 ) );
				$fit        = Fit::size( $text, $w - 44, $ch - $out['th'] - 42 - 18 - 40 - 33 - 46, 30, 18 );
				break;

			case 'vertical_narrow':
				$out['pad'] = 12;
				$out['th']  = (int) round( $ch * ( $has_image ? 0.29 : 0.21 ) );
				$fit        = Fit::size( $text, $w - 24, $ch - $out['th'] - 26 - 18 - 40 - 30 - 38, 20, 14 );
				break;

			default:
				$fit = Fit::size( $text, $w - 36, $ch - 36, 20, 12 );
		}

		$out['fs'] = $fit['size'];
		$out['qh'] = $fit['max_height'];

		$out['blurb_lines'] = $fit['blurb_lines'] ?? 0;
		$out['blurb_chars'] = $fit['blurb_chars'] ?? 0;
		$out['bfs']         = $fit['blurb_size'] ?? 0;
		$out['bh']          = $out['blurb_lines'] * self::blurbLine( $out['bfs'] );
		return $out;
	}

	/** Height of a line of the description. */
	private static function blurbLine( int $size ): int {
		return (int) ceil( $size * 1.3 );
	}

	/**
	 * Fit a headline, and the description under it if there's room for a useful part of it with the
	 * headline still a good size.
	 *
	 * @param int|string $text  The headline, or its length.
	 * @param int        $w     Box width.
	 * @param int        $h     Box height for both.
	 * @param int        $base  Headline's largest size.
	 * @param int        $min   Headline's smallest size.
	 * @param string     $blurb The description.
	 * @param int        $size  The description's size.
	 * @param int        $max   Most lines of it.
	 * @return array<string, int|bool> Fit::size(), and blurb_lines, blurb_chars, blurb_size and blurb_whole
	 *                                 when the description fits.
	 */
	private static function fit( int|string $text, int $w, int $h, int $base, int $min, string $blurb, int $size, int $max ): array {
		$alone = Fit::size( $text, $w, $h, $base, $min );
		if ( '' === trim( $blurb ) ) {
			return $alone;
		}
		$chars = max( 1, (int) floor( $w / ( $size * 0.53 ) ) );
		$needs = Fit::lines( $blurb, $chars );
		for ( $lines = min( $needs, $max ); $lines >= 1; $lines-- ) {
			if ( $lines < $needs && $lines * $chars < 40 ) {
				break; // Only a few words of it: not worth it.
			}
			$fit = Fit::size( $text, $w, $h - $lines * self::blurbLine( $size ) - 3, $base, max( $min, 16 ) );
			if ( $fit['fits'] ) {
				return $fit + array(
					'blurb_lines' => $lines,
					'blurb_chars' => $chars,
					'blurb_size'  => $size,
					'blurb_whole' => $lines >= $needs,
				);
			}
		}
		return $alone;
	}

	/** Whether $html is the built-in template for $layout (ignoring whitespace at the ends). */
	public static function sameAsBuiltIn( string $layout, string $html ): bool {
		return '' === trim( $html ) || trim( self::template( $layout ) ) === trim( $html );
	}

	/** The built-in template for a layout. */
	public static function template( string $layout ): string {
		$a = self::open();
		$f = self::foot( '#ffffff' );
		$p = self::foot( '{panel}' );
		$q = '<div style="font:600 {fs}px/1.18 {serif};color:{ink};max-height:{qh}px;overflow:hidden">{title}</div>'
			. '{if blurb}<div style="font:400 {bfs}px/1.3 {sans};color:#4a5155;margin-top:3px;max-height:{bh}px;overflow:hidden">{blurb}</div>{/if}';
		$k = static fn ( int $size ): string => '<div style="font:600 ' . $size . 'px/1.2 {sans};color:{label};margin-bottom:4px">{kicker}</div>';
		$m = static fn ( int $size ): string => '<div style="flex:none;width:' . $size . 'px;height:' . $size . 'px;border-radius:50%;background:{accent};color:#ffffff;font:700 ' . (int) round( $size * 0.62 ) . 'px/' . $size . 'px {serif};text-align:center">{mark}</div>';
		// A small image in place of the mark, when there is one.
		$t = static fn ( int $size ): string => '<img src="{thumb}" alt="{image_alt}" width="' . $size . '" height="' . $size . '" style="display:block;flex:none;width:' . $size . 'px;height:' . $size . 'px;object-fit:{fit};border-radius:6px;background:#ffffff">';
		$s = static fn ( int $thumb, int $mark ): string => '{if thumb}' . $t( $thumb ) . '{else}' . $m( $mark ) . '{/if}';
		$b = static fn ( int $height, int $font, int $pad, string $label = '{button}' ): string => '<div style="flex:none;height:' . $height . 'px;padding:0 ' . $pad . 'px;border-radius:' . intdiv( $height, 2 ) . 'px;background:{accent};color:#ffffff;font:600 ' . $font . 'px/' . $height . 'px {sans};white-space:nowrap;text-align:center">' . $label . '</div>';
		$tiny = '<div style="font:300 10px/1.3 {sans};color:#7d858a;white-space:nowrap;margin-top:4px">{foot}</div>';
		$meta = static fn ( int $size ): string => '<div style="font:500 ' . $size . 'px/1.3 {sans};color:#5d6468">{meta}</div>';

		switch ( $layout ) {
			case 'banner_slim':
				$html = $a
					. '<div style="display:flex;align-items:center;gap:8px;height:{h}px;padding:0 8px">'
					. $s( 38, 28 )
					. '<div style="flex:1;min-width:0;font:600 {fs}px/1.18 {serif};color:{ink};max-height:{qh}px;overflow:hidden">{title}</div>'
					. '<div style="flex:none;color:{accent};font:700 20px/1 {sans}">&rsaquo;</div>'
					. '</div></a>';
				break;

			case 'banner':
				$html = $a
					. '<div style="display:flex;align-items:center;gap:16px;height:{h}px;padding:0 18px">'
					. $s( 70, 44 )
					. '<div style="flex:1;min-width:0">' . $k( 12 ) . $q . '</div>'
					. '<div style="flex:none;text-align:center">' . $b( 40, 15, 22, '{banner}' ) . $tiny . '</div>'
					. '</div></a>';
				break;

			case 'banner_small':
				$html = $a
					. '<div style="display:flex;align-items:center;gap:10px;height:{h}px;padding:0 10px">'
					. '{if thumb}' . $t( 62 ) . '{/if}'
					. '<div style="flex:1;min-width:0">' . $q . '</div>'
					. '<div style="flex:none;text-align:center">' . $b( 32, 13, 12 ) . $tiny . '</div>'
					. '</div></a>';
				break;

			case 'billboard':
				$html = $a
					. '<div style="display:flex;height:{ch}px">'
					. '{if image}<img src="{image}" alt="{image_alt}" width="{iw}" height="{ch}" style="display:block;flex:none;width:{iw}px;height:{ch}px;object-fit:{fit}">'
					. '{else}<div style="flex:none;display:flex;align-items:center;justify-content:center;width:{iw}px;height:{ch}px;background:{panel}">' . $m( 100 ) . '</div>{/if}'
					. '<div style="flex:1;min-width:0;display:flex;flex-direction:column;justify-content:center;padding:20px 32px">'
					. $k( 14 ) . $q
					. '{if short}<div style="font:400 16px/1.45 {sans};color:#4a5155;margin-top:8px;max-height:46px;overflow:hidden">{short}</div>{/if}'
					. '</div>'
					. '<div style="flex:none;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;padding:0 32px 0 0">'
					. $b( 48, 17, 28, '{button_long}' ) . $meta( 13 )
					. '</div></div>' . $f . '</a>';
				break;

			case 'rectangle':
				$html = $a
					. '{if image}<img src="{image}" alt="{image_alt}" width="{w}" height="{ih}" style="display:block;width:{w}px;height:{ih}px;object-fit:{fit}">'
					. '<div style="display:flex;flex-direction:column;height:{inner}px;padding:12px 18px">'
					. $k( 12 )
					. '<div style="flex:1;min-height:0">' . $q . '</div>'
					. '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px">' . $meta( 12 ) . $b( 34, 14, 18 ) . '</div>'
					. '</div>' . $f
					. '{else}<div style="display:flex;flex-direction:column;height:{inner}px;padding:18px;background:{panel}">'
					. '<div style="display:flex;align-items:center;gap:8px;margin-bottom:12px">' . $m( 28 ) . '<div style="font:600 13px/1.2 {sans};color:{label}">{kicker}</div></div>'
					. '<div style="flex:1;min-height:0">' . $q . '</div>'
					. '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px">' . $meta( 12 ) . $b( 38, 15, 22 ) . '</div>'
					. '</div>' . $p . '{/if}</a>';
				break;

			case 'rectangle_small':
				$html = $a
					. '<div style="display:flex;flex-direction:column;height:{inner}px;padding:12px;background:{panel}">'
					. '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">' . $s( 48, 22 ) . '<div style="font:600 11px/1.2 {sans};color:{label}">{kicker}</div></div>'
					. '<div style="flex:1;min-height:0">' . $q . '</div>'
					. '<div style="display:flex;margin-top:8px">' . $b( 30, 13, 14, '{button} &rsaquo;' ) . '</div>'
					. '</div>' . $p . '</a>';
				break;

			case 'vertical':
			case 'vertical_narrow':
				$narrow = 'vertical_narrow' === $layout;
				$html   = $a
					. '<div style="display:flex;flex-direction:column;height:{ch}px">'
					. '{if image}<img src="{image}" alt="{image_alt}" width="{w}" height="{th}" style="display:block;flex:none;width:{w}px;height:{th}px;object-fit:{fit}">'
					. '{else}<div style="flex:none;display:flex;align-items:center;justify-content:center;height:{th}px;background:{panel}">' . $m( $narrow ? 64 : 96 ) . '</div>{/if}'
					. '<div style="flex:1;min-height:0;display:flex;flex-direction:column;padding:' . ( $narrow ? '14px 12px 12px' : '20px 22px 22px' ) . '">'
					. $k( $narrow ? 12 : 13 ) . $q
					. '<div style="flex:1;min-height:0;overflow:hidden;font:400 ' . ( $narrow ? 13 : 15 ) . 'px/1.45 {sans};color:#4a5155;margin-top:10px">{short}</div>'
					. '<div style="margin:10px 0">' . $meta( $narrow ? 12 : 13 ) . '</div>'
					. ( $narrow ? $b( 38, 14, 0 ) : $b( 46, 16, 0, '{button_long}' ) )
					. '</div></div>' . $f . '</a>';
				break;

			default:
				$html = $a . '<div style="padding:18px">' . $q . '</div></a>';
		}
		return $html;
	}

	/** The link that wraps every ad. */
	private static function open(): string {
		return '<a href="{{url}}"{target} rel="sponsored nofollow noopener" title="{source}" style="display:block;width:{w}px;height:{h}px;overflow:hidden;border-radius:10px;border:1px solid #dde3e5;background:#ffffff;color:{ink};text-decoration:none;text-align:left;font-family:{sans};line-height:1.2">';
	}

	/** The source line along the bottom. */
	private static function foot( string $background ): string {
		return '<div style="height:18px;padding:0 {pad}px;font:300 {foot_size}px/18px {sans};color:#7d858a;white-space:nowrap;overflow:hidden;box-shadow:inset 0 1px 0 #0000000f;background:' . $background . '">{foot}</div>';
	}
}
