<?php
/**
 * A product's pages as cards of the shop's listings.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- order items, which no WooCommerce API sums.

use Automattic\WooCommerce\Utilities\OrderUtil;
use Pixonaut\WooCommerce\Catalogue\ArchiveIndexes;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * A product with pages is listed once per page it sells, never as itself:
 * its cards are its sold pages, in one order (`ranked()`): its pins
 * (`PagePins`), as the merchant ordered them, then the others by the
 * product's sort. A capped listing shows the first of them, up to the
 * product's cap, and every pin even past it; a collection with a query of
 * its own shows the first `collection`. A product with more pages than
 * `SplitCards::MAX_CARDS` is listed as the first that many.
 *
 * Each page's place, and whether a capped listing and a collection show
 * it, are kept in its row, so a listing admits its cards in SQL
 * (`ListingPlace`), and worked out again whenever what they come from
 * changes: the product's looks (`PageRows::project()`), its card settings,
 * and, for a product sorted by popularity, its sales (`POPULARITY_HOOK`).
 * How well a page sells is the quantity of it on the store's paid orders,
 * all time: an order cancelled or refunded in full stops counting once its
 * status changes. It is counted only for a product sorted by it, and kept
 * in the rows as it was last counted otherwise. A ranking that changed a
 * row queues the archive indexes' rebuild, whose cards follow it.
 *
 * The product's default page (`PageTable::default_page()`) is its first
 * pin sold, else its first page sold in the order their names read: never
 * the one that sells best.
 */
final class PageCards {

	/**
	 * Action Scheduler hook ranking a product's pages again after its sales changed.
	 */
	public const POPULARITY_HOOK = 'pixonaut_wc_rank_pages';

	/**
	 * Arguments of `woocommerce_order_status_changed`.
	 */
	private const STATUS_ARGS = 3;

	/**
	 * The prefix WooCommerce stores order statuses with.
	 */
	private const STATUS_PREFIX = 'wc-';

	/**
	 * Attempts at a ranking job, the first included.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Wait before a ranking job's second attempt; it doubles with every attempt after.
	 */
	public const RETRY_BASE_SECONDS = 60;

	/**
	 * Arguments of `POPULARITY_HOOK`: the product and the attempt.
	 */
	private const JOB_ARGS = 2;

