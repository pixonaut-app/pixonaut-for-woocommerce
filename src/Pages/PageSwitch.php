<?php
/**
 * What the storefront needs to turn a product's page into another in place.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;

/**
 * A shopper picking another theme (or layout) in the designer turns the
 * page into that theme's page: the storefront script fetches the page's
 * address and puts in place the parts of it the WordPress theme marks,
 * keeping the designer and what the shopper entered. A theme takes part by
 * declaring `add_theme_support( 'pixonaut-product-switch', array( 'version' => 1 ) )`
 * and marking each part of its product page that differs between pages
 * with `data-pixonaut-page-part="<name>"`, a name of `PARTS`. Without the
 * declaration, a pick goes to the page's address instead, with what the
 * shopper entered carried over.
 *
 * The product form of a page carries the switch's settings (`render()`):
 * the contract's version, whether the theme takes part, the parts, the page
 * shown and every page of the product that shows, each with its address,
 * the name its look is picked by, and the look the product sells on it
 * (`PageLook::sold()`), which the designer opens in. A page with no other
 * to pick carries them too, for the look it opens in.
 */
final class PageSwitch {

	/**
	 * The theme support a theme declares to take part.
	 */
	public const THEME_SUPPORT = 'pixonaut-product-switch';

	/**
	 * The version of the contract: the support's `version`, the part
	 * names and the attribute. A theme declaring another is not switched in
	 * place.
	 */
	public const VERSION = 1;

	/**
	 * The attribute marking a part, holding its name.
	 */
	public const PART_ATTRIBUTE = 'data-pixonaut-page-part';

	/**
	 * The attribute holding the switch's settings, on an element of the product form.
	 */
	public const SETTINGS_ATTRIBUTE = 'data-pixonaut-page-switch';

	/**
	 * The parts a theme may mark, each at most once on a product page: the
	 * heading, the breadcrumbs, the short description, the description (or
	 * the tabs holding it), the gallery (kept where the designer draws its
	 * preview), the reviews, the products in the same theme, and the
	 * related products.
	 */
	public const PARTS = array( 'title', 'breadcrumbs', 'summary', 'description', 'gallery', 'reviews', 'theme-products', 'related' );

	public function register(): void {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render' ) );
	}

	/**
	 * Prints the switch's settings in the product form of the page the
	 * request shows.
	 */
	public function render(): void {
		$product  = $GLOBALS['product'] ?? null;
		$settings = $product instanceof WC_Product ? self::settings( $product ) : null;
		if ( null !== $settings ) {
			printf( '<span hidden %s="%s"></span>', esc_attr( self::SETTINGS_ATTRIBUTE ), esc_attr( (string) wp_json_encode( $settings ) ) );
		}
	}

	/**
	 * Whether the active theme takes part in this version of the contract.
	 */
	public static function supported(): bool {
		$support = get_theme_support( self::THEME_SUPPORT );
		if ( false === $support ) {
			return false;
		}
		$args    = is_array( $support ) && is_array( $support[0] ?? null ) ? $support[0] : array();
		$version = isset( $args['version'] ) && is_numeric( $args['version'] ) ? (int) $args['version'] : self::VERSION;
		return self::VERSION === $version;
	}

	/**
	 * The switch's settings for a product's form on the page the request
	 * shows; null on any other request, and when the page shown does not
	 * show.
	 *
	 * @param WC_Product $product The form's product.
	 * @return array{version: int, swap: bool, parts: list<string>, page: string, item: array{id: string, name: string}, pages: list<array{key: string, url: string, label: string, name: string, theme?: string, layout?: string}>}|null
	 */
	public static function settings( WC_Product $product ): ?array {
		$shown = PageRequest::shown();
		if ( null === $shown || null === $shown->page_key || null === PageRequest::of_post( $product->get_id() ) ) {
			return null;
		}
		$record = ProductThemes::of_id( $shown->product_id );
		$pages  = array();
		foreach ( PageTable::pages_of( $shown->product_id, $shown->lang ) as $row ) {
			$page = null === $row->page_key || ! $row->shows() ? null : self::page( $product, $record, $row );
			if ( null !== $page ) {
				$pages[] = $page;
			}
		}
		if ( ! in_array( $shown->page_key, array_column( $pages, 'key' ), true ) ) {
			return null;
		}
		$sku = $product->get_sku();
		return array(
			'version' => self::VERSION,
			'swap'    => self::supported(),
			'parts'   => self::PARTS,
			'page'    => $shown->page_key,
			// What analytics names the product by: as WooCommerce's own integrations name an item.
			'item'    => array(
				'id'   => '' === $sku ? (string) $product->get_id() : $sku,
				'name' => $product->get_name(),
			),
			'pages'   => $pages,
		);
	}

	/**
	 * One page as the switch offers it: its key, address, the name of its
	 * theme or layout (the look's label), its own name, and the theme key
	 * and layout handle of the look the product sells on it, which the
	 * designer picks it by; null for a key of neither axis or a page
	 * without an address.
	 *
	 * @param WC_Product    $product The form's product.
	 * @param ProductThemes $record  The product's record.
	 * @param PageRow       $row     The page.
	 * @return array{key: string, url: string, label: string, name: string, theme?: string, layout?: string}|null
	 */
	private static function page( WC_Product $product, ProductThemes $record, PageRow $row ): ?array {
		$key  = (string) $row->page_key;
		$look = PageLook::sold( $record, $key );
		$url  = PageUrls::of_row( $row );
		if ( null === $look || null === $url ) {
			return null;
		}
		$name  = PageNames::name( $product, $key );
		$label = PageNames::value( $product, $key );
		$page  = array(
			'key'   => $key,
			'url'   => $url,
			'label' => '' === $label ? $name : $label,
			'name'  => $name,
		);
		return $page + $look->query();
	}
}
