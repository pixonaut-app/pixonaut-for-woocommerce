<?php
/**
 * Works out what a product sells of its templates' themes and layouts.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Admin\TrashedProducts;
use Pixonaut\WooCommerce\Api\Catalogue;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\RequestCache;
use Pixonaut\WooCommerce\Catalogue\TemplateId;
use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Pages\PageLanguages;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageWriteFailed;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Generated\ErrorCode;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WC_Product;

/**
 * `project()` reads the looks of the template version each personalised
 * side of a product is on (its own configuration's, and each variation's
 * own setup's), works out the themes and layouts it sells
 * (`ProductThemes::projected()`), sets the product's `pa_tema` row to the
 * themes sold, makes and updates its pages (`PageRows`), purges them from
 * a full-page cache (`PagePurge`), and queues the
 * usage report to Pixonaut. It changes nothing
 * when nothing changed, so it can run as often as anything about the
 * product changes: after a re-check (a template published, a connection
 * made), a save, an edit of a theme's term, and an exclusion changed.
 *
 * It runs as a job, one per product waiting at a time, so a save never
 * waits on Pixonaut. One Pixonaut could not answer is tried again later.
 */
final class Projection {

	/**
	 * Action Scheduler hook, with the product id and the attempt.
	 */
	public const ACTION = 'pixonaut_wc_themes_project';

	public const GROUP = Schema::ACTION_GROUP;

	/**
	 * Ahead of the catalogue's bulk jobs: the merchant who saved waits on it.
	 */
	public const PRIORITY = 15;

	/**
	 * Attempts at projecting a product, the first included.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Wait before the second attempt; it doubles with every attempt after.
	 */
	public const RETRY_BASE_SECONDS = 60;

	/**
	 * Action Scheduler hook working out, after the update, the themes of
	 * every product set up before it, a page at a time from the id given.
	 */
	public const BACKFILL_ACTION = 'pixonaut_wc_themes_backfill';

	/**
	 * Products and variations with a configuration one backfill page queues.
	 */
	public const BACKFILL_PAGE = 100;

	/**
	 * Arguments of `woocommerce_update_product` and `woocommerce_new_product`.
	 */
	private const SAVE_ARGS = 2;

	/**
	 * Products in a theme re-projected after its term is edited, at most.
	 */
	private const TERM_PRODUCTS_MAX = 500;

	/**
	 * Whether `project()` is saving a product, so the save queues nothing.
	 *
	 * @var bool
	 */
	private static bool $projecting = false;

	/**
	 * @param Catalogue       $catalogue Reads the templates' looks.
	 * @param UsageReport     $report    Tells Pixonaut what each product sells.
	 * @param LoggerInterface $logger    Logs a projection given up on.
	 */
	public function __construct(
		private readonly Catalogue $catalogue,
		private readonly UsageReport $report,
		private readonly LoggerInterface $logger,
	) {
	}

	public function register(): void {
		add_action( self::ACTION, array( $this, 'run' ), 10, 2 );
		add_action( self::BACKFILL_ACTION, array( $this, 'backfill' ) );
		add_action( 'woocommerce_update_product', array( $this, 'saved' ), 10, self::SAVE_ARGS );
		add_action( 'woocommerce_new_product', array( $this, 'saved' ), 10, self::SAVE_ARGS );
		add_action( 'woocommerce_update_product_variation', array( $this, 'saved' ), 10, self::SAVE_ARGS );
		add_action( 'edited_' . ThemeAttribute::TAXONOMY, array( $this, 'term_edited' ) );
		add_action( 'wp_trash_post', array( $this, 'trashed' ) );
		add_action( 'before_delete_post', array( $this, 'trashed' ) );
		add_action( 'untrashed_post', array( $this, 'untrashed' ) );
	}

