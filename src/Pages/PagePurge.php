<?php
/**
 * Tells a full-page cache which of a product's pages changed.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WP_Post;
use WP_Term;

/**
 * A product's page response carries a `Surrogate-Key` header with its
 * tags: `product-<id>`, and `theme-<key>` on a theme's page. A CDN or a
 * Varnish that keeps responses by these tags drops them by tag; a cache
 * that keeps them by address drops the addresses.
 *
 * When something a product's pages show changes, the purge is queued:
 * the tags, and every address of the product's from the pages table (the
 * product's own, each page's in every state and each old address), read
 * at once, as a product going to the trash has another address after.
 * Once the request is done, the purges it queued are fired together as
 * `pixonaut_wc_storefront_purge`, which a host's cache integration
 * answers. They are queued:
 *
 * - whenever `Themes\Projection` works out a product that has pages: after
 *   a template is published, the product is saved, a theme's term is
 *   edited or a theme is excluded;
 * - when a theme's term is edited (under its key before and after) or
 *   deleted: its tag, and its pages' addresses in every product;
 * - when a page's address changes (`PageSlugs::rename()`);
 * - when a product with pages, or one of its variations, is saved, and
 *   before its post is updated (at the addresses it had), goes to the
 *   trash or is deleted;
 * - when a page's own text changes (`page()`).
 */
final class PagePurge {

	/**
	 * The response header carrying a response's tags, separated by spaces.
	 */
	public const HEADER = 'Surrogate-Key';

	private const PRODUCT_TAG = 'product-';

	private const THEME_TAG = 'theme-';

	/**
	 * Arguments of `edit_terms`: the term and its taxonomy.
	 */
	private const TERM_EDITING_ARGS = 2;

	/**
	 * Arguments of `delete_{$taxonomy}`: the term, its taxonomy row and the term as it was.
	 */
	private const TERM_DELETED_ARGS = 3;

	/**
	 * After `PageRows::deleted()` leaves a deleted product's pages gone.
	 */
	private const DELETED_PRIORITY = 20;

	/**
	 * The tags this request queued a purge of, as keys.
	 *
	 * @var array<string, true>
	 */
	private static array $tags = array();

	/**
	 * The addresses this request queued a purge of, as keys.
	 *
	 * @var array<string, true>
	 */
	private static array $urls = array();

	public function register(): void {
		add_filter( 'wp_headers', array( $this, 'headers' ) );
		add_action( 'edit_terms', array( $this, 'theme_editing' ), 10, self::TERM_EDITING_ARGS );
		add_action( 'edited_' . ThemeAttribute::TAXONOMY, array( $this, 'theme_edited' ) );
		add_action( 'delete_' . ThemeAttribute::TAXONOMY, array( $this, 'theme_deleted' ), 10, self::TERM_DELETED_ARGS );
		add_action( 'pre_post_update', array( $this, 'product_removed' ) );
		add_action( 'woocommerce_update_product', array( $this, 'product_saved' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'product_saved' ) );
		add_action( 'wp_trash_post', array( $this, 'product_removed' ) );
		add_action( 'before_delete_post', array( $this, 'product_removed' ), self::DELETED_PRIORITY );
		add_action( 'shutdown', array( self::class, 'flush' ) );
	}

	/**
	 * Adds the response's tags to a product page's headers.
	 *
	 * @param mixed $headers The response's headers.
	 * @return mixed
	 */
	public function headers( mixed $headers ): mixed {
		$tags = self::tags();
		if ( ! is_array( $headers ) || array() === $tags ) {
			return $headers;
		}
		// Another integration's tags stay beside these.
		$own                     = is_string( $headers[ self::HEADER ] ?? null ) ? preg_split( '/\s+/', trim( $headers[ self::HEADER ] ), -1, PREG_SPLIT_NO_EMPTY ) : array();
		$headers[ self::HEADER ] = implode( ' ', array_values( array_unique( array_merge( is_array( $own ) ? $own : array(), $tags ) ) ) );
		return $headers;
	}

	/**
	 * The tags of this request's response: its product's, and its theme's
	 * on a theme's page; none for a response that is no product's.
	 *
	 * @return list<string>
	 */
	public static function tags(): array {
		$post = is_singular( 'product' ) ? get_queried_object() : null;
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$page  = PageRequest::of_post( $post->ID );
		$tags  = array( self::product_tag( null === $page ? $post->ID : $page->product_id ) );
		$parts = null !== $page && null !== $page->page_key ? PageKey::parse( $page->page_key ) : null;
		if ( null !== $parts && PageKey::THEME === $parts['axis'] ) {
			$tags[] = self::theme_tag( $parts['value'] );
		}
		return $tags;
	}

	/**
	 * Queues the purge of every page of a product with pages, in every
	 * language; a translation's are its original's.
	 *
	 * @param int $product_id The product, or a translation of it.
	 */
	public static function product( int $product_id ): void {
		$original = PageLanguages::original( $product_id );
		$rows     = PageTable::rows_of( $original );
		if ( array() === $rows ) {
			return;
		}
		$bare = array_unique( array( PageUrls::bare( $original ), PageUrls::bare( $product_id ) ) );
		self::queue( array( self::product_tag( $original ) ), array_merge( $bare, array_map( array( PageUrls::class, 'address' ), $rows ) ) );
	}

