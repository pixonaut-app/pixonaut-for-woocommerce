<?php
/**
 * What a product's page sells, as its structured data and the shopping feed name it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\PageAvailability;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * The one place that works out what a page sells, so a page's structured
 * data (`PageStructuredData`) and the shopping feed (`PageFeed`) always
 * agree on an item's id, name, address, price and stock:
 *
 * - its layouts: a layout's page sells its own layout, a theme's page each
 *   layout the product sells, or none for a product without layouts;
 * - in each layout, each variation the page can sell (`PageAvailability`),
 *   or the product itself without variations, as an offer (`PageOffer`).
 *
 * The page's other layouts are choices on it, not pages of their own: a
 * theme in a layout other than its first has no address that opens on it,
 * so the feed, which names a landing page per item, lists the first layout
 * alone (`feed_layouts()`).
 */
final class PageOffers {

	/**
	 * The most characters a description has.
	 */
	private const MAX_DESCRIPTION = 5000;

	/**
	 * Between a page's name and the variation's values.
	 */
	private const PART_SEPARATOR = ', ';

	/**
	 * The layouts a page sells, by handle; a single null for a product without layouts.
	 *
	 * @param PageRow $page The page.
	 * @return list<string|null>
	 */
	public static function layouts( PageRow $page ): array {
		$parsed = null === $page->page_key ? null : PageKey::parse( $page->page_key );
		if ( null === $parsed ) {
			return array();
		}
		if ( PageKey::LAYOUT === $parsed['axis'] ) {
			return array( $parsed['value'] );
		}
		$layouts = array_map( 'strval', array_keys( ProductThemes::of_id( $page->product_id )->sold_layouts() ) );
		return array() === $layouts ? array( null ) : $layouts;
	}

	/**
	 * The layouts a feed lists a page's items in: the one it opens on.
	 *
	 * @param PageRow $page The page.
	 * @return list<string|null>
	 */
	public static function feed_layouts( PageRow $page ): array {
		return array_slice( self::layouts( $page ), 0, 1 );
	}

	/**
	 * What a page sells in a layout: each variation it can sell, or the
	 * product without variations, with its offer. Empty for a page of no
	 * theme or layout, or a product that is gone.
	 *
	 * @param WC_Product  $product The product the page renders: its translation in the page's language, or itself.
	 * @param PageRow     $page    The page.
	 * @param string|null $layout  The layout; null for a product without layouts.
	 * @return list<PageOffer>
	 */
	public static function of( WC_Product $product, PageRow $page, ?string $layout ): array {
		$parsed   = null === $page->page_key ? null : PageKey::parse( $page->page_key );
		$original = wc_get_product( $page->product_id );
		$url      = PageUrls::address( $page );
		if ( null === $parsed || ! $original instanceof WC_Product || null === $url ) {
			return array();
		}
		$theme  = PageKey::THEME === $parsed['axis'] ? $parsed['value'] : null;
		$design = null === $layout || null === $theme ? null : array(
			'theme'  => $theme,
			'layout' => $layout,
		);
		$sold   = $product instanceof WC_Product_Variable ? array_map( 'wc_get_product', $product->get_visible_children() ) : array( $product );
		$name   = PageNames::name( $product, (string) $page->page_key );
		$offers = array();
		foreach ( $sold as $item ) {
			$is_variation = $item instanceof WC_Product_Variation;
			if ( ! $item instanceof WC_Product || ! $item->is_purchasable() || ( $product instanceof WC_Product_Variable && ! $is_variation ) ) {
				continue;
			}
			$variation = $is_variation ? wc_get_product( PageLanguages::original( $item->get_id() ) ) : null;
			$variation = $variation instanceof WC_Product ? $variation : null;
			if ( ! PageAvailability::of( $original, $theme, $variation, $design )->buyable() ) {
				continue;
			}
			$described = $is_variation ? wc_get_formatted_variation( $item, true, false, false ) : '';
			$item_url  = $is_variation ? add_query_arg( array_map( 'rawurlencode', array_filter( $item->get_variation_attributes(), 'is_string' ) ), $url ) : $url;
			$id        = PageOfferIds::item( PageLanguages::original( $item->get_id() ), $theme, $layout );
			$offers[]  = new PageOffer(
				$id,
				PageOfferIds::group( $page->product_id, $layout ),
				$item,
				'' !== $item->get_sku() ? $item->get_sku() : $id,
				'' === $described ? $name : $name . self::PART_SEPARATOR . $described,
				$described,
				null === $theme ? '' : PageNames::value( $original, (string) $page->page_key ),
				$item_url,
				self::image( $item ),
				wc_format_decimal( (string) wc_get_price_to_display( $item ), wc_get_price_decimals() ),
				get_woocommerce_currency(),
				self::availability( $item )
			);
		}
		return $offers;
	}

	/**
	 * A page's description: its approved text's excerpt or body, else the
	 * product's short description or description, as plain text.
	 *
	 * @param WC_Product $product The product the page renders.
	 * @param PageRow    $page    The page.
	 */
	public static function description( WC_Product $product, PageRow $page ): string {
		$text = PageTexts::of( $page->product_id, (string) $page->page_key, $page->lang )['approved'];
		$own  = null === $text ? '' : ( '' !== trim( $text->excerpt ) ? $text->excerpt : $text->body );
		$own  = '' !== trim( wp_strip_all_tags( $own ) ) ? $own : ( '' !== $product->get_short_description() ? $product->get_short_description() : $product->get_description() );
		return wp_html_excerpt( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $own ) ) ) ), self::MAX_DESCRIPTION );
	}

	/**
	 * A product's or variation's picture, as the page shows it (`PagePictures`).
	 *
	 * @param WC_Product $product The product or variation.
	 */
	public static function image( WC_Product $product ): string {
		$id  = (int) $product->get_image_id();
		$url = $id > 0 ? wp_get_attachment_url( $id ) : false;
		return is_string( $url ) ? $url : '';
	}

	/**
	 * A product's or variation's availability.
	 *
	 * @param WC_Product $item The product or variation.
	 */
	private static function availability( WC_Product $item ): string {
		if ( $item->is_on_backorder() ) {
			return PageOffer::BACKORDER;
		}
		return $item->is_in_stock() ? PageOffer::IN_STOCK : PageOffer::OUT_OF_STOCK;
	}
}
