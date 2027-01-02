<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PageLook;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\TemplateLooks;
use WP_UnitTestCase;

/**
 * A page's designer opens in the look the product sells there: a theme's
 * page in its theme and the first layout the product sells, and each
 * template in the parts of it that template has.
 */
final class PageLookTest extends WP_UnitTestCase {

	public function test_a_theme_page_is_sold_in_the_first_layout_the_product_sells(): void {
		$record = self::record(
			array(
				'syster' => ProductThemes::EXCLUDED,
				'bror'   => ProductThemes::SOLD,
			)
		);

		$look = PageLook::sold( $record, 'theme:arktis' );

		$this->assertSame(
			array(
				'layout' => 'bror',
				'theme'  => 'arktis',
			),
			$look?->query()
		);
	}

	public function test_a_theme_page_of_templates_without_layouts_is_sold_in_its_theme_alone(): void {
		$this->assertSame( array( 'theme' => 'arktis' ), PageLook::sold( self::record( array() ), 'theme:arktis' )?->query() );
	}

	public function test_a_layout_page_is_sold_in_its_layout(): void {
		$this->assertSame( array( 'layout' => 'bror' ), PageLook::sold( self::record( array( 'bror' => ProductThemes::SOLD ) ), 'layout:bror' )?->query() );
	}

	public function test_a_key_of_neither_axis_has_no_look(): void {
		$this->assertNull( PageLook::sold( self::record( array() ), 'colour:blue' ) );
	}

	public function test_a_template_takes_the_parts_of_a_look_it_has(): void {
		$look = PageLook::named( 'bror', 'arktis' );
		$this->assertNotNull( $look );

		$this->assertSame(
			array(
				'layout' => 'bror',
				'theme'  => 'arktis',
			),
			$look->on( self::looks( array( 'syster', 'bror' ), array( 'hav', 'arktis' ) ) )?->query(),
			'both parts'
		);
		$this->assertSame( array( 'theme' => 'arktis' ), $look->on( self::looks( array(), array( 'arktis' ) ) )?->query(), 'a template without layouts' );
		$this->assertSame( array( 'layout' => 'bror' ), $look->on( self::looks( array( 'syster', 'bror' ), array() ) )?->query(), 'a template without themes' );
		$this->assertNull( $look->on( self::looks( array(), array( 'hav' ) ) ), 'a template with neither part' );
	}

	public function test_a_template_read_in_its_default_layout_needs_no_look(): void {
		$look = PageLook::named( 'syster', null );
		$this->assertNotNull( $look );

		$this->assertNull( $look->on( self::looks( array( 'syster', 'bror' ), array() ) ) );
	}

	/**
	 * A record selling two themes and the layouts in these states.
	 *
	 * @param array<string, string> $layouts State by layout handle, in order.
	 */
	private static function record( array $layouts ): ProductThemes {
		$themes = array();
		foreach ( array( 'hav', 'arktis' ) as $key ) {
			$themes[ $key ] = array(
				'name'   => ucfirst( $key ),
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		$laid = array();
		foreach ( $layouts as $handle => $state ) {
			$laid[ $handle ] = array(
				'name'   => ucfirst( $handle ),
				'state'  => $state,
				'reason' => null,
			);
		}
		return new ProductThemes( themes: $themes, layouts: $laid );
	}

	/**
	 * A template's looks, every one ready, each id its handle or key.
	 *
	 * @param string[] $layouts Layout handles, in order.
	 * @param string[] $themes  Theme keys.
	 */
	private static function looks( array $layouts, array $themes ): TemplateLooks {
		return TemplateLooks::from_read(
			array(
				'layouts' => array_map(
					static fn ( string $handle ): array => array(
						'id'     => $handle,
						'handle' => $handle,
						'status' => TemplateLooks::READY,
					),
					$layouts
				),
				'themes'  => array_map(
					static fn ( string $key ): array => array(
						'id'     => $key,
						'key'    => $key,
						'status' => TemplateLooks::READY,
					),
					$themes
				),
			)
		);
	}
}
