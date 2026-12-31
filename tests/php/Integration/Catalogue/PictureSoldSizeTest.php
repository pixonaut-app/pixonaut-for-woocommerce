<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\PictureSources;
use Pixonaut\WooCommerce\Catalogue\PrintSize;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WP_UnitTestCase;

/**
 * A product sold below its print area, as a kids' tee is sold at 165 mm on
 * a 254 mm area, is pictured with its print at the size it is sold at, as
 * the designer shows it and the print is made; one sold at its area keeps
 * the picture it had.
 */
final class PictureSoldSizeTest extends WP_UnitTestCase {

	use PicturedProducts;

	private const SOLD_WIDTH_MM  = 165.0;
	private const SOLD_HEIGHT_MM = 198.13;
	private const AREA_WIDTH_MM  = 254.0;
	private const AREA_HEIGHT_MM = 305.0;
	private const NEXT_WIDTH_MM  = 200.0;
	private const NEXT_HEIGHT_MM = 240.16;

	public function set_up(): void {
		parent::set_up();
		$this->set_up_pictures();
	}

	public function tear_down(): void {
		$this->tear_down_pictures();
		parent::tear_down();
	}

	public function test_a_product_sold_below_its_area_is_drawn_at_the_size_it_is_sold_at(): void {
		$product = $this->product( self::sold_at( new PrintSize( self::SOLD_WIDTH_MM, self::SOLD_HEIGHT_MM, '2 år' ) ) );
		$this->recorder->raw( 200, self::png(), 'image/png' );

		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertStringContainsString( '/mockup.png?', $this->recorder->requests[0]['url'] );
		$this->assertStringEndsWith( '&printWidthMm=165&printHeightMm=198.13', $this->recorder->requests[0]['url'] );
		$this->assertSame( self::SOLD_WIDTH_MM, PictureSources::sold_size( $product, DesignFixture::PLACEMENT_ID )?->width_mm );
	}

	public function test_a_product_sold_at_its_area_names_no_size(): void {
		$this->product( self::sold_at( new PrintSize( self::AREA_WIDTH_MM, self::AREA_HEIGHT_MM, '', true ) ) );
		$this->recorder->raw( 200, self::png(), 'image/png' );

		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertStringNotContainsString( 'printWidthMm', $this->recorder->requests[0]['url'] );
	}

	public function test_a_new_size_draws_the_picture_again_at_it(): void {
		$product = $this->product( self::sold_at( new PrintSize( self::SOLD_WIDTH_MM, self::SOLD_HEIGHT_MM, '2 år' ) ) );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );
		$before = ProductPictures::basis( $this->reload( $product ) );

		self::sold_at( new PrintSize( self::NEXT_WIDTH_MM, self::NEXT_HEIGHT_MM, '6 år' ) )->save_to( $this->reload( $product ) );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertNotSame( $before, ProductPictures::basis( $this->reload( $product ) ) );
		$this->assertStringEndsWith( '&printWidthMm=200&printHeightMm=240.16', $this->recorder->requests[1]['url'] );
	}

	private static function sold_at( PrintSize $size ): ProductConfig {
		return new ProductConfig(
			personalise: true,
			blank_id: DesignFixture::BLANK_ID,
			sides: array(
				new Side(
					'front',
					'Front',
					DesignFixture::PLACEMENT_ID,
					null,
					DesignFixture::TEMPLATE_BASE_ID,
					DesignFixture::LIVE_VERSION,
					null,
					'Mini tee',
					array( $size )
				),
			)
		);
	}
}
