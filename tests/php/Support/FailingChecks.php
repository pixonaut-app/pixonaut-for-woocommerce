<?php
/**
 * Dates back when a product's check first failed for a passing reason.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Support;

use Pixonaut\WooCommerce\Admin\InvalidProductNotice;

/**
 * A check Pixonaut could not finish for a passing reason raises its notice
 * only once it has failed for `InvalidProductNotice::SHOWN_AFTER_HOURS`.
 * A test reading what such a notice says notes the failure as that old.
 */
final class FailingChecks {

	/**
	 * Notes a product's or variation's check as failing since some hours ago.
	 *
	 * @param int      $product_id A product or variation.
	 * @param int|null $hours      How many hours ago it first failed; by default just long enough for its notice.
	 */
	public static function since( int $product_id, ?int $hours = null ): void {
		$failing                = get_option( InvalidProductNotice::FAILING_OPTION, array() );
		$failing                = is_array( $failing ) ? $failing : array();
		$failing[ $product_id ] = time() - ( $hours ?? InvalidProductNotice::SHOWN_AFTER_HOURS ) * HOUR_IN_SECONDS;
		update_option( InvalidProductNotice::FAILING_OPTION, $failing, false );
	}
}
