<?php
/**
 * Drops the page templates configurations stored while a side offered them.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Migrations;

use Pixonaut\WooCommerce\Catalogue\InvalidReason;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductIndex;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Schema;

/**
 * A side once offered other templates for a book's pages (`pageTemplates`);
 * Pixonaut now lays every page in the side's own template's layouts. A
 * configuration read now drops them, but what was stored with them stays
 * until the product is saved again: the index still names the templates
 * (`ProductIndex`), which reports the product as using them, and a setup
 * refused for its page templates stays unsellable. So each product and
 * variation stored with page templates, or refused for them, is written
 * again as it reads now, and reindexed. One refused for them is stored as
 * not checked (`InvalidReason::CHECK_FAILED`), and the re-check of every
 * setup waiting for a check is asked for, queued once Action Scheduler
 * runs: a re-check of every product already asked for covers them too.
 * Post meta API only: migrations run before WooCommerce's product classes
 * may be loaded.
 */
final class DropPageTemplates implements Migration {

	/**
	 * Products read per query.
	 */
	private const BATCH = 200;

	/**
	 * The reasons a setup was refused for its page templates, whose checks
	 * are gone.
	 */
	private const RETIRED_REASONS = array( 'page_templates_not_paged', 'page_template_ratio', 'duplicate_page_template', 'too_many_page_templates' );

	public function version(): int {
		return 25;
	}

	public function up(): void {
		$refused = false;
		$after   = 0;
		do {
			$ids  = ProductIndex::configured( $after, self::BATCH );
			$full = self::BATCH === count( $ids );
			foreach ( $ids as $product_id ) {
				$refused = self::rewrite( $product_id ) || $refused;
				$after   = $product_id;
			}
		} while ( $full );
		if ( $refused && false === get_option( Schema::VARIANTS_BACKFILL_OPTION ) ) {
			update_option( Schema::VARIANTS_BACKFILL_OPTION, ProductRecheck::BACKFILL_UNFINISHED, false );
		}
	}

	/**
	 * Writes one product's or variation's configuration again when it holds
	 * page templates or was refused for them, and reindexes it.
	 *
	 * @param int $product_id The product or variation.
	 * @return bool Whether it was refused for its page templates.
	 */
	private static function rewrite( int $product_id ): bool {
		$raw  = get_post_meta( $product_id, ProductConfig::META_KEY, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || ( is_int( $data['v'] ?? null ) && $data['v'] > ProductConfig::SCHEMA_VERSION ) ) {
			// A newer plugin version's configuration is not this one's to change.
			return false;
		}
		$reason  = is_array( $data['validity'] ?? null ) ? ( $data['validity']['reason'] ?? null ) : null;
		$refused = in_array( $reason, self::RETIRED_REASONS, true );
		if ( ! $refused && ! self::holds_page_templates( $data ) ) {
			return false;
		}
		$config = ProductConfig::from_json( $raw );
		if ( $refused ) {
			$config = $config->with_validity( false, InvalidReason::CHECK_FAILED );
		}
		// Only over the document read: one saved meanwhile is already written as it reads now.
		if ( ! update_post_meta( $product_id, ProductConfig::META_KEY, wp_slash( $config->to_json() ), $raw ) ) {
			return false;
		}
		delete_post_meta( $product_id, ProductIndex::TEMPLATE_META );
		delete_post_meta( $product_id, ProductIndex::BLANK_META );
		foreach ( ProductIndex::entries( $config ) as list( $key, $value ) ) {
			add_post_meta( $product_id, $key, $value );
		}
		return $refused;
	}

	/**
	 * Whether a stored configuration has a side with page templates.
	 *
	 * @param array<mixed> $data The stored document.
	 */
	private static function holds_page_templates( array $data ): bool {
		foreach ( is_array( $data['sides'] ?? null ) ? $data['sides'] : array() as $side ) {
			if ( is_array( $side ) && is_array( $side['pageTemplates'] ?? null ) && array() !== $side['pageTemplates'] ) {
				return true;
			}
		}
		return false;
	}
}
