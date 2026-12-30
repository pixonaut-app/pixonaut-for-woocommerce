<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit\Catalogue;

use Pixonaut\WooCommerce\Catalogue\StoredShape;
use Pixonaut\WooCommerce\Tests\Unit\TestCase;

final class StoredShapeTest extends TestCase {

	public function test_two_objects_made_apart_with_the_same_values_are_the_same(): void {
		$this->assertTrue( StoredShape::same( array( 'options' => (object) array( 'Small', 'Large' ) ), array( 'options' => (object) array( 'Small', 'Large' ) ) ) );
	}

	public function test_a_map_read_in_another_key_order_is_the_same(): void {
		$this->assertTrue(
			StoredShape::same(
				array(
					'a' => 1,
					'b' => (object) array(
						'x' => 1,
						'y' => 2,
					),
				),
				array(
					'b' => (object) array(
						'y' => 2,
						'x' => 1,
					),
					'a' => 1,
				)
			)
		);
	}

	public function test_another_value_a_reordered_list_or_an_array_for_an_object_differ(): void {
		$this->assertFalse( StoredShape::same( array( 'options' => (object) array( 'Small' ) ), array( 'options' => (object) array( 'Large' ) ) ) );
		$this->assertFalse( StoredShape::same( array( 'sizes' => array( 'S', 'L' ) ), array( 'sizes' => array( 'L', 'S' ) ) ) );
		$this->assertFalse( StoredShape::same( array( 'options' => (object) array( 'S' ) ), array( 'options' => array( 'S' ) ) ) );
		$this->assertFalse( StoredShape::same( array( 'v' => 1 ), array( 'v' => '1' ) ) );
	}
}
