<?php
/**
 * The address of a product that has pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Order_Item_Product;
use WC_Product;
use WP_Post;

/**
 * A page's address is the product's with the page's slug in place of the
 * product's, so it keeps every other part of the product permalink (a
 * base, a `%product_cat%` path): `/produkt/arktis-personlig-fodelsetavla/`,
 * or `?product=arktis-personlig-fodelsetavla` without pretty permalinks.
 *
 * A product that has pages has no page of its own (`PageRequest` sends
 * its bare address on), so everything linking to it links to a page:
 * `get_permalink()` answers the page the request shows, when it is one of
 * the product's, and the product's default page anywhere else (related
 * products, listings, sitemaps, feeds). A cart line and an order item
 * link to the page they were bought on. A product with no page showing
 * keeps its own address. A product's translation (`PageLanguages`) links
 * to its original's pages in its own language.
 */
final class PageUrls {

	/**
	 * After WooCommerce fills in the permalink's `%product_cat%` at 10.
	 */
	private const LINK_PRIORITY = 20;

	/**
	 * Arguments of `post_type_link`.
	 */
	private const LINK_ARGS = 3;

	/**
	 * Arguments of `woocommerce_cart_item_permalink` and `woocommerce_order_item_permalink`.
	 */
	private const LINE_LINK_ARGS = 2;

	/**
	 * The query variable of a product's page without pretty permalinks.
	 */
	private const PRODUCT_QUERY_VAR = 'product';

	/**
	 * Whether the product's own address is being read (`bare()`).
	 *
	 * @var bool
	 */
	private static bool $bare = false;

	public function register(): void {
		add_filter( 'the_posts', array( $this, 'prime' ) );
		add_filter( 'post_type_link', array( $this, 'permalink' ), self::LINK_PRIORITY, self::LINK_ARGS );
		add_filter( 'woocommerce_cart_item_permalink', array( $this, 'cart_item' ), 10, self::LINE_LINK_ARGS );
		add_filter( 'woocommerce_order_item_permalink', array( $this, 'order_item' ), 10, self::LINE_LINK_ARGS );
	}

