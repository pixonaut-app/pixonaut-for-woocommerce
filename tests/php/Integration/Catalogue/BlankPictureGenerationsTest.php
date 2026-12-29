<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\BlankPictureGenerations;
use Pixonaut\WooCommerce\Catalogue\ProductIndex;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * A blank's number moves the pictures that can be drawn on that blank, and no others.
 */
final class BlankPictureGenerationsTest extends WP_UnitTestCase {

	private const BLANK = 'blank_moved';

	private const OTHER_BLANK = 'blank_kept';

	/**
	 * Seconds past the margin, well clear of the clock ticking during a test.
	 */
	private const WELL_CLEAR_SECONDS = 60;

	public function test_each_move_counts_and_blanks_keep_their_own_numbers(): void {
		BlankPictureGenerations::move( self::BLANK );
		BlankPictureGenerations::move( self::OTHER_BLANK );
		BlankPictureGenerations::move( self::BLANK );

		$this->assertSame( 2, BlankPictureGenerations::of( self::BLANK ) );
		$this->assertSame( 1, BlankPictureGenerations::of( self::OTHER_BLANK ) );
		$this->assertSame( 0, BlankPictureGenerations::of( 'blank_never_moved' ) );
	}

	public function test_a_change_made_before_the_blanks_last_move_moves_nothing(): void {
		BlankPictureGenerations::move( self::BLANK );
		$covered = time() - BlankPictureGenerations::COVERED_SECONDS - self::WELL_CLEAR_SECONDS;

		$this->assertFalse( BlankPictureGenerations::changed( self::BLANK, $covered * BlankPictureGenerations::MS_PER_SECOND ) );
		$this->assertSame( 1, BlankPictureGenerations::of( self::BLANK ) );
	}

	public function test_a_move_whose_number_could_not_be_written_covers_no_change(): void {
		$refuse = static fn ( string $query ): string => str_contains( $query, 'ON DUPLICATE KEY UPDATE option_value = option_value + 1' ) ? 'SELECT * FROM no_such_table' : $query;
		add_filter( 'query', $refuse );
		$errors = $GLOBALS['wpdb']->suppress_errors( true );
		try {
			BlankPictureGenerations::move( self::BLANK );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( $errors );
			remove_filter( 'query', $refuse );
		}
		$this->assertSame( 0, BlankPictureGenerations::of( self::BLANK ) );

		$covered = time() - BlankPictureGenerations::COVERED_SECONDS - self::WELL_CLEAR_SECONDS;
		$this->assertTrue( BlankPictureGenerations::changed( self::BLANK, $covered * BlankPictureGenerations::MS_PER_SECOND ) );
		$this->assertSame( 1, BlankPictureGenerations::of( self::BLANK ) );
	}

	public function test_a_change_made_near_or_after_the_blanks_last_move_moves_it(): void {
		BlankPictureGenerations::move( self::BLANK );

		// Within the margin: the pictures drawn since may have read the blank from before it.
		$this->assertTrue( BlankPictureGenerations::changed( self::BLANK, ( time() - BlankPictureGenerations::COVERED_SECONDS + self::WELL_CLEAR_SECONDS ) * BlankPictureGenerations::MS_PER_SECOND ) );
		$this->assertSame( 2, BlankPictureGenerations::of( self::BLANK ) );
		$this->assertTrue( BlankPictureGenerations::changed( self::OTHER_BLANK, 0 ), 'a blank never moved moves for any change' );
		$this->assertSame( 1, BlankPictureGenerations::of( self::OTHER_BLANK ) );
	}

	public function test_a_variation_depends_on_its_own_blank_and_its_product_on_its_variations(): void {
		$product = new WC_Product_Variable();
		$product->save();
		$moved = $this->variation( $product, self::BLANK );
		$kept  = $this->variation( $product, self::OTHER_BLANK );
		$this->assertSame( array(), BlankPictureGenerations::of_product( $moved ) );

		BlankPictureGenerations::move( self::BLANK );

		$this->assertSame( array( self::BLANK => 1 ), BlankPictureGenerations::of_product( $moved ) );
		$this->assertSame( array(), BlankPictureGenerations::of_product( $kept ) );
		$parent = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product::class, $parent );
		$this->assertSame( array( self::BLANK => 1 ), BlankPictureGenerations::of_product( $parent ) );
	}

	private function variation( WC_Product_Variable $product, string $blank_id ): WC_Product {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->save();
		add_post_meta( $variation->get_id(), ProductIndex::BLANK_META, $blank_id );
		$read = wc_get_product( $variation->get_id() );
		$this->assertInstanceOf( WC_Product::class, $read );
		return $read;
	}
}
