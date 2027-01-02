<?php
/**
 * Names a cart line bought in a page of a theme as the page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use WC_Product;

/**
 * A cart line bought in a page reads as the page: "Havet – Personlig
 * födelsetavla", with no row naming the theme. WooCommerce names a line in
 * two ways:
 *
 * - The classic cart, mini-cart and checkout review print
 *   `woocommerce_cart_item_name`, built from the variation's own name,
 *   which carries one or two of its attribute values (the size), as
 *   WooCommerce then leaves them out of the line's details.
 * - The Store API (the Cart, Checkout and Mini-Cart blocks) prints the
 *   product's `get_title()` and lists the attributes apart, with no cart
 *   filter. Each cart line holds a product object of its own, so the title
 *   is named for the cart line holding that object, as its page is now,
 *   and two pages of one variation read apart.
 *
 * The order item is named at checkout (`PageCheck::order_line()`).
 */
final class LineNames {

	/**
	 * After WooCommerce's own and most themes' changes to the classic name.
	 */
	private const CLASSIC_PRIORITY = 20;

	/**
	 * Arguments of the filters read.
	 */
	private const NAME_ARGS = 2;

	public function register(): void {
		add_filter( 'woocommerce_cart_item_name', array( $this, 'classic_name' ), self::CLASSIC_PRIORITY, self::NAME_ARGS );
		add_filter( 'woocommerce_product_title', array( $this, 'title' ), 10, self::NAME_ARGS );
	}

	/**
	 * @param mixed $name      The line's name, linked on the cart, plain elsewhere.
	 * @param mixed $cart_item The cart line.
	 * @return mixed `$name`, its product's name replaced by the page's.
	 */
	public function classic_name( mixed $name, mixed $cart_item ): mixed {
		$named = is_array( $cart_item ) ? self::named( $cart_item ) : null;
		if ( ! is_string( $name ) || null === $named ) {
			return $name;
		}
		list( $product, $page_name ) = $named;
		$plain                       = $product->get_name();
		$at                          = '' === $plain ? false : strpos( $name, $plain );
		return false === $at ? $name : substr_replace( $name, esc_html( $page_name ), $at, strlen( $plain ) );
	}

	/**
	 * @param mixed $title   The product's title.
	 * @param mixed $product The product object.
	 * @return mixed The page's name for a cart line's product; `$title` for any other.
	 */
	public function title( mixed $title, mixed $product ): mixed {
		$page  = $product instanceof WC_Product && is_string( $title ) ? self::page_of( $product ) : null;
		$theme = null === $page ? null : PageName::theme_name( $product, $page );
		return null === $theme ? $title : PageName::of( $theme, $title );
	}

	/**
	 * The page of the cart line holding a product object, if one does.
	 *
	 * Reads the cart as it stands, never loading it: a title read before the
	 * cart is loaded is no cart line's.
	 *
	 * @param WC_Product $product The product object.
	 */
	private static function page_of( WC_Product $product ): ?string {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		// Null until WooCommerce loads the cart (cron, some REST requests).
		if ( null === $cart ) {
			return null;
		}
		foreach ( $cart->cart_contents as $item ) {
			if ( ( $item['data'] ?? null ) === $product ) {
				$page = $item[ PageCheck::CART_KEY ] ?? null;
				return is_string( $page ) && '' !== $page ? $page : null;
			}
		}
		return null;
	}

	/**
	 * A cart line's product and the name of its page, when it was bought in one.
	 *
	 * @param array<mixed> $cart_item The cart line.
	 * @return array{0: WC_Product, 1: string}|null
	 */
	private static function named( array $cart_item ): ?array {
		$page    = $cart_item[ PageCheck::CART_KEY ] ?? null;
		$product = $cart_item['data'] ?? null;
		if ( ! is_string( $page ) || '' === $page || ! $product instanceof WC_Product ) {
			return null;
		}
		$theme = PageName::theme_name( $product, $page );
		return null === $theme ? null : array( $product, PageName::of( $theme, $product->get_name() ) );
	}
}
