<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\PicturedVariation;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * A variable product's own picture is drawn for a variation its blank's
 * photos show as it is, such as a garment's size its photos are of, among
 * those agreeing with its default attributes: its print then looks the
 * size it is. Where none is, or the blank's variants do not say, the first
 * that agrees.
 */
final class PicturedVariationTest extends WP_UnitTestCase {

	/** The tee's sizes, in the product's order of variations. */
	private const SIZES = array( 'XS', 'M', 'XL' );

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
	}

	public function test_the_picture_is_of_the_size_the_photos_show(): void {
		$tee = $this->tee( 'M' );
		$this->assertSame( 'M', $this->size_of( PicturedVariation::of( $tee ) ) );
	}

	public function test_a_default_size_is_kept(): void {
		$tee = $this->tee( 'M', array( 'size' => 'XL' ) );
		$this->assertSame( 'XL', $this->size_of( PicturedVariation::of( $tee ) ) );
	}

	public function test_without_a_size_the_photos_show_the_first_is_pictured(): void {
		$tee = $this->tee( null );
		$this->assertSame( 'XS', $this->size_of( PicturedVariation::of( $tee ) ) );
	}

	public function test_a_variant_shown_on_photos_is_kept_and_read_back(): void {
		$variant = new ProductVariant( DesignFixture::BLANK_ID, 'v_m', 'v_m', 'Size: M', null, BlankFixture::VARIANT_VIEWS, null, true );
		$read    = ProductVariant::from_document( (string) wp_json_encode( $variant->to_array() ) );
		$this->assertNotNull( $read );
		$this->assertTrue( $read->shown );
		$plain = new ProductVariant( DesignFixture::BLANK_ID, 'v_xs', 'v_xs', 'Size: XS', null, BlankFixture::VARIANT_VIEWS );
		$this->assertArrayNotHasKey( 'shown', $plain->to_array() );
		$plain_read = ProductVariant::from_document( (string) wp_json_encode( $plain->to_array() ) );
		$this->assertNotNull( $plain_read );
		$this->assertFalse( $plain_read->shown );
	}

	/**
	 * A tee sold in `SIZES`, each a variation selling its own variant, the
	 * one of `$shown` shown on the blank's photos.
	 *
	 * @param string|null           $shown    The size its photos show; null for none.
	 * @param array<string, string> $defaults Its default attributes.
	 */
	private function tee( ?string $shown, array $defaults = array() ): WC_Product {
		$product   = new WC_Product_Variable();
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( self::SIZES );
		$attribute->set_variation( true );
		$product->set_name( 'Tee' );
		$product->set_attributes( array( $attribute ) );
		$product->set_default_attributes( $defaults );
		$product->save();
		self::config()->save_to( $product );
		foreach ( self::SIZES as $order => $size ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '20' );
			$variation->set_menu_order( $order );
			$variation->save();
			$ref = 'v_' . strtolower( $size );
			( new ProductVariant( DesignFixture::BLANK_ID, $ref, $ref, 'Size: ' . $size, null, BlankFixture::VARIANT_VIEWS, null, $size === $shown ) )->save_to( $variation );
		}
		$read = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product::class, $read );
		return $read;
	}

	private function size_of( ?WC_Product $variation ): string {
		$this->assertInstanceOf( WC_Product_Variation::class, $variation );
		return (string) $variation->get_attribute( 'size' );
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
