<?php
/**
 * The connect and disconnect lock under a shared cache.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Connection;

use Pixonaut\WooCommerce\Connection\Cipher;
use Pixonaut\WooCommerce\Connection\ConnectionStore;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use WP_UnitTestCase;

/**
 * A connect and a disconnect never both run, whatever a shared cache holds:
 * a disconnect running beside a connect would forget the keys just stored.
 */
final class ConnectionLockTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private ConnectionStore $store;

	public function set_up(): void {
		parent::set_up();
		$this->store = new ConnectionStore( Cipher::for_site() );
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		delete_option( ConnectionStore::LOCK_OPTION );
		parent::tear_down();
	}

	public function test_a_lock_another_request_holds_is_refused_when_the_cache_missed_it(): void {
		$held = (string) time();
		self::written_elsewhere( ConnectionStore::LOCK_OPTION, $held );

		$this->assertFalse( $this->store->lock() );
		$this->assertSame( $held, self::stored( ConnectionStore::LOCK_OPTION ) );
	}

	public function test_a_lock_left_past_its_lifetime_is_taken_over_once(): void {
		self::written_elsewhere( ConnectionStore::LOCK_OPTION, (string) ( time() - ConnectionStore::LOCK_TTL_SECONDS - 1 ) );

		$this->assertTrue( $this->store->lock() );
		$this->assertFalse( ( new ConnectionStore( Cipher::for_site() ) )->lock() );
	}

	public function test_unlocking_leaves_a_lock_another_request_took_over(): void {
		$this->assertTrue( $this->store->lock() );
		$taken_over = (string) ( time() + 1 );
		self::changed_elsewhere( ConnectionStore::LOCK_OPTION, (string) time(), $taken_over );

		$this->store->unlock();

		$this->assertSame( $taken_over, self::stored( ConnectionStore::LOCK_OPTION ) );
	}

	public function test_a_lock_is_taken_and_given_up(): void {
		$this->assertTrue( $this->store->lock() );
		$this->store->unlock();

		$this->assertNull( self::stored( ConnectionStore::LOCK_OPTION ) );
	}
}
