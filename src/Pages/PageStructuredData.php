<?php
/**
 * A product's page described to search engines.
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
 * A product's page is described as one `ProductGroup` per layout sold on
 * it (`PageOfferIds`): its layout's alone on a layout's page, each layout
 * the product sells on a theme's. A group's variants are:
 *
 * - each variation this page sells, or the product itself without
 *   variations, as a full `Product` with its `Offer`;
 * - each other page of the group search engines may list, by its `url`
 *   alone, as the page describes its own.
 *
 * The product's pooled rating is the group's. The plugin is the only one
 * describing a page's product: WooCommerce's description of it, and Yoast
 * SEO's and Rank Math's, are left out (`CardStructuredData`).
 */
final class PageStructuredData {

	private const CONTEXT = 'https://schema.org';

	/**
	 * What a group's variants differ by: the theme, as a pattern.
	 */
	private const BY_THEME = 'https://schema.org/pattern';

	/**
	 * What a group's variants differ by: the variation, as a size.
	 */
	private const BY_VARIATION = 'https://schema.org/size';

	private const IN_STOCK = 'https://schema.org/InStock';

	private const OUT_OF_STOCK = 'https://schema.org/OutOfStock';

	private const BACK_ORDER = 'https://schema.org/BackOrder';

	/**
	 * The most characters a group's description has.
	 */
	private const MAX_DESCRIPTION = 5000;

	/**
	 * The start of the anchor of a group's `@id`, and of an item's, after
	 * the page's address: the two stay apart where their ids are alike.
	 */
	private const GROUP_ANCHOR = '#group-';

	private const ITEM_ANCHOR = '#item-';

	/**
	 * Between a page's name and what a variant or group adds to it.
	 */
	private const PART_SEPARATOR = ', ';

	/**
	 * The groups describing a product's page.
	 *
	 * @param WC_Product $product The product the page renders: its translation in the page's language, or itself.
	 * @param PageRow    $page    The page.
	 * @return list<array<string, mixed>>
	 */
	public static function of( WC_Product $product, PageRow $page ): array {
		$parsed   = null === $page->page_key ? null : PageKey::parse( $page->page_key );
		$original = wc_get_product( $page->product_id );
		$url      = PageUrls::address( $page );
		if ( null === $parsed || ! $original instanceof WC_Product || null === $url ) {
			return array();
		}
		$record  = ProductThemes::of( $original );
		$theme   = PageKey::THEME === $parsed['axis'] ? $parsed['value'] : null;
		$layouts = PageKey::LAYOUT === $parsed['axis'] ? array( $parsed['value'] ) : array_keys( $record->sold_layouts() );
		$named   = count( $layouts ) > 1;
		$groups  = array();
		foreach ( array() === $layouts ? array( null ) : $layouts as $layout ) {
			$layout   = null === $layout ? null : (string) $layout;
			$variants = self::variants( $product, $original, $page, $url, $theme, $layout );
			if ( array() === $variants ) {
				continue;
			}
			$group = array(
				'@context'       => self::CONTEXT,
				'@type'          => 'ProductGroup',
				'@id'            => $url . self::GROUP_ANCHOR . PageOfferIds::group( $page->product_id, $layout ),
				'productGroupID' => PageOfferIds::group( $page->product_id, $layout ),
				'name'           => self::name( $product, $page, $record, $named ? $layout : null ),
				'url'            => $url,
				'description'    => self::description( $product, $page ),
				'image'          => self::image( $product ),
				'variesBy'       => self::varies_by( $product, $theme ),
				'hasVariant'     => array_merge( $variants, self::others( $page ) ),
			);
			if ( $original->get_review_count() > 0 ) {
				$group['aggregateRating'] = array(
					'@type'       => 'AggregateRating',
					'ratingValue' => (float) $original->get_average_rating(),
					'reviewCount' => $original->get_review_count(),
				);
			}
			$groups[] = array_filter( $group, static fn ( mixed $value ): bool => '' !== $value && array() !== $value );
		}
		return $groups;
	}

