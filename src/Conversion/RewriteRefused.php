<?php
/**
 * Why a rewrite of the shop's blank ids writes nothing.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use RuntimeException;

/**
 * Thrown before the first write: the report is not of this shop, names a
 * product or variation it does not have, or cannot be written as it asks.
 * Its message says which, by ids alone.
 */
final class RewriteRefused extends RuntimeException {
}
