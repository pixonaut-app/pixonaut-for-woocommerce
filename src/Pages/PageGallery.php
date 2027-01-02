<?php
/**
 * The order of a page's gallery.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WC_Product;

/**
 * A page's text can order the page's gallery (`PageText::$gallery`): a list
 * of picture keys, the ones named first in that order, then every other
 * picture in the order it had. A picture from the media library is keyed
 * `attachment:<id>`. A key naming no picture of the gallery is passed over.
 */
final class PageGallery {

	/**
	 * What a media library picture's key starts with.
	 */
	public const ATTACHMENT = 'attachment:';

	/**
	 * Arguments of `woocommerce_product_get_gallery_image_ids`.
	 */
	private const GALLERY_ARGS = 2;

	public function register(): void {
		add_filter( 'woocommerce_product_get_gallery_image_ids', array( $this, 'ordered' ), 10, self::GALLERY_ARGS );
	}

	/**
	 * The key of a media library picture.
	 *
	 * @param int $attachment_id The attachment.
	 */
	public static function attachment_key( int $attachment_id ): string {
		return self::ATTACHMENT . $attachment_id;
	}

	/**
	 * Keys in the order a page gives them, the others after in theirs.
	 *
	 * @param string[] $keys  The gallery's keys, in its order.
	 * @phpstan-param list<string> $keys
	 * @param string[] $order The page's order.
	 * @phpstan-param list<string> $order
	 * @return list<string>
	 */
	public static function order( array $keys, array $order ): array {
		$first = array_values( array_intersect( $order, $keys ) );
		return array_values( array_unique( array_merge( $first, $keys ) ) );
	}

	/**
	 * The product's gallery, on its page's own product page, in the page's order.
	 *
	 * @param mixed $ids     The gallery's attachment ids.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public function ordered( mixed $ids, mixed $product ): mixed {
		$page = PageRequest::current();
		if ( ! is_array( $ids ) || ! $product instanceof WC_Product || null === $page || null === $page->page_key || $product->get_id() !== $page->product_id ) {
			return $ids;
		}
		$settings = PageTexts::settings_of( $page->product_id, $page->page_key, PageLanguages::current() );
		if ( null === $settings || array() === $settings->gallery ) {
			return $ids;
		}
		$keys = array_map( static fn ( mixed $id ): string => self::attachment_key( (int) $id ), array_values( $ids ) );
		return array_map( static fn ( string $key ): int => (int) substr( $key, strlen( self::ATTACHMENT ) ), self::order( $keys, $settings->gallery ) );
	}
}
