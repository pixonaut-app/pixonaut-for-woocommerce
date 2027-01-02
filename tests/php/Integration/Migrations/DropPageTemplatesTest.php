<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Migrations;

use Pixonaut\WooCommerce\Catalogue\InvalidReason;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductIndex;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Migrations\DropPageTemplates;
use Pixonaut\WooCommerce\Schema;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Upgrading writes again each configuration stored with page templates, or
 * refused for them: without them, indexed by its own templates alone, and
 * one refused for them checked again.
 */
final class DropPageTemplatesTest extends WP_UnitTestCase {

	/**
	 * The template a side once offered for its pages.
	 */
	private const PAGE_TEMPLATE = 'two-photos';

	public function set_up(): void {
		parent::set_up();
		delete_option( Schema::VARIANTS_BACKFILL_OPTION );
	}

	public function tear_down(): void {
		delete_option( Schema::VARIANTS_BACKFILL_OPTION );
		parent::tear_down();
	}

	public function test_a_setup_stored_with_page_templates_drops_them_and_their_index(): void {
		$product = $this->product( self::config() );
		$this->store( $product, static fn ( array $data ): array => self::with_page_templates( $data ) );
		add_post_meta( $product, ProductIndex::TEMPLATE_META, self::PAGE_TEMPLATE );

		( new DropPageTemplates() )->up();

		$this->assertStringNotContainsString( self::PAGE_TEMPLATE, (string) get_post_meta( $product, ProductConfig::META_KEY, true ) );
		$this->assertSame( array( 'mini-poster' ), get_post_meta( $product, ProductIndex::TEMPLATE_META, false ) );
		$this->assertTrue( ProductConfig::from_json( (string) get_post_meta( $product, ProductConfig::META_KEY, true ) )->valid );
		$this->assertFalse( get_option( Schema::VARIANTS_BACKFILL_OPTION ), 'a sellable setup needs no re-check' );
	}

	public function test_a_setup_refused_for_its_page_templates_is_checked_again(): void {
		$product = $this->product( self::config() );
		$this->store(
			$product,
			static function ( array $data ): array {
				$data['validity'] = array(
					'valid'  => false,
					'reason' => 'page_template_ratio',
				);
				return $data;
			}
		);

		( new DropPageTemplates() )->up();

		$config = ProductConfig::from_json( (string) get_post_meta( $product, ProductConfig::META_KEY, true ) );
		$this->assertSame( InvalidReason::CHECK_FAILED, $config->invalid_reason );
		$this->assertSame( ProductRecheck::BACKFILL_UNFINISHED, get_option( Schema::VARIANTS_BACKFILL_OPTION ) );
	}

	public function test_another_setup_and_a_re_check_of_every_product_already_asked_for_are_left_as_they_are(): void {
		$product = $this->product( self::config()->with_validity( false, InvalidReason::TOO_LARGE ) );
		$before  = get_post_meta( $product, ProductConfig::META_KEY, true );
		$refused = $this->product( self::config() );
		$this->store(
			$refused,
			static function ( array $data ): array {
				$data['validity'] = array(
					'valid'  => false,
					'reason' => 'duplicate_page_template',
				);
				return $data;
			}
		);
		update_option( Schema::VARIANTS_BACKFILL_OPTION, ProductRecheck::BACKFILL_REPLACING, false );

		( new DropPageTemplates() )->up();

		$this->assertSame( $before, get_post_meta( $product, ProductConfig::META_KEY, true ) );
		$this->assertSame( ProductRecheck::BACKFILL_REPLACING, get_option( Schema::VARIANTS_BACKFILL_OPTION ) );
	}

	public function test_a_setup_from_a_newer_plugin_is_not_changed(): void {
		$product = $this->product( self::config() );
		$this->store(
			$product,
			static function ( array $data ): array {
				$data['v'] = ProductConfig::SCHEMA_VERSION + 1;
				return self::with_page_templates( $data );
			}
		);
		$before = get_post_meta( $product, ProductConfig::META_KEY, true );

		( new DropPageTemplates() )->up();

		$this->assertSame( $before, get_post_meta( $product, ProductConfig::META_KEY, true ) );
	}

	private static function config(): ProductConfig {
		return new ProductConfig( personalise: true, blank_id: 'blank_book', sides: array( new Side( 'pages', 'Pages', 'pages', 'Pages', 'mini-poster', 1, null, 'Mini poster' ) ) );
	}

	/**
	 * @param array<string, mixed> $data A stored configuration.
	 * @return array<string, mixed> It with a page template on its side.
	 */
	private static function with_page_templates( array $data ): array {
		$data['sides'][0]['pageTemplates'] = array(
			array(
				'baseId'  => self::PAGE_TEMPLATE,
				'version' => 2,
			),
		);
		return $data;
	}

	private function product( ProductConfig $config ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Book' );
		$product->save();
		$config->save_to( $product );
		$product->save();
		return $product->get_id();
	}

	/**
	 * Changes a product's stored configuration as an older version stored it.
	 *
	 * @param int      $product_id The product.
	 * @param callable $change     `fn( array ): array`, the stored document changed.
	 */
	private function store( int $product_id, callable $change ): void {
		$data = json_decode( (string) get_post_meta( $product_id, ProductConfig::META_KEY, true ), true );
		update_post_meta( $product_id, ProductConfig::META_KEY, wp_slash( (string) wp_json_encode( $change( $data ) ) ) );
	}
}
