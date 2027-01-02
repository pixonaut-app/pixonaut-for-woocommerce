<?php
/**
 * Frees the slugs of the pages of products already in the trash.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\TrashedPages;

/**
 * A product in the trash frees its pages' slugs since this version
 * (`Pages\TrashedPages`). Before, its rows kept them, so a product
 * restored later that had one got a suffix (`-2`). This frees those of
 * every product in the trash now, as going to the trash would have.
 */
final class ReleaseTrashedPageSlugs implements Migration {

	public function version(): int {
		return 26;
	}

	public function up(): void {
		foreach ( PageTable::trashed_holding() as $product_id ) {
			TrashedPages::release( $product_id );
		}
	}
}
