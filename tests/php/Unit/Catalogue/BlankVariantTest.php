<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit\Catalogue;

use Pixonaut\WooCommerce\Catalogue\BlankVariant;
use Pixonaut\WooCommerce\Tests\Unit\TestCase;

final class BlankVariantTest extends TestCase {

	public function test_options_name_a_variant_by_every_axis_case_and_spacing_aside(): void {
		$variant = new BlankVariant(
			'v_red_m',
			array(
				'Färg'    => 'Röd',
				'Storlek' => 'M',
			),
			written: array(
				'Colour' => 'Red',
				'Size'   => 'M',
			)
		);

		$this->assertTrue(
			$variant->is_named_by(
				array(
					'storlek ' => 'm',
					'Färg'     => ' RÖD',
				)
			)
		);
		$this->assertTrue(
			$variant->is_named_by(
				array(
					'Colour' => 'red',
					'Size'   => 'M',
				)
			),
			'as written in Pixonaut'
		);
		$this->assertFalse(
			$variant->is_named_by(
				array(
					'Colour'  => 'Red',
					'Storlek' => 'M',
				)
			),
			'not half in each language'
		);
		$this->assertFalse( $variant->is_named_by( array( 'Färg' => 'Röd' ) ), 'an axis left out' );
		$this->assertFalse(
			$variant->is_named_by(
				array(
					'Färg'    => 'Röd',
					'Storlek' => 'M',
					'Ask'     => 'Ja',
				)
			),
			'an axis too many'
		);
	}

	public function test_options_naming_an_axis_twice_or_a_numeric_one_name_none(): void {
		$variant = new BlankVariant( 'v_m', array( 'Size' => 'M' ) );

		$this->assertFalse(
			$variant->is_named_by(
				array(
					'Size'   => 'L',
					' size ' => 'M',
				)
			)
		);
		$this->assertFalse(
			$variant->is_named_by(
				array(
					'Size' => 'M',
					'0'    => 'extra',
				)
			)
		);
	}

	public function test_no_options_name_a_variant_without_any(): void {
		$this->assertTrue( ( new BlankVariant( 'v_one' ) )->is_named_by( array() ) );
		$this->assertFalse( ( new BlankVariant( 'v_one' ) )->is_named_by( array( 'Size' => 'M' ) ) );
	}

	public function test_a_variant_the_photos_show_is_read_as_shown_and_one_without_the_field_as_not(): void {
		$variants = BlankVariant::list_from(
			array(
				array(
					'ref'           => 'v_m',
					'options'       => array( 'Size' => 'M' ),
					'shownOnPhotos' => true,
				),
				array(
					'ref'     => 'v_xs',
					'options' => array( 'Size' => 'XS' ),
				),
			)
		);
		$this->assertSame( array( true, false ), array_map( static fn ( BlankVariant $v ): bool => $v->shown, $variants ) );
		$this->assertTrue( BlankVariant::with_written( $variants, $variants )[0]->shown );
	}
}
