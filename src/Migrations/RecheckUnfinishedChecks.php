<?php
/**
 * Re-checks every product or variation stored with a check Pixonaut did not finish.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Schema;

/**
 * Picking a variation's blank variant, by the shop tool or by generating
 * variations, used to store a print size Pixonaut could not judge, such as
 * one it refused for too many requests, without queueing its re-check, so
 * the variation stayed unsellable until someone saved it again. Asks for
 * the re-check of every product or variation whose setup or print size
 * waits for a check, queued a page at a time once Action Scheduler runs
 * (`ProductRecheck::queue_backfill()`). A re-check of every product already
 * asked for covers them, and is left as it is.
 */
final class RecheckUnfinishedChecks implements Migration {

	public function version(): int {
		return 20;
	}

	public function up(): void {
		if ( false === get_option( Schema::VARIANTS_BACKFILL_OPTION ) ) {
			update_option( Schema::VARIANTS_BACKFILL_OPTION, ProductRecheck::BACKFILL_UNFINISHED, false );
		}
	}
}
