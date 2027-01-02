<?php
/**
 * One row of the pages table.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A page of a product (`kind` `page`), or an address a page had before
 * (`old`), which sends the shopper on to the page it names by `target_id`.
 *
 * The identity and the address (product, language, key, slug, kind,
 * target) are the table's own: made once, never worked out again. The
 * rest is what the last projection of the product made of it
 * (`PageRows`), and is rebuilt from the product whenever it changes.
 */
final class PageRow {

	public const PAGE = 'page';

	public const OLD = 'old';

	/**
	 * A page sold: it answers 200.
	 */
	public const SOLD = 'sold';

	/**
	 * A page whose look is not checked yet (a draft, a pair not fitted, a
	 * side without it): it answers 200 with its add to cart off, and no
	 * search engine lists it.
	 */
	public const UNCHECKED = 'unchecked';

	/**
	 * A page whose look is retired: it sends the shopper on to the product's default page.
	 */
	public const RETIRED = 'retired';

	/**
	 * A page the merchant does not sell: it sends the shopper on to the product's default page.
	 */
	public const EXCLUDED = 'excluded';

	/**
	 * A page whose look, or product, is gone: it answers 410.
	 */
	public const GONE = 'gone';

	/**
	 * The card rank of a page no listing shows.
	 */
	public const NOT_LISTED = -1;

	/**
	 * The card rank of a page not ranked yet, as the rows a product had
	 * before cards were ranked: a listing shows such a product once, as
	 * itself, until `PageCards` ranks it.
	 */
	public const UNRANKED = -2;

	/**
	 * @param int         $id           The row's id.
	 * @param int         $product_id   The product.
	 * @param string      $lang         The language of the address; empty for the site's own.
	 * @param string|null $page_key     The page's key (`PageKey`); null for an old address.
	 * @param string      $slug         The address's last part.
	 * @param string      $kind         `PAGE` or `OLD`.
	 * @param int         $target_id    For an old address, the row of the page it sends the shopper to; 0 for a page.
	 * @param string      $state        `SOLD`, `UNCHECKED`, `RETIRED`, `EXCLUDED` or `GONE`; empty for an old address.
	 * @param string|null $reason       Why the page is not sold, as the product's record has it.
	 * @param int         $position     Its place in the order the product's pages are listed in, from 0.
	 * @param int         $popularity   How well it sells, for the listings' order.
	 * @param bool        $indexable    Whether a search engine may list it.
	 * @param int         $text_post_id The post holding the page's own text; 0 for none.
	 * @param string      $source_hash  A hash of what the projection worked the row out from.
	 * @param int         $card_rank    Its place among the product's cards (`PageCards`), from 0; `NOT_LISTED` for a page not listed, `UNRANKED` before it is ranked.
	 * @param bool        $in_cap       Whether a capped listing shows it.
	 * @param bool        $in_collection Whether a collection with a query of its own shows it.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $product_id,
		public readonly string $lang,
		public readonly ?string $page_key,
		public readonly string $slug,
		public readonly string $kind,
		public readonly int $target_id,
		public readonly string $state = '',
		public readonly ?string $reason = null,
		public readonly int $position = 0,
		public readonly int $popularity = 0,
		public readonly bool $indexable = false,
		public readonly int $text_post_id = 0,
		public readonly string $source_hash = '',
		public readonly int $card_rank = self::UNRANKED,
		public readonly bool $in_cap = false,
		public readonly bool $in_collection = false,
	) {
	}

	/**
	 * A row as the database answers it.
	 *
	 * @param object $row A row of the table.
	 */
	public static function from_db( object $row ): self {
		return new self(
			(int) ( $row->id ?? 0 ),
			(int) ( $row->product_id ?? 0 ),
			(string) ( $row->lang ?? '' ),
			isset( $row->page_key ) ? (string) $row->page_key : null,
			(string) ( $row->slug ?? '' ),
			(string) ( $row->kind ?? self::PAGE ),
			(int) ( $row->target_id ?? 0 ),
			(string) ( $row->state ?? '' ),
			isset( $row->reason ) && '' !== (string) $row->reason ? (string) $row->reason : null,
			(int) ( $row->position ?? 0 ),
			(int) ( $row->popularity ?? 0 ),
			(bool) (int) ( $row->indexable ?? 0 ),
			(int) ( $row->text_post_id ?? 0 ),
			(string) ( $row->source_hash ?? '' ),
			(int) ( $row->card_rank ?? self::UNRANKED ),
			(bool) (int) ( $row->in_cap ?? 0 ),
			(bool) (int) ( $row->in_collection ?? 0 ),
		);
	}

	/**
	 * Whether it is one of its product's cards (`PageCards`).
	 */
	public function is_listed(): bool {
		return $this->card_rank >= 0;
	}

	/**
	 * Whether it is a page, not an old address.
	 */
	public function is_page(): bool {
		return self::PAGE === $this->kind;
	}

	/**
	 * Whether the page shows: sold, or not checked yet.
	 */
	public function shows(): bool {
		return $this->is_page() && in_array( $this->state, array( self::SOLD, self::UNCHECKED ), true );
	}
}
