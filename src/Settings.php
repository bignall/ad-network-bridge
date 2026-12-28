<?php
/**
 * The add-on's settings, stored in one option through WP Foundation's Settings.
 *
 * Templates are stored only when they differ from the built-in ones (an empty value means "use the
 * built-in template"), so a better built-in template in a later version reaches sites that never
 * changed theirs.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge;

use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Integrations\RecommendationShelf;
use AdNetworkBridge\Templates\Layouts;
use AdNetworkBridge\Vendor\Bignall\WPFoundation\Settings\Settings as Store;

final class Settings {

	public const OPTION = 'adn_bridge_settings';
	public const GROUP  = 'adn-bridge-settings';

	/** Statuses a new ad can start in. */
	public const STATUSES = array( 'draft', 'publish' );

	private static ?Store $store = null;

	/** The settings object, shared with WP Foundation (which adds, registers and removes it). */
	public static function store(): Store {
		if ( null === self::$store ) {
			self::$store = new Store( self::OPTION, self::defaults(), array( self::class, 'sanitize' ), self::GROUP );
		}
		return self::$store;
	}

	/** @return array<string, mixed> */
	public static function defaults(): array {
		$out = array(
			// General.
			'new_status'      => 'draft',
			'site_name'       => '',
			'color_button'    => '#fb3f03',
			'color_panel'     => '#e7f7f6',
			'color_label'     => '#028a84',
			'remove_data'     => 0,
		);
		foreach ( Integrations::builtIn() as $integration ) {
			foreach ( $integration->defaults() as $key => $value ) {
				$out[ $integration->prefix() . '_' . $key ] = $value;
			}
		}
		foreach ( Layouts::keys() as $layout ) {
			$out[ 'tpl_' . $layout ] = '';
		}
		return $out;
	}

	public static function get( string $key ): mixed {
		return self::store()->get( $key );
	}

	/** The template for a layout: the site's own, or the built-in one. */
	public static function template( string $layout ): string {
		$own = (string) self::get( 'tpl_' . $layout );
		return '' !== trim( $own ) ? $own : Layouts::template( $layout );
	}

	/** The site's name as ads show it: the setting, or the site's domain without "www.". */
	public static function siteName(): string {
		$name = trim( (string) self::get( 'site_name' ) );
		if ( '' !== $name ) {
			return $name;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return (string) preg_replace( '/^www\./i', '', $host );
	}

	public static function flush(): void {
		self::store()->flush();
	}

	/**
	 * Clean the submitted settings form.
	 *
	 * @param array<string, mixed> $input   Submitted settings.
	 * @param Store                $current Current settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, Store $current ): array {
		$out      = self::defaults();
		$defaults = $out;

		$status            = sanitize_key( (string) ( $input['new_status'] ?? '' ) );
		$out['new_status'] = in_array( $status, self::STATUSES, true ) ? $status : 'draft';
		$out['site_name']  = sanitize_text_field( (string) ( $input['site_name'] ?? '' ) );
		foreach ( array( 'color_button', 'color_panel', 'color_label' ) as $key ) {
			$color       = sanitize_hex_color( (string) ( $input[ $key ] ?? '' ) );
			$out[ $key ] = $color ? $color : $defaults[ $key ];
		}
		$out['remove_data'] = empty( $input['remove_data'] ) ? 0 : 1;

		// An integration's tab is only on the page while its plugin is active: keep its settings as
		// they are when it wasn't there to send them.
		foreach ( Integrations::builtIn() as $integration ) {
			$prefix = $integration->prefix() . '_';
			$sent   = array_key_exists( $prefix . 'category', $input );
			foreach ( array_keys( $integration->defaults() ) as $name ) {
				$key = $prefix . $name;
				if ( ! $sent ) {
					$out[ $key ] = $current->get( $key );
				} elseif ( is_int( $defaults[ $key ] ) ) {
					$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
				} elseif ( 'skip' === $name ) {
					// Ticked categories. None ticked sends nothing.
					$out[ $key ] = implode( ',', RecommendationShelf::skipped( $input[ $key ] ?? '' ) );
				} else {
					$text        = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
					$out[ $key ] = '' !== $text ? $text : $defaults[ $key ];
				}
			}
		}

		$raw = current_user_can( 'unfiltered_html' );
		foreach ( Layouts::keys() as $layout ) {
			$key  = 'tpl_' . $layout;
			if ( ! array_key_exists( $key, $input ) ) {
				$out[ $key ] = (string) $current->get( $key );
				continue;
			}
			$html = trim( str_replace( "\r\n", "\n", (string) $input[ $key ] ) );
			if ( ! $raw ) {
				$html = trim( wp_kses_post( $html ) );
			}
			// The built-in template is kept as "use the built-in one", so it follows later improvements.
			$out[ $key ] = Layouts::sameAsBuiltIn( $layout, $html ) ? '' : $html;
		}
		return $out;
	}
}
