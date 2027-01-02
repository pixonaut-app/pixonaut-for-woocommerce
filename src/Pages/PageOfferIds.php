<?php
/**
 * The ids a product's pages are offered under to search engines and feeds.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\TemplateLooks;

/**
 * What a shop sells on its product's pages is grouped by product and
 * layout: the group `<product>-<layout>` holds every variation in every
 * theme made in that layout, each an item `<variation>-<theme>-<layout>`
 * (a product without variations stands as its own, one without themes
 * leaves the theme out). The structured data of a page (`PageStructuredData`)
 * names them so, and a feed names its items the same way, so both agree.
 */
final class PageOfferIds {

	/**
	 * Between the parts of an id.
	 */
	private const SEPARATOR = '-';

	/**
	 * A group's id.
	 *
	 * @param int         $product_id The product, in the shop's language.
	 * @param string|null $layout     The layout's handle; null for a product without layouts.
	 */
	public static function group( int $product_id, ?string $layout ): string {
		return $product_id . self::SEPARATOR . ( $layout ?? TemplateLooks::DEFAULT_LAYOUT );
	}

	/**
	 * An item's id.
	 *
	 * @param int         $product_id The variation sold, or the product without variations, in the shop's language.
	 * @param string|null $theme      The theme's key; null for a product without themes.
	 * @param string|null $layout     The layout's handle; null for a product without layouts.
	 */
	public static function item( int $product_id, ?string $theme, ?string $layout ): string {
		$parts = array( (string) $product_id );
		if ( null !== $theme && '' !== $theme ) {
			$parts[] = $theme;
		}
		$parts[] = $layout ?? TemplateLooks::DEFAULT_LAYOUT;
		return implode( self::SEPARATOR, $parts );
	}
}
