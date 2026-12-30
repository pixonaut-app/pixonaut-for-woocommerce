<?php
/**
 * The catalogue's locks, counters and marks under a shared cache another
 * process left stale.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\CatalogueCache;
use Pixonaut\WooCommerce\Catalogue\LinkCheck;
use Pixonaut\WooCommerce\Catalogue\PictureQueue;
use Pixonaut\WooCommerce\Catalogue\PictureRunner;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\SharedPictures;
use Pixonaut\WooCommerce\Catalogue\UnfinishedPictures;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Under Redis or Memcached, another process's write can stay hidden behind
 * what this one cached: a `notoptions` entry for a row inserted since, or
 * an old value. A lock held elsewhere is never taken, a mark set elsewhere
 * starts its work, and a count goes on from the stored number.
 */
final class SharedCacheOptionsTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private const KEY = 'source-key';

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		parent::tear_down();
	}

	public function test_a_source_another_family_member_draws_is_waited_for_and_not_taken(): void {
		$product = new WC_Product_Simple();
		$product->save();
		self::written_elsewhere( SharedPictures::lock_option( $product, self::KEY ), (string) time() );
		$now   = time();
		$slept = 0;

		$claimed = SharedPictures::claim(
			$product,
			self::KEY,
			static function () use ( &$now ): int {
				return $now;
			},
			static function () use ( &$now, &$slept ): void {
				++$slept;
				$now += SharedPictures::WAIT_SECONDS;
			},
			ProductPictures::LOCK_SECONDS
		);

		$this->assertSame( array( 0, null ), $claimed );
		$this->assertSame( 1, $slept );
	}

	public function test_a_drawing_slot_another_runner_holds_is_not_taken(): void {
		$runners = ( new \ReflectionClass( PictureRunner::class ) )->getMethod( 'take_slot' );

		self::written_elsewhere( PictureRunner::SLOT_OPTION_PREFIX . 0, (string) time() );

		$this->assertNull( $runners->invoke( null, 0, (string) time() ) );
	}

	public function test_redrawing_every_picture_counts_on_from_the_stored_number(): void {
		self::changed_elsewhere( ProductPictures::GENERATION_OPTION, 2, 5 );

		ProductPictures::redraw_all();

		$this->assertSame( '6', (string) self::stored( ProductPictures::GENERATION_OPTION ) );
		$this->assertSame( 6, ProductPictures::generation() );
	}

	public function test_dropping_every_kept_answer_counts_on_from_the_stored_number(): void {
		self::changed_elsewhere( CatalogueCache::GENERATION_OPTION, 2, 5 );

		CatalogueCache::flush_all();

		$this->assertSame( '6', (string) self::stored( CatalogueCache::GENERATION_OPTION ) );
	}

	public function test_a_generation_another_process_counted_on_is_read_past_the_cached_one(): void {
		self::changed_elsewhere( ProductPictures::GENERATION_OPTION, 2, 5 );
		self::changed_elsewhere( CatalogueCache::GENERATION_OPTION, 2, 5 );
		$catalogue = ( new \ReflectionClass( CatalogueCache::class ) )->getMethod( 'generation' );

		$this->assertSame( 5, ProductPictures::generation() );
		$this->assertSame( 5, $catalogue->invoke( null ) );
	}

	public function test_a_link_check_asked_for_elsewhere_is_queued(): void {
		as_unschedule_all_actions( LinkCheck::HOOK );
		self::written_elsewhere( LinkCheck::OPTION, array( 'done' => array() ) );

		LinkCheck::queue();

		$this->assertCount( 1, ActionSchedulerRunner::pending( LinkCheck::HOOK ) );
	}

	public function test_a_picture_check_asked_for_elsewhere_is_queued_and_then_forgotten(): void {
		as_unschedule_all_actions( PictureQueue::QUEUE_ACTION );
		self::written_elsewhere( PictureQueue::BACKFILL_OPTION, PictureQueue::BACKFILL_PENDING );

		Plugin::instance()->picture_queue()->queue_backfill();

		$this->assertCount( 1, ActionSchedulerRunner::pending( PictureQueue::QUEUE_ACTION ) );
		$this->assertNull( self::stored( PictureQueue::BACKFILL_OPTION ) );
	}

	public function test_unfinished_pictures_asked_for_elsewhere_are_taken_up(): void {
		as_unschedule_all_actions( UnfinishedPictures::ALL_HOOK );
		self::written_elsewhere(
			UnfinishedPictures::BACKFILL_OPTION,
			array(
				'after'    => 0,
				'deferred' => false,
			)
		);

		UnfinishedPictures::queue_backfill();

		$this->assertCount( 1, ActionSchedulerRunner::pending( UnfinishedPictures::ALL_HOOK ) );
	}
}