	/**
	 * Reads the pages of a query's products at once, before their
	 * permalinks are asked. Whether a product has pages is read from its
	 * record in its post meta, which the query has read already.
	 *
	 * @param mixed $posts The query's posts.
	 * @return mixed `$posts`, unchanged.
	 */
	public function prime( mixed $posts ): mixed {
		if ( is_array( $posts ) ) {
			$ids = array();
			foreach ( $posts as $post ) {
				if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
					$ids[] = $post->ID;
				}
			}
			PageTable::prime( $ids );
		}
		return $posts;
	}

	/**
	 * A product's address: the page the request shows, or its default page.
	 *
	 * @param mixed $permalink The product's own address.
	 * @param mixed $post      The product.
	 * @param mixed $leavename Whether the address keeps its `%postname%`, as the product editor asks it.
	 * @return mixed
	 */
	public function permalink( mixed $permalink, mixed $post, mixed $leavename = false ): mixed {
		if ( self::$bare || $leavename || ! is_string( $permalink ) || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return $permalink;
		}
		$original = PageLanguages::original( $post->ID );
		if ( ! self::has_pages( $original ) ) {
			return $permalink;
		}
		$current = PageRequest::of_post( $post->ID );
		$page    = null !== $current && $current->shows() ? $current : PageTable::default_page( $original, PageLanguages::of_post( $post->ID ) );
		return null === $page ? $permalink : self::swap( $permalink, $post, $page->slug );
	}

	/**
	 * A cart line's link: the page it was bought on.
	 *
	 * @param mixed $permalink The line's link; empty for none.
	 * @param mixed $line      The cart line.
	 * @return mixed
	 */
	public function cart_item( mixed $permalink, mixed $line ): mixed {
		$page = is_array( $line ) ? ( $line[ PageCheck::CART_KEY ] ?? null ) : null;
		$item = is_array( $line ) ? ( $line['data'] ?? null ) : null;
		return self::line_link( $permalink, $item instanceof WC_Product ? $item : null, $page );
	}

	/**
	 * An order item's link: the page it was sold on.
	 *
	 * @param mixed $permalink The item's link; empty for none.
	 * @param mixed $item      The order item.
	 * @return mixed
	 */
	public function order_item( mixed $permalink, mixed $item ): mixed {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return $permalink;
		}
		$product = $item->get_product();
		return self::line_link( $permalink, $product instanceof WC_Product ? $product : null, $item->get_meta( PageCheck::SOLD_THEME_META ) );
	}

	/**
	 * The address of the page an order item was sold on, as the order's
	 * screens link the item; the item's product's own where it names no
	 * page, null where its product is gone.
	 *
	 * @param WC_Order_Item_Product $item The order item.
	 */
	public static function of_item( WC_Order_Item_Product $item ): ?string {
		$product = $item->get_product();
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$link = self::line_link( $product->get_permalink(), $product, $item->get_meta( PageCheck::SOLD_THEME_META ) );
		return is_string( $link ) && '' !== $link ? $link : null;
	}

	/**
	 * The address of a product's page, whether it shows or not; null when
	 * the product has no such page.
	 *
	 * @param WC_Product $product  The product, or a variation of it.
	 * @param string     $page_key The page's key.
	 */
	public static function url( WC_Product $product, string $page_key ): ?string {
		$product_id = ProductThemes::product_id( $product );
		$original   = PageLanguages::original( $product_id );
		$page       = PageTable::page( $original, $page_key, PageLanguages::of_post( $product_id ) ) ?? PageTable::page( $original, $page_key );
		return null === $page ? null : self::of_row( $page );
	}

	/**
	 * The address of a row: a page's, or, for an old address, its page's.
	 *
	 * @param PageRow $row The row.
	 */
	public static function of_row( PageRow $row ): ?string {
		$page = $row->is_page() ? $row : PageTable::by_id( $row->target_id );
		return null === $page ? null : self::address( $page );
	}

	/**
	 * A row's own address: a page's, or an old address, which sends the
	 * shopper on; null when its product is gone.
	 *
	 * @param PageRow $row A row.
	 */
	public static function address( PageRow $row ): ?string {
		$post = get_post( PageRequest::rendered( $row ) );
		return $post instanceof WP_Post ? self::swap( self::bare( $post->ID ), $post, $row->slug ) : null;
	}

	/**
	 * A page's address as search engines are given it: null unless the
	 * product, in the page's language, is published without a password.
	 *
	 * @param PageRow $row A page.
	 */
	public static function listed( PageRow $row ): ?string {
		$post_id = PageLanguages::translation( $row->product_id, $row->lang );
		if ( null === $post_id || 'publish' !== get_post_status( $post_id ) || '' !== (string) get_post_field( 'post_password', $post_id ) ) {
			return null;
		}
		return self::address( $row );
	}

	/**
	 * The product's own address, as WordPress makes it without pages.
	 *
	 * @param int $product_id The product.
	 */
	public static function bare( int $product_id ): string {
		self::$bare = true;
		try {
			return (string) get_permalink( $product_id );
		} finally {
			self::$bare = false;
		}
	}

	/**
	 * Whether a product's record gives it pages: its templates have
	 * themes, or more than one layout.
	 *
	 * @param int $product_id A product.
	 */
	public static function has_pages( int $product_id ): bool {
		return array() !== PageRows::axis( ProductThemes::of_id( $product_id ) );
	}

	/**
	 * The page key a line names: a page key, or, as a line bought before
	 * pages had keys of their own names it, a theme key.
	 *
	 * @param mixed $page What the line holds.
	 */
	public static function line_page_key( mixed $page ): ?string {
		if ( ! is_string( $page ) || '' === $page ) {
			return null;
		}
		return null !== PageKey::parse( $page ) ? $page : PageKey::theme( $page );
	}

	/**
	 * A line's link to the page it names.
	 *
	 * @param mixed           $permalink The line's link; empty for none.
	 * @param WC_Product|null $product   The line's product or variation.
	 * @param mixed           $page      The page the line holds.
	 * @return mixed
	 */
	private static function line_link( mixed $permalink, ?WC_Product $product, mixed $page ): mixed {
		$key = self::line_page_key( $page );
		if ( ! is_string( $permalink ) || '' === $permalink || null === $product || null === $key ) {
			return $permalink;
		}
		$url = self::url( $product, $key );
		if ( null === $url ) {
			return $permalink;
		}
		// A variation's link names its choices; they stay on the page's.
		$query = wp_parse_url( $permalink, PHP_URL_QUERY );
		parse_str( is_string( $query ) ? $query : '', $args );
		unset( $args[ self::PRODUCT_QUERY_VAR ] );
		return array() === $args ? $url : add_query_arg( array_map( 'rawurlencode', array_filter( $args, 'is_string' ) ), $url );
	}

	/**
	 * A product's address with a page's slug in place of its own.
	 *
	 * @param string  $permalink The product's address.
	 * @param WP_Post $post      The product.
	 * @param string  $slug      The page's slug.
	 */
	private static function swap( string $permalink, WP_Post $post, string $slug ): string {
		$own = $post->post_name;
		if ( '' === $own ) {
			return $permalink;
		}
		$query = wp_parse_url( $permalink, PHP_URL_QUERY );
		parse_str( is_string( $query ) ? $query : '', $args );
		if ( ( $args[ self::PRODUCT_QUERY_VAR ] ?? null ) === $own || ( $args[ self::PRODUCT_QUERY_VAR ] ?? null ) === urldecode( $own ) ) {
			return add_query_arg( self::PRODUCT_QUERY_VAR, $slug, $permalink );
		}
		$path = (string) wp_parse_url( $permalink, PHP_URL_PATH );
		$at   = strrpos( $path, '/' . $own );
		if ( false === $at ) {
			return $permalink;
		}
		$swapped = substr_replace( $path, '/' . $slug, $at, strlen( '/' . $own ) );
		return substr_replace( $permalink, $swapped, (int) strpos( $permalink, $path ), strlen( $path ) );
	}
}
