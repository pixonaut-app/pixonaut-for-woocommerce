<?php
/**
 * Checks every linked product against what Pixonaut has after the update.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Catalogue\LinkCheck;

/**
 * Pixonaut keeps its blanks in a new way since this version, without
 * scenes and with a print sheet for each size. Drops the answers kept
 * about blanks and the kept product pages, and asks for the check of every
 * linked product (`LinkCheck`), which reports what it cannot find and
 * changes nothing.
 */
final class CheckLinkedProducts implements Migration {

	public function version(): int {
		return 21;
	}

	public function up(): void {
		LinkCheck::ask();
	}
}
