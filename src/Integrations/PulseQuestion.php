<?php
/**
 * Pulse Question: each question becomes an ad linking to its page, and a rolling ad shows
 * today's question.
 *
 * Uses Pulse Question's own feed item (0.12.0+) for the question's text, image, categories and
 * answer count, so ads show the same short text as the site's cards.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Integrations;

use AdNetworkBridge\Ads\Sync;

final class PulseQuestion implements Integration {

	public const POST_TYPE = 'pulse_question';
	public const TAXONOMY  = 'pulse_question_category';

	public function id(): string {
		return 'pulse_question';
	}

	public function label(): string {
		return __( 'Pulse Question', 'ad-network-bridge' );
	}

	public function prefix(): string {
		return 'pq';
	}

	public function active(): bool {
		return class_exists( '\\PulseQuestion\\Questions' );
	}

	public function postType(): string {
		return self::POST_TYPE;
	}

	public function live( \WP_Post $post ): bool {
		return 'publish' === $post->post_status;
	}

	public function values( \WP_Post $post ): array {
		$item = class_exists( '\\PulseQuestion\\Sharing\\Feed' )
			? \PulseQuestion\Sharing\Feed::item( $post )
			: $this->basicItem( $post );

		$image   = is_array( $item['image'] ?? null ) ? $item['image'] : array();
		$answers = (int) ( $item['answers'] ?? 0 );
		$names   = $this->categories( $post );
		$title   = (string) ( $item['title'] ?? '' );
		$meta    = 0 === $answers
			? __( 'Be the first to answer', 'ad-network-bridge' )
			/* translators: %s: number of answers */
			: sprintf( _n( '%s answer', '%s answers', $answers, 'ad-network-bridge' ), number_format_i18n( $answers ) );

		return array(
			'title'     => $title,
			'question'  => $title,
			'short'     => (string) ( $item['short'] ?? '' ),
			'meta'      => $meta,
			'answers'   => $meta,
			'category'  => $names[0] ?? '',
			'image'     => (string) ( $image['thumb']['url'] ?? $image['url'] ?? '' ),
			'image_alt' => (string) ( $image['alt'] ?? '' ),
			'link'      => (string) ( $item['url'] ?? get_permalink( $post ) ),
		);
	}

	public function categories( \WP_Post $post ): array {
		$terms = get_the_terms( $post, self::TAXONOMY );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		return array_values(
			array_map(
				static fn ( \WP_Term $term ): string => html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				$terms
			)
		);
	}

	public function today(): int {
		if ( ! class_exists( '\\PulseQuestion\\Daily' ) ) {
			return 0;
		}
		$today = \PulseQuestion\Daily::stored();
		$id    = (int) ( $today['id'] ?? 0 );
		return $id && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	public function defaults(): array {
		return array(
			'each'        => 1,
			'today'       => 1,
			'category'    => 'Questions',
			'today_label' => "Today's question",
			'button'      => 'Answer',
			'button_long' => 'Answer this question',
			'source'      => 'From {site} · answer it there',
		);
	}

	public function hook(): void {
		// A new question of the day: make its ad, and move the rolling ad on to it.
		add_action( 'pulse_question_new_day', fn ( $id ) => Sync::wentLive( $this, (int) $id ), 20 );
	}

	/**
	 * The parts of a feed item the ads use, for Pulse Question before 0.12.0.
	 *
	 * @return array<string, mixed>
	 */
	private function basicItem( \WP_Post $post ): array {
		$thumb = (int) get_post_thumbnail_id( $post );
		$src   = $thumb ? wp_get_attachment_image_src( $thumb, 'medium_large' ) : false;
		return array(
			'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'url'     => (string) get_permalink( $post ),
			'short'   => wp_trim_words( wp_strip_all_tags( '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content ), 40 ),
			'image'   => $src ? array(
				'url' => (string) $src[0],
				'alt' => (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ),
			) : null,
			'answers' => (int) get_comments_number( $post ),
		);
	}
}
