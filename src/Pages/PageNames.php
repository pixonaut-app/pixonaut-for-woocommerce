<?php
/**
 * The name of a product's page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Catalogue\CardPages;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product;
use WP_Term;

/**
 * A page is named by its value, then the product: "Arktis – Personlig
 * födelsetavla". A theme's value is the name its `pa_tema` term has, which
 * the merchant may have changed, else the name Pixonaut gives it; a
 * layout's is the name Pixonaut gives it. The page's title, its heading
 * and its cart line all read this one name.
 */
final class PageNames {

	/**
	 * A page's name.
	 *
	 * @param WC_Product $product  The product, or a variation of it.
	 * @param string     $page_key The page's key.
	 */
	public static function name( WC_Product $product, string $page_key ): string {
		$parent = ProductThemes::product_id( $product ) === $product->get_id() ? $product : wc_get_product( ProductThemes::product_id( $product ) );
		$parent = $parent instanceof WC_Product ? $parent : $product;
		$value  = self::value( $parent, $page_key );
		return '' === $value ? $parent->get_name() : $value . CardPages::TITLE_SEPARATOR . $parent->get_name();
	}

	/**
	 * The name of a page's value: "Arktis"; empty for a key the product
	 * has no look of.
	 *
	 * @param WC_Product $product  The product.
	 * @param string     $page_key The page's key.
	 */
	public static function value( WC_Product $product, string $page_key ): string {
		$parsed = PageKey::parse( $page_key );
		if ( null === $parsed ) {
			return '';
		}
		$record = ProductThemes::of( $product );
		if ( PageKey::LAYOUT === $parsed['axis'] ) {
			return $record->layouts[ $parsed['value'] ]['name'] ?? '';
		}
		$term = get_term_by( 'slug', $parsed['value'], ThemeAttribute::TAXONOMY );
		return $term instanceof WP_Term ? $term->name : ( $record->themes[ $parsed['value'] ]['name'] ?? '' );
	}
}
