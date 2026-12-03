<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Migrations;

use ActionScheduler_Store;
use Pixonaut\WooCommerce\Catalogue\InvalidReason;
use Pixonaut\WooCommerce\Catalogue\PrintSize;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Catalogue\VariationSize;
use Pixonaut\WooCommerce\Migrations\RecheckUnfinishedChecks;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Upgrading queues a re-check of every product or variation stored with a
 * check Pixonaut did not finish, and of no other, a page at a time once
 * Action Scheduler runs.
 */
final class RecheckUnfinishedChecksTest extends WP_UnitTestCase {

	private ProductRecheck $recheck;

	public function set_up(): void {
		parent::set_up();
		$this->recheck = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' )->product_recheck();
		delete_option( Schema::VARIANTS_BACKFILL_OPTION );
		self::unschedule();
	}

	public function tear_down(): void {
		delete_option( Schema::VARIANTS_BACKFILL_OPTION );
		self::unschedule();
		parent::tear_down();
	}

	public function test_products_and_variations_whose_check_was_not_finished_are_checked_again(): void {
		$failed  = $this->product( self::config()->with_validity( false, InvalidReason::CHECK_FAILED ) );
		$pending = $this->product( self::config()->with_validity( false, InvalidReason::CHECK_PENDING ) );
		$sold    = $this->product( self::config() );
		$refused = $this->product( self::config()->with_validity( false, InvalidReason::TOO_LARGE ) );
		$size    = $this->product( self::config(), true, InvalidReason::CHECK_FAILED );
		$waiting = $this->product( self::config(), true, InvalidReason::CHECK_PENDING );
		$judged  = $this->product( self::config(), true );
		self::unschedule();

		$this->upgrade();

		$this->assertSame( array( $failed, $pending, $size, $waiting ), self::queued() );
		$this->assertNotContains( $sold, self::queued() );
		$this->assertNotContains( $refused, self::queued() );
		$this->assertNotContains( $judged, self::queued() );
	}

	public function test_with_none_waiting_nothing_is_queued(): void {
		$this->product( self::config() );
		self::unschedule();

		$this->upgrade();

		$this->assertSame( array(), self::queued() );
	}

	public function test_a_re_check_of_every_product_already_asked_for_is_kept(): void {
		update_option( Schema::VARIANTS_BACKFILL_OPTION, ProductRecheck::BACKFILL_REPLACING, false );

		( new RecheckUnfinishedChecks() )->up();

		$this->assertSame( ProductRecheck::BACKFILL_REPLACING, get_option( Schema::VARIANTS_BACKFILL_OPTION ) );
	}

	/**
	 * Runs the migration, then what Action Scheduler runs after it: the
	 * backfill's ask, and the queueing jobs it queues.
	 */
	private function upgrade(): void {
		( new RecheckUnfinishedChecks() )->up();
		$this->recheck->queue_backfill();
		$this->assertFalse( get_option( Schema::VARIANTS_BACKFILL_OPTION ), 'the ask is forgotten once queued' );
		$pages = as_get_scheduled_actions(
			array(
				'hook'   => ProductRecheck::QUEUE_ACTION,
				'status' => ActionScheduler_Store::STATUS_PENDING,
			)
		);
		foreach ( $pages as $page ) {
			$this->recheck->queue_page( ...array_values( $page->get_args() ) );
		}
	}

	private static function unschedule(): void {
		as_unschedule_all_actions( ProductRecheck::ACTION );
		as_unschedule_all_actions( ProductRecheck::QUEUE_ACTION );
	}

	private static function config(): ProductConfig {
		return new ProductConfig( personalise: true, blank_id: 'blank_poster', sides: array( self::side() ) );
	}

	private static function side(): Side {
		return new Side( 'front', 'Front', 'front', 'Front', 'mini-poster', 1, null, 'Mini poster' );
	}

	/**
	 * A product stored with a configuration and, when given, a print size with a verdict.
	 *
	 * @param ProductConfig $config  Its configuration.
	 * @param bool          $sized   Whether it has a print size of its own.
	 * @param string|null   $refused Why its print size was refused; null when it was not.
	 */
	private function product( ProductConfig $config, bool $sized = false, ?string $refused = null ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Poster' );
		$product->save();
		$config->save_to( $product );
		if ( $sized ) {
			$sizes = new VariationSize(
				array(
					self::side()->key => array(
						'size'    => new PrintSize( 300.0, 400.0, '30x40' ),
						'refused' => $refused,
						'basis'   => VariationSize::basis( self::side(), 'blank_poster', null ),
					),
				)
			);
			$sizes->save_to( $product );
			$product->save();
		}
		return $product->get_id();
	}

	/**
	 * The products waiting in a re-check, in the order queued.
	 *
	 * @return list<int>
	 */
	private static function queued(): array {
		$queued = array();
		$jobs   = as_get_scheduled_actions(
			array(
				'hook'     => ProductRecheck::ACTION,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'orderby'  => 'action_id',
				'order'    => 'ASC',
				'per_page' => -1,
			)
		);
		foreach ( $jobs as $job ) {
			$queued = array_merge( $queued, array_values( array_map( 'intval', $job->get_args()['product_ids'] ?? array() ) ) );
		}
		return $queued;
	}
}
