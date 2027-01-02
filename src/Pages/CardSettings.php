<?php
/**
 * How a product's pages are listed as cards.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Schema;

/**
 * A product with pages is listed once per page it sells (`PageCards`).
 * The merchant sets, per product:
 *
 * - `cap`: the most cards a capped listing shows (the shop page, another
 *   category's, a tag's, an attribute's); null for no cap;
 * - `sort`: the order of the other cards: `popular` (sold most first),
 *   `alphabetical`, `manual` (`order`, then the rest alphabetically) or
 *   `newest` (the page made last first);
 * - `order`: the page keys in the merchant's order, for `manual`;
 * - `collection`: how many cards a Product Collection with a query of its
 *   own lists the product as.
 *
 * Its pins, listed first and always, are the product's own (`PagePins`).
 *
 * Kept as JSON in the product's meta; a product without it has the
 * defaults. Written to the post's meta directly, so storing it saves
 * nothing else of the product.
 */
final class CardSettings {

	public const META_KEY = Schema::PRODUCT_CARD_SETTINGS_META;

	public const POPULAR = 'popular';

	public const ALPHABETICAL = 'alphabetical';

	public const MANUAL = 'manual';

	public const NEWEST = 'newest';

	/**
	 * Every sort, the default first.
	 */
	public const SORTS = array( self::ALPHABETICAL, self::POPULAR, self::MANUAL, self::NEWEST );

	/**
	 * How many cards a collection lists a product as unless it says otherwise.
	 */
	public const DEFAULT_COLLECTION = 1;

	/**
	 * @param int|null $cap        The most cards a capped listing shows; null for no cap.
	 * @param string   $sort       One of `SORTS`.
	 * @param string[] $order      Page keys in the merchant's order, for `MANUAL`.
	 * @phpstan-param list<string> $order
	 * @param int      $collection How many cards a collection with a query of its own lists.
	 */
	public function __construct(
		public readonly ?int $cap = null,
		public readonly string $sort = self::ALPHABETICAL,
		public readonly array $order = array(),
		public readonly int $collection = self::DEFAULT_COLLECTION,
	) {
	}

	/**
	 * A product's settings; the defaults when it has none.
	 *
	 * @param int $product_id A product, not a variation.
	 */
	public static function of( int $product_id ): self {
		$raw = get_post_meta( $product_id, self::META_KEY, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return new self();
		}
		$stored = json_decode( $raw, true );
		return is_array( $stored ) ? self::from_array( $stored ) : new self();
	}

	/**
	 * Settings from what was stored, posted or asked for; what is not valid
	 * takes its default.
	 *
	 * @param array<mixed> $values `cap`, `sort`, `order`, `collection`.
	 */
	public static function from_array( array $values ): self {
		$cap        = $values['cap'] ?? null;
		$collection = $values['collection'] ?? null;
		$sort       = $values['sort'] ?? null;
		return new self(
			is_int( $cap ) && $cap > 0 ? $cap : null,
			is_string( $sort ) && in_array( $sort, self::SORTS, true ) ? $sort : self::ALPHABETICAL,
			self::keys( $values['order'] ?? null ),
			is_int( $collection ) && $collection > 0 ? $collection : self::DEFAULT_COLLECTION
		);
	}

	/**
	 * A copy with some settings changed: those given, as `from_array()` reads them.
	 *
	 * @param array<mixed> $changes Settings by name.
	 */
	public function with( array $changes ): self {
		return self::from_array( array_merge( $this->to_array(), $changes ) );
	}

	/**
	 * @return array{cap: int|null, sort: string, order: list<string>, collection: int}
	 */
	public function to_array(): array {
		return array(
			'cap'        => $this->cap,
			'sort'       => $this->sort,
			'order'      => $this->order,
			'collection' => $this->collection,
		);
	}

	/**
	 * Stores the settings on a product; the defaults are kept as none.
	 *
	 * @param int $product_id A product, not a variation.
	 * @return bool Whether anything changed.
	 */
	public function save_to( int $product_id ): bool {
		$before = get_post_meta( $product_id, self::META_KEY, true );
		if ( $this->to_array() === ( new self() )->to_array() ) {
			return '' !== $before && delete_post_meta( $product_id, self::META_KEY );
		}
		$json = (string) wp_json_encode( $this->to_array(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( $json === $before ) {
			return false;
		}
		update_post_meta( $product_id, self::META_KEY, wp_slash( $json ) );
		return true;
	}

	/**
	 * Page keys, each once, in the order given; what is not one is left out.
	 *
	 * @param mixed $keys What was stored or asked for.
	 * @return list<string>
	 */
	private static function keys( mixed $keys ): array {
		if ( ! is_array( $keys ) ) {
			return array();
		}
		$valid = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) && null !== PageKey::parse( $key ) && ! in_array( $key, $valid, true ) ) {
				$valid[] = $key;
			}
		}
		return $valid;
	}
}
