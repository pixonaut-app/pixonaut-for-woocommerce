<?php
/**
 * A time the store holds a kind of request back until, kept in an option.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api;

/**
 * Pixonaut names how long to wait when it refuses a request for too many
 * requests. The wait is one for the whole store, so every request and
 * background job holds back together; several can be refused at once, and
 * the latest time any of them was told stands.
 */
final class SlowedUntil {

	/**
	 * When the store may ask again, as Unix time; null when it may now. Read
	 * from the database each time: another process notes a wait, and a
	 * runner or drain that read none before would keep asking through it
	 * from its own request's option cache.
	 *
	 * @param string $option The option the time is kept in.
	 */
	public static function of( string $option ): ?int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the option cache of a long request is what this must not read.
		$until = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		return $until > time() ? $until : null;
	}

	/**
	 * When the store may ask again, as this request read it: for a page or
	 * a message, which a short request shows at once, and which asks nothing.
	 *
	 * @param string $option The option the time is kept in.
	 */
	public static function as_read( string $option ): ?int {
		$until = (int) get_option( $option, 0 );
		return $until > time() ? $until : null;
	}

	/**
	 * Holds back until a time, leaving a later one noted as it is.
	 *
	 * @param string $option The option the time is kept in.
	 * @param int    $until  The time, as Unix time.
	 */
	public static function note( string $option, int $until ): void {
		// Written in one statement that keeps the later time, as several requests can be refused at once.
		if ( 0 === self::extend( $option, $until ) && ! add_option( $option, $until, '', false ) ) {
			// Another request added it meanwhile.
			self::extend( $option, $until );
		}
		wp_cache_delete( $option, 'options' );
	}

	/**
	 * Moves the stored time on to a later one, leaving a later one as it is.
	 *
	 * @param string $option The option the time is kept in.
	 * @param int    $until  The time, as Unix time.
	 * @return int Rows changed: 0 when the option is missing or already holds as late a time.
	 */
	private static function extend( string $option, int $until ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the option API cannot compare and write in one statement; the cache is cleared by the caller.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( option_value AS UNSIGNED ) < %d", (string) $until, $option, $until ) );
	}
}
