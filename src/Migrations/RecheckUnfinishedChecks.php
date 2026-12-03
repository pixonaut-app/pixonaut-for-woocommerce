<?php
/**
 * Re-checks every product or variation stored with a check Pixonaut could not finish.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Catalogue\InvalidReason;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Catalogue\VariationSize;

/**
 * Picking a variation's blank variant, by the shop tool or by generating
 * variations, used to store a print size Pixonaut could not judge, such as
 * one it refused for too many requests, without queueing its re-check, so
 * the variation stayed unsellable until someone saved it again. Queues the
 * re-check of every product or variation whose setup or print size waits
 * for a check.
 */
final class RecheckUnfinishedChecks implements Migration {

	/**
	 * The reasons stored for a check that waits to be made again.
	 */
	private const UNFINISHED = array( InvalidReason::CHECK_FAILED, InvalidReason::CHECK_PENDING );

	public function version(): int {
		return 20;
	}

	/**
	 * @throws MigrationPostponed When the database refused the query, or a re-check could not be queued; the next try queues them all again.
	 */
	public function up(): void {
		$ids = self::waiting();
		foreach ( array_chunk( $ids, ProductRecheck::BATCH ) as $batch ) {
			if ( ! ProductRecheck::queue_soon( $batch ) ) {
				throw new MigrationPostponed( 'The re-check of products whose check was not finished could not be queued.' );
			}
		}
	}

	/**
	 * The products and variations whose setup or print size waits for a check.
	 *
	 * @return list<int>
	 * @throws MigrationPostponed When the database refused the query.
	 */
	private static function waiting(): array {
		global $wpdb;
		$keys    = array( ProductConfig::META_KEY, VariationSize::META_KEY );
		$reasons = array_map( static fn ( string $reason ): string => '%' . $wpdb->esc_like( '"' . $reason . '"' ) . '%', self::UNFINISHED );
		$keys_in = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$likes   = implode( ' OR ', array_fill( 0, count( $reasons ), 'meta_value LIKE %s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- No meta query matches a value inside a JSON document; a placeholder per key and reason.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( {$keys_in} ) AND ( {$likes} ) ORDER BY post_id",
				array_merge( $keys, $reasons )
			)
		);
		// phpcs:enable
		if ( '' !== $wpdb->last_error ) {
			throw new MigrationPostponed( esc_html( 'Products whose check was not finished could not be found: ' . $wpdb->last_error ) );
		}
		return array_values( array_map( 'intval', $ids ) );
	}
}
