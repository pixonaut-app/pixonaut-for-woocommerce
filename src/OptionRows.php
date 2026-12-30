<?php
/**
 * Options read and written in the table itself.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce;

use Pixonaut\WooCommerce\Catalogue\RequestCache;
use Pixonaut\WooCommerce\Storefront\ProductPageCache;

/**
 * Locks, counters and marks other processes write, read and written as rows
 * of the options table.
 *
 * `add_option()`, `get_option()` and `update_option()` answer from the
 * object cache first. Under a persistent one (Redis, Memcached) it is
 * shared by every process and can be stale: a `notoptions` entry another
 * process cached before a row was inserted hides that row, so
 * `add_option()` overwrites a lock another job holds and `get_option()`
 * misses a mark, and a cached value makes `update_option()` skip a write
 * or count on from an old number. Here each operation is one statement on
 * the table, and each write drops the option's cached copies, so a later
 * `get_option()` reads the row too.
 */
final class OptionRows {

	/**
	 * The `autoload` of a row this inserts: read when asked, never with
	 * every page.
	 */
	private const AUTOLOAD = 'off';

	/**
	 * Inserts the option, unless it is there already. Two processes never
	 * both insert it.
	 *
	 * @phpstan-impure
	 *
	 * @param string $option The option.
	 * @param string $value  Its value.
	 * @return bool Whether this inserted it.
	 */
	public static function add( string $option, string $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the cache may hide the row; its cached copies are dropped below.
		$added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", $option, $value, self::AUTOLOAD ) );
		self::written( $option );
		return 1 === $added;
	}

	/**
	 * Replaces the option's value while it still holds the one read, as a
	 * lock taken over: of two processes taking it over, one does.
	 *
	 * @phpstan-impure
	 *
	 * @param string $option   The option.
	 * @param string $expected The value read.
	 * @param string $value    The new value.
	 * @return bool Whether this replaced it.
	 */
	public static function swap( string $option, string $expected, string $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compared and replaced in one statement; its cached copies are dropped below.
		$swapped = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $option, $expected ) );
		self::written( $option );
		return 1 === $swapped;
	}

	/**
	 * The option's value as stored now; null when there is no row.
	 *
	 * @phpstan-impure
	 *
	 * @param string $option The option.
	 */
	public static function read( string $option ): mixed {
		$raw = self::raw( $option );
		return null === $raw ? null : maybe_unserialize( $raw );
	}

	/**
	 * The option's value as the row holds it, unserialized by nothing, as
	 * `swap()` and `delete_if()` compare it; null when there is no row.
	 *
	 * @phpstan-impure
	 *
	 * @param string $option The option.
	 */
	public static function raw( string $option ): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- other processes write it, and the cache may be stale.
		// A row, not get_var(), which answers null for an empty value too.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ), ARRAY_A );
		return is_array( $row ) ? (string) $row['option_value'] : null;
	}

	/**
	 * Stores the option's value, inserting it when there is no row.
	 *
	 * @param string $option The option.
	 * @param mixed  $value  Its value, serialized as `update_option()` does.
	 */
	public static function write( string $option, mixed $value ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- written whatever the cache holds; its cached copies are dropped below.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s ) ON DUPLICATE KEY UPDATE option_value = VALUES( option_value )", $option, maybe_serialize( $value ), self::AUTOLOAD ) );
		self::written( $option );
	}

	/**
	 * Counts the option on by one, from 0 when there is no row. Two
	 * processes counting at once count twice.
	 *
	 * @param string $option The option.
	 */
	public static function increment( string $option ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one atomic increment; its cached copies are dropped below.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, '1', %s ) ON DUPLICATE KEY UPDATE option_value = option_value + 1", $option, self::AUTOLOAD ) );
		self::written( $option );
	}

	/**
	 * Deletes the option.
	 *
	 * @param string $option The option.
	 */
	public static function delete( string $option ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- deleted whatever the cache holds; its cached copies are dropped below.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		self::written( $option );
	}

	/**
	 * Deletes the option while it still holds the value, as a lock given up
	 * that another process may have taken over.
	 *
	 * @param string $option   The option.
	 * @param string $expected The value it held when taken.
	 */
	public static function delete_if( string $option, string $expected ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compared and deleted in one statement; its cached copies are dropped below.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $option, $expected ) );
		self::written( $option );
	}

	/**
	 * Drops the option's cached copies, its value and its `notoptions`
	 * entry, and tells the kept product pages and this request's kept reads,
	 * as an option's write hooks would.
	 *
	 * @param string $option The option.
	 */
	private static function written( string $option ): void {
		wp_cache_delete( $option, 'options' );
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ $option ] ) ) {
			unset( $missing[ $option ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
		ProductPageCache::option_written( $option );
		RequestCache::forget_on_option( $option );
	}
}
