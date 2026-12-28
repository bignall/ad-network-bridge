<?php
/**
 * Fills a template's {tokens}.
 *
 * - {name} is replaced by a value, escaped for HTML ({image} as a URL). Unknown tokens are left as
 *   they are, and so is Ad Network's {{url}}, which it fills in itself when the ad is shown.
 * - {if name}…{/if} and {if name}…{else}…{/if} keep a part only when the value isn't empty. One can
 *   be inside another.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Templates;

final class Renderer {

	/** Fonts the templates ask for, with fallbacks for sites that don't have them. */
	public const SERIF = 'Fraunces,Georgia,Times New Roman,serif';
	public const SANS  = 'Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif';

	/** Tokens whose values are URLs. */
	private const URLS = array( 'image', 'thumb' );

	/**
	 * Build one ad's HTML.
	 *
	 * @param string                    $template Template.
	 * @param array<string, string>     $values   Text values: title, short, kicker, meta, button, button_long,
	 *                                            source, site, image, image_alt, and any others.
	 * @param array<string, int|bool>   $measure  Layouts::measure() for this ad.
	 * @param array<string, string>     $colors   accent, panel, label (hex).
	 * @param bool                      $new_tab  Whether the link opens in a new tab ({target}).
	 */
	public static function render( string $template, array $values, array $measure, array $colors, bool $new_tab = false ): string {
		$tokens = array();
		foreach ( $values as $key => $value ) {
			$tokens[ (string) $key ] = in_array( $key, self::URLS, true ) ? esc_url( (string) $value ) : esc_html( (string) $value );
		}
		foreach ( $measure as $key => $value ) {
			if ( ! is_bool( $value ) ) {
				$tokens[ (string) $key ] = (string) (int) $value;
			}
		}
		$tokens['foot'] = ! empty( $measure['foot_full'] ) ? ( $tokens['source'] ?? '' ) : ( $tokens['site'] ?? '' );
		foreach ( array( 'accent', 'panel', 'label' ) as $key ) {
			$tokens[ $key ] = esc_attr( (string) ( $colors[ $key ] ?? '' ) );
		}
		$tokens['target'] = $new_tab ? ' target="_blank"' : '';
		$tokens['ink']    = '#1f1f1f';
		$tokens['serif']  = self::SERIF;
		$tokens['sans']   = self::SANS;

		return self::fill( $template, $tokens );
	}

	/**
	 * Replace tokens with values that are already escaped.
	 *
	 * @param array<string, string> $tokens Token => value.
	 */
	public static function fill( string $template, array $tokens ): string {
		// The innermost ones first (a part with no {if in it), until none are left.
		$html = $template;
		do {
			$html = (string) preg_replace_callback(
				'/\{if ([a-z_]+)\}((?:(?!\{if ).)*?)\{\/if\}/s',
				static function ( array $m ) use ( $tokens ): string {
					$parts = explode( '{else}', $m[2], 2 );
					$value = $tokens[ $m[1] ] ?? '';
					return ( '' !== trim( $value ) && '0' !== $value ) ? $parts[0] : ( $parts[1] ?? '' );
				},
				$html,
				-1,
				$count
			);
		} while ( $count > 0 );
		// {name}, but not the {url} inside {{url}}.
		return (string) preg_replace_callback(
			'/(?<!\{)\{([a-z_]+)\}(?!\})/',
			static fn ( array $m ): string => $tokens[ $m[1] ] ?? $m[0],
			$html
		);
	}
}
