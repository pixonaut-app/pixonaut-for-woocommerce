<?php
/**
 * The filter index's generation under a shared cache.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\FilterIndex;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use ReflectionMethod;
use WP_UnitTestCase;

/**
 * Dropping every kept filter read raises the generation the table holds,
 * whatever a shared cache holds: a raise lost leaves shoppers filtering
 * by what the store changed away from.
 */
final class FilterIndexGenerationTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private const GENERATION = Schema::FILTER_INDEX_GENERATION_OPTION;

	public function set_up(): void {
		parent::set_up();
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		delete_option( self::GENERATION );
		parent::tear_down();
	}

	public function test_dropping_all_raises_the_generation_another_request_raised_when_the_cache_holds_the_old_one(): void {
		self::changed_elsewhere( self::GENERATION, 3, 4 );

		FilterIndex::drop_all();

		$this->assertSame( 5, (int) self::stored( self::GENERATION ) );
	}

	public function test_two_drops_raise_the_generation_twice(): void {
		FilterIndex::drop_all();
		FilterIndex::drop_all();

		$this->assertSame( 2, (int) self::stored( self::GENERATION ) );
	}

	public function test_the_stamp_reads_the_generation_another_request_raised_when_the_cache_holds_the_old_one(): void {
		update_option( self::GENERATION, 3, true );
		$before = self::shared_stamp();
		self::changed_elsewhere( self::GENERATION, 3, 4 );

		$this->assertNotSame( $before, self::shared_stamp() );
	}

	/**
	 * The part of every product's stamp that is the store's, which a kept
	 * read must match to be taken.
	 */
	private static function shared_stamp(): string {
		return (string) ( new ReflectionMethod( FilterIndex::class, 'shared_stamp' ) )->invoke( null );
	}
}
