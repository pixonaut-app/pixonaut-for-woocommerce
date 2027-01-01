<?php
/**
 * Works out the themes of every product set up before the update.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Themes\Projection;

/**
 * Products sell their templates' themes as pages since this version. A
 * product set up before it has no record of them until it is saved or
 * checked again, so this queues the projection of every product with a
 * configuration, a page at a time (`Projection::backfill`).
 */
final class ProjectProductThemes implements Migration {

	public function version(): int {
		return 22;
	}

	public function up(): void {
		Projection::queue_backfill();
	}
}
