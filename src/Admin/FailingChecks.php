<?php
/**
 * When each product's or variation's check first failed for a passing reason.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Schema;

/**
 * One option per product or variation, so saves of several variations at
 * once each write their own row and none loses another's: holds when
 * Pixonaut first failed to check it for a passing reason, as Unix time,
 * until the check passes or fails for another reason.
 */
final class FailingChecks {

	public const PREFIX = Schema::FAILING_CHECK_PREFIX;

	/**
	 * When a product's or variation's check first failed, noting now when
	 * it is not timed yet.
	 *
	 * @param int $product_id The product or variation.
	 */
	public static function start( int $product_id ): int {
		$since = self::since( $product_id );
		if ( null !== $since ) {
			return $since;
		}
		$now = time();
		add_option( self::PREFIX . $product_id, $now, '', false );
		return $now;
	}

	/**
	 * When a product's or variation's check first failed; null when it is not timed.
	 *
	 * @param int $product_id The product or variation.
	 */
	public static function since( int $product_id ): ?int {
		$since = get_option( self::PREFIX . $product_id );
		return is_numeric( $since ) ? (int) $since : null;
	}

	/**
	 * Stops timing a product's or variation's check.
	 *
	 * @param int $product_id The product or variation.
	 */
	public static function stop( int $product_id ): void {
		if ( null !== self::since( $product_id ) ) {
			delete_option( self::PREFIX . $product_id );
		}
	}

	/**
	 * The products and variations whose check first failed at or before a time.
	 *
	 * @param int $before Unix time.
	 * @return list<int>
	 */
	public static function since_before( int $before ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- options by name prefix and value, which no options API reads; the name is the options table's primary index.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( option_value AS UNSIGNED ) <= %d",
				$wpdb->esc_like( self::PREFIX ) . '%',
				$before
			)
		);
		// phpcs:enable
		return array_values( array_map( static fn ( mixed $name ): int => (int) substr( (string) $name, strlen( self::PREFIX ) ), $names ) );
	}
}
