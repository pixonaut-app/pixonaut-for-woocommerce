<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use WC_Product;
use WP_UnitTestCase;

/**
 * No page shows a product in the trash or still a draft, nor its
 * variations: their pictures are drawn once it is published or restored.
 */
final class UnshownPicturesTest extends WP_UnitTestCase {

	use PicturedProducts;

	public function set_up(): void {
		parent::set_up();
		$this->set_up_pictures();
	}

	public function tear_down(): void {
		$this->tear_down_pictures();
		parent::tear_down();
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function unshown(): array {
		return array(
			'a draft'      => array( 'draft' ),
			'in the trash' => array( 'trash' ),
		);
	}

	/**
	 * @dataProvider unshown
	 * @param string $status Its post status.
	 */
	public function test_a_drawing_queued_for_a_product_no_page_shows_asks_nothing( string $status ): void {
		$product = $this->product( self::config() );
		$product->set_status( $status );
		$product->save();

		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertCount( 0, $this->recorder->requests );
		$this->assertNull( ProductPictures::stored( $this->reload( $product ) )['basis'] );
	}

	/**
	 * @dataProvider unshown
	 * @param string $status Its product's post status.
	 */
	public function test_a_variation_of_a_product_no_page_shows_asks_nothing( string $status ): void {
		$sign = $this->sign();
		$sign->set_status( $status );
		$sign->save();
		$variation = wc_get_product( $sign->get_children()[0] );
		$this->assertInstanceOf( WC_Product::class, $variation );

		ProductPictures::redraw_all();
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertCount( 0, $this->recorder->requests );
		$this->assertNull( ProductPictures::stored( $this->reload( $variation ) )['basis'] );
	}

	public function test_publishing_a_draft_draws_its_picture(): void {
		$product = $this->product( self::config() );
		$product->set_status( 'draft' );
		$product->save();
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$product->set_status( 'publish' );
		$product->save();

		$this->drawn( $product );
		$this->assertCount( 1, $this->recorder->requests );
	}

	public function test_restoring_a_product_from_the_trash_draws_its_picture(): void {
		$product = $this->product( self::config() );
		wp_trash_post( $product->get_id() );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		wp_untrash_post( $product->get_id() );
		wp_publish_post( $product->get_id() );

		$this->drawn( $product );
		$this->assertCount( 1, $this->recorder->requests );
	}
}
