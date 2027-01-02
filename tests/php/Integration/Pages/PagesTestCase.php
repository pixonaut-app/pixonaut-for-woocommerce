<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Post_Types;
use WC_Product;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * A product, "Personlig födelsetavla", whose templates have themes, with
 * its record written as a projection would, and the shop's permalinks
 * set as a test needs them.
 */
abstract class PagesTestCase extends WP_UnitTestCase {

	protected const PRODUCT_NAME = 'Personlig födelsetavla';

	/**
	 * Theme names by key, as Pixonaut reads them.
	 */
	protected const NAMES = array(
		'hav'    => 'Havet',
		'arktis' => 'Arktis',
		'skog'   => 'Skogen',
	);

	protected int $product_id;

	/**
	 * The rewrite rules WordPress and WooCommerce added before the test,
	 * which registering the product type again adds to.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $rules_top = null;

	public function set_up(): void {
		parent::set_up();
		$this->use_permalinks( '/%postname%/', 'produkt' );
		$product = new WC_Product_Simple();
		$product->set_name( self::PRODUCT_NAME );
		$product->set_status( 'publish' );
		$product->set_regular_price( '199' );
		$this->product_id = $product->save();
	}

	public function tear_down(): void {
		PageRequest::forget();
		$_GET     = array();
		$_REQUEST = array();
		unset( $GLOBALS['product'] );
		delete_option( 'woocommerce_permalinks' );
		$this->reregister_products();
		parent::tear_down();
	}

	/**
	 * Writes the product's record with themes in these states, and makes its pages.
	 *
	 * @param array<string, array{0: string, 1?: string|null}> $themes     State and reason by theme key, in the order pages list them.
	 * @param int|null                                         $product_id The product; the test's when not given.
	 * @param array<string, array{0: string, 1?: string|null}> $layouts    State and reason by layout handle, in the template's order; none for a template without layouts.
	 */
	protected function sell( array $themes, ?int $product_id = null, array $layouts = array() ): void {
		$looks = array();
		foreach ( $themes as $key => $state ) {
			$looks[ $key ] = array(
				'name'   => self::NAMES[ $key ],
				'state'  => $state[0],
				'reason' => $state[1] ?? null,
			);
		}
		$laid = array();
		foreach ( $layouts as $handle => $state ) {
			$laid[ $handle ] = array(
				'name'   => ucfirst( $handle ),
				'state'  => $state[0],
				'reason' => $state[1] ?? null,
			);
		}
		$product = $this->product( $product_id );
		( new ProductThemes( sides: self::sides(), themes: $looks, layouts: $laid, configs: array( $product->get_id() => array_keys( array_filter( $looks, static fn ( array $look ): bool => ProductThemes::SOLD === $look['state'] ) ) ) ) )->save_to( $product );
		PageRows::project( $product );
	}

	/**
	 * A side on a template version, as a projection records it: a record
	 * without sides is none.
	 *
	 * @return array<string, array{template: string, themes: list<string>, layouts: list<string>}>
	 */
	protected static function sides(): array {
		return array(
			'1:front' => array(
				'template' => 'tpl_poster@1',
				'themes'   => array(),
				'layouts'  => array(),
			),
		);
	}

	/**
	 * A theme sold.
	 *
	 * @return array{0: string}
	 */
	protected static function sold(): array {
		return array( ProductThemes::SOLD );
	}

	protected function page( string $theme, ?int $product_id = null ): PageRow {
		$page = PageTable::page( $product_id ?? $this->product_id, PageKey::theme( $theme ) );
		$this->assertInstanceOf( PageRow::class, $page, 'the page of ' . $theme );
		return $page;
	}

	protected function product( ?int $product_id = null ): WC_Product {
		$product = wc_get_product( $product_id ?? $this->product_id );
		$this->assertInstanceOf( WC_Product::class, $product );
		return $product;
	}

	/**
	 * Opens an address as a request, up to where its template would redirect.
	 *
	 * @param string $url The address.
	 * @return array{status: int, location: string|null}|null What the request answers before rendering; null for the page itself.
	 */
	protected function open( string $url ): ?array {
		PageRequest::forget();
		$this->go_to( $url );
		return PageRequest::answer();
	}

	/**
	 * Sets WordPress's permalink structure and the shop's product base, as
	 * the Permalinks settings screen does.
	 *
	 * @param string $structure    WordPress's structure; empty for plain permalinks.
	 * @param string $product_base WooCommerce's product base.
	 */
	protected function use_permalinks( string $structure, string $product_base ): void {
		update_option( 'woocommerce_permalinks', array_merge( (array) get_option( 'woocommerce_permalinks', array() ), array( 'product_base' => $product_base ) ) );
		// The tests site's own plugin keeps plain permalinks, which its storefront needs without an .htaccess.
		remove_all_filters( 'pre_option_permalink_structure' );
		add_filter( 'pre_option_permalink_structure', static fn (): string => $structure, PHP_INT_MAX );
		$this->set_permalink_structure( $structure );
		// A post type takes its rewrite rules only while pretty permalinks are on, and the category's tag too.
		$this->reregister_products();
		if ( '' !== $structure ) {
			add_rewrite_tag( '%product_cat%', '(.+?)', 'product_cat=' );
		}
		flush_rewrite_rules( false );
	}

	/**
	 * Registers the product type again, so it takes the product base stored now.
	 */
	private function reregister_products(): void {
		global $wp_rewrite;
		self::$rules_top ??= $wp_rewrite->extra_rules_top;
		// A product base's rules stay behind after the type is unregistered, and would answer for the next base's addresses.
		$wp_rewrite->extra_rules_top = self::$rules_top;
		unregister_post_type( 'product' );
		WC_Post_Types::register_post_types();
		foreach ( array( 'product_cat', 'product_tag', 'product_type', 'product_visibility' ) as $taxonomy ) {
			register_taxonomy_for_object_type( $taxonomy, 'product' );
		}
	}
}