	/**
	 * Queues the purge of one page, as when its own text changes.
	 *
	 * @param PageRow $page The page.
	 */
	public static function page( PageRow $page ): void {
		self::queue( array( self::product_tag( $page->product_id ) ), array( PageUrls::address( $page ) ) );
	}

	/**
	 * Queues the purge of a theme's pages in every product.
	 *
	 * @param string $theme_key The theme key.
	 */
	public static function theme( string $theme_key ): void {
		if ( '' === $theme_key ) {
			return;
		}
		$pages = PageTable::pages_keyed( PageKey::theme( $theme_key ) );
		// Each address reads its product's post: one query for them all.
		_prime_post_caches( array_values( array_unique( array_map( static fn ( PageRow $page ): int => $page->product_id, $pages ) ) ), false, false );
		self::queue( array( self::theme_tag( $theme_key ) ), array_map( array( PageUrls::class, 'address' ), $pages ) );
	}

	/**
	 * Purges a theme whose term is about to be edited, under the key it
	 * has before: an edit can change its slug.
	 *
	 * @param mixed $term_id  The term.
	 * @param mixed $taxonomy Its taxonomy.
	 */
	public function theme_editing( mixed $term_id, mixed $taxonomy = null ): void {
		if ( ThemeAttribute::TAXONOMY === $taxonomy ) {
			$this->theme_edited( $term_id );
		}
	}

	/**
	 * Purges a theme whose term was edited.
	 *
	 * @param mixed $term_id The theme's term.
	 */
	public function theme_edited( mixed $term_id ): void {
		$term = get_term( (int) $term_id, ThemeAttribute::TAXONOMY );
		if ( $term instanceof WP_Term ) {
			self::theme( $term->slug );
		}
	}

	/**
	 * Purges a theme whose term was deleted.
	 *
	 * @param mixed $term_id The term; unused.
	 * @param mixed $tt_id   Its taxonomy row; unused.
	 * @param mixed $deleted The term as it was.
	 */
	public function theme_deleted( mixed $term_id, mixed $tt_id = null, mixed $deleted = null ): void {
		unset( $term_id, $tt_id );
		if ( $deleted instanceof WP_Term ) {
			self::theme( $deleted->slug );
		}
	}

	/**
	 * Purges the product of a product or variation saved: what its pages
	 * show may have changed before any projection of it runs.
	 *
	 * @param mixed $product_id The product or variation.
	 */
	public function product_saved( mixed $product_id ): void {
		$post = get_post( (int) $product_id );
		if ( $post instanceof WP_Post ) {
			self::product( 'product_variation' === $post->post_type ? $post->post_parent : $post->ID );
		}
	}

	/**
	 * Purges a product with pages about to be updated, going to the
	 * trash, or deleted, at the addresses it has before: an update can
	 * change its slug.
	 *
	 * @param mixed $post_id The post.
	 */
	public function product_removed( mixed $post_id ): void {
		if ( 'product' === get_post_type( (int) $post_id ) ) {
			self::product( (int) $post_id );
		}
	}

	/**
	 * Fires the purges this request queued, once.
	 */
	public static function flush(): void {
		if ( array() === self::$tags && array() === self::$urls ) {
			return;
		}
		$tags       = array_map( 'strval', array_keys( self::$tags ) );
		$urls       = array_map( 'strval', array_keys( self::$urls ) );
		self::$tags = array();
		self::$urls = array();
		/**
		 * Fires once a request that changed what product pages show is done,
		 * with the pages to drop from a full-page cache: by tag, as the
		 * `Surrogate-Key` header of each page response carries them
		 * (`product-<id>`, and `theme-<key>` on a theme's page), and by
		 * address, for a cache that keeps pages by address alone. The
		 * addresses are every address of each product purged, its own,
		 * its pages' and their old ones, and a theme's pages in every
		 * product.
		 *
		 * @since 1.53.0
		 *
		 * @param list<string> $tags The tags to purge.
		 * @param list<string> $urls The addresses to purge.
		 *
		 * @example
		 * add_action( 'pixonaut_wc_storefront_purge', function ( $tags, $urls ) {
		 *     foreach ( $urls as $url ) {
		 *         do_action( 'litespeed_purge_url', $url );
		 *     }
		 * }, 10, 2 );
		 */
		do_action( 'pixonaut_wc_storefront_purge', $tags, $urls );
	}

	/**
	 * Forgets the purges queued, as a new request starts without any.
	 */
	public static function forget(): void {
		self::$tags = array();
		self::$urls = array();
	}

	/**
	 * @param string[]          $tags Tags.
	 * @param list<string|null> $urls Addresses; null for one that is no more.
	 */
	private static function queue( array $tags, array $urls ): void {
		foreach ( $tags as $tag ) {
			self::$tags[ $tag ] = true;
		}
		foreach ( $urls as $url ) {
			if ( is_string( $url ) && '' !== $url ) {
				self::$urls[ $url ] = true;
			}
		}
	}

	private static function product_tag( int $product_id ): string {
		return self::PRODUCT_TAG . $product_id;
	}

	/**
	 * A theme's tag. A theme key is a term's slug, which holds no space.
	 *
	 * @param string $theme_key The theme key.
	 */
	private static function theme_tag( string $theme_key ): string {
		return self::THEME_TAG . $theme_key;
	}
}
