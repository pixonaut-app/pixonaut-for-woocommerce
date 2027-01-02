<?php
/**
 * The shopping feed of the products' pages in one language.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WC_Product;

/**
 * A Google Merchant Center feed (RSS 2.0 with Google's `g:` fields) of
 * what the products' pages sell, worked out as their structured data is
 * (`PageOffers`), so an item's id, group, name, address, price and stock
 * are the ones its landing page describes:
 *
 * - each page sold, of a published product, in the feed's language: its
 *   theme's or layout's page, never a page not checked yet, nor a retired,
 *   excluded or gone one;
 * - on it, each variation it sells in the layout it opens on, as an item
 *   `<variation>-<theme>-<layout>` of the group `<product>-<layout>`
 *   (`PageOfferIds`), with the theme as its pattern and the page's picture
 *   drawn in the theme.
 *
 * A page's other layouts are choices on it, with no page of their own, so
 * they are no items: an item's link opens on what it describes.
 */
final class PageFeed {

	/**
	 * Google's namespace for a feed's fields.
	 */
	public const XML_NAMESPACE = 'http://base.google.com/ns/1.0';

	/**
	 * Pages read at a time.
	 */
	private const BATCH = 100;

	/**
	 * The most characters Google takes in an item's title.
	 */
	private const MAX_TITLE = 150;

	/**
	 * Google's names for an offer's stock.
	 */
	private const AVAILABILITY = array(
		PageOffer::IN_STOCK     => 'in_stock',
		PageOffer::OUT_OF_STOCK => 'out_of_stock',
		PageOffer::BACKORDER    => 'backorder',
	);

	/**
	 * Writes the feed of a language to a file.
	 *
	 * @param string $lang The language, as the pages table names it.
	 * @param string $file The file to write, replaced.
	 * @return int|null How many items it lists; null when the file could not be written, or the pages read.
	 */
	public static function write( string $lang, string $file ): ?int {
		if ( ! self::put( $file, self::head(), false ) ) {
			return null;
		}
		$items = 0;
		for ( $offset = 0; ; $offset += self::BATCH ) {
			$pages = PageTable::sold_in( $lang, self::BATCH, $offset );
			if ( null === $pages ) {
				return null;
			}
			PageTable::prime( array_map( static fn ( PageRow $page ): int => $page->product_id, $pages ) );
			$xml = '';
			foreach ( $pages as $page ) {
				foreach ( self::items( $page ) as $item ) {
					$xml .= self::item_xml( $item );
					++$items;
				}
			}
			if ( '' !== $xml && ! self::put( $file, $xml, true ) ) {
				return null;
			}
			if ( count( $pages ) < self::BATCH ) {
				break;
			}
		}
		return self::put( $file, "\t</channel>\n</rss>\n", true ) ? $items : null;
	}

	/**
	 * A page's items, each its fields by Google's name without the `g:`
	 * prefix, in the order they are written; none for a page whose product
	 * in its language is not listed.
	 *
	 * @param PageRow $page A page sold.
	 * @return list<array<string, string>>
	 */
	public static function items( PageRow $page ): array {
		$product = wc_get_product( PageRequest::rendered( $page ) );
		if ( ! $product instanceof WC_Product || null === PageUrls::listed( $page ) || 'hidden' === $product->get_catalog_visibility() ) {
			return array();
		}
		return PageRequest::as_if(
			$page,
			static function () use ( $product, $page ): array {
				$description = PageOffers::description( $product, $page );
				$items       = array();
				foreach ( PageOffers::feed_layouts( $page ) as $layout ) {
					foreach ( PageOffers::of( $product, $page, $layout ) as $offer ) {
						$item = self::fields( $offer, $description );
						/**
						 * Filters an item of the shopping feed of the products'
						 * pages: its fields, by Google's name without the `g:`
						 * prefix, such as `brand` or `google_product_category`,
						 * which the plugin leaves out. An empty value leaves a
						 * field out; the item's `id`, `item_group_id`, `link`,
						 * `price` and `availability` are the page's and cannot
						 * be changed.
						 *
						 * @since 1.53.0
						 *
						 * @param array<string, string> $item    The item's fields.
						 * @param WC_Product            $variation The variation it sells, or the product without variations.
						 * @param string                $page_key The page's key, such as `theme:hav`.
						 *
						 * @example
						 * add_filter( 'pixonaut_wc_pages_feed_item', function ( $item ) {
						 *     $item['brand'] = 'Personlig Present';
						 *     return $item;
						 * } );
						 */
						$filtered = apply_filters( 'pixonaut_wc_pages_feed_item', $item, $offer->item, (string) $page->page_key );
						$items[]  = self::kept( $item, $filtered );
					}
				}
				return $items;
			}
		);
	}

