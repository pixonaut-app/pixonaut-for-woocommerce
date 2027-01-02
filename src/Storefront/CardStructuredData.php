<?php
/**
 * A product page's structured data, of its own product only.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Storefront;

use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageStructuredData;
use WC_Product;

/**
 * On a block theme's product page WooCommerce runs the
 * `woocommerce_single_product_summary` hooks at every Product Summary block,
 * the product cards' too: related products' cards then each add their
 * product to the page's structured data, as though the page sold five
 * products, and read every variation's attributes to do so. Only the
 * product the page shows is described: WooCommerce's description runs, at
 * its own place, for that product alone.
 *
 * A product's page (`PageRequest`) is described by the plugin alone
 * (`PageStructuredData`): WooCommerce describes no product there, and the
 * products Yoast SEO's and Rank Math's graphs hold are taken out of them.
 */
final class CardStructuredData {

	/**
	 * The hook WooCommerce describes the product on.
	 */
	private const SUMMARY_HOOK = 'woocommerce_single_product_summary';

	/**
	 * The priority WooCommerce describes the product at.
	 */
	private const DESCRIBE_PRIORITY = 60;

	/**
	 * The types of what describes a product, which only the plugin writes on a page.
	 */
	private const PRODUCT_TYPES = array( 'Product', 'ProductGroup', 'IndividualProduct', 'ProductModel' );

	/**
	 * After Yoast SEO's and Rank Math's own additions to their graphs.
	 */
	private const SEO_GRAPH_PRIORITY = 99;

	public function register(): void {
		add_action( 'wp', array( $this, 'take_over' ) );
		add_action( 'wp_footer', array( $this, 'print_page' ) );
		add_filter( 'wpseo_schema_graph', array( $this, 'without_products' ), self::SEO_GRAPH_PRIORITY );
		add_filter( 'rank_math/json_ld', array( $this, 'without_products' ), self::SEO_GRAPH_PRIORITY );
	}

	/**
	 * Prints the description of the page the request shows.
	 */
	public function print_page(): void {
		$page    = PageRequest::shown();
		$product = null === $page ? null : wc_get_product( get_queried_object_id() );
		if ( null === $page || ! $product instanceof WC_Product ) {
			return;
		}
		foreach ( PageStructuredData::of( $product, $page ) as $group ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $group, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n";
		}
	}

	/**
	 * An SEO plugin's graph without what describes a product, on a page's request.
	 *
	 * @param mixed $graph Its pieces.
	 * @return mixed
	 */
	public function without_products( mixed $graph ): mixed {
		if ( ! is_array( $graph ) || null === PageRequest::shown() ) {
			return $graph;
		}
		$list = array_is_list( $graph );
		foreach ( $graph as $key => $piece ) {
			$types = is_array( $piece ) ? (array) ( $piece['@type'] ?? array() ) : array();
			if ( array() !== array_intersect( $types, self::PRODUCT_TYPES ) ) {
				unset( $graph[ $key ] );
			}
		}
		return $list ? array_values( $graph ) : $graph;
	}

	/**
	 * Puts the description of the page's product alone in the place of
	 * WooCommerce's, while WooCommerce describes products there.
	 */
	public function take_over(): void {
		$describer = WC()->structured_data;
		// WooCommerce sets it up on front-end requests alone.
		if ( null === $describer || self::DESCRIBE_PRIORITY !== has_action( self::SUMMARY_HOOK, array( $describer, 'generate_product_data' ) ) ) { // @phpstan-ignore identical.alwaysFalse
			return;
		}
		remove_action( self::SUMMARY_HOOK, array( $describer, 'generate_product_data' ), self::DESCRIBE_PRIORITY );
		add_action( self::SUMMARY_HOOK, array( $this, 'describe' ), self::DESCRIBE_PRIORITY );
	}

	/**
	 * Describes the summary's product, unless a product page shows another.
	 */
	public function describe(): void {
		global $product;
		if ( is_product() && $product instanceof WC_Product && get_queried_object_id() !== $product->get_id() ) {
			return;
		}
		// A page's product is described by the plugin.
		if ( null !== PageRequest::shown() ) {
			return;
		}
		WC()->structured_data->generate_product_data();
	}
}
