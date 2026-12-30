<?php
/**
 * Checks, after an update, that Pixonaut still has what each linked product names.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use Pixonaut\WooCommerce\OptionRows;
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
 * @phpstan-type Progress array{done: list<string>, tries: array<string, int>, findings: list<Finding>, unchecked: array<string, string>}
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
	 * Reads of one blank before it is reported as not checked. When the
	 * failure is not about the blank (Pixonaut unreachable, the store
	 * refused, a server error), every blank not yet read is reported with
	 * it, so an outage costs one blank's tries, not every blank's.
	 */
	public const MAX_TRIES = 6;

	/**
	 * The code a failure that is not Pixonaut's answer is reported with.
	 */
	public const FAILED = 'failed';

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

	private const FIRST_CLIENT_ERROR = 400;

	private const FIRST_SERVER_ERROR = 500;

	/**
	 * Refusals of the store itself, not of one blank: unauthorised,
	 * forbidden, too many requests.
	 */
	private const ACCESS_STATUSES = array( 401, 403, 429 );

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
		OptionRows::write( self::OPTION, self::fresh() );
	}

	/**
	 * Queues the job while a check is asked for and no job waits or runs.
	 */
	public static function queue(): void {
		if ( ! is_array( OptionRows::read( self::OPTION ) ) || ! function_exists( 'as_enqueue_async_action' ) || as_has_scheduled_action( self::HOOK ) ) {
			return;
		}
		as_enqueue_async_action( self::HOOK, array(), Schema::ACTION_GROUP, true );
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
		$stored = null === $this->stored ? StoredIds::read() : ( $this->stored )();
		$blanks = self::blanks( $stored );
		if ( array() === $blanks ) {
			// No product is linked to a blank, as on a fresh install: nothing to report.
			OptionRows::delete( self::OPTION );
			$this->logger->info( 'After the update, no product is linked to a blank, so none was checked.' );
			return;
		}
		$pending = array_values( array_diff( array_keys( $blanks ), $progress['done'] ) );
		foreach ( array_slice( $pending, 0, self::BLANKS_PER_JOB ) as $blank ) {
			if ( in_array( $blank, $progress['done'], true ) ) {
				continue;
			}
			try {
				$found = $this->check( $blank, $blanks[ $blank ] );
			} catch ( \Throwable $error ) {
				$code  = $error instanceof ApiException ? $error->errorCode : self::FAILED;
				$tries = ( $progress['tries'][ $blank ] ?? 0 ) + 1;
				if ( $tries < self::MAX_TRIES ) {
					$progress['tries'][ $blank ] = $tries;
					OptionRows::write( self::OPTION, $progress );
					as_schedule_single_action( time() + self::RETRY_SECONDS, self::HOOK, array(), Schema::ACTION_GROUP, true );
					return;
				}
				foreach ( self::about_the_blank( $error ) ? array( $blank ) : array_diff( $pending, $progress['done'] ) as $unread ) {
					$progress['unchecked'][ $unread ] = $code;
					$progress['done'][]               = $unread;
				}
				unset( $progress['tries'][ $blank ] );
				OptionRows::write( self::OPTION, $progress );
				continue;
			}
			$progress['findings'] = array_merge( $progress['findings'], $found );
			$progress['done'][]   = $blank;
			unset( $progress['tries'][ $blank ] );
			OptionRows::write( self::OPTION, $progress );
		}
		if ( array() !== array_diff( array_keys( $blanks ), $progress['done'] ) ) {
			as_enqueue_async_action( self::HOOK, array(), Schema::ACTION_GROUP, true );
			return;
		}
		OptionRows::delete( self::OPTION );
		$this->report( $progress, $stored );
	}

	/**
	 * Whether a failure to read a blank is about that blank alone: an answer
	 * refusing it, other than for the store's access, its pace or a server
	 * error. Otherwise no other blank would be read either.
	 *
	 * @param \Throwable $error The failure.
	 */
	private static function about_the_blank( \Throwable $error ): bool {
		return $error instanceof ApiException
			&& $error->status >= self::FIRST_CLIENT_ERROR && $error->status < self::FIRST_SERVER_ERROR
			&& ! in_array( $error->status, self::ACCESS_STATUSES, true );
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
			$deleted  = ProductLinker::is_deleted( $catalogue->blank( $blank ) );
			$mockups  = $deleted ? null : $catalogue->mockups_with_views( $blank );
			$variants = $deleted ? array() : $catalogue->variants( $blank );
		} catch ( ApiException $error ) {
			if ( 'not_found' !== $error->errorCode ) {
				throw $error;
			}
			$deleted = true;
		}
		if ( $deleted || null === $mockups ) {
			// A deleted blank answers with `deleted` set; no product can be sold on it.
			return array_map(
				static fn ( int $post ): array => self::finding( $post, self::WHERE_BLANK, self::MISSING_BLANK, $blank, $blank ),
				$linked['posts']
			);
		}
		$views = self::views( array_merge( $mockups['placements'], array( array( 'views' => $mockups['views'] ) ) ) );
		$shown = array_flip( array_filter( array_column( $variants, 'ref' ), 'is_string' ) );
		$found = array();
		foreach ( $linked['entries'] as $entry ) {
			$post  = (int) ( $entry['variationId'] ?? $entry['productId'] );
			$where = (string) $entry['where'];
			$ref   = $entry['variantRef'];
			$view  = $entry['viewId'];
			$photo = $entry['photoId'];
			if ( Place::VARIANT === $where && is_string( $ref ) && ! isset( $shown[ $ref ] ) ) {
				$found[] = self::finding( $post, $where, self::MISSING_VARIANT, $ref, $blank );
			} elseif ( is_string( $view ) && ProductConfig::DESIGN_VIEW !== $view && ! isset( $views[ $view ] ) ) {
				// Not checked against the views the variant has a photo in: a variant without one is shown on the view's main photo (`standIn`).
				$found[] = self::finding( $post, $where, self::MISSING_VIEW, $view, $blank );
			} elseif ( is_string( $view ) && is_string( $photo ) && isset( $views[ $view ] ) && ! in_array( $photo, $views[ $view ], true ) ) {
				$found[] = self::finding( $post, $where, self::MISSING_PHOTO, $photo, $blank );
			}
		}
		return $found;
	}

	/**
	 * The ids of the blank's photos, by its views' ids.
	 *
	 * @param list<array<string, mixed>> $placements A mockups answer's `placements`, and its `views` that show several placements as one more.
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
			$blank = self::sold( $stored, $post ) ? $stored->blank_of( $post ) : null;
			if ( null !== $blank ) {
				$blanks[ $blank ]['posts'][]   = $post;
				$blanks[ $blank ]['entries'] ??= array();
			}
		}
		foreach ( ShopIdList::of( $stored, '', '' )['entries'] as $entry ) {
			if ( self::sold( $stored, (int) ( $entry['variationId'] ?? $entry['productId'] ) ) ) {
				$blanks[ $entry['blankId'] ]['entries'][] = $entry;
				$blanks[ $entry['blankId'] ]['posts']   ??= array();
			}
		}
		ksort( $blanks );
		// A blank id of digits alone became an integer key.
		return array_combine( array_map( 'strval', array_keys( $blanks ) ), $blanks );
	}

	/**
	 * Whether a product or variation is one the shop can sell: not in the
	 * trash, and a variation of a product that is still there.
	 *
	 * @param StoredIds $stored The shop's rows.
	 * @param int       $post   The post.
	 */
	private static function sold( StoredIds $stored, int $post ): bool {
		$row = $stored->post( $post );
		if ( null === $row || 'trash' === get_post_status( $post ) ) {
			return false;
		}
		return StoredIds::VARIATION_TYPE !== $row['type'] || ( StoredIds::PRODUCT_TYPE === $row['parent_type'] && 'trash' !== get_post_status( $row['parent'] ) );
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
			if ( null !== $row && self::sold( $stored, $post ) && null !== $stored->blank_of( $post ) ) {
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
		$progress = OptionRows::read( self::OPTION );
		if ( ! is_array( $progress ) ) {
			return null;
		}
		$progress = array_merge( self::fresh(), array_intersect_key( $progress, self::fresh() ) );
		if ( ! is_array( $progress['tries'] ) ) {
			$progress['tries'] = array();
		}
		return $progress;
	}

	/**
	 * @return Progress
	 */
	private static function fresh(): array {
		return array(
			'done'      => array(),
			'tries'     => array(),
			'findings'  => array(),
			'unchecked' => array(),
		);
	}
}
