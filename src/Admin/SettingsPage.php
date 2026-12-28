<?php
/**
 * Ads → Bridge: general settings, one tab for each active integration, and the templates with a
 * preview of every ad size. Its own page and option (adn_bridge_settings), on WP Foundation's
 * tabbed settings page.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Admin;

use AdNetwork\Ads;
use AdNetwork\Sizes;
use AdNetworkBridge\Ads\Maker;
use AdNetworkBridge\Ads\Queue;
use AdNetworkBridge\Integrations\Integration;
use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Integrations\RecommendationShelf;
use AdNetworkBridge\Settings;
use AdNetworkBridge\Templates\Layouts;
use AdNetworkBridge\Vendor\Bignall\WPFoundation\Plugin;
use AdNetworkBridge\Vendor\Bignall\WPFoundation\Settings\Fields;
use AdNetworkBridge\Vendor\Bignall\WPFoundation\Settings\SettingsPage as Page;

final class SettingsPage {

	public const SLUG = 'adn-bridge-settings';

	public static function init( Plugin $plugin ): void {
		// Built after the integrations are known (init 30), so each active one gets its tab.
		add_action( 'init', static fn () => $plugin->settingsPage( self::page() ), 40 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'plugin_action_links_' . $plugin->basename(), array( self::class, 'pluginLinks' ) );
	}

	public static function url( string $tab = '' ): string {
		$url = admin_url( 'edit.php?post_type=' . Ads::POST_TYPE . '&page=' . self::SLUG );
		return '' !== $tab ? $url . '#' . rawurlencode( $tab ) : $url;
	}

	public static function page(): Page {
		$title = __( 'Ad Network Bridge', 'ad-network-bridge' );
		$page  = ( new Page( Settings::store(), self::SLUG, $title ) )
			->parent( 'edit.php?post_type=' . Ads::POST_TYPE, __( 'Bridge', 'ad-network-bridge' ) )
			->tab( 'adn-bridge-general', __( 'General', 'ad-network-bridge' ), array( self::class, 'generalTab' ) );
		foreach ( Integrations::active() as $integration ) {
			$page->tab( 'adn-bridge-' . $integration->prefix(), $integration->label(), static fn ( Fields $f ) => self::integrationTab( $f, $integration ) );
		}
		return $page->tab( 'adn-bridge-templates', __( 'Templates', 'ad-network-bridge' ), array( self::class, 'templatesTab' ) );
	}

	public static function assets( string $hook ): void {
		if ( str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			wp_enqueue_style( 'adn-bridge-admin', \AdNetworkBridge\App::url( 'assets/admin.css' ), array(), \AdNetworkBridge\App::version() );
		}
	}

	/**
	 * @param array<string, string> $links Action links.
	 * @return array<string, string>
	 */
	public static function pluginLinks( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'ad-network-bridge' ) . '</a>' );
		return $links;
	}

	public static function generalTab( Fields $f ): void {
		if ( ! Integrations::active() ) {
			$names = implode( ', ', array_map( static fn ( Integration $i ): string => $i->label(), Integrations::all() ) );
			$f->heading(
				__( 'Nothing to make ads from yet', 'ad-network-bridge' ),
				/* translators: %s: plugin names */
				sprintf( __( 'The Bridge makes ads from these plugins once one of them is active: %s.', 'ad-network-bridge' ), $names )
			);
		}

		$f->heading( __( 'New ads', 'ad-network-bridge' ) );
		$f->select(
			'new_status',
			__( 'New ads start as', 'ad-network-bridge' ),
			array(
				'draft'   => __( 'Drafts: I publish each one', 'ad-network-bridge' ),
				'publish' => __( 'Published: shown straight away', 'ad-network-bridge' ),
			),
			__( 'For ads made automatically and with "Make ad". Drafts aren\'t shown until you publish them in Ads.', 'ad-network-bridge' )
		);
		$f->text(
			'site_name',
			__( 'Site name in ads', 'ad-network-bridge' ),
			/* translators: %s: this site's domain */
			sprintf( __( 'How {site} appears in the source line, e.g. "PulseQuestion.com". Leave empty for %s.', 'ad-network-bridge' ), Settings::siteName() ),
			placeholder: Settings::siteName()
		);

		$f->heading( __( 'Colours', 'ad-network-bridge' ), __( 'Used by the built-in templates. Changing them rebuilds every ad.', 'ad-network-bridge' ) );
		$f->color( 'color_button', __( 'Buttons and the "?" or star', 'ad-network-bridge' ), '', '#fb3f03' );
		$f->color( 'color_panel', __( 'Panels', 'ad-network-bridge' ), __( 'The background of ads without an image.', 'ad-network-bridge' ), '#e7f7f6' );
		$f->color( 'color_label', __( 'Labels', 'ad-network-bridge' ), __( 'The category or "Today\'s question" above the title.', 'ad-network-bridge' ), '#028a84' );

		$f->heading( __( 'Uninstall', 'ad-network-bridge' ) );
		$f->checkbox( 'remove_data', __( 'Remove data', 'ad-network-bridge' ), __( 'Delete these settings when the plugin is deleted. The ads it made stay in Ads.', 'ad-network-bridge' ) );
	}

	public static function integrationTab( Fields $f, Integration $integration ): void {
		$p = $integration->prefix() . '_';

		$f->heading( __( 'Which ads', 'ad-network-bridge' ) );
		$f->checkbox(
			$p . 'each',
			__( 'An ad for each one', 'ad-network-bridge' ),
			__( 'Make an ad when each one goes live', 'ad-network-bridge' ),
			__( 'It links to its page. For ones that went live before, use "Make ads" in the bulk actions of their list.', 'ad-network-bridge' )
		);
		if ( Integrations::hasToday( $integration ) ) {
			$f->checkbox(
				$p . 'today',
				__( 'Rolling ad', 'ad-network-bridge' ),
				__( 'Keep one ad that always shows today\'s', 'ad-network-bridge' ),
				__( 'Rebuilt each day for the new one, keeping its views and clicks.', 'ad-network-bridge' )
			);
			$f->html(
				__( 'Rolling ad now', 'ad-network-bridge' ),
				static function () use ( $integration ): void {
					$ad = Maker::todayAd( $integration );
					if ( $ad ) {
						$status = get_post_status_object( (string) get_post_status( $ad ) );
						echo '<a href="' . esc_url( (string) get_edit_post_link( $ad ) ) . '">' . esc_html( get_the_title( $ad ) ) . '</a> (' . esc_html( $status ? (string) $status->label : '' ) . ')';
					} elseif ( $integration->today() ) {
						echo '<a class="button" href="' . esc_url( PostScreens::todayUrl( $integration ) ) . '">' . esc_html__( 'Make it now', 'ad-network-bridge' ) . '</a> ';
						echo '<span class="description">' . esc_html__( 'Otherwise it\'s made with the next one.', 'ad-network-bridge' ) . '</span>';
					} else {
						echo '<span class="description">' . esc_html__( 'Made with the first one.', 'ad-network-bridge' ) . '</span>';
					}
				}
			);
		}

		$f->heading( __( 'Wording', 'ad-network-bridge' ), __( 'Changing these rebuilds every ad.', 'ad-network-bridge' ) );
		$f->text( $p . 'category', __( 'Ad category', 'ad-network-bridge' ), __( 'New ads go in this ad category, and in one named after each of their own categories. You can change an ad\'s categories in Ads afterwards.', 'ad-network-bridge' ) );
		if ( $integration instanceof RecommendationShelf ) {
			$f->html( __( 'Leave out these categories', 'ad-network-bridge' ), static fn () => self::skipList( $integration ) );
		}
		if ( Integrations::hasToday( $integration ) ) {
			$f->text( $p . 'today_label', __( 'Rolling ad label', 'ad-network-bridge' ), __( 'Shown above the title in the rolling ad, where the others show their category.', 'ad-network-bridge' ) );
		}
		$f->text( $p . 'button', __( 'Button', 'ad-network-bridge' ) );
		$f->text( $p . 'button_long', __( 'Button where there\'s room', 'ad-network-bridge' ), __( 'In the billboard, the widest banner and tall ads.', 'ad-network-bridge' ) );
		$f->text(
			$p . 'source',
			__( 'Source line', 'ad-network-bridge' ),
			__( 'The small line along the bottom saying where the ad comes from. {site} is the site name (General tab). Where there isn\'t room for all of it, only the site name is shown.', 'ad-network-bridge' ),
			class: 'large-text'
		);

		$f->heading( __( 'Preview', 'ad-network-bridge' ) );
		$f->html( '', static fn () => self::preview( $integration ) );
	}

	/** The item categories as checkboxes, to tick the ones that stay out of ads. */
	private static function skipList( RecommendationShelf $shelf ): void {
		$choices = $shelf->skipChoices();
		if ( ! $choices ) {
			echo '<p class="description">' . esc_html__( 'Shown once you have item categories.', 'ad-network-bridge' ) . '</p>';
			return;
		}
		echo '<fieldset class="adn-bridge-skip"><legend class="screen-reader-text">' . esc_html__( 'Leave out these categories', 'ad-network-bridge' ) . '</legend>';
		foreach ( $choices as $choice ) {
			printf(
				'<div style="padding-left:%1$dpx"><label><input type="checkbox" name="%2$s[%3$s][]" value="%4$s"%5$s> %6$s</label></div>',
				(int) $choice['depth'] * 22,
				esc_attr( Settings::OPTION ),
				esc_attr( $shelf->prefix() . '_skip' ),
				esc_attr( $choice['slug'] ),
				checked( $choice['skipped'], true, false ),
				esc_html( $choice['name'] )
			);
		}
		echo '</fieldset><p class="description">' . esc_html__( 'Tick the ones that shouldn\'t show in ads or become ad categories. The ones under a ticked category are left out too. Items in them can still have ads.', 'ad-network-bridge' ) . '</p>';
	}

	public static function templatesTab( Fields $f ): void {
		$f->heading(
			__( 'Templates', 'ad-network-bridge' ),
			__( 'Each ad size uses one of these layouts. Leave a template empty to use the built-in one. Changing them rebuilds every ad. Ads are cleaned on sites that import them, so use inline styles only, without "(" (no rgba() or url()), and no scripts.', 'ad-network-bridge' )
		);
		$f->html( __( 'Tokens', 'ad-network-bridge' ), array( self::class, 'tokenHelp' ) );

		$sizes = array();
		foreach ( Maker::sizes() as $key => $size ) {
			$sizes[ $size['layout'] ][] = Sizes::label( $key );
		}
		foreach ( Layouts::labels() as $layout => $label ) {
			$key = 'tpl_' . $layout;
			$f->html(
				$label,
				static function () use ( $layout, $key, $sizes ): void {
					$own = (string) Settings::get( $key );
					printf(
						'<textarea id="%1$s" name="%2$s[%3$s]" rows="8" class="large-text code" spellcheck="false">%4$s</textarea>',
						esc_attr( 'adn-bridge-' . $key ),
						esc_attr( Settings::OPTION ),
						esc_attr( $key ),
						esc_textarea( '' !== trim( $own ) ? $own : Layouts::template( $layout ) )
					);
					echo '<p class="description">';
					echo esc_html( '' !== trim( $own ) ? __( 'Your own template.', 'ad-network-bridge' ) : __( 'The built-in template.', 'ad-network-bridge' ) ) . ' ';
					echo esc_html(
						isset( $sizes[ $layout ] )
							/* translators: %s: list of ad sizes */
							? sprintf( __( 'Used for: %s.', 'ad-network-bridge' ), implode( ', ', $sizes[ $layout ] ) )
							: __( 'None of the ad sizes turned on in Ad Network use it.', 'ad-network-bridge' )
					);
					echo '</p>';
				},
				'adn-bridge-' . $key
			);
		}

		$pending = count( Queue::pending() );
		if ( $pending ) {
			/* translators: %d: number of ads */
			$f->html( '', static fn () => print( '<p class="description">' . esc_html( sprintf( _n( '%d ad is waiting to be rebuilt.', '%d ads are waiting to be rebuilt.', $pending, 'ad-network-bridge' ), $pending ) ) . '</p>' ) );
		}

		$f->heading( __( 'Preview', 'ad-network-bridge' ), __( 'With the saved templates.', 'ad-network-bridge' ) );
		foreach ( Integrations::active() as $integration ) {
			$f->html( $integration->label(), static fn () => self::preview( $integration ) );
		}
	}

	public static function tokenHelp(): void {
		$tokens = array(
			'{title}'                  => __( 'the question (also {question}) or item name', 'ad-network-bridge' ),
			'{short}'                  => __( 'its short text', 'ad-network-bridge' ),
			'{blurb}, {bfs}, {bh}'     => __( 'the short text again, trimmed to the room the title leaves (empty when there\'s none), with its font size and height', 'ad-network-bridge' ),
			'{kicker}'                 => __( 'its category, or the rolling ad\'s label', 'ad-network-bridge' ),
			'{meta}'                   => __( 'e.g. "3 answers" (also {answers}) or "At Chewy"', 'ad-network-bridge' ),
			'{image}, {image_alt}'     => __( 'its featured image\'s address and alt text; empty without one', 'ad-network-bridge' ),
			'{thumb}'                  => __( 'a smaller copy of an item\'s photo, for small spaces; empty for questions', 'ad-network-bridge' ),
			'{mark}'                   => __( 'shown without an image: "?" for questions, a star for items', 'ad-network-bridge' ),
			'{fit}'                    => __( 'how images fill their space: "cover" for questions, "contain" for items', 'ad-network-bridge' ),
			'{button}, {button_long}, {banner}' => __( 'button text: short, long, and long only in the widest banner', 'ad-network-bridge' ),
			'{foot}'                   => __( 'the source line, or just the site name where it\'s narrow ({source}, {site})', 'ad-network-bridge' ),
			'{w}, {h}, {ch}'           => __( 'the size inside the border, and the height above the source line, in px', 'ad-network-bridge' ),
			'{fs}, {qh}'               => __( 'the title\'s font size and clip height, fitted to its length', 'ad-network-bridge' ),
			'{accent}, {panel}, {label}, {ink}, {serif}, {sans}' => __( 'colours and fonts', 'ad-network-bridge' ),
			'{target}'                 => __( 'opens in a new tab, if Ad Network is set to', 'ad-network-bridge' ),
			'{{url}}'                  => __( 'the ad\'s link: Ad Network fills it in, and counts the click', 'ad-network-bridge' ),
			'{if image}…{else}…{/if}'  => __( 'a part shown only when there\'s an image (works for any token)', 'ad-network-bridge' ),
		);
		echo '<dl class="adn-bridge-tokens">';
		foreach ( $tokens as $token => $text ) {
			echo '<dt><code>' . esc_html( $token ) . '</code></dt><dd>' . esc_html( $text ) . '</dd>';
		}
		echo '</dl>';
	}

	/** Every size of the newest live post's ad, as it's built now. */
	public static function preview( Integration $integration ): void {
		$ids  = get_posts(
			array(
				'post_type'   => $integration->postType(),
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		$post = $ids ? get_post( (int) $ids[0] ) : null;
		if ( ! $post instanceof \WP_Post ) {
			echo '<p class="description">' . esc_html__( 'Shown once there\'s a published one.', 'ad-network-bridge' ) . '</p>';
			return;
		}
		$built = Maker::build( Maker::values( $integration, $post, false ) );
		if ( ! $built ) {
			echo '<p class="description">' . esc_html__( 'None of the ad sizes turned on in Ad Network suits these ads. Turn on a banner, rectangle or tall size under Ads → Settings.', 'ad-network-bridge' ) . '</p>';
			return;
		}
		/* translators: %s: title */
		echo '<p class="description">' . esc_html( sprintf( __( 'Showing: %s', 'ad-network-bridge' ), get_the_title( $post ) ) ) . '</p>';
		echo '<div class="adn-bridge-preview">';
		foreach ( $built as $version ) {
			echo '<figure><div class="adn-bridge-preview__slot">';
			// Built from escaped values and the site's own templates; the link goes nowhere here.
			echo str_replace( '{{url}}', '#', $version['html'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div><figcaption>' . esc_html( Sizes::label( $version['size'] ) ) . '</figcaption></figure>';
		}
		echo '</div>';
	}
}
