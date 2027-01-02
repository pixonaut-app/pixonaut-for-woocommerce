<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PageSwitch;
use Pixonaut\WooCommerce\Themes\ProductThemes;

/**
 * The product form of a page names the product's other pages, so a pick
 * in the designer can turn the page into one of them.
 */
final class PageSwitchTest extends PagesTestCase {

	private const HAV_URL = '/produkt/havet-personlig-fodelsetavla/';

	public function tear_down(): void {
		remove_theme_support( PageSwitch::THEME_SUPPORT );
		parent::tear_down();
	}

	public function test_a_page_form_names_every_page_that_shows_with_its_address_and_look(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => array( ProductThemes::UNAVAILABLE, ProductThemes::NOT_READY ),
				'skog'   => array( ProductThemes::EXCLUDED ),
			)
		);
		$this->open( home_url( self::HAV_URL ) );

		$settings = PageSwitch::settings( $this->product() );

		$this->assertNotNull( $settings );
		$this->assertSame( PageSwitch::VERSION, $settings['version'] );
		$this->assertSame( 'theme:hav', $settings['page'] );
		$this->assertSame( PageSwitch::PARTS, $settings['parts'] );
		$this->assertSame(
			array(
				array(
					'key'   => 'theme:hav',
					'url'   => home_url( self::HAV_URL ),
					'label' => 'Havet',
					'name'  => 'Havet – Personlig födelsetavla',
					'theme' => 'hav',
				),
				array(
					'key'   => 'theme:arktis',
					'url'   => home_url( '/produkt/arktis-personlig-fodelsetavla/' ),
					'label' => 'Arktis',
					'name'  => 'Arktis – Personlig födelsetavla',
					'theme' => 'arktis',
				),
			),
			$settings['pages'],
			'a page not checked yet shows, one excluded does not'
		);
		$this->assertSame(
			array(
				'id'   => (string) $this->product_id,
				'name' => self::PRODUCT_NAME,
			),
			$settings['item']
		);
	}

	public function test_the_form_prints_the_settings_in_its_product_form(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			)
		);
		$this->open( home_url( self::HAV_URL ) );
		$GLOBALS['product'] = $this->product();

		ob_start();
		do_action( 'woocommerce_before_add_to_cart_button' );
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/<span hidden ' . PageSwitch::SETTINGS_ATTRIBUTE . '="([^"]+)"><\/span>/', $html );
		preg_match( '/' . PageSwitch::SETTINGS_ATTRIBUTE . '="([^"]+)"/', $html, $found );
		$printed = json_decode( html_entity_decode( $found[1] ?? '' ), true );
		$this->assertIsArray( $printed );
		$this->assertSame( 'theme:hav', $printed['page'] );
	}

	public function test_a_product_with_one_page_names_it_for_the_look_its_designer_opens_in(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		$this->open( home_url( self::HAV_URL ) );

		$settings = PageSwitch::settings( $this->product() );

		$this->assertSame( array( 'theme:hav' ), array_column( $settings['pages'] ?? array(), 'key' ) );
	}

	public function test_each_theme_page_names_the_first_layout_the_product_sells(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			),
			null,
			array(
				'syster' => array( ProductThemes::EXCLUDED ),
				'bror'   => self::sold(),
			)
		);
		$this->open( home_url( self::HAV_URL ) );

		$settings = PageSwitch::settings( $this->product() );

		$this->assertSame(
			array(
				array(
					'key'    => 'theme:hav',
					'layout' => 'bror',
					'theme'  => 'hav',
				),
				array(
					'key'    => 'theme:arktis',
					'layout' => 'bror',
					'theme'  => 'arktis',
				),
			),
			array_map(
				static fn ( array $page ): array => array(
					'key'    => $page['key'],
					'layout' => $page['layout'] ?? null,
					'theme'  => $page['theme'] ?? null,
				),
				$settings['pages'] ?? array()
			),
			'the excluded first layout is never the one a page opens in'
		);
	}

	public function test_another_products_form_on_the_page_names_none(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			)
		);
		$other = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->open( home_url( self::HAV_URL ) );

		$product = wc_get_product( $other );
		$this->assertNotFalse( $product );
		$this->assertNotNull( $product );
		$this->assertNull( PageSwitch::settings( $product ) );
	}

	public function test_a_theme_takes_part_by_declaring_this_version(): void {
		$this->assertFalse( PageSwitch::supported(), 'without the declaration' );

		add_theme_support( PageSwitch::THEME_SUPPORT );
		$this->assertTrue( PageSwitch::supported(), 'a declaration without a version is the first' );

		add_theme_support( PageSwitch::THEME_SUPPORT, array( 'version' => PageSwitch::VERSION ) );
		$this->assertTrue( PageSwitch::supported() );

		add_theme_support( PageSwitch::THEME_SUPPORT, array( 'version' => PageSwitch::VERSION + 1 ) );
		$this->assertFalse( PageSwitch::supported(), 'another version of the contract' );
	}

	public function test_the_settings_say_whether_the_theme_switches_in_place(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			)
		);
		$this->open( home_url( self::HAV_URL ) );
		$before = PageSwitch::settings( $this->product() );
		add_theme_support( PageSwitch::THEME_SUPPORT, array( 'version' => PageSwitch::VERSION ) );
		$after = PageSwitch::settings( $this->product() );

		$this->assertSame( array( false, true ), array( $before['swap'] ?? null, $after['swap'] ?? null ) );
	}
}
