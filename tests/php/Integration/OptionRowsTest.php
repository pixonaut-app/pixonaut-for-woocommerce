<?php
/**
 * Options read and written in the table itself.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration;

use Pixonaut\WooCommerce\OptionRows;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use WP_UnitTestCase;

/**
 * Under a shared cache another process left stale, each operation answers
 * from the table, and `get_option()` reads what it wrote.
 */
final class OptionRowsTest extends WP_UnitTestCase {
	use StaleSharedCache;

	private const OPTION = 'pixonaut_wc_test_row';

	public function set_up(): void {
		parent::set_up();
		$this->share_the_cache();
	}

	public function tear_down(): void {
		$this->stop_sharing_the_cache();
		parent::tear_down();
	}

	public function test_a_row_another_process_inserted_is_not_added_again(): void {
		self::written_elsewhere( self::OPTION, 'theirs' );

		$this->assertFalse( OptionRows::add( self::OPTION, 'mine' ) );
		$this->assertSame( 'theirs', self::stored( self::OPTION ) );
		$this->assertSame( 'theirs', get_option( self::OPTION ) );
	}

	public function test_a_missing_row_is_added_once(): void {
		$this->assertTrue( OptionRows::add( self::OPTION, 'mine' ) );
		$this->assertFalse( OptionRows::add( self::OPTION, 'again' ) );
		$this->assertSame( 'mine', get_option( self::OPTION ) );
	}

	public function test_a_row_hidden_by_the_cache_is_read(): void {
		self::written_elsewhere( self::OPTION, array( 'done' => array( 'b1' ) ) );

		$this->assertSame( array( 'done' => array( 'b1' ) ), OptionRows::read( self::OPTION ) );
		$this->assertNull( OptionRows::read( 'pixonaut_wc_test_missing' ) );
	}

	public function test_a_row_holding_an_empty_value_is_read_as_empty_not_missing(): void {
		self::written_elsewhere( self::OPTION, '' );

		$this->assertSame( '', OptionRows::read( self::OPTION ) );
	}

	public function test_a_value_is_replaced_only_while_it_holds_the_one_read(): void {
		OptionRows::add( self::OPTION, '100' );

		$this->assertFalse( OptionRows::swap( self::OPTION, '99', '200' ) );
		$this->assertTrue( OptionRows::swap( self::OPTION, '100', '200' ) );
		$this->assertSame( '200', get_option( self::OPTION ) );
	}

	public function test_a_count_goes_on_from_the_stored_number_not_the_cached_one(): void {
		self::changed_elsewhere( self::OPTION, 3, 7 );

		OptionRows::increment( self::OPTION );

		$this->assertSame( '8', self::stored( self::OPTION ) );
		$this->assertSame( '8', get_option( self::OPTION ) );
	}

	public function test_a_count_starts_at_one(): void {
		OptionRows::increment( self::OPTION );

		$this->assertSame( '1', get_option( self::OPTION ) );
	}

	public function test_a_write_reaches_the_table_when_the_cache_holds_the_same_value(): void {
		self::changed_elsewhere( self::OPTION, 5, 4 );

		OptionRows::write( self::OPTION, 5 );

		$this->assertSame( '5', self::stored( self::OPTION ) );
	}

	public function test_a_lock_another_process_took_over_is_not_given_up(): void {
		OptionRows::add( self::OPTION, '100' );
		OptionRows::swap( self::OPTION, '100', '200' );

		OptionRows::delete_if( self::OPTION, '100' );
		$this->assertSame( '200', get_option( self::OPTION ) );

		OptionRows::delete_if( self::OPTION, '200' );
		$this->assertFalse( get_option( self::OPTION ) );
	}

	public function test_a_deleted_row_is_gone_from_the_cache_too(): void {
		self::changed_elsewhere( self::OPTION, 'cached', 'stored' );

		OptionRows::delete( self::OPTION );

		$this->assertNull( self::stored( self::OPTION ) );
		$this->assertFalse( get_option( self::OPTION ) );
	}
}
