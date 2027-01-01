<?php
/**
 * Refuses an add to the cart of a page that cannot be bought.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Cart\OrderAgain;
use WC_Order_Item_Product;
use WC_Product;
use WP_REST_Request;

/**
 * Every path into the cart runs `woocommerce_add_to_cart_validation`: the
 * product form, a link such as `?add-to-cart=<id>`, the Store API and order
 * again. This asks `PageAvailability` before the plugin's own check commits
 * any design, with the page the path names: the form's `pixonaut_page`
 * field, the Store API request's `pixonaut_page`, or, on order again, the
 * theme the order item was sold in, whose design is copied exactly. A path
 * that names none buys the product's default page. The page bought goes on
 * the cart line and, at checkout, on the order item, where order again
 * reads it.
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
	 * The cart line's key holding the page bought, by theme key.
	 */
	public const CART_KEY = 'pixonaut_page';

	/**
	 * Arguments of `woocommerce_add_cart_item_data` and `woocommerce_order_again_cart_item_data` read.
	 */
	private const CART_DATA_ARGS = 2;

	/**
	 * Arguments of `woocommerce_checkout_create_order_line_item` read.
	 */
	private const ORDER_LINE_ARGS = 3;

	/**
	 * After `OrderAgain`, at 10, names the order item copied.
	 */
	private const ORDER_AGAIN_PRIORITY = 20;

	/**
	 * The page the Store API add being made named, by the product's id;
	 * taken by its validation.
	 *
	 * @var array<int, string>
	 */
	private array $requested = array();

	/**
	 * The page each add validated buys, by the product's id; taken when the
	 * add makes its cart line. Null for the product's default page.
	 *
	 * @var array<int, string|null>
	 */
	private array $bought = array();

	public function register(): void {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( $this, 'store_api_page' ), 10, self::STORE_API_ARGS );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), self::PRIORITY, self::VALIDATION_ARGS );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_item_data' ), 10, self::CART_DATA_ARGS );
		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'order_again_data' ), self::ORDER_AGAIN_PRIORITY, self::CART_DATA_ARGS );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_line' ), 10, self::ORDER_LINE_ARGS );
	}

	/**
	 * Puts the page the add bought on its cart line, so a line per page.
	 *
	 * @param mixed $data       The line's data.
	 * @param mixed $product_id The product.
	 * @return mixed `$data`, with the page.
	 */
	public function cart_item_data( mixed $data, mixed $product_id ): mixed {
		$product_id = (int) $product_id;
		if ( ! is_array( $data ) || ! array_key_exists( $product_id, $this->bought ) ) {
			return $data;
		}
		$page = $this->bought[ $product_id ];
		unset( $this->bought[ $product_id ] );
		if ( null !== $page ) {
			$data[ self::CART_KEY ] = $page;
		}
		return $data;
	}

	/**
	 * Puts the page an order item was sold in on the line order again makes,
	 * which skips `woocommerce_add_cart_item_data`.
	 *
	 * @param mixed $data The line's data.
	 * @param mixed $item The order item copied.
	 * @return mixed `$data`, with the page.
	 */
	public function order_again_data( mixed $data, mixed $item ): mixed {
		if ( ! is_array( $data ) || ! $item instanceof WC_Order_Item_Product ) {
			return $data;
		}
		$theme = $item->get_meta( self::SOLD_THEME_META );
		if ( is_string( $theme ) && '' !== $theme ) {
			$data[ self::CART_KEY ] = $theme;
		}
		return $data;
	}

	/**
	 * Records the page a line bought on its order item, for order again.
	 *
	 * @param mixed $item   The order item made.
	 * @param mixed $key    The cart line's key.
	 * @param mixed $values The cart line.
	 */
	public function order_line( mixed $item, mixed $key, mixed $values ): void {
		unset( $key );
		$page = is_array( $values ) ? ( $values[ self::CART_KEY ] ?? null ) : null;
		if ( $item instanceof WC_Order_Item_Product && is_string( $page ) && '' !== $page ) {
			$item->update_meta_data( self::SOLD_THEME_META, $page );
		}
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
			$page  = $request->get_param( self::FIELD );
			$added = wc_get_product( (int) ( $add['id'] ?? 0 ) );
			// The add may name a variation; validation is asked about its product.
			$id = $added instanceof WC_Product ? ProductThemes::product_id( $added ) : 0;
			unset( $this->requested[ $id ] );
			if ( $id > 0 && is_string( $page ) && '' !== $page ) {
				$this->requested[ $id ] = sanitize_key( $page );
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
		unset( $this->requested[ $product->get_id() ] );
		if ( $answer->buyable() ) {
			$this->bought[ $product->get_id() ] = $answer->page;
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
