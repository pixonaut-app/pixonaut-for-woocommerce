<?php
/**
 * Refuses an add to the cart of a page that cannot be bought.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Cart\OrderAgain;
use WC_Product;
use WP_REST_Request;

/**
 * Every path into the cart runs `woocommerce_add_to_cart_validation`: the
 * product form, a link such as `?add-to-cart=<id>`, the Store API and order
 * again. This asks `PageAvailability` before the plugin's own check commits
 * any design, with the page the path names: the form's `pixonaut_page`
 * field, the Store API request's `pixonaut_page`, or, on order again, the
 * theme the order item was sold in, whose design is copied exactly. A path
 * that names none buys the product's default page.
 */
final class PageCheck {

	/**
	 * The form field and Store API request field naming the page, by theme key.
	 */
	public const FIELD = 'pixonaut_page';

	/**
	 * Order item meta holding the theme key a line was sold in.
	 */
	public const SOLD_THEME_META = '_pixonaut_theme_key';

	/**
	 * Order item meta holding the layout handle a line was sold in.
	 */
	public const SOLD_LAYOUT_META = '_pixonaut_layout_handle';

	/**
	 * Before `AddToCart`, at 10, commits the line's designs.
	 */
	private const PRIORITY = 5;

	/**
	 * Arguments of `woocommerce_add_to_cart_validation`.
	 */
	private const VALIDATION_ARGS = 6;

	/**
	 * Arguments of `woocommerce_store_api_add_to_cart_data`.
	 */
	private const STORE_API_ARGS = 2;

	/**
	 * The page each Store API request in this process named, by product id.
	 *
	 * @var array<int, string>
	 */
	private array $requested = array();

	public function register(): void {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( $this, 'store_api_page' ), 10, self::STORE_API_ARGS );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), self::PRIORITY, self::VALIDATION_ARGS );
	}

	/**
	 * Keeps the page a Store API request names: its body is not in `$_REQUEST`.
	 *
	 * @param mixed $add     What is added: `id`, `quantity`, ….
	 * @param mixed $request The request.
	 * @return mixed `$add`, unchanged.
	 */
	public function store_api_page( mixed $add, mixed $request ): mixed {
		if ( is_array( $add ) && $request instanceof WP_REST_Request ) {
			$page = $request->get_param( self::FIELD );
			if ( is_string( $page ) && '' !== $page ) {
				$this->requested[ (int) ( $add['id'] ?? 0 ) ] = sanitize_key( $page );
			}
		}
		return $add;
	}

	/**
	 * Refuses the add when its page cannot be bought, with a notice saying so.
	 *
	 * @param mixed $passed         Whether the add passed the checks before.
	 * @param mixed $product_id     The product.
	 * @param mixed $quantity       How many.
	 * @param mixed $variation_id   The variation, or 0.
	 * @param mixed $variation      Its attributes.
	 * @param mixed $cart_item_data What the line carries; order again names its order item.
	 */
	public function validate( mixed $passed, mixed $product_id, mixed $quantity = 1, mixed $variation_id = 0, mixed $variation = array(), mixed $cart_item_data = null ): bool {
		if ( ! $passed ) {
			return false;
		}
		$product = wc_get_product( (int) $product_id );
		if ( ! $product instanceof WC_Product || ! ProductThemes::of( $product )->has_themes() ) {
			return true;
		}
		$chosen = (int) $variation_id > 0 ? wc_get_product( (int) $variation_id ) : null;
		$asked  = $this->asked( $product, is_array( $cart_item_data ) ? $cart_item_data : array() );
		$answer = PageAvailability::of( $product, $asked['page'], $chosen instanceof WC_Product ? $chosen : null, $asked['design'] );
		if ( $answer->buyable() ) {
			return true;
		}
		wc_add_notice( $answer->message( $product->get_name() ), 'error' );
		return false;
	}

	/**
	 * The page the path names, and the look of the design it brings when
	 * it is known before the add: order again copies one exactly.
	 *
	 * @param WC_Product           $product        The product.
	 * @param array<string, mixed> $cart_item_data What the line carries.
	 * @return array{page: string|null, design: array{theme: string|null, layout: string|null}|null}
	 */
	private function asked( WC_Product $product, array $cart_item_data ): array {
		$item_id = $cart_item_data[ OrderAgain::ITEM_KEY ] ?? null;
		if ( is_numeric( $item_id ) ) {
			$theme  = wc_get_order_item_meta( (int) $item_id, self::SOLD_THEME_META, true );
			$layout = wc_get_order_item_meta( (int) $item_id, self::SOLD_LAYOUT_META, true );
			$theme  = is_string( $theme ) && '' !== $theme ? $theme : null;
			return array(
				'page'   => $theme,
				'design' => null === $theme ? null : array(
					'theme'  => $theme,
					'layout' => is_string( $layout ) && '' !== $layout ? $layout : null,
				),
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce's add to cart checks its own request; this only reads which page it names.
		$posted = isset( $_REQUEST[ self::FIELD ] ) && is_string( $_REQUEST[ self::FIELD ] ) ? sanitize_key( wp_unslash( $_REQUEST[ self::FIELD ] ) ) : '';
		$page   = '' !== $posted ? $posted : ( $this->requested[ $product->get_id() ] ?? null );
		return array(
			'page'   => $page,
			'design' => null,
		);
	}
}