	/**
	 * An offer's fields.
	 *
	 * @param PageOffer $offer       What the page sells.
	 * @param string    $description The page's description.
	 * @return array<string, string>
	 */
	private static function fields( PageOffer $offer, string $description ): array {
		return array_filter(
			array(
				'id'                => $offer->id,
				'item_group_id'     => $offer->group,
				'title'             => mb_substr( $offer->name, 0, self::MAX_TITLE ),
				'description'       => '' !== $description ? $description : $offer->name,
				'link'              => $offer->url,
				'image_link'        => $offer->image,
				'price'             => $offer->price . ' ' . $offer->currency,
				'availability'      => self::AVAILABILITY[ $offer->availability ],
				'condition'         => 'new',
				// Made to order: no GTIN or MPN exists for it.
				'identifier_exists' => 'no',
				'pattern'           => $offer->pattern,
				'size'              => $offer->described,
			),
			static fn ( string $value ): bool => '' !== $value
		);
	}

	/**
	 * An item's fields as a filter left them, with the page's own kept.
	 *
	 * @param array<string, string> $item     The item's fields.
	 * @param mixed                 $filtered What the filter answered.
	 * @return array<string, string>
	 */
	private static function kept( array $item, mixed $filtered ): array {
		if ( ! is_array( $filtered ) ) {
			return $item;
		}
		$fields = array();
		foreach ( $filtered as $name => $value ) {
			if ( is_string( $name ) && 1 === preg_match( '/^[a-z_]+$/', $name ) && is_scalar( $value ) && '' !== (string) $value ) {
				$fields[ $name ] = (string) $value;
			}
		}
		$own = array_intersect_key( $item, array_flip( array( 'id', 'item_group_id', 'link', 'price', 'availability' ) ) );
		return array_merge( $fields, $own );
	}

	/**
	 * An item as XML.
	 *
	 * @param array<string, string> $item Its fields.
	 */
	private static function item_xml( array $item ): string {
		$xml = "\t\t<item>\n";
		foreach ( $item as $name => $value ) {
			$xml .= "\t\t\t<g:{$name}>" . esc_xml( $value ) . "</g:{$name}>\n";
		}
		return $xml . "\t\t</item>\n";
	}

	/**
	 * The feed's start: its channel, named after the shop.
	 */
	private static function head(): string {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:g="' . esc_attr( self::XML_NAMESPACE ) . '">' . "\n"
			. "\t<channel>\n"
			. "\t\t<title>" . esc_xml( get_bloginfo( 'name' ) ) . "</title>\n"
			. "\t\t<link>" . esc_xml( home_url( '/' ) ) . "</link>\n"
			. "\t\t<description>" . esc_xml( get_bloginfo( 'description' ) ) . "</description>\n";
	}

	/**
	 * Writes to the file; false unless all of it was written.
	 *
	 * @param string $file   The file.
	 * @param string $xml    What to write.
	 * @param bool   $append Whether to add it at the end, rather than start the file.
	 */
	private static function put( string $file, string $xml, bool $append ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of the uploads, written as WordPress writes its own.
		return strlen( $xml ) === file_put_contents( $file, $xml, $append ? FILE_APPEND : 0 );
	}
}