	/**
	 * Queues the backfill from its first page, unless it waits already.
	 */
	public static function queue_backfill(): void {
		$args = array( 'after' => 0 );
		if ( function_exists( 'as_enqueue_async_action' ) && ! WaitingJob::exists( self::BACKFILL_ACTION, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::BACKFILL_ACTION, $args, self::GROUP, false, self::PRIORITY );
		}
	}

	/**
	 * One backfill page: queues the projection of each product set up, by
	 * itself or through a variation, after the id given, and the next page.
	 *
	 * @param int|string $after The last product or variation id done.
	 */
	public function backfill( int|string $after = 0 ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- paged by id, which no product query can do; read once after an update.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post.ID FROM {$wpdb->posts} post INNER JOIN {$wpdb->postmeta} config ON config.post_id = post.ID AND config.meta_key = %s WHERE post.post_type IN ('product', 'product_variation') AND post.ID > %d ORDER BY post.ID LIMIT %d",
				Schema::PRODUCT_CONFIG_META,
				(int) $after,
				self::BACKFILL_PAGE
			)
		);
		// phpcs:enable
		$ids = array_values( array_map( 'intval', $ids ) );
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product ) {
				$this->queue( $product );
			}
		}
		if ( self::BACKFILL_PAGE === count( $ids ) ) {
			as_enqueue_async_action( self::BACKFILL_ACTION, array( 'after' => (int) end( $ids ) ), self::GROUP, false, self::PRIORITY );
		}
	}

	/**
	 * Queues the projection of a product saved, or of a variation's product.
	 *
	 * @param mixed $product_id The product or variation saved.
	 * @param mixed $product    It, as WooCommerce saved it.
	 */
	public function saved( mixed $product_id, mixed $product = null ): void {
		if ( self::$projecting ) {
			return;
		}
		$product = $product instanceof WC_Product ? $product : wc_get_product( (int) $product_id );
		if ( $product instanceof WC_Product ) {
			$this->queue( $product );
		}
	}

	/**
	 * Queues the projection of every product in a theme whose term was edited.
	 *
	 * @param mixed $term_id The theme's term.
	 */
	public function term_edited( mixed $term_id ): void {
		if ( self::$projecting ) {
			// A theme renamed in Pixonaut, as a projection writes it.
			return;
		}
		foreach ( ThemeAttribute::products_in( (int) $term_id, self::TERM_PRODUCTS_MAX ) as $product_id ) {
			self::enqueue( $product_id, 1, 0 );
		}
	}

	/**
	 * Tells Pixonaut a product going to the trash, or deleted, sells nothing.
	 *
	 * @param mixed $post_id The post.
	 */
	public function trashed( mixed $post_id ): void {
		$product = 'product' === get_post_type( (int) $post_id ) ? wc_get_product( (int) $post_id ) : null;
		$this->translation_changed( (int) $post_id );
		if ( $product instanceof WC_Product && ! ProductThemes::of( $product )->is_empty() ) {
			$this->report->queue( $product->get_id() );
		}
	}

	/**
	 * Projects a product back out of the trash.
	 *
	 * @param mixed $post_id The post.
	 */
	public function untrashed( mixed $post_id ): void {
		if ( 'product' === get_post_type( (int) $post_id ) ) {
			self::enqueue( PageLanguages::original( (int) $post_id ), 1, 0 );
		}
	}

	/**
	 * Queues the projection of the original of a translated product going
	 * to the trash or deleted, whose pages in its language then go.
	 *
	 * @param int $post_id The post.
	 */
	private function translation_changed( int $post_id ): void {
		$original = 'product' === get_post_type( $post_id ) ? PageLanguages::original( $post_id ) : $post_id;
		if ( $original !== $post_id ) {
			self::enqueue( $original, 1, 0 );
		}
	}

	/**
	 * Queues the projection of a product, or of a variation's product,
	 * unless one waits already; only for one with a configuration or a
	 * record of its looks. A translation's is its original's, whose pages
	 * it has in its language (`PageRows`).
	 *
	 * @param WC_Product $product A product or variation.
	 */
	public function queue( WC_Product $product ): void {
		$product_id = PageLanguages::original( ProductThemes::product_id( $product ) );
		$parent     = $product_id === $product->get_id() ? $product : wc_get_product( $product_id );
		if ( ! $parent instanceof WC_Product ) {
			return;
		}
		if ( null === ProductConfig::document_on( $parent ) && ProductThemes::of( $parent )->is_empty() && ! self::any_variation_configured( $parent ) ) {
			return;
		}
		self::enqueue( $product_id, 1, 0 );
	}

	/**
	 * The job: projects the product, and tries again later when Pixonaut
	 * could not answer or the database refused a write of its pages.
	 *
	 * @param int|string $product_id The product.
	 * @param int|string $attempt    Which attempt, from 1.
	 */
	public function run( int|string $product_id, int|string $attempt = 1 ): void {
		$product = wc_get_product( (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			$this->report->queue( (int) $product_id );
			return;
		}
		try {
			$this->project( $product );
		} catch ( ApiException $e ) {
			$attempt = max( 1, (int) $attempt );
			$wait    = ErrorCode::RATE_LIMITED === $e->errorCode ? max( 1, $e->retryAfter ?? self::RETRY_BASE_SECONDS ) : self::RETRY_BASE_SECONDS * 2 ** ( $attempt - 1 );
			if ( $attempt >= self::MAX_ATTEMPTS ) {
				$this->logger->error( 'A product’s themes were not worked out: Pixonaut did not answer. ' . $e->getMessage(), array( 'product' => (int) $product_id ) );
				return;
			}
			self::enqueue( (int) $product_id, ErrorCode::RATE_LIMITED === $e->errorCode ? $attempt : $attempt + 1, $wait );
		} catch ( PageWriteFailed $e ) {
			$attempt = max( 1, (int) $attempt );
			if ( $attempt >= self::MAX_ATTEMPTS ) {
				$this->logger->error( 'A product’s pages were not written. ' . $e->getMessage(), array( 'product' => (int) $product_id ) );
				return;
			}
			$this->logger->warning( 'A product’s pages were not written; they are tried again later. ' . $e->getMessage(), array( 'product' => (int) $product_id ) );
			self::enqueue( (int) $product_id, $attempt + 1, self::RETRY_BASE_SECONDS * 2 ** ( $attempt - 1 ) );
		}
	}

	/**
	 * Works out what a product sells of its templates' looks, and writes it:
	 * its record, its `pa_tema` row, and the report to Pixonaut.
	 *
	 * @param WC_Product $product A product or variation; a variation's product is projected.
	 * @return ProductThemes What the product now sells.
	 * @throws ApiException When Pixonaut could not give a template's looks; nothing is written.
	 * @throws PageWriteFailed When the database refused a write of its pages; the rest is written, and Pixonaut told.
	 */
	public function project( WC_Product $product ): ProductThemes {
		$parent  = $this->product_of( $product );
		$before  = ProductThemes::of( $parent );
		$now     = TrashedProducts::in_trash( $parent ) ? $before->projected( array() ) : $before->projected( $this->configs( $parent ) );
		$changed = $now->save_to( $parent );
		if ( $before->has_themes() || $now->has_themes() ) {
			// A product whose templates never had themes keeps whatever Theme row the shop gave it.
			self::$projecting = true;
			try {
				$changed = ThemeAttribute::apply( $parent, $now->sold_themes() ) || $changed;
			} finally {
				self::$projecting = false;
			}
		}
		$refused = null;
		try {
			$changed = PageRows::project( $parent, $now ) || $changed;
		} catch ( PageWriteFailed $e ) {
			$refused = $e;
			$changed = true;
		}
		// What the pages show may have changed with the product, even where their rows did not.
		PagePurge::product( $parent->get_id() );
		if ( $changed || ! $now->is_empty() ) {
			// Each report replaces the product's last one, so one sent again changes nothing.
			$this->report->queue( $parent->get_id() );
		}
		if ( null !== $refused ) {
			throw $refused;
		}
		return $now;
	}

	/**
	 * The looks of a template version, read once per request.
	 *
	 * @param string $template_id `<baseId>@<version>`.
	 * @throws ApiException When Pixonaut could not give them.
	 */
	public function looks( string $template_id ): TemplateLooks {
		return RequestCache::remember( 'template_looks|' . $template_id, fn (): TemplateLooks => $this->catalogue->template_looks( $template_id ) );
	}

	/**
	 * Each configuration's personalised sides with their template versions'
	 * looks, the product's own first, then each variation with its own setup.
	 *
	 * @param WC_Product $product A product.
	 * @return array<int, array<string, array{template: string, looks: TemplateLooks}>>
	 * @throws ApiException When Pixonaut could not give a template's looks.
	 */
	private function configs( WC_Product $product ): array {
		$configs = array();
		$own     = null === ProductConfig::document_on( $product ) ? null : ProductConfig::stored_on( $product );
		if ( null !== $own && $own->personalise ) {
			$configs[ $product->get_id() ] = $this->sides( $own );
		}
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child instanceof WC_Product || null === ProductConfig::document_on( $child ) ) {
				continue;
			}
			$config = ProductConfig::stored_on( $child );
			if ( $config->override && $config->personalise ) {
				$configs[ $child->get_id() ] = $this->sides( $config );
			}
		}
		return array_filter( $configs, static fn ( array $sides ): bool => array() !== $sides );
	}

	/**
	 * A configuration's personalised sides on a template version, with its looks.
	 *
	 * @param ProductConfig $config A configuration.
	 * @return array<string, array{template: string, looks: TemplateLooks}>
	 * @throws ApiException When Pixonaut could not give a template's looks.
	 */
	private function sides( ProductConfig $config ): array {
		$sides = array();
		foreach ( $config->personalised_sides() as $side ) {
			if ( null === $side->template_version ) {
				continue;
			}
			$id                  = (string) new TemplateId( $side->template_base_id, $side->template_version );
			$sides[ $side->key ] = array(
				'template' => $id,
				'looks'    => $this->looks( $id ),
			);
		}
		return $sides;
	}

	/**
	 * The product a product or variation records its looks on.
	 *
	 * @param WC_Product $product A product or variation.
	 */
	private function product_of( WC_Product $product ): WC_Product {
		$parent = ProductThemes::product_id( $product ) === $product->get_id() ? $product : wc_get_product( ProductThemes::product_id( $product ) );
		return $parent instanceof WC_Product ? $parent : $product;
	}

	/**
	 * Whether a variable product has a variation with its own setup.
	 *
	 * @param WC_Product $product A product.
	 */
	private static function any_variation_configured( WC_Product $product ): bool {
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child instanceof WC_Product && null !== ProductConfig::document_on( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Queues the job for a product whose pages a write left behind, as
	 * after a text changed: the job writes them, and logs and tries again
	 * when the database refuses.
	 *
	 * @param int $product_id The product.
	 */
	public static function again( int $product_id ): void {
		self::enqueue( $product_id, 1, 0 );
	}

	/**
	 * Queues the job for a product unless one waits already.
	 *
	 * @param int $product_id The product.
	 * @param int $attempt    Which attempt.
	 * @param int $delay      Seconds to wait; 0 for as soon as possible.
	 */
	private static function enqueue( int $product_id, int $attempt, int $delay ): void {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$args = array(
			'product_id' => $product_id,
			'attempt'    => $attempt,
		);
		if ( WaitingJob::exists( self::ACTION, $args, self::GROUP ) ) {
			return;
		}
		if ( 0 === $delay ) {
			as_enqueue_async_action( self::ACTION, $args, self::GROUP, false, self::PRIORITY );
			return;
		}
		as_schedule_single_action( time() + $delay, self::ACTION, $args, self::GROUP, false, self::PRIORITY );
	}
}
