<?php
/**
 * Checks, after an update, that Pixonaut still has what each linked product names.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use Closure;
use Pixonaut\WooCommerce\Admin\Notices;
use Pixonaut\WooCommerce\Api\Catalogue;
use Pixonaut\WooCommerce\Conversion\Place;
use Pixonaut\WooCommerce\Conversion\ShopIdList;
use Pixonaut\WooCommerce\Conversion\StoredIds;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Storefront\ProductPageCache;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;

/**
 * An update can follow a change of how Pixonaut keeps its blanks: a view,
 * photo or variant a product names may then be gone. Asked for by the
 * update (`ask()`), a job reads each blank the shop's products and
 * variations name, its mockups and its variants, a few blanks a run, and
 * lists every place that names a blank, variant, view or photo Pixonaut
 * does not have. Once all are read, the list goes to the Pixonaut log and
 * to a notice naming the products to open.
 *
 * It reads and reports, nothing more: no price, stock, attribute, product
 * setting or order is changed, and no picture is drawn.
 *
 * @phpstan-type Finding array{product: int, variation: int|null, where: string, missing: string, id: string, blank: string}
 * @phpstan-type Progress array{done: list<string>, tries: int, findings: list<Finding>, unchecked: array<string, string>}
 */
final class LinkCheck {

	public const HOOK = 'pixonaut_wc_link_check';

	public const OPTION = Schema::LINK_CHECK_OPTION;

	/**
	 * The notice's key: a later check replaces the notice of the one before.
	 */
	public const NOTICE = 'link_check';

	/**
	 * Blanks one job reads: three reads each, so a run stays well inside
	 * Action Scheduler's time limit however slow Pixonaut answers.
	 */
	public const BLANKS_PER_JOB = 10;

	/**
	 * Wait before a blank Pixonaut could not answer for is read again: ten
	 * minutes. Written out, as WordPress's time constants are not defined
	 * where a class constant is first read in the unit suite.
	 */
	public const RETRY_SECONDS = 600;

	/**
	 * Reads of one blank before it is reported as not checked.
	 */
	public const MAX_TRIES = 6;

	/**
	 * Places the notice names one by one; the log names them all.
	 */
	public const NAMED_IN_NOTICE = 10;

	/**
	 * Where a post names its blank, as the log and the report name it.
	 */
	public const WHERE_BLANK = 'blankId';

	public const MISSING_BLANK = 'blank';

	public const MISSING_VARIANT = 'variant';

	public const MISSING_VIEW = 'view';

	public const MISSING_PHOTO = 'photo';

