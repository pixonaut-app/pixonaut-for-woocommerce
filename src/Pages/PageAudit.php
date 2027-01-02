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
 * overlap and logs each, naming the product that lost its address.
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
}
