<?php
/**
 * The page a product form buys.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\PageCheck;
use WC_Product;

/**
 * Names the page the request shows in its product form, so the add to cart
 * buys that page: WooCommerce adds to the cart on `wp_loaded`, before the
 * request's address is read as a page (`PageRequest`), so the form carries
 * it in `pixonaut_page` (`PageCheck::FIELD`), by the page's theme key. A
 * layout's page names nothing: `PageCheck` asks only about themes.
 */
final class PageField {

	public function register(): void {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render' ) );
	}

	/**
	 * Prints the field naming the request's page, in its product's form.
	 */
	public function render(): void {
		$theme = self::theme_of( $GLOBALS['product'] ?? null );
		if ( null !== $theme ) {
			printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( PageCheck::FIELD ), esc_attr( $theme ) );
		}
	}

	/**
	 * The theme key of the page the request shows, when the form is its
	 * product's; null for a layout's page, another product's form or a
	 * request that is no page's.
	 *
	 * @param mixed $product The form's product.
	 */
	public static function theme_of( mixed $product ): ?string {
		$page = PageRequest::current();
		if ( null === $page || null === $page->page_key || ! $product instanceof WC_Product || $product->get_id() !== $page->product_id ) {
			return null;
		}
		$key = PageKey::parse( $page->page_key );
		return null !== $key && PageKey::THEME === $key['axis'] ? $key['value'] : null;
	}
}
