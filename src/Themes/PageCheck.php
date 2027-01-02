<?php
/**
 * Refuses an add to the cart of a page that cannot be bought.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Api\Answers\Design;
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
 * that names none buys the product's default page. Once the add's designs
 * are committed, `look_mismatch()` asks whether they were made in the
 * page's look. The page bought, and the layout its designs were made in,
 * go on the cart line and, at checkout, on the order item with their names
 * as sold, where order again reads them; the order item takes the page's
 * name.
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
	 * Order item meta holding the theme's name as the line was sold in it.
	 */
	public const SOLD_THEME_NAME_META = '_pixonaut_theme_name';

	/**
	 * Order item meta holding the layout's name as the line was sold in it.
	 */
	public const SOLD_LAYOUT_NAME_META = '_pixonaut_layout_name';

	/**
	 * The order item meta a line sold in a page keeps, which the admin order
	 * screen does not list; the REST API still gives it to integrations.
	 */
	public const SOLD_META = array( self::SOLD_THEME_META, self::SOLD_THEME_NAME_META, self::SOLD_LAYOUT_META, self::SOLD_LAYOUT_NAME_META );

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
	 * The cart line's key holding the handle of the layout its designs were made in.
	 */
	public const CART_LAYOUT_KEY = 'pixonaut_layout';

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

	/**
	 * The look each add validated as an order again copies exactly, by the
	 * product's id: the order item's theme key and layout handle, null where
	 * it recorded none.
	 *
	 * @var array<int, array{theme: string|null, layout: string|null}>
	 */
	private array $reordered = array();

	/**
	 * The layout each add's designs were made in, by the product's id; taken
	 * with the page bought.
	 *
	 * @var array<int, string>
	 */
	private array $layouts = array();

	public function register(): void {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( $this, 'store_api_page' ), 10, self::STORE_API_ARGS );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), self::PRIORITY, self::VALIDATION_ARGS );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_item_data' ), 10, self::CART_DATA_ARGS );
		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'order_again_data' ), self::ORDER_AGAIN_PRIORITY, self::CART_DATA_ARGS );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_line' ), 10, self::ORDER_LINE_ARGS );
		add_filter( 'query_vars', array( $this, 'query_var' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'form_field' ) );
	}

	/**
	 * The page a product page shows is its `pixonaut_page` query var, which
	 * a page's own address sets.
	 *
	 * @param mixed $vars The public query vars.
	 * @return mixed `$vars`, with the page's.
	 */
	public function query_var( mixed $vars ): mixed {
		if ( is_array( $vars ) ) {
			$vars[] = self::FIELD;
		}
		return $vars;
	}

	/**
	 * Posts the page shown with the add-to-cart form, so the add buys it;
	 * without one the add buys the product's default page.
	 */
	public function form_field(): void {
		global $product;
		$page = get_query_var( self::FIELD );
		if ( ! $product instanceof WC_Product || ! is_string( $page ) || '' === $page || ! ProductThemes::of( $product )->has_themes() ) {
			return;
		}
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::FIELD ), esc_attr( sanitize_key( $page ) ) );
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
		$page   = $this->bought[ $product_id ];
		$layout = $this->layouts[ $product_id ] ?? null;
		unset( $this->bought[ $product_id ], $this->layouts[ $product_id ], $this->reordered[ $product_id ] );
		if ( null !== $page ) {
			$data[ self::CART_KEY ] = $page;
		}
		if ( null !== $layout ) {
			$data[ self::CART_LAYOUT_KEY ] = $layout;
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
		$theme  = $item->get_meta( self::SOLD_THEME_META );
		$layout = $item->get_meta( self::SOLD_LAYOUT_META );
		if ( is_string( $theme ) && '' !== $theme ) {
			$data[ self::CART_KEY ] = $theme;
		}
		if ( is_string( $layout ) && '' !== $layout ) {
			$data[ self::CART_LAYOUT_KEY ] = $layout;
		}
		return $data;
	}

	/**
	 * Records the page a line bought on its order item, for order again, the
	 * store and integrations: the theme key and layout handle, and their
	 * names as sold. The item is named as the page is.
	 *
	 * @param mixed $item   The order item made.
	 * @param mixed $key    The cart line's key.
	 * @param mixed $values The cart line.
	 */
	public function order_line( mixed $item, mixed $key, mixed $values ): void {
		unset( $key );
		if ( ! $item instanceof WC_Order_Item_Product || ! is_array( $values ) ) {
			return;
		}
		$page    = $values[ self::CART_KEY ] ?? null;
		$layout  = $values[ self::CART_LAYOUT_KEY ] ?? null;
		$product = $values['data'] ?? null;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		if ( is_string( $page ) && '' !== $page ) {
			$theme = PageName::theme_name( $product, $page ) ?? $page;
			$item->update_meta_data( self::SOLD_THEME_META, $page );
			$item->update_meta_data( self::SOLD_THEME_NAME_META, $theme );
			$item->set_name( PageName::of( $theme, $product->get_name() ) );
		}
		if ( is_string( $layout ) && '' !== $layout ) {
			$item->update_meta_data( self::SOLD_LAYOUT_META, $layout );
			$item->update_meta_data( self::SOLD_LAYOUT_NAME_META, ProductThemes::of( $product )->layouts[ $layout ]['name'] ?? $layout );
		}
	}

	/**
	 * Readies a line to be made again in a page of its product, as a cart
	 * edit that changes the theme makes it: the page must be sold, and the
	 * designs committed for it are then asked about as an add's are. The
	 * page goes on the line through `cart_item_data()`.
	 *
	 * @param WC_Product $product The product or variation of the line.
	 * @param string     $page    The page's theme key.
	 * @return bool Whether the page is sold.
	 */
	public function remake( WC_Product $product, string $page ): bool {
		$variation = $product->is_type( 'variation' ) ? $product : null;
		$answer    = PageAvailability::of( $product, $page, $variation );
		if ( PageAvailability::SOLD !== $answer->state ) {
			return false;
		}
		$id                  = ProductThemes::product_id( $product );
		$this->bought[ $id ] = $answer->page;
		unset( $this->reordered[ $id ], $this->layouts[ $id ] );
		return true;
	}

	/**
	 * Why the designs an add committed are not in the look of the page it
	 * buys; null when they are, and when the add was not asked about here
	 * (the hosted designer's return, which is asked again when it is added).
	 *
	 * Each design on a side whose template has themes must be in the page's
	 * theme, and one on a side without themes in none; a design made in the
	 * template's own look on a page of a theme would print without it. Its
	 * layout must be one the product sells, and the same as every other
	 * design's with a layout: a look applies one layout to every side whose
	 * template has it. An order again copies its
	 * designs exactly: they may be in a theme or layout retired since, but
	 * must be the ones the order item was sold in.
	 *
	 * @param WC_Product                                      $product The product or variation added.
	 * @param array<int, array{side: string, design: Design}> $designs Each design committed, with its side's key.
	 * @phpstan-param list<array{side: string, design: Design}> $designs
	 * @return string|null One of `PageAvailability`'s reasons, or null.
	 */
	public function look_mismatch( WC_Product $product, array $designs ): ?string {
		$id = ProductThemes::product_id( $product );
		if ( ! array_key_exists( $id, $this->bought ) ) {
			return null;
		}
		$record = ProductThemes::of( $product );
		if ( ! $record->has_themes() ) {
			return null;
		}
		$page      = $this->bought[ $id ];
		$variation = $product->is_type( 'variation' ) ? $product : null;
		$config    = PageAvailability::config_of( $product, $variation );
		$reorder   = array_key_exists( $id, $this->reordered );
		$sold      = $this->reordered[ $id ] ?? null;
		$line      = $sold['layout'] ?? null;
		foreach ( $designs as $made ) {
			$design = $made['design'];
			$theme  = $design->theme?->key;
			$layout = $design->layout?->handle;
			$themed = array() !== ( $record->sides[ $config . ':' . $made['side'] ]['themes'] ?? array() );
			$wanted = $themed ? $page : null;
			if ( $wanted !== $theme || ( null !== $layout && null !== $line && $line !== $layout ) ) {
				return PageAvailability::DESIGN_DIFFERS;
			}
			$line ??= $layout;
			$answer = PageAvailability::of(
				$product,
				$page,
				$variation,
				array(
					// A side without themes is in the line's page as its other sides are: its own theme was checked above.
					'theme'  => $page,
					'layout' => $layout,
				)
			);
			if ( ! ( PageAvailability::SOLD === $answer->state || ( $reorder && PageAvailability::REORDER_ONLY === $answer->state ) ) ) {
				return $answer->reason ?? PageAvailability::PAGE_RETIRED;
			}
		}
		if ( null !== $line ) {
			$this->layouts[ $id ] = $line;
		}
		return null;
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
			unset( $this->reordered[ $product->get_id() ], $this->layouts[ $product->get_id() ] );
			if ( null !== $asked['reorder'] ) {
				$this->reordered[ $product->get_id() ] = $asked['reorder'];
			}
			return true;
		}
		wc_add_notice( $answer->message( $product->get_name() ), 'error' );
		return false;
	}

	/**
	 * The page the path names, and the look of the design it brings when
	 * it is known before the add: order again copies one exactly.
	 *
	 * Only an order item the customer may order again makes an exact copy:
	 * WooCommerce's own order again names it in the line's data, which no
	 * request sets.
	 *
	 * @param WC_Product           $product        The product.
	 * @param array<string, mixed> $cart_item_data What the line carries.
	 * @return array{page: string|null, design: array{theme: string|null, layout: string|null}|null, reorder: array{theme: string|null, layout: string|null}|null}
	 */
	private function asked( WC_Product $product, array $cart_item_data ): array {
		$item = OrderAgain::item_in( $cart_item_data );
		if ( null !== $item ) {
			$theme  = $item->get_meta( self::SOLD_THEME_META );
			$layout = $item->get_meta( self::SOLD_LAYOUT_META );
			$sold   = array(
				'theme'  => is_string( $theme ) && '' !== $theme ? $theme : null,
				'layout' => is_string( $layout ) && '' !== $layout ? $layout : null,
			);
			return array(
				'page'    => $sold['theme'],
				'design'  => null === $sold['theme'] ? null : $sold,
				'reorder' => $sold,
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce's add to cart checks its own request; this only reads which page it names.
		$posted = isset( $_REQUEST[ self::FIELD ] ) && is_string( $_REQUEST[ self::FIELD ] ) ? sanitize_key( wp_unslash( $_REQUEST[ self::FIELD ] ) ) : '';
		$page   = '' !== $posted ? $posted : ( $this->requested[ $product->get_id() ] ?? null );
		return array(
			'page'    => $page,
			'design'  => null,
			'reorder' => null,
		);
	}
}
