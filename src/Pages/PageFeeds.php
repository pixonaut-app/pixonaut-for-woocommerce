<?php
/**
 * The shopping feeds of the products' pages: building them, and when.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Api\WcLogger;
use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Schema;
use WC_Product;

/**
 * A shop whose products have pages has a shopping feed of them per
 * language (`PageFeed`): a file under the uploads, at an address that
 * never changes, which the merchant registers in Google Merchant Center.
 * An Action Scheduler job builds every language's, never a shopper's
 * request.
 *
 * Whatever a page shows changing (`pixonaut_wc_storefront_purge`, which
 * fires after a product with pages is saved or projected, a theme edited
 * or a page's text or address changed), a product's stock, or the store's
 * currency or tax settings, queues one build `DELAY_SECONDS` later,
 * however many changes come meanwhile, and no sooner than
 * `MIN_INTERVAL_SECONDS` after the last build started. Each build queues
 * the next a day later, so the feed stays fresh when nothing changes.
 *
 * Google for WooCommerce would send Merchant Center the products with
 * pages a second time, as bare products without their themes: it is told
 * they are not ready to sync.
 */
final class PageFeeds {

	/**
	 * Action Scheduler hook building every language's feed.
	 */
	public const ACTION = 'pixonaut_wc_pages_feeds';

	public const GROUP = Schema::ACTION_GROUP;

	/**
	 * How long after a change the feeds are built, so a run of changes,
	 * such as a product saved with its variations, builds them once.
	 */
	public const DELAY_SECONDS = 60;

	/**
	 * The least time between the starts of two builds: five minutes.
	 */
	public const MIN_INTERVAL_SECONDS = 300;

	/**
	 * How long after a build the next one runs when nothing changed: a day.
	 */
	public const REFRESH_SECONDS = 86400;

	/**
	 * How long one build may run: every page of every product, in every language.
	 */
	private const TIME_LIMIT_SECONDS = 600;

	/**
	 * The file name of the shop's language's feed, and the start of the
	 * others', `products-<language>.xml`.
	 */
	private const FILE_NAME = 'products';

	private const EXTENSION = '.xml';

	/**
	 * Added to a file's name while it is written, so a reader never gets half a feed.
	 */
	private const WRITING = '.writing';

