<?php
/**
 * Recommendation Shelf: each item becomes an ad linking to its page, with its photo, category and
 * how many places have it.
 *
 * Ads link to the item's page rather than to a store, so the affiliate disclosure and the store
 * links there always apply, and a changed store link never leaves an ad pointing at the old one.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Integrations;

use AdNetworkBridge\Ads\Queue;
use AdNetworkBridge\Ads\Sync;

final class RecommendationShelf implements Integration {

	public const POST_TYPE = 'bignall_rs_item';
	public const TAXONOMY  = 'bignall_rs_category';

	/** Recommendation Shelf's option holding its stores. */
	private const STORES = 'bignall_rs_sources';

	/** Item meta the ads show something of: its store links, its photo and its ad text. */
	private const META = array( '_bignall_rs_links', '_thumbnail_id', self::TEXT );

	/** On an item: text for its ad, shown instead of its description. */
	public const TEXT = '_adn_bridge_text';

	/** The longest ad text, in characters. More wouldn't show in any size. */
	public const TEXT_MAX = 200;

	public function id(): string {
		return 'recommendation_shelf';
	}

	public function label(): string {
		return __( 'Recommendation Shelf', 'ad-network-bridge' );
	}

	public function prefix(): string {
		return 'rs';
	}

	public function active(): bool {
		return class_exists( '\\BignallRS\\Items' );
	}

	public function postType(): string {
		return self::POST_TYPE;
	}

	public function live( \WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password;
	}

	public function values( \WP_Post $post ): array {
		$photo  = (int) get_post_thumbnail_id( $post );
		$image  = $photo ? wp_get_attachment_image_src( $photo, 'medium_large' ) : false;
		$thumb  = $photo ? wp_get_attachment_image_src( $photo, 'medium' ) : false;
		$alt    = $photo ? trim( (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) ) : '';
		$names  = $this->categories( $post );
		$title  = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$short  = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
		$stores = $this->stores( (int) $post->ID );
		$text   = self::cleanText( (string) get_post_meta( (int) $post->ID, self::TEXT, true ) );

		return array(
			'title'     => $title,
			'short'     => '' !== $text ? $text : wp_trim_words( html_entity_decode( wp_strip_all_tags( $short ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 40, '…' ),
			'meta'      => self::storeLine( $stores ),
			'store'     => $stores[0] ?? '',
			'category'  => $names[0] ?? '',
			'kicker'    => __( 'Recommended', 'ad-network-bridge' ), // Without a category.
			'mark'      => '★',
			'image'     => $image ? (string) $image[0] : '',
			'thumb'     => $thumb ? (string) $thumb[0] : '',
			'image_alt' => '' !== $alt ? $alt : $title,
			'fit'       => 'contain', // Show the whole product.
			'link'      => (string) get_permalink( $post ),
		);
	}

	/** Ad text as one line of plain text, no longer than TEXT_MAX (cut at a word). */
	public static function cleanText( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_textarea_field( $text ) ) );
		if ( mb_strlen( $text ) <= self::TEXT_MAX ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, self::TEXT_MAX );
		return rtrim( (string) preg_replace( '/\s\S*$/u', '', $cut ), ' ,;:-' ) . '…';
	}

	/** The item's categories, without the ones the site leaves out of ads. */
	public function categories( \WP_Post $post ): array {
		$terms = get_the_terms( $post, self::TAXONOMY );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$skip = self::skipped( Integrations::setting( $this, 'skip' ) );
		$out  = array();
		foreach ( $terms as $term ) {
			if ( ! $skip || ! $this->isSkipped( $term, $skip ) ) {
				$out[] = html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $out;
	}

	/** Items have no "today" one. */
	public function today(): int {
		return 0;
	}

	public function defaults(): array {
		return array(
			'each'        => 1,
			'category'    => 'Recommendations',
			'skip'        => '',
			'button'      => 'See it',
			'button_long' => 'See where to get it',
			'source'      => 'From {site} · see where to get it',
		);
	}

	public function hook(): void {
		// After everything about the item is saved, so its ad has the photo, links and categories.
		add_action( 'wp_after_insert_post', array( $this, 'onSaved' ), 30, 4 );
		foreach ( array( 'added', 'updated', 'deleted' ) as $what ) {
			add_action( $what . '_post_meta', array( $this, 'onMeta' ), 10, 3 );
		}
		// A store renamed, turned off or removed changes what "At …" says.
		add_action( 'update_option_' . self::STORES, array( Queue::class, 'everything' ) );
	}

	/**
	 * Make an item's ad when the item is published.
	 *
	 * @param int           $post_id Item.
	 * @param \WP_Post      $post    Item.
	 * @param bool          $update  Whether it existed before.
	 * @param \WP_Post|null $before  The item before this save.
	 */
	public function onSaved( $post_id, $post, $update = false, $before = null ): void {
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type || ! $this->live( $post ) ) {
			return;
		}
		if ( ! $before instanceof \WP_Post || ! $this->live( $before ) ) {
			Sync::wentLive( $this, (int) $post_id );
		}
	}

	/**
	 * An item's links or photo changed, perhaps without the item itself being saved.
	 *
	 * @param int|list<int> $meta_id Meta row.
	 * @param int           $post_id Post.
	 * @param string        $key     Meta key.
	 */
	public function onMeta( $meta_id, $post_id, $key ): void {
		if ( in_array( $key, self::META, true ) && self::POST_TYPE === get_post_type( (int) $post_id ) ) {
			Sync::rebuildFor( $this, (int) $post_id );
		}
	}

	/**
	 * Where the item can be found: "At Chewy", "3 places to get it", or "" when it has no links.
	 *
	 * @param list<string> $stores Store names.
	 */
	public static function storeLine( array $stores ): string {
		$count = count( $stores );
		if ( 0 === $count ) {
			return '';
		}
		if ( 1 === $count ) {
			/* translators: %s: store name */
			return '' !== $stores[0] ? sprintf( __( 'At %s', 'ad-network-bridge' ), $stores[0] ) : '';
		}
		/* translators: %s: number of stores */
		return sprintf( _n( '%s place to get it', '%s places to get it', $count, 'ad-network-bridge' ), (string) $count );
	}

	/**
	 * The categories to leave out, as slugs. They're stored separated by commas; the settings form
	 * sends a list. (0.2.0 and 0.2.1 stored names as typed, which become slugs here.)
	 *
	 * @param mixed $setting Stored or submitted setting.
	 * @return list<string>
	 */
	public static function skipped( $setting ): array {
		$list = is_array( $setting ) ? array_filter( $setting, 'is_string' ) : explode( ',', (string) $setting );
		return array_values( array_unique( array_filter( array_map( 'sanitize_title', $list ) ) ) );
	}

	/**
	 * Every item category, each followed by the ones under it, for choosing which to leave out.
	 *
	 * @return list<array{slug: string, name: string, depth: int, skipped: bool}>
	 */
	public function skipChoices(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$under = array();
		foreach ( $terms as $term ) {
			$under[ (int) $term->parent ][] = $term;
		}
		return self::branch( $under, 0, 0, self::skipped( Integrations::setting( $this, 'skip' ) ) );
	}

	/**
	 * @param array<int, list<\WP_Term>> $under  Categories by parent.
	 * @param int                        $parent Parent.
	 * @param int                        $depth  How deep it is.
	 * @param list<string>               $skip   Slugs.
	 * @return list<array{slug: string, name: string, depth: int, skipped: bool}>
	 */
	private static function branch( array $under, int $parent, int $depth, array $skip ): array {
		$out = array();
		foreach ( $under[ $parent ] ?? array() as $term ) {
			$out[] = array(
				'slug'    => (string) $term->slug,
				'name'    => html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'depth'   => $depth,
				'skipped' => self::matches( $term, $skip ),
			);
			$out = array_merge( $out, self::branch( $under, (int) $term->term_id, $depth + 1, $skip ) );
		}
		return $out;
	}

	/** @param list<string> $skip Slugs. */
	private static function matches( \WP_Term $term, array $skip ): bool {
		return in_array( $term->slug, $skip, true )
			|| in_array( sanitize_title( html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), $skip, true );
	}

	/**
	 * Whether a category, or one it's under, is left out.
	 *
	 * @param list<string> $skip Slugs.
	 */
	private function isSkipped( \WP_Term $term, array $skip ): bool {
		$terms = array( $term );
		foreach ( get_ancestors( (int) $term->term_id, self::TAXONOMY, 'taxonomy' ) as $id ) {
			$terms[] = get_term( (int) $id, self::TAXONOMY );
		}
		foreach ( $terms as $one ) {
			if ( $one instanceof \WP_Term && self::matches( $one, $skip ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Names of the stores whose buttons show for the item.
	 *
	 * @return list<string>
	 */
	private function stores( int $item_id ): array {
		$out = array();
		foreach ( \BignallRS\Items::buttons( $item_id ) as $button ) {
			$out[] = html_entity_decode( (string) ( $button['store']['name'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return $out;
	}
}