	/**
	 * @param Closure         $catalogue `fn(): Catalogue`, made once a job needs it.
	 * @param Notices         $notices   Shows the report.
	 * @param LoggerInterface $logger    Logs each place not found.
	 * @param Closure|null    $stored    `fn(): StoredIds`; `StoredIds::read()` when null.
	 */
	public function __construct(
		private readonly Closure $catalogue,
		private readonly Notices $notices,
		private readonly LoggerInterface $logger,
		private readonly ?Closure $stored = null,
	) {
	}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ), 10, 0 );
		add_action( 'action_scheduler_init', array( self::class, 'queue' ) );
	}

	/**
	 * Drops the cached answers about blanks and the kept product pages, so
	 * nothing read before the update is shown, and asks for the check from
	 * the first blank.
	 */
	public static function ask(): void {
		CatalogueCache::flush_all();
		ProductPageCache::forget_all();
		update_option( self::OPTION, self::fresh(), false );
	}

	/**
	 * Queues the job while a check is asked for and no job waits or runs.
	 */
	public static function queue(): void {
		if ( ! is_array( get_option( self::OPTION ) ) || ! function_exists( 'as_enqueue_async_action' ) || as_has_scheduled_action( self::HOOK ) ) {
			return;
		}
		as_enqueue_async_action( self::HOOK, array(), Schema::ACTION_GROUP );
	}

	/**
	 * Reads the next blanks, and reports once every blank was read. A blank
	 * Pixonaut cannot answer for is read again later; after `MAX_TRIES` it
	 * is reported as not checked.
	 */
	public function run(): void {
		$progress = self::progress();
		if ( null === $progress ) {
			return;
		}
		$stored  = null === $this->stored ? StoredIds::read() : ( $this->stored )();
		$blanks  = self::blanks( $stored );
		$pending = array_values( array_diff( array_keys( $blanks ), $progress['done'] ) );
		foreach ( array_slice( $pending, 0, self::BLANKS_PER_JOB ) as $blank ) {
			try {
				$found = $this->check( $blank, $blanks[ $blank ] );
			} catch ( ApiException $error ) {
				if ( ++$progress['tries'] < self::MAX_TRIES ) {
					update_option( self::OPTION, $progress, false );
					as_schedule_single_action( time() + self::RETRY_SECONDS, self::HOOK, array(), Schema::ACTION_GROUP );
					return;
				}
				$progress['unchecked'][ $blank ] = $error->errorCode;
				$found                           = array();
			}
			$progress['findings'] = array_merge( $progress['findings'], $found );
			$progress['done'][]   = $blank;
			$progress['tries']    = 0;
			update_option( self::OPTION, $progress, false );
		}
		if ( count( $pending ) > self::BLANKS_PER_JOB ) {
			as_enqueue_async_action( self::HOOK, array(), Schema::ACTION_GROUP );
			return;
		}
		delete_option( self::OPTION );
		$this->report( $progress, $stored );
	}

	/**
	 * The places that name what Pixonaut does not have of the blank.
	 *
	 * @param string                                                       $blank  The blank.
	 * @param array{posts: list<int>, entries: list<array<string, mixed>>} $linked The posts naming it, and their places.
	 * @return list<Finding>
	 * @throws ApiException When Pixonaut refused otherwise than for an unknown blank, or could not be reached.
	 */
	private function check( string $blank, array $linked ): array {
		$catalogue = ( $this->catalogue )();
		assert( $catalogue instanceof Catalogue );
		try {
			$catalogue->blank( $blank );
			$views    = self::views( $catalogue->mockups( $blank ) );
			$variants = array_column( $catalogue->variants( $blank ), 'ref' );
		} catch ( ApiException $error ) {
			if ( 'not_found' !== $error->errorCode ) {
				throw $error;
			}
			return array_map(
				static fn ( int $post ): array => self::finding( $post, self::WHERE_BLANK, self::MISSING_BLANK, $blank, $blank ),
				$linked['posts']
			);
		}
		$found = array();
		foreach ( $linked['entries'] as $entry ) {
			$post  = (int) ( $entry['variationId'] ?? $entry['productId'] );
			$where = (string) $entry['where'];
			$ref   = $entry['variantRef'];
			$view  = $entry['viewId'];
			$photo = $entry['photoId'];
			if ( Place::VARIANT === $where && is_string( $ref ) && ! in_array( $ref, $variants, true ) ) {
				$found[] = self::finding( $post, $where, self::MISSING_VARIANT, $ref, $blank );
			} elseif ( is_string( $view ) && ProductConfig::DESIGN_VIEW !== $view && ! isset( $views[ $view ] ) ) {
				$found[] = self::finding( $post, $where, self::MISSING_VIEW, $view, $blank );
			} elseif ( is_string( $view ) && is_string( $photo ) && isset( $views[ $view ] ) && ! in_array( $photo, $views[ $view ], true ) ) {
				$found[] = self::finding( $post, $where, self::MISSING_PHOTO, $photo, $blank );
			}
		}
		return $found;
	}

	/**
	 * The ids of the blank's photos, by its views' ids: those of each
	 * placement, and those that show several placements on one photo.
	 *
	 * @param list<array<string, mixed>> $placements A mockups answer's `placements`.
	 * @return array<string, list<string>>
	 */
	private static function views( array $placements ): array {
		$views = array();
		foreach ( $placements as $placement ) {
			foreach ( is_array( $placement['views'] ?? null ) ? $placement['views'] : array() as $view ) {
				if ( is_array( $view ) && is_string( $view['id'] ?? null ) ) {
					$photos               = is_array( $view['photos'] ?? null ) ? $view['photos'] : array();
					$views[ $view['id'] ] = array_merge(
						$views[ $view['id'] ] ?? array(),
						array_values( array_filter( array_map( static fn ( mixed $photo ): ?string => is_array( $photo ) && is_string( $photo['id'] ?? null ) ? $photo['id'] : null, $photos ) ) )
					);
				}
			}
		}
		return $views;
	}

	/**
	 * Each blank the shop's products and variations name, with the posts
	 * naming it and their places, from the list the blank conversion reads.
	 *
	 * @param StoredIds $stored The shop's rows.
	 * @return array<string, array{posts: list<int>, entries: list<array<string, mixed>>}>
	 */
	private static function blanks( StoredIds $stored ): array {
		$blanks = array();
		foreach ( array_keys( $stored->posts() ) as $post ) {
			$blank = $stored->blank_of( $post );
			if ( null !== $blank ) {
				$blanks[ $blank ]['posts'][]   = $post;
				$blanks[ $blank ]['entries'] ??= array();
			}
		}
		foreach ( ShopIdList::of( $stored, '', '' )['entries'] as $entry ) {
			$blanks[ $entry['blankId'] ]['entries'][] = $entry;
			$blanks[ $entry['blankId'] ]['posts']   ??= array();
		}
		ksort( $blanks );
		return $blanks;
	}

	/**
	 * Logs every place not found, and shows the notice.
	 *
	 * @param array     $progress The finished check.
	 * @param StoredIds $stored   The shop's rows.
	 * @phpstan-param Progress $progress
	 */
	private function report( array $progress, StoredIds $stored ): void {
		$products = array();
		foreach ( array_keys( $stored->posts() ) as $post ) {
			$row = $stored->post( $post );
			if ( null !== $row && null !== $stored->blank_of( $post ) ) {
				$products[ StoredIds::VARIATION_TYPE === $row['type'] ? $row['parent'] : $post ] = true;
			}
		}
		$products = count( $products );
		$findings = $progress['findings'];
		$this->logger->info( sprintf( 'After the update, the blanks of %d linked products were checked: %d places name what Pixonaut does not have, %d blanks could not be read. Nothing was changed.', $products, count( $findings ), count( $progress['unchecked'] ) ) );
		foreach ( $findings as $finding ) {
			$this->logger->warning( sprintf( 'Product %d%s, %s: Pixonaut has no %s %s on blank %s.', $finding['product'], null === $finding['variation'] ? '' : ' variation ' . $finding['variation'], $finding['where'], $finding['missing'], $finding['id'], $finding['blank'] ) );
		}
		foreach ( $progress['unchecked'] as $blank => $code ) {
			$this->logger->warning( sprintf( 'Blank %s could not be read (%s), so its products were not checked.', $blank, $code ) );
		}
		$this->notices->add( self::NOTICE, LinkCheckReport::message( $products, $findings, count( $progress['unchecked'] ) ), array() === $findings && array() === $progress['unchecked'] ? 'success' : 'warning' );
	}

	/**
	 * @param int    $post    The product or variation naming it.
	 * @param string $where   Where it names it.
	 * @param string $missing What is not found, one of the `MISSING_*`.
	 * @param string $id      Its id.
	 * @param string $blank   The blank.
	 * @return Finding
	 */
	private static function finding( int $post, string $where, string $missing, string $id, string $blank ): array {
		$parent       = wp_get_post_parent_id( $post );
		$is_variation = StoredIds::VARIATION_TYPE === get_post_type( $post );
		return array(
			'product'   => $is_variation && $parent ? $parent : $post,
			'variation' => $is_variation ? $post : null,
			'where'     => $where,
			'missing'   => $missing,
			'id'        => $id,
			'blank'     => $blank,
		);
	}

	/**
	 * The check as asked for, or null when none is.
	 *
	 * @return Progress|null
	 */
	private static function progress(): ?array {
		$progress = get_option( self::OPTION );
		if ( ! is_array( $progress ) ) {
			return null;
		}
		return array_merge( self::fresh(), array_intersect_key( $progress, self::fresh() ) );
	}

	/**
	 * @return Progress
	 */
	private static function fresh(): array {
		return array(
			'done'      => array(),
			'tries'     => 0,
			'findings'  => array(),
			'unchecked' => array(),
		);
	}
}
