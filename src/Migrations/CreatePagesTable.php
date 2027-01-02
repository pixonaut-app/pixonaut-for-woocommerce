<?php
/**
 * Creates the pages table, and the pages of the products that have them.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\Projection;
use RuntimeException;

/**
 * Pages have addresses of their own since this version, kept in
 * `{prefix}pixonaut_pages`. Each product's pages are made when its looks
 * are worked out next, so this queues that for every product set up
 * (`Projection::backfill`).
 */
final class CreatePagesTable implements Migration {

	public function version(): int {
		return 23;
	}

	/**
	 * @throws RuntimeException When the table is not there afterwards; the
	 *                          version is then not recorded, so the next
	 *                          request tries again.
	 */
	public function up(): void {
		PageTable::create();
		Projection::queue_backfill();
	}
}
