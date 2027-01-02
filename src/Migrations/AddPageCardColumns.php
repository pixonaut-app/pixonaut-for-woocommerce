<?php
/**
 * Pages are listed as cards.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\Projection;
use RuntimeException;

/**
 * A product with pages is listed once per page it sells since this
 * version, in an order kept beside each page (`Pages\PageCards`). This
 * adds those columns and works out every product's looks again, which
 * ranks its pages and takes away the card rows it had as a split product.
 */
final class AddPageCardColumns implements Migration {

	public function version(): int {
		return 24;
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
