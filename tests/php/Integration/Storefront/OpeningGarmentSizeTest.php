<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Storefront;

use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Storefront\OpeningChoice;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * A garment's page opens with its colour chosen and its size left to the
 * shopper: the size is the attribute whose other values its blank's photos
 * do not show. The designer then draws the variation the photos show, the
 * reference size, in that colour. A merchant's default size still opens
 * chosen.
 */
final class OpeningGarmentSizeTest extends WP_UnitTestCase {

	private const COLOURS = array( 'Vit', 'Svart' );

	private const SIZES = array( 'XS', 'M', 'XL' );

	/** The size the blank's photos show: the reference size. */
	private const SHOWN = 'M';

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
	}

	public function tear_down(): void {
		Plugin::instance()->connection_store()->clear();
		parent::tear_down();
	}

	public function test_the_page_opens_on_a_colour_with_the_size_left_open(): void {
		$tee = $this->tee();
		$this->go_to( (string) get_permalink( $tee->get_id() ) );

		$this->assertSame( array( 'colour' => 'Vit' ), $tee->get_default_attributes() );
	}

	public function test_the_designer_opens_on_the_size_the_photos_show_in_that_colour(): void {
		$tee = $this->tee();
		$this->go_to( (string) get_permalink( $tee->get_id() ) );

		$opening = wc_get_product( OpeningChoice::variation_among( $tee, self::variations( $tee ) ) );

		$this->assertInstanceOf( WC_Product_Variation::class, $opening );
		$this->assertSame(
			array(
				'colour' => 'Vit',
				'size'   => self::SHOWN,
			),
			$opening->get_attributes()
		);
	}

	public function test_the_page_tells_the_designer_which_size_the_photos_show_in_each_colour(): void {
		$plugin = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		StorefrontTest::connect( $plugin->connection_store() );
		$tee = $this->tee();
		$this->go_to( (string) get_permalink( $tee->get_id() ) );

		$designer = $plugin->inline_products()->for_product( $tee );

		$this->assertNotNull( $designer );
		$shown = array();
		foreach ( $designer->variations as $id => $switch ) {
			$variation = wc_get_product( $id );
			$this->assertInstanceOf( WC_Product_Variation::class, $variation );
			$shown[ $variation->get_attribute( 'colour' ) . ' ' . $variation->get_attribute( 'size' ) ] = $switch['shown'] ?? false;
		}
		// The script draws the one shown while the size is open: the menu's first size sizes the print otherwise.
		$this->assertSame(
			array(
				'Vit XS'   => false,
				'Vit M'    => true,
				'Vit XL'   => false,
				'Svart XS' => false,
				'Svart M'  => true,
				'Svart XL' => false,
			),
			$shown
		);
	}

	public function test_a_merchant_default_size_opens_chosen(): void {
		$tee = $this->tee( array( 'size' => 'XL' ) );
		$this->go_to( (string) get_permalink( $tee->get_id() ) );

		$this->assertSame(
			array(
				'size'   => 'XL',
				'colour' => 'Vit',
			),
			$tee->get_default_attributes()
		);
	}

	public function test_a_garment_whose_photos_show_no_size_opens_on_a_whole_variation(): void {
		$tee = $this->tee( array(), null );
		$this->go_to( (string) get_permalink( $tee->get_id() ) );

		$this->assertSame(
			array(
				'colour' => 'Vit',
				'size'   => 'XS',
			),
			$tee->get_default_attributes()
		);
	}

	/**
	 * A tee in `COLOURS` and `SIZES`, each a variation selling its own
	 * variant, the ones in `$shown` shown on the blank's photos.
	 *
	 * @param array<string, string> $defaults Its default attributes.
	 * @param string|null           $shown    The size its photos show; null for none.
	 */
	private function tee( array $defaults = array(), ?string $shown = self::SHOWN ): WC_Product {
		$product = new WC_Product_Variable();
		$colour  = new WC_Product_Attribute();
		$colour->set_name( 'Colour' );
		$colour->set_options( self::COLOURS );
		$colour->set_variation( true );
		$size = new WC_Product_Attribute();
		$size->set_name( 'Size' );
		$size->set_options( self::SIZES );
		$size->set_variation( true );
		$product->set_name( 'Tee' );
		$product->set_attributes( array( $colour, $size ) );
		$product->set_default_attributes( $defaults );
		$product->save();
		self::config()->save_to( $product );
		$order = 0;
		foreach ( self::COLOURS as $colour_name ) {
			foreach ( self::SIZES as $size_name ) {
				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product->get_id() );
				$variation->set_attributes(
					array(
						'colour' => $colour_name,
						'size'   => $size_name,
					)
				);
				$variation->set_regular_price( '20' );
				$variation->set_menu_order( $order++ );
				$variation->save();
				$ref = 'v_' . strtolower( $colour_name . '_' . $size_name );
				( new ProductVariant( DesignFixture::BLANK_ID, $ref, $ref, $colour_name . ' ' . $size_name, null, BlankFixture::VARIANT_VIEWS, null, $size_name === $shown ) )->save_to( $variation );
			}
		}
		$read = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product::class, $read );
		return $read;
	}

	/**
	 * The product's variations by id, in menu order.
	 *
	 * @param WC_Product $product The variable product.
	 * @return array<int, WC_Product>
	 */
	private static function variations( WC_Product $product ): array {
		$out = array();
		foreach ( $product->get_children() as $id ) {
			$variation = wc_get_product( $id );
			if ( $variation instanceof WC_Product ) {
				$out[ (int) $id ] = $variation;
			}
		}
		return $out;
	}

	private static function config(): ProductConfig {
		return new ProductConfig(
			personalise: true,
			blank_id: DesignFixture::BLANK_ID,
			sides: array(
				new Side( 'front', 'Front', DesignFixture::PLACEMENT_ID, null, DesignFixture::TEMPLATE_BASE_ID, DesignFixture::LIVE_VERSION, null, 'Tee', array() ),
			)
		);
	}
}
