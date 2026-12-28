<?php
/**
 * One plugin whose content the Bridge turns into ads.
 *
 * Each integration only says where its content is and what goes into the templates. Making,
 * rebuilding, trashing and deleting the ads is the Bridge's (see Ads\Maker and Ads\Sync).
 * Other plugins can add their own through the `adn_bridge_integrations` filter.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Integrations;

interface Integration {

	/** Stable id, used in the ads' source references, e.g. "pulse_question". */
	public function id(): string;

	/** Name for screens, e.g. "Pulse Question". */
	public function label(): string;

	/** Short prefix for its settings keys, e.g. "pq". */
	public function prefix(): string;

	/** Whether its plugin is active. */
	public function active(): bool;

	/** The post type whose posts become ads. */
	public function postType(): string;

	/** Whether a post is published, so its ad can link to it. */
	public function live( \WP_Post $post ): bool;

	/**
	 * What goes into the templates for one post. Plain text, not escaped: title, short, meta (a
	 * line such as "3 answers"), category, image (URL or ""), image_alt, link (where the ad goes),
	 * and any extra tokens of its own.
	 *
	 * Optional: kicker (the label above the title when there's no category), mark (the sign shown
	 * without an image, "?" if not given), thumb (a small image's URL, for the banners and small
	 * rectangles that otherwise show the mark), and fit ("contain" to show whole images; they fill
	 * their space if not given).
	 *
	 * @return array<string, string>
	 */
	public function values( \WP_Post $post ): array;

	/**
	 * Names of the post's categories, to match with ad categories.
	 *
	 * @return list<string>
	 */
	public function categories( \WP_Post $post ): array;

	/** The post a rolling "today" ad shows now, or 0 when the integration has none. */
	public function today(): int;

	/**
	 * Its settings and their defaults: each, category, button, button_long, source; today and
	 * today_label if it has a rolling ad; and skip if some of its categories can be left out.
	 * Stored with the prefix, e.g. "pq_each".
	 *
	 * @return array<string, string|int>
	 */
	public function defaults(): array;

	/** Add its own hooks (for example, to make an ad when a post goes live). */
	public function hook(): void;
}