	/**
	 * What this page sells in a layout: each variation it sells, or the
	 * product without variations, with its offer.
	 *
	 * @param WC_Product  $product  The product the page renders.
	 * @param WC_Product  $original The product in the shop's language.
	 * @param PageRow     $page     The page.
	 * @param string      $url      The page's address.
	 * @param string|null $theme    The page's theme key; null for a layout's page.
	 * @param string|null $layout   The layout; null for a product without layouts.
	 * @return list<array<string, mixed>>
	 */
	private static function variants( WC_Product $product, WC_Product $original, PageRow $page, string $url, ?string $theme, ?string $layout ): array {
		$design   = null === $layout || null === $theme ? null : array(
			'theme'  => $theme,
			'layout' => $layout,
		);
		$sold     = $product instanceof WC_Product_Variable ? array_map( 'wc_get_product', $product->get_visible_children() ) : array( $product );
		$name     = PageNames::name( $product, (string) $page->page_key );
		$variants = array();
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
			$described  = $is_variation ? wc_get_formatted_variation( $item, true, false, false ) : '';
			$item_url   = $is_variation ? add_query_arg( array_map( 'rawurlencode', array_filter( $item->get_variation_attributes(), 'is_string' ) ), $url ) : $url;
			$id         = PageOfferIds::item( PageLanguages::original( $item->get_id() ), $theme, $layout );
			$variants[] = array_filter(
				array(
					'@type'   => 'Product',
					'@id'     => $url . self::ITEM_ANCHOR . $id,
					'sku'     => '' !== $item->get_sku() ? $item->get_sku() : $id,
					'name'    => '' === $described ? $name : $name . self::PART_SEPARATOR . $described,
					'url'     => $item_url,
					'image'   => self::image( $item ),
					'pattern' => null === $theme ? '' : PageNames::value( $original, (string) $page->page_key ),
					'size'    => $described,
					'offers'  => array(
						'@type'         => 'Offer',
						'url'           => $item_url,
						'price'         => wc_format_decimal( $item->get_price(), wc_get_price_decimals() ),
						'priceCurrency' => get_woocommerce_currency(),
						'availability'  => self::availability( $item ),
						'itemCondition' => 'https://schema.org/NewCondition',
					),
				),
				static fn ( mixed $value ): bool => '' !== $value
			);
		}
		return $variants;
	}

	/**
	 * The other pages of a group search engines may list, by address.
	 *
	 * @param PageRow $page The page.
	 * @return list<array{'@type': string, url: string}>
	 */
	private static function others( PageRow $page ): array {
		$parsed = null === $page->page_key ? null : PageKey::parse( $page->page_key );
		// A layout's page is a group of its own.
		if ( null === $parsed || PageKey::LAYOUT === $parsed['axis'] ) {
			return array();
		}
		$others = array();
		foreach ( PageTable::pages_of( $page->product_id, $page->lang ) as $row ) {
			$url = $row->id !== $page->id && $row->indexable && PageRow::SOLD === $row->state ? PageUrls::address( $row ) : null;
			if ( null !== $url ) {
				$others[] = array(
					'@type' => 'Product',
					'url'   => $url,
				);
			}
		}
		return $others;
	}

	/**
	 * A group's name: the page's, with its layout's when the page has more than one.
	 *
	 * @param WC_Product    $product The product the page renders.
	 * @param PageRow       $page    The page.
	 * @param ProductThemes $record  The product's record.
	 * @param string|null   $layout  The layout to name; null for none.
	 */
	private static function name( WC_Product $product, PageRow $page, ProductThemes $record, ?string $layout ): string {
		$name = PageNames::name( $product, (string) $page->page_key );
		$own  = null === $layout ? '' : (string) ( $record->layouts[ $layout ]['name'] ?? '' );
		return '' === $own ? $name : $name . self::PART_SEPARATOR . $own;
	}

	/**
	 * A group's description: the page's approved text's excerpt or body,
	 * else the product's.
	 *
	 * @param WC_Product $product The product the page renders.
	 * @param PageRow    $page    The page.
	 */
	private static function description( WC_Product $product, PageRow $page ): string {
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
	private static function image( WC_Product $product ): string {
		$id  = (int) $product->get_image_id();
		$url = $id > 0 ? wp_get_attachment_url( $id ) : false;
		return is_string( $url ) ? $url : '';
	}

	/**
	 * What a group's variants differ by.
	 *
	 * @param WC_Product  $product The product the page renders.
	 * @param string|null $theme   The page's theme key; null for a layout's page.
	 * @return list<string>
	 */
	private static function varies_by( WC_Product $product, ?string $theme ): array {
		$by = array();
		if ( null !== $theme ) {
			$by[] = self::BY_THEME;
		}
		if ( $product instanceof WC_Product_Variable ) {
			$by[] = self::BY_VARIATION;
		}
		return $by;
	}

	/**
	 * A product's or variation's availability, as schema.org names it.
	 *
	 * @param WC_Product $item The product or variation.
	 */
	private static function availability( WC_Product $item ): string {
		if ( $item->is_on_backorder() ) {
			return self::BACK_ORDER;
		}
		return $item->is_in_stock() ? self::IN_STOCK : self::OUT_OF_STOCK;
	}
}
