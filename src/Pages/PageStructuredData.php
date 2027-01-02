<?php
/**
 * A product's page described to search engines.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WC_Product_Variable;

/**
 * A product's page is described as one `ProductGroup` per layout sold on
 * it (`PageOfferIds`): its layout's alone on a layout's page, each layout
 * the product sells on a theme's. A group's variants are:
 *
 * - each variation this page sells, or the product itself without
 *   variations, as a full `Product` with its `Offer`, as `PageOffers`
 *   works them out for the shopping feed too;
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

	/**
	 * An offer's availability, as schema.org names it.
	 */
	private const AVAILABILITY = array(
		PageOffer::IN_STOCK     => 'https://schema.org/InStock',
		PageOffer::OUT_OF_STOCK => 'https://schema.org/OutOfStock',
		PageOffer::BACKORDER    => 'https://schema.org/BackOrder',
	);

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
		$layouts = PageOffers::layouts( $page );
		$named   = count( $layouts ) > 1;
		$groups  = array();
		foreach ( $layouts as $layout ) {
			$variants = array_map( static fn ( PageOffer $offer ): array => self::variant( $offer, $url ), PageOffers::of( $product, $page, $layout ) );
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
				'description'    => PageOffers::description( $product, $page ),
				'image'          => PageOffers::image( $product ),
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
	 * An offer of the page as a full `Product` with its `Offer`.
	 *
	 * @param PageOffer $offer What the page sells.
	 * @param string    $url   The page's address.
	 * @return array<string, mixed>
	 */
	private static function variant( PageOffer $offer, string $url ): array {
		return array_filter(
			array(
				'@type'   => 'Product',
				'@id'     => $url . self::ITEM_ANCHOR . $offer->id,
				'sku'     => $offer->sku,
				'name'    => $offer->name,
				'url'     => $offer->url,
				'image'   => $offer->image,
				'pattern' => $offer->pattern,
				'size'    => $offer->described,
				'offers'  => array(
					'@type'         => 'Offer',
					'url'           => $offer->url,
					'price'         => $offer->price,
					'priceCurrency' => $offer->currency,
					'availability'  => self::AVAILABILITY[ $offer->availability ],
					'itemCondition' => 'https://schema.org/NewCondition',
				),
			),
			static fn ( mixed $value ): bool => '' !== $value
		);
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
}
