<?php
/**
 * The name of a product's page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Catalogue\CardPages;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product;
use WP_Term;

/**
 * A page is named by its value, then the product: "Arktis – Personlig
 * födelsetavla". A theme's value is the name its `pa_tema` term has, which
 * the merchant may have changed, else the name Pixonaut gives it; a
 * layout's is the name Pixonaut gives it. The page's title and its
 * heading read this one name, which the title of the page's approved text
 * (`PageTexts`) replaces; the heading can be the text's own. The page's
 * slug is made once from the name made for it, whatever its text says.
 */
final class PageNames {

	/**
	 * A page's name: the title of its approved text in the request's
	 * language, else the name made for it.
	 *
	 * @param WC_Product $product  The product, or a variation of it.
	 * @param string     $page_key The page's key.
	 */
	public static function name( WC_Product $product, string $page_key ): string {
		$text = PageTexts::of( PageLanguages::original( ProductThemes::product_id( $product ) ), $page_key, PageLanguages::current() )['approved'];
		return null !== $text && '' !== trim( $text->title ) ? $text->title : self::made( $product, $page_key );
	}

	/**
	 * A page's heading: its approved text's own, else its name.
	 *
	 * @param WC_Product $product  The product, or a variation of it.
	 * @param string     $page_key The page's key.
	 */
	public static function heading( WC_Product $product, string $page_key ): string {
		$text = PageTexts::of( PageLanguages::original( ProductThemes::product_id( $product ) ), $page_key, PageLanguages::current() )['approved'];
		return null !== $text && '' !== trim( $text->heading ) ? $text->heading : self::name( $product, $page_key );
	}

	/**
	 * The name made for a page, from its value and its product, whatever
	 * its text says: a page's slug is made from it.
	 *
	 * @param WC_Product $product  The product, or a variation of it.
	 * @param string     $page_key The page's key.
	 */
	public static function made( WC_Product $product, string $page_key ): string {
		$parent = ProductThemes::product_id( $product ) === $product->get_id() ? $product : wc_get_product( ProductThemes::product_id( $product ) );
		$parent = $parent instanceof WC_Product ? $parent : $product;
		$value  = self::value( $parent, $page_key );
		return '' === $value ? $parent->get_name() : $value . CardPages::TITLE_SEPARATOR . $parent->get_name();
	}

	/**
	 * The name made for a page in a language: its value's name there, then
	 * the product's translated name.
	 *
	 * @param WC_Product $product    The product, in the shop's language.
	 * @param WC_Product $translated The product in the language.
	 * @param string     $page_key   The page's key.
	 * @param string     $lang       The language.
	 */
	public static function made_in( WC_Product $product, WC_Product $translated, string $page_key, string $lang ): string {
		if ( PageTable::SITE_LANG === $lang ) {
			return self::made( $product, $page_key );
		}
		$parsed = PageKey::parse( $page_key );
		$value  = self::value( $product, $page_key );
		$term   = null !== $parsed && PageKey::THEME === $parsed['axis'] ? get_term_by( 'slug', $parsed['value'], ThemeAttribute::TAXONOMY ) : null;
		if ( $term instanceof WP_Term ) {
			$id    = PageLanguages::translation( $term->term_id, $lang, ThemeAttribute::TAXONOMY );
			$found = null === $id ? null : get_term( $id, ThemeAttribute::TAXONOMY );
			$value = $found instanceof WP_Term ? $found->name : $value;
		}
		return '' === $value ? $translated->get_name() : $value . CardPages::TITLE_SEPARATOR . $translated->get_name();
	}

	/**
	 * The name of a page's value: "Arktis"; empty for a key the product
	 * has no look of.
	 *
	 * @param WC_Product $product  The product.
	 * @param string     $page_key The page's key.
	 */
	public static function value( WC_Product $product, string $page_key ): string {
		$parsed = PageKey::parse( $page_key );
		if ( null === $parsed ) {
			return '';
		}
		$record = ProductThemes::of_id( PageLanguages::original( ProductThemes::product_id( $product ) ) );
		if ( PageKey::LAYOUT === $parsed['axis'] ) {
			return $record->layouts[ $parsed['value'] ]['name'] ?? '';
		}
		$term = get_term_by( 'slug', $parsed['value'], ThemeAttribute::TAXONOMY );
		return $term instanceof WP_Term ? $term->name : ( $record->themes[ $parsed['value'] ]['name'] ?? '' );
	}
}
