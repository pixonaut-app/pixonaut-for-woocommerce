<?php
/**
 * A page's own text, as one post holds it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Schema;
use WP_Post;

/**
 * What a `pixonaut_page` post says of its page: its name (the post's
 * title), its heading, its description (the post's content, in blocks) and
 * its short description (the excerpt), and whether the merchant approved
 * it (published). A draft written over an approved text names the post it
 * replaces (`rewrite_of`).
 *
 * The page's settings are on the same post: whether search engines may
 * list it (`index`), and the order of its gallery.
 */
final class PageText {

	/**
	 * Search engines may list the page when it passes (`PageGate`).
	 */
	public const INDEX_AUTO = 'auto';

	/**
	 * Search engines never list the page.
	 */
	public const INDEX_NEVER = 'noindex';

	/**
	 * An approved text is a published post.
	 */
	private const APPROVED_STATUS = 'publish';

	/**
	 * @param int      $post_id     The post.
	 * @param bool     $approved    Whether the merchant approved it.
	 * @param string   $title       The page's name; empty for the one it is given.
	 * @param string   $heading     The page's heading; empty for its name.
	 * @param string   $body        The page's description, as blocks.
	 * @param string   $excerpt     The page's short description.
	 * @param string   $approved_at When it was approved, as MySQL's GMT datetime; empty for a draft.
	 * @param int      $rewrite_of  For a draft written over an approved text, the approved post; 0 for none.
	 * @param string   $index       `INDEX_AUTO` or `INDEX_NEVER`.
	 * @param string[] $gallery     The gallery's pictures, by key, in order; empty for the order they are drawn in.
	 * @phpstan-param list<string> $gallery
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly bool $approved,
		public readonly string $title = '',
		public readonly string $heading = '',
		public readonly string $body = '',
		public readonly string $excerpt = '',
		public readonly string $approved_at = '',
		public readonly int $rewrite_of = 0,
		public readonly string $index = self::INDEX_AUTO,
		public readonly array $gallery = array(),
	) {
	}

	/**
	 * A page's text as its post holds it.
	 *
	 * @param WP_Post $post A `pixonaut_page` post.
	 */
	public static function from_post( WP_Post $post ): self {
		$approved = self::APPROVED_STATUS === $post->post_status;
		$gallery  = json_decode( (string) get_post_meta( $post->ID, Schema::PAGE_TEXT_GALLERY_META, true ), true );
		return new self(
			$post->ID,
			$approved,
			$post->post_title,
			(string) get_post_meta( $post->ID, Schema::PAGE_TEXT_HEADING_META, true ),
			$post->post_content,
			$post->post_excerpt,
			$approved ? $post->post_date_gmt : '',
			(int) get_post_meta( $post->ID, Schema::PAGE_TEXT_REWRITE_OF_META, true ),
			self::INDEX_NEVER === get_post_meta( $post->ID, Schema::PAGE_TEXT_INDEX_META, true ) ? self::INDEX_NEVER : self::INDEX_AUTO,
			is_array( $gallery ) ? array_values( array_filter( $gallery, 'is_string' ) ) : array(),
		);
	}

	/**
	 * A draft waiting for approval; null for none, and for the draft that
	 * only holds a page's settings until it has a text of its own.
	 *
	 * @param PageText|null $draft A page's draft.
	 */
	public static function waiting( ?self $draft ): ?self {
		return null === $draft || '' === $draft->title . $draft->heading . $draft->body . $draft->excerpt ? null : $draft;
	}

	/**
	 * Whether it is a post's status of an approved text.
	 *
	 * @param string $status A post status.
	 */
	public static function is_approved_status( string $status ): bool {
		return self::APPROVED_STATUS === $status;
	}

	/**
	 * The status an approved text's post has.
	 */
	public static function approved_status(): string {
		return self::APPROVED_STATUS;
	}
}