	/**
	 * The store's options a feed is worked out from.
	 */
	private const OPTIONS = array(
		'woocommerce_currency',
		'woocommerce_price_num_decimals',
		'woocommerce_calc_taxes',
		'woocommerce_prices_include_tax',
		'woocommerce_tax_display_shop',
		'blogname',
		'blogdescription',
		'permalink_structure',
		'woocommerce_permalinks',
	);

	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'build_all' ), 10, 0 );
		add_action( 'pixonaut_wc_storefront_purge', array( self::class, 'changed' ), 10, 0 );
		add_action( 'woocommerce_product_set_stock', array( self::class, 'stock_changed' ) );
		add_action( 'woocommerce_variation_set_stock', array( self::class, 'stock_changed' ) );
		add_action( 'woocommerce_product_set_stock_status', array( self::class, 'stock_status_changed' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( self::class, 'stock_status_changed' ) );
		foreach ( self::OPTIONS as $option ) {
			add_action( "update_option_{$option}", array( self::class, 'changed' ), 10, 0 );
		}
		add_filter( 'woocommerce_gla_get_sync_ready_products_pre_filter', array( self::class, 'without_pages' ) );
	}

	/**
	 * Queues a build after a change, in a shop whose products have pages or had them.
	 */
	public static function changed(): void {
		if ( array() !== self::state()['built'] || array() !== PageTable::products_with_pages() ) {
			self::queue( self::DELAY_SECONDS );
		}
	}

	/**
	 * Queues a build when a product's or variation's stock changes.
	 *
	 * @param mixed $product The product or variation.
	 */
	public static function stock_changed( mixed $product ): void {
		if ( $product instanceof WC_Product && PageUrls::has_pages( PageLanguages::original( $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id() ) ) ) {
			self::queue( self::DELAY_SECONDS );
		}
	}

	/**
	 * Queues a build when a product's or variation's stock status changes.
	 *
	 * @param mixed $product_id The product or variation.
	 */
	public static function stock_status_changed( mixed $product_id ): void {
		self::stock_changed( wc_get_product( (int) $product_id ) );
	}

	/**
	 * The products Google for WooCommerce is about to sync, without those
	 * that have pages, nor their variations: the feed lists them.
	 *
	 * @param mixed $products The products.
	 * @return mixed
	 */
	public static function without_pages( mixed $products ): mixed {
		if ( ! is_array( $products ) ) {
			return $products;
		}
		return array_values(
			array_filter(
				$products,
				static fn ( mixed $product ): bool => ! $product instanceof WC_Product || ! PageUrls::has_pages( PageLanguages::original( $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id() ) )
			)
		);
	}

	/**
	 * Builds the feed of the shop's language and of each of its others,
	 * and drops the feed of a language the shop no longer has. A feed
	 * that could not be written keeps its last file, and the build is
	 * queued again.
	 */
	public static function build_all(): void {
		wc_set_time_limit( self::TIME_LIMIT_SECONDS );
		$state        = self::state();
		$now          = time();
		$state['ran'] = $now;
		update_option( Schema::FEEDS_OPTION, $state, false );
		$directory = self::directory();
		$failed    = array();
		$built     = array();
		$languages = array_merge( array( PageTable::SITE_LANG ), PageLanguages::others() );
		foreach ( $languages as $lang ) {
			$file  = null === $directory ? null : $directory . '/' . self::file_name( $lang );
			$items = null === $file || ! wp_mkdir_p( (string) $directory ) ? null : PageFeed::write( $lang, $file . self::WRITING );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moves a file of the uploads within its directory.
			if ( null === $file || null === $items || ! rename( $file . self::WRITING, $file ) ) {
				$failed[] = $lang;
				if ( isset( $state['built'][ $lang ] ) ) {
					$built[ $lang ] = $state['built'][ $lang ];
				}
				continue;
			}
			$built[ $lang ] = array(
				'items' => $items,
				'built' => $now,
			);
		}
		foreach ( array_diff( array_keys( $state['built'] ), $languages ) as $gone ) {
			if ( null !== $directory ) {
				wp_delete_file( $directory . '/' . self::file_name( (string) $gone ) );
			}
		}
		$state['built'] = $built;
		update_option( Schema::FEEDS_OPTION, $state, false );
		if ( array() !== $failed ) {
			( new WcLogger() )->warning( 'A shopping feed of the products’ pages could not be written; its last file stays, and the build runs again.', array( 'languages' => $failed ) );
		}
		self::queue( array() === $failed ? self::REFRESH_SECONDS : self::DELAY_SECONDS );
	}

	/**
	 * The feeds built, by language: the feed's address, how many items it
	 * lists and when it was built.
	 *
	 * @return array<string, array{url: string, items: int, built: int}>
	 */
	public static function built(): array {
		$feeds = array();
		foreach ( self::state()['built'] as $lang => $feed ) {
			$feeds[ (string) $lang ] = array(
				'url'   => self::url( (string) $lang ),
				'items' => $feed['items'],
				'built' => $feed['built'],
			);
		}
		return $feeds;
	}

	/**
	 * A language's feed's address.
	 *
	 * @param string $lang The language, as the pages table names it.
	 */
	public static function url( string $lang ): string {
		$upload = wp_upload_dir( null, false );
		return $upload['baseurl'] . '/' . Schema::FEED_DIRECTORY . '/' . self::file_name( $lang );
	}

	/**
	 * A language's feed's file; null when the uploads have no directory.
	 *
	 * @param string $lang The language, as the pages table names it.
	 */
	public static function file( string $lang ): ?string {
		$directory = self::directory();
		return null === $directory ? null : $directory . '/' . self::file_name( $lang );
	}

	/**
	 * Queues a build, unless one waits to start already; a build running
	 * now does not count, as it may have read what changed. A build waiting
	 * for later is brought forward to `$delay` from now when that is
	 * sooner, as a change after a build waits for the day's refresh.
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function queue( int $delay ): void {
		if ( ! did_action( 'action_scheduler_init' ) ) {
			return;
		}
		$at   = max( time() + $delay, self::state()['ran'] + self::MIN_INTERVAL_SECONDS );
		$next = WaitingJob::exists( self::ACTION, array(), self::GROUP ) ? as_next_scheduled_action( self::ACTION, array(), self::GROUP ) : false;
		if ( is_int( $next ) && $next <= $at ) {
			return;
		}
		if ( false !== $next ) {
			as_unschedule_action( self::ACTION, array(), self::GROUP );
		}
		as_schedule_single_action( $at, self::ACTION, array(), self::GROUP );
	}

	/**
	 * The feeds' directory; null when the uploads have none.
	 */
	private static function directory(): ?string {
		$upload = wp_upload_dir( null, false );
		return '' !== $upload['basedir'] ? $upload['basedir'] . '/' . Schema::FEED_DIRECTORY : null;
	}

	/**
	 * A language's feed's file name.
	 *
	 * @param string $lang The language, as the pages table names it.
	 */
	private static function file_name( string $lang ): string {
		return self::FILE_NAME . ( PageTable::SITE_LANG === $lang ? '' : '-' . sanitize_file_name( $lang ) ) . self::EXTENSION;
	}

	/**
	 * The feeds built, and when the last build started.
	 *
	 * @return array{built: array<string, array{items: int, built: int}>, ran: int}
	 */
	private static function state(): array {
		$state = get_option( Schema::FEEDS_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$built = array();
		foreach ( is_array( $state['built'] ?? null ) ? $state['built'] : array() as $lang => $feed ) {
			if ( is_array( $feed ) ) {
				$built[ (string) $lang ] = array(
					'items' => (int) ( $feed['items'] ?? 0 ),
					'built' => (int) ( $feed['built'] ?? 0 ),
				);
			}
		}
		return array(
			'built' => $built,
			'ran'   => is_int( $state['ran'] ?? null ) ? $state['ran'] : 0,
		);
	}
}
