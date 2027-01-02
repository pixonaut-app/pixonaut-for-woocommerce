<?php
/**
 * The order line a review link carries.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use WC_Order;
use WC_Order_Factory;
use WC_Order_Item_Product;

/**
 * A review link names one order line: `pixonaut_review=<item id>.<hash>`,
 * the hash keyed by the site's salt and the order's key, so the customer
 * who got the email carries the line, signed in or not, and nobody can
 * name another customer's. A line counts while it is a paid order's line
 * of the product reviewed, sold in a theme.
 */
final class ReviewLine {

	/**
	 * The query var and the review form's field holding the line.
	 */
	public const FIELD = 'pixonaut_review';

	/**
	 * Between the item's id and its hash.
	 */
	private const SEPARATOR = '.';

	/**
	 * What a line's link carries.
	 *
	 * @param WC_Order_Item_Product $item  The order line.
	 * @param WC_Order              $order Its order.
	 */
	public static function token( WC_Order_Item_Product $item, WC_Order $order ): string {
		return $item->get_id() . self::SEPARATOR . self::hash( $item->get_id(), $order->get_order_key() );
	}

	/**
	 * The line a token names, when it counts for a product: a paid order's
	 * line of the product, or of one of its variations, sold in a theme.
	 *
	 * @param string $token      What a link carried.
	 * @param int    $product_id The product reviewed.
	 */
	public static function of( string $token, int $product_id ): ?WC_Order_Item_Product {
		$parts = explode( self::SEPARATOR, $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || $product_id <= 0 ) {
			return null;
		}
		$item  = WC_Order_Factory::get_order_item( (int) $parts[0] );
		$order = $item instanceof WC_Order_Item_Product ? $item->get_order() : null;
		if ( ! $item instanceof WC_Order_Item_Product || ! $order instanceof WC_Order ) {
			return null;
		}
		$theme = $item->get_meta( PageCheck::SOLD_THEME_META );
		$ours  = in_array( $product_id, array( $item->get_product_id(), $item->get_variation_id() ), true );
		if ( ! $ours || ! is_string( $theme ) || '' === $theme || ! $order->has_status( wc_get_is_paid_statuses() ) ) {
			return null;
		}
		return hash_equals( self::hash( $item->get_id(), $order->get_order_key() ), $parts[1] ) ? $item : null;
	}

	/**
	 * The line the request carries for a product: the link's query on the
	 * product page, the review form's field when the review is posted.
	 *
	 * @param int $product_id The product reviewed.
	 */
	public static function requested( int $product_id ): ?WC_Order_Item_Product {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A review link opens from an email and the review form is WordPress's, with no nonce; the token is checked against its hash.
		$token = isset( $_REQUEST[ self::FIELD ] ) && is_string( $_REQUEST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::FIELD ] ) ) : '';
		return '' === $token ? null : self::of( $token, $product_id );
	}

	/**
	 * @param int    $item_id   The order line's id.
	 * @param string $order_key Its order's key.
	 */
	private static function hash( int $item_id, string $order_key ): string {
		return wp_hash( self::FIELD . '|' . $item_id . '|' . $order_key );
	}
}
