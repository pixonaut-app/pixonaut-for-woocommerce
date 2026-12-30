<?php
/**
 * A lock kept as an option row.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration;

use Pixonaut\WooCommerce\OptionLock;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use WP_UnitTestCase;

/**
 * Under a shared cache another process left stale, a lock is taken, refused
 * and given up by what the table holds.
 */
final class OptionLockTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private const OPTION = 'pixonaut_wc_test_lock';

	private const TTL_SECONDS = 60;

	private const NOW = 1_800_000_000;

	public function set_up(): void {
		parent::set_up();
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		parent::tear_down();
	}

	public function test_a_free_lock_is_taken_and_held_from_now(): void {
		$this->assertSame( (string) self::NOW, OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW ) );
		$this->assertSame( (string) self::NOW, self::stored( self::OPTION ) );
	}

	public function test_a_lock_held_elsewhere_the_cache_missed_is_refused(): void {
		self::written_elsewhere( self::OPTION, (string) ( self::NOW - 1 ) );

		$this->assertNull( OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW ) );
		$this->assertSame( (string) ( self::NOW - 1 ), self::stored( self::OPTION ) );
	}

	public function test_a_lock_held_past_its_lifetime_is_taken_over(): void {
		self::written_elsewhere( self::OPTION, (string) ( self::NOW - self::TTL_SECONDS ) );

		$this->assertSame( (string) self::NOW, OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW ) );
		$this->assertSame( (string) self::NOW, self::stored( self::OPTION ) );
	}

	public function test_a_lock_whose_value_is_no_time_is_taken_over(): void {
		self::written_elsewhere( self::OPTION, '' );

		$this->assertSame( (string) self::NOW, OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW ) );
	}

	public function test_a_lock_holding_what_is_no_time_is_taken_over(): void {
		foreach ( array( false, 'abc', array( 1 ) ) as $value ) {
			self::written_elsewhere( self::OPTION, $value );

			$this->assertSame( (string) self::NOW, OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW ), (string) wp_json_encode( $value ) );
		}
	}

	public function test_giving_up_a_lock_taken_over_meanwhile_leaves_the_new_holder_s(): void {
		$held = OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW );
		$this->assertNotNull( $held );
		self::changed_elsewhere( self::OPTION, $held, (string) ( self::NOW + self::TTL_SECONDS ) );

		OptionLock::release( self::OPTION, $held );

		$this->assertSame( (string) ( self::NOW + self::TTL_SECONDS ), self::stored( self::OPTION ) );
	}

	public function test_a_lock_given_up_is_free_again(): void {
		$held = OptionLock::take( self::OPTION, self::TTL_SECONDS, self::NOW );
		$this->assertNotNull( $held );

		OptionLock::release( self::OPTION, $held );

		$this->assertNull( self::stored( self::OPTION ) );
		$this->assertFalse( get_option( self::OPTION ) );
	}
}
