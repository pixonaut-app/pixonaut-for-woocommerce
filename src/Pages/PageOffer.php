<?php
/**
 * One thing a product's page sells, as search engines and feeds are told of it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WC_Product;

/**
 * A variation a page sells in one layout, or the product itself without
 * variations (`PageOffers`), with what its landing page shows of it: its
 * name, address, picture, price and stock.
 */
final class PageOffer {

	public const IN_STOCK = 'in_stock';

	public const OUT_OF_STOCK = 'out_of_stock';

	public const BACKORDER = 'backorder';

	/**
	 * @param string     $id           The item's id (`PageOfferIds::item()`).
	 * @param string     $group        Its group's id (`PageOfferIds::group()`).
	 * @param WC_Product $item         The variation, or the product, as the page renders it.
	 * @param string     $sku          Its SKU; its id when it has none.
	 * @param string     $name         The page's name, with the variation's values after it.
	 * @param string     $described    The variation's values, such as `30x40`; empty for a product without variations.
	 * @param string     $pattern      The page's theme's name; empty for a layout's page.
	 * @param string     $url          Its landing page: the page's address, choosing the variation.
	 * @param string     $image        Its picture's address, as the page shows it; empty for none.
	 * @param string     $price        Its price as the page shows it, a decimal.
	 * @param string     $currency     The store's currency.
	 * @param string     $availability `IN_STOCK`, `OUT_OF_STOCK` or `BACKORDER`.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $group,
		public readonly WC_Product $item,
		public readonly string $sku,
		public readonly string $name,
		public readonly string $described,
		public readonly string $pattern,
		public readonly string $url,
		public readonly string $image,
		public readonly string $price,
		public readonly string $currency,
		public readonly string $availability,
	) {
	}
}
