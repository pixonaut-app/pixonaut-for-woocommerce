<?php
/**
 * An order's parcel lock under a shared cache.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Fulfilment;

use Pixonaut\WooCommerce\Fulfilment\ParcelLock;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use RuntimeException;
use WC_Order;
use WP_UnitTestCase;

/**
 * Two parcel events about one order never both run, whatever a shared
 * cache holds.
 */
final class ParcelLockTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private int $order;

	public function set_up(): void {
		parent::set_up();
		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );
		$this->order = $order->get_id();
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		parent::tear_down();
	}

	public function test_an_order_another_event_is_handling_is_not_handled_when_the_cache_missed_its_lock(): void {
		$key = Schema::PARCEL_LOCK_OPTION_PREFIX . $this->order;
		self::written_elsewhere( $key, (string) time() );
		$ran = false;

		try {
			ParcelLock::run(
				$this->order,
				static function () use ( &$ran ): void {
					$ran = true;
				}
			);
			$this->fail( 'Expected the lock to be refused.' );
		} catch ( RuntimeException $e ) {
			$this->assertFalse( $ran );
			$this->assertNotNull( self::stored( $key ) );
		}
	}

	public function test_an_order_is_handled_and_its_lock_given_up(): void {
		$key  = Schema::PARCEL_LOCK_OPTION_PREFIX . $this->order;
		$seen = 0;

		ParcelLock::run(
			$this->order,
			static function ( WC_Order $order ) use ( &$seen ): void {
				$seen = $order->get_id();
			}
		);

		$this->assertSame( $this->order, $seen );
		$this->assertNull( self::stored( $key ) );
	}
}
