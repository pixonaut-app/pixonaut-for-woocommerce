<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Conversion;

use Pixonaut\WooCommerce\Conversion\MovedVariants;
use Pixonaut\WooCommerce\Conversion\Place;
use Pixonaut\WooCommerce\Schema;
use WP_UnitTestCase;

final class MovedVariantsTest extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_option( Schema::MOVED_VARIANTS_OPTION );
		parent::tear_down();
	}

	/**
	 * @param string      $field The field.
	 * @param string      $from  The id today.
	 * @param string|null $to    The id once converted.
	 * @return array{blankId: string, on: string, field: string, from: string, to: string|null, why: string|null}
	 */
	private static function entry( string $field, string $from, ?string $to ): array {
		return array(
			'blankId' => 'blank_tee',
			'on'      => 'https://example.org/products/1',
			'field'   => $field,
			'from'    => $from,
			'to'      => $to,
			'why'     => null,
		);
	}

	public function test_a_moved_variant_is_read_by_its_new_id_and_others_as_they_are(): void {
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_a', 'v_b' ), self::entry( Place::VIEW_ID, 'view_a', 'view_b' ), self::entry( Place::VARIANT_REF, 'v_gone', null ) ), false );

		$this->assertSame( 'v_b', MovedVariants::now( 'v_a' ) );
		$this->assertSame( 'view_a', MovedVariants::now( 'view_a' ) );
		$this->assertSame( 'v_gone', MovedVariants::now( 'v_gone' ) );
		$this->assertNull( MovedVariants::now( null ) );
	}

	public function test_a_ref_moved_to_two_ids_is_left_alone(): void {
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_a', 'v_b' ), self::entry( Place::VARIANT_REF, 'v_a', 'v_c' ) ), false );

		$this->assertSame( 'v_a', MovedVariants::now( 'v_a' ) );
	}

	public function test_a_variant_moved_twice_is_followed_to_its_last_id_and_a_loop_ends(): void {
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_a', 'v_b' ) ), false );
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_b', 'v_c' ) ), false );
		$this->assertSame( 'v_c', MovedVariants::now( 'v_a' ) );

		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_c', 'v_a' ) ), false );
		$this->assertContains( MovedVariants::now( 'v_a' ), array( 'v_a', 'v_b', 'v_c' ) );
	}

	public function test_moving_back_forgets_the_move(): void {
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_a', 'v_b' ) ), false );
		MovedVariants::record( array( self::entry( Place::VARIANT_REF, 'v_a', 'v_b' ) ), true );

		$this->assertSame( 'v_a', MovedVariants::now( 'v_a' ) );
		$this->assertFalse( get_option( Schema::MOVED_VARIANTS_OPTION ) );
	}
}
