<?php
/**
 * The name of a product's page, as a shopper and an order read it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use WC_Product;
use WP_Term;

/**
 * A page of a product is named by its theme and the product: "Havet –
 * Personlig födelsetavla". The product part is whatever WooCommerce names
 * where the name is shown: a variation's own name on the classic cart (it
 * carries the size there, and the line's attributes are left out), the
 * product's title on the Store API, which lists the attributes apart.
 *
 * The theme is named as the shop names it: its Theme attribute term's name,
 * which is Pixonaut's until the merchant renames the term.
 */
final class PageName {

	/**
	 * A page's name.
	 *
	 * @param string $theme   The theme's name, as `theme_name()` gives it.
	 * @param string $product The product's or variation's name, as WooCommerce names it there.
	 */
	public static function of( string $theme, string $product ): string {
		/* translators: 1: a theme's name, such as Havet. 2: a product's name, such as Personal birth poster. The name of the product's page in that theme, in the cart and on orders. */
		return sprintf( _x( '%1$s – %2$s', 'page name: theme – product', 'pixonaut-for-woocommerce' ), $theme, $product );
	}

	/**
	 * The name a product's theme goes by in the shop; null when the product has no such theme.
	 *
	 * @param WC_Product $product A product, or a variation of one.
	 * @param string     $key     The theme key.
	 */
	public static function theme_name( WC_Product $product, string $key ): ?string {
		$term = get_term_by( 'slug', $key, ThemeAttribute::TAXONOMY );
		if ( $term instanceof WP_Term ) {
			return $term->name;
		}
		return ProductThemes::of( $product )->themes[ $key ]['name'] ?? null;
	}
}
