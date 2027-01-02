<?php
/**
 * Reports a product and a page sharing an address.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;

/**
 * `PageSlugs` keeps a page's slug and a product's apart whichever is made
 * second. What gets past it (a slug written straight to the database, an
 * import that skips WordPress's slug check) leaves one address for two
 * things, and the page wins it. Once a night this looks for any such
 * overlap and logs each, naming the product that lost its address. It
 * also logs a slug still held for a product that is not there to use it.
 */
final class PageAudit {

	/**
	 * Action Scheduler hook of the nightly audit.
	 */
	public const ACTION = 'pixonaut_wc_pages_audit';

	public const GROUP = Schema::ACTION_GROUP;

	/**
	 * Overlaps one audit reports, at most.
	 */
	private const MAX_REPORTED = 100;

	/**
	 * @param LoggerInterface $logger Where overlaps are reported.
	 */
	public function __construct( private readonly LoggerInterface $logger ) {
	}

	public function register(): void {
		add_action( self::ACTION, array( $this, 'audit' ), 10, 0 );
		add_action( 'action_scheduler_init', array( $this, 'schedule' ), 10, 0 );
	}

	/**
	 * Keeps the nightly audit scheduled.
	 */
	public function schedule(): void {
		if ( ! as_has_scheduled_action( self::ACTION, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::ACTION, array(), self::GROUP );
		}
	}

	/**
	 * The nightly job.
	 */
	public function audit(): void {
		$this->run();
		$this->held();
	}

	/**
	 * Logs each address a page and a product share.
	 *
	 * @return list<array{slug: string, lang: string, product_id: int, post_id: int}> The overlaps found.
	 */
	public function run(): array {
		$shadowed = PageTable::shadowed( self::MAX_REPORTED );
		foreach ( $shadowed as $overlap ) {
			$this->logger->warning(
				sprintf( 'A page of product %1$d has the address “%2$s”, which product %3$d has or had too: the page answers it. Give one of them another address.', $overlap['product_id'], $overlap['slug'], $overlap['post_id'] ),
				$overlap
			);
		}
		return $shadowed;
	}

	/**
	 * Logs each slug held for a product in the trash, which should have
	 * freed it (`TrashedPages`), and each held for a product deleted that
	 * another product was given a suffix for.
	 *
	 * @return list<array{slug: string, lang: string, product_id: int, post_id: int}> The slugs found; `post_id` the product given a suffix, 0 for none.
	 */
	public function held(): array {
		$held = PageTable::held_for_removed( self::MAX_REPORTED );
		foreach ( $held as $one ) {
			$this->logger->warning(
				0 === $one['post_id']
					? sprintf( 'A page of product %1$d, which is in the trash, still holds the address “%2$s”, so no other product can have it.', $one['product_id'], $one['slug'] )
					: sprintf( 'A page of product %1$d, which was deleted, holds the address “%2$s”, so product %3$d was given another. Give product %3$d its address back, or leave the page answering 410.', $one['product_id'], $one['slug'], $one['post_id'] ),
				$one
			);
		}
		return $held;
	}
}
