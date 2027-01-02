<?php
/**
 * A write to the pages table that failed.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use RuntimeException;

/**
 * The database refused a write of a product's pages for a reason other
 * than a slug or a key taken meanwhile: its message names the pages and
 * the database's error.
 */
final class PageWriteFailed extends RuntimeException {
}
