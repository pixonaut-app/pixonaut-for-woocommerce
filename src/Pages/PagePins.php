<?php
/**
 * The pages a merchant pinned on a product.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;

/**
 * A merchant pins the pages a product leads with, in order (`card_pins`):
 * the first pinned page sold is the product's default page, the one its
 * own address and a link naming no page open, ahead of the first in the
 * order the pages' names read. Pinned pages lead the product's cards and
 * show in every listing (`PageCards`). A pinned page that is not sold is
 * passed over until it is.
 */
final class PagePins {

	/**
	 * The most pages a product pins.
	 */
	public const MAX_PINS = 50;

	/**
	 * A product's pinned page keys, in order.
	 *
	 * @param int $product_id The product.
	 * @return list<string>
	 */
	public static function of( int $product_id ): array {
		$pins = json_decode( (string) get_post_meta( $product_id, Schema::PRODUCT_PAGE_PINS_META, true ), true );
		return is_array( $pins ) ? array_values( array_unique( array_filter( $pins, static fn ( mixed $key ): bool => is_string( $key ) && '' !== $key ) ) ) : array();
	}

	/**
	 * Pins a product's pages, in order; none unpins every one.
	 *
	 * @param int      $product_id The product.
	 * @param string[] $keys       Page keys.
	 * @phpstan-param list<string> $keys
	 * @return bool Whether anything changed.
	 */
	public static function set( int $product_id, array $keys ): bool {
		$keys = array_slice( array_values( array_unique( array_filter( $keys, static fn ( string $key ): bool => null !== PageKey::parse( $key ) ) ) ), 0, self::MAX_PINS );
		if ( self::of( $product_id ) === $keys ) {
			return false;
		}
		if ( array() === $keys ) {
			delete_post_meta( $product_id, Schema::PRODUCT_PAGE_PINS_META );
		} else {
			update_post_meta( $product_id, Schema::PRODUCT_PAGE_PINS_META, wp_slash( (string) wp_json_encode( $keys ) ) );
		}
		PageTable::forget( $product_id );
		// Pins come first among the product's cards.
		$product = wc_get_product( $product_id );
		if ( $product instanceof WC_Product ) {
			try {
				PageCards::rank( $product );
			} catch ( PageWriteFailed ) {
				PageCards::queue( $product_id );
			}
		}
		// The default page, and so where the product's address goes, may have changed.
		PagePurge::product( $product_id );
		return true;
	}

	/**
	 * The first page pinned that is sold, among a product's pages; null for none.
	 *
	 * @param int       $product_id The product.
	 * @param PageRow[] $pages      Its pages.
	 * @phpstan-param list<PageRow> $pages
	 */
	public static function first_sold( int $product_id, array $pages ): ?PageRow {
		$by_key = array();
		foreach ( $pages as $page ) {
			$by_key[ (string) $page->page_key ] = $page;
		}
		foreach ( self::of( $product_id ) as $key ) {
			if ( isset( $by_key[ $key ] ) && PageRow::SOLD === $by_key[ $key ]->state ) {
				return $by_key[ $key ];
			}
		}
		return null;
	}

	/**
	 * The theme key of the page a link naming none buys: the first pinned
	 * theme sold, else the first sold in the order the names read.
	 *
	 * @param int           $product_id The product.
	 * @param ProductThemes $record     Its record.
	 */
	public static function default_theme( int $product_id, ProductThemes $record ): ?string {
		$sold = $record->sold_themes();
		foreach ( self::of( $product_id ) as $key ) {
			$parsed = PageKey::parse( $key );
			if ( null !== $parsed && PageKey::THEME === $parsed['axis'] && isset( $sold[ $parsed['value'] ] ) ) {
				return $parsed['value'];
			}
		}
		return $record->default_theme();
	}
}