	/**
	 * @param LoggerInterface $logger Logs a ranking job given up on.
	 */
	public function __construct( private readonly LoggerInterface $logger ) {
	}

	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'sales_changed' ), 10, self::STATUS_ARGS );
		add_action( self::POPULARITY_HOOK, array( $this, 'run' ), 10, self::JOB_ARGS );
	}

	/**
	 * Queues the ranking of each product with pages sorted by popularity an
	 * order sold, once its order moves into or out of a paid status.
	 *
	 * @param mixed $order_id The order.
	 * @param mixed $from     The status it had.
	 * @param mixed $to       The status it has.
	 */
	public function sales_changed( mixed $order_id, mixed $from, mixed $to ): void {
		$paid = wc_get_is_paid_statuses();
		if ( in_array( $from, $paid, true ) === in_array( $to, $paid, true ) ) {
			return;
		}
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			$product_id = $item instanceof WC_Order_Item_Product ? $item->get_product_id() : 0;
			if ( $product_id > 0 && CardSettings::POPULAR === CardSettings::of( $product_id )->sort && PageUrls::has_pages( $product_id ) ) {
				self::enqueue( $product_id, 1, 0 );
			}
		}
	}

	/**
	 * The job: `rank()` by product id, tried again later when the database
	 * refused a read or a write, and logged once it gives up.
	 *
	 * @param mixed $product_id The product.
	 * @param mixed $attempt    Which attempt, from 1.
	 */
	public function run( mixed $product_id, mixed $attempt = 1 ): void {
		$product = wc_get_product( (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		try {
			self::rank( $product );
		} catch ( PageWriteFailed $e ) {
			$attempt = max( 1, (int) $attempt );
			if ( $attempt >= self::MAX_ATTEMPTS ) {
				$this->logger->error( 'A product’s cards were not ranked. ' . $e->getMessage(), array( 'product' => (int) $product_id ) );
				return;
			}
			$this->logger->warning( 'A product’s cards were not ranked; they are tried again later. ' . $e->getMessage(), array( 'product' => (int) $product_id ) );
			self::enqueue( (int) $product_id, $attempt + 1, self::RETRY_BASE_SECONDS * 2 ** ( $attempt - 1 ) );
		}
	}

	/**
	 * Queues a product's ranking, as soon as possible.
	 *
	 * @param int $product_id The product.
	 */
	public static function queue( int $product_id ): void {
		self::enqueue( $product_id, 1, 0 );
	}

	/**
	 * Queues a ranking job, unless the same one is waiting.
	 *
	 * @param int $product_id The product.
	 * @param int $attempt    Which attempt, from 1.
	 * @param int $delay      Seconds to wait; 0 for as soon as possible.
	 */
	private static function enqueue( int $product_id, int $attempt, int $delay ): void {
		$args = array( $product_id, $attempt );
		if ( ! function_exists( 'as_enqueue_async_action' ) || WaitingJob::exists( self::POPULARITY_HOOK, $args, Schema::ACTION_GROUP ) ) {
			return;
		}
		if ( 0 === $delay ) {
			as_enqueue_async_action( self::POPULARITY_HOOK, $args, Schema::ACTION_GROUP );
			return;
		}
		as_schedule_single_action( time() + $delay, self::POPULARITY_HOOK, $args, Schema::ACTION_GROUP );
	}

	/**
	 * Works out and writes where each of a product's pages is listed, and
	 * takes away the card rows it had as a split product.
	 *
	 * @param WC_Product $product A product, not a variation.
	 * @return bool Whether anything changed.
	 * @throws PageWriteFailed When the database refused the sales' read or a page's write; the rows keep what they had.
	 */
	public static function rank( WC_Product $product ): bool {
		$product_id = $product->get_id();
		$pages      = PageTable::pages_of( $product_id );
		if ( array() === $pages ) {
			return false;
		}
		if ( SplitCards::has_rows( $product_id ) ) {
			// A product with pages writes none: its cards are its pages.
			SplitCards::write( $product_id );
		}
		$settings = CardSettings::of( $product_id );
		$sold     = array();
		if ( CardSettings::POPULAR === $settings->sort ) {
			$sold = self::sold_counts( $product_id, ProductThemes::of( $product )->has_themes() );
			if ( null === $sold ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- log text, never printed as it is.
				throw new PageWriteFailed( sprintf( 'The sales of product %1$d were not read: %2$s', $product_id, PageTable::last_error() ) );
			}
		} else {
			// Counted only for the popular sort; kept as last counted.
			foreach ( $pages as $page ) {
				$sold[ (string) $page->page_key ] = $page->popularity;
			}
		}
		$ranked  = self::ranked( $pages, $settings, $sold );
		$changed = false;
		$failed  = array();
		foreach ( $pages as $page ) {
			$place  = $ranked[ $page->id ] ?? PageRow::NOT_LISTED;
			$listed = array(
				'popularity'    => $sold[ (string) $page->page_key ] ?? 0,
				'card_rank'     => $place,
				'in_cap'        => PageRow::NOT_LISTED !== $place && self::in_cap( $place, $settings, count( self::pins( $pages ) ) ),
				'in_collection' => PageRow::NOT_LISTED !== $place && $place < $settings->collection,
			);
			$stored = array(
				'popularity'    => $page->popularity,
				'card_rank'     => $page->card_rank,
				'in_cap'        => $page->in_cap,
				'in_collection' => $page->in_collection,
			);
			if ( $stored === $listed ) {
				continue;
			}
			if ( PageTable::rank( $page, $listed ) ) {
				$changed = true;
				continue;
			}
			$failed[] = sprintf( 'The card of page %1$s of product %2$d was not written: %3$s', (string) $page->page_key, $product_id, PageTable::last_error() );
		}
		if ( array() !== $failed ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- log text, never printed as it is.
			throw new PageWriteFailed( implode( ' ', $failed ) );
		}
		if ( $changed ) {
			ArchiveIndexes::changed();
		}
		return $changed;
	}

	/**
	 * Each listed page's place, by row id: pins first, in their order,
	 * then the rest by the sort, up to `SplitCards::MAX_CARDS`.
	 *
	 * @param PageRow[]          $pages    A product's pages, in the order their names read.
	 * @phpstan-param list<PageRow> $pages
	 * @param CardSettings       $settings The product's card settings.
	 * @param array<string, int> $sold     Quantity sold by page key.
	 * @return array<int, int> Place from 0, by row id.
	 */
	public static function ranked( array $pages, CardSettings $settings, array $sold ): array {
		$pins   = self::pins( $pages );
		$others = array_values( array_filter( $pages, static fn ( PageRow $page ): bool => PageRow::SOLD === $page->state && ! in_array( $page, $pins, true ) ) );
		$names  = array_flip( array_map( static fn ( PageRow $page ): int => $page->id, $pages ) );
		$order  = array_flip( $settings->order );
		usort(
			$others,
			static function ( PageRow $first, PageRow $second ) use ( $settings, $sold, $names, $order ): int {
				$by = match ( $settings->sort ) {
					CardSettings::POPULAR => ( $sold[ (string) $second->page_key ] ?? 0 ) <=> ( $sold[ (string) $first->page_key ] ?? 0 ),
					CardSettings::NEWEST  => $second->id <=> $first->id,
					CardSettings::MANUAL  => ( $order[ (string) $first->page_key ] ?? PHP_INT_MAX ) <=> ( $order[ (string) $second->page_key ] ?? PHP_INT_MAX ),
					default               => 0,
				};
				// Ties, and pages the manual order leaves out, in the order their names read.
				return 0 !== $by ? $by : $names[ $first->id ] <=> $names[ $second->id ];
			}
		);
		$ranked = array();
		foreach ( array_slice( array_merge( $pins, $others ), 0, SplitCards::MAX_CARDS ) as $place => $page ) {
			$ranked[ $page->id ] = $place;
		}
		return $ranked;
	}

	/**
	 * Whether a capped listing shows the card at a place: every pin, and
	 * the cards up to the cap, which the pins count towards.
	 *
	 * @param int          $place    The card's place.
	 * @param CardSettings $settings The product's card settings.
	 * @param int          $pinned   How many of the product's pins are sold.
	 */
	private static function in_cap( int $place, CardSettings $settings, int $pinned ): bool {
		return null === $settings->cap || $place < max( $settings->cap, $pinned );
	}

	/**
	 * A product's pins (`PagePins`) that are sold, in the merchant's order.
	 *
	 * @param PageRow[] $pages The product's pages.
	 * @phpstan-param list<PageRow> $pages
	 * @return list<PageRow>
	 */
	private static function pins( array $pages ): array {
		if ( array() === $pages ) {
			return array();
		}
		$pins = array();
		foreach ( PagePins::of( $pages[0]->product_id ) as $key ) {
			foreach ( $pages as $page ) {
				if ( $page->page_key === $key && PageRow::SOLD === $page->state ) {
					$pins[] = $page;
				}
			}
		}
		return $pins;
	}

	/**
	 * The quantity of each page of a product on the store's paid orders,
	 * from the look each order item was sold in (`PageCheck`).
	 *
	 * @param int  $product_id A product.
	 * @param bool $by_theme   Whether its pages are themes; else layouts.
	 * @return array<string, int>|null By page key; null when the database refused the read.
	 */
	public static function sold_counts( int $product_id, bool $by_theme ): ?array {
		global $wpdb;
		$statuses = array_map( static fn ( string $status ): string => self::STATUS_PREFIX . $status, wc_get_is_paid_statuses() );
		if ( array() === $statuses ) {
			return array();
		}
		$hpos   = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
		$orders = $hpos ? "SELECT id FROM {$wpdb->prefix}wc_orders WHERE status IN (%s)" : "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status IN (%s)";
		$orders = str_replace( '%s', implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ), $orders );
		$meta   = $by_theme ? PageCheck::SOLD_THEME_META : PageCheck::SOLD_LAYOUT_META;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names and a placeholder per status; read once a ranking, which is kept in the pages' rows.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT look.meta_value AS look, SUM( qty.meta_value ) AS sold FROM {$wpdb->prefix}woocommerce_order_items item
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta product ON product.order_item_id = item.order_item_id AND product.meta_key = '_product_id' AND product.meta_value = %s
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta qty ON qty.order_item_id = item.order_item_id AND qty.meta_key = '_qty'
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta look ON look.order_item_id = item.order_item_id AND look.meta_key = %s
				WHERE item.order_item_type = 'line_item' AND item.order_id IN ( {$orders} )
				GROUP BY look.meta_value",
				(string) $product_id,
				$meta,
				...$statuses
			)
		);
		// phpcs:enable
		if ( ! is_array( $found ) || '' !== $wpdb->last_error ) {
			return null;
		}
		$counts = array();
		foreach ( $found as $row ) {
			$value = (string) ( $row->look ?? '' );
			if ( '' !== $value ) {
				$counts[ $by_theme ? PageKey::theme( $value ) : PageKey::layout( $value ) ] = (int) ( $row->sold ?? 0 );
			}
		}
		return $counts;
	}
}
