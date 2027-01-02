<?php
/**
 * The slugs of the products' pages, unique among pages and products alike.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WP_Error;

/**
 * A page's address is the product's with its own slug in place of the
 * product's (`/produkt/arktis-personlig-fodelsetavla/`), so a page's slug
 * and a product's slug share one space. Both ways are kept unique:
 *
 * - a new page's slug, and a slug a merchant gives a page, is refused
 *   when a product has it, or had it (`_wp_old_slug`, which WordPress
 *   still sends on to the product), or when another page has or had it;
 * - a product saved with a slug a page has or had is given the next free
 *   one, as WordPress does between two products (`pre_wp_unique_post_slug`).
 *
 * A slug WordPress reads as something else (a feed, `embed`) or that is
 * all digits is refused. A product in the trash holds none of its pages'
 * slugs (`TrashedPages`). A nightly audit (`PageAudit`) reports any overlap
 * that got past both, as one written straight to the database.
 */
final class PageSlugs {

	public const EMPTY = 'pixonaut_page_slug_empty';

	public const RESERVED = 'pixonaut_page_slug_reserved';

	public const TAKEN = 'pixonaut_page_slug_taken';

	public const NOT_FOUND = 'pixonaut_page_not_found';

	/**
	 * Arguments of `pre_wp_unique_post_slug`.
	 */
	private const UNIQUE_SLUG_ARGS = 6;

	/**
	 * Room kept after a generated slug for the suffix making it unique (`-9999`).
	 */
	private const SUFFIX_ROOM = 5;

	/**
	 * The first suffix tried, as WordPress numbers a second post of one slug.
	 */
	private const FIRST_SUFFIX = 2;

	/**
	 * Suffixes tried before giving up on a readable slug.
	 */
	private const MAX_SUFFIXES = 1000;

	/**
	 * Slugs WordPress reads as something other than a post at a post's place.
	 */
	private const RESERVED_SLUGS = array( 'embed', 'feed', 'rdf', 'rss', 'rss2', 'atom', 'page', 'comments', 'trackback', 'attachment' );

	/**
	 * Whether `unique_product_slug()` is asking WordPress, so it is not asked again.
	 *
	 * @var bool
	 */
	private static bool $asking = false;

	public function register(): void {
		add_filter( 'pre_wp_unique_post_slug', array( $this, 'unique_product_slug' ), 10, self::UNIQUE_SLUG_ARGS );
	}

	/**
	 * A product's slug that a page has or had, made unique the way
	 * WordPress makes it among products: the next free `-2`, `-3`, ….
	 *
	 * @param mixed $override    A slug another filter decided on; null for none.
	 * @param mixed $slug        The slug asked for.
	 * @param mixed $post_id     The post.
	 * @param mixed $post_status Its status.
	 * @param mixed $post_type   Its type.
	 * @param mixed $post_parent Its parent.
	 * @return mixed
	 */
	public function unique_product_slug( mixed $override, mixed $slug, mixed $post_id, mixed $post_status, mixed $post_type, mixed $post_parent ): mixed {
		if ( null !== $override || self::$asking || 'product' !== $post_type || ! is_string( $slug ) || ! PageTable::slug_used( $slug ) ) {
			return $override;
		}
		self::$asking = true;
		try {
			for ( $suffix = self::FIRST_SUFFIX; $suffix < self::FIRST_SUFFIX + self::MAX_SUFFIXES; $suffix++ ) {
				// WordPress's own check among posts, then the pages'.
				$candidate = wp_unique_post_slug( self::truncate( $slug ) . '-' . $suffix, (int) $post_id, (string) $post_status, 'product', (int) $post_parent );
				if ( ! PageTable::slug_used( $candidate ) ) {
					return $candidate;
				}
			}
		} finally {
			self::$asking = false;
		}
		return $override;
	}

	/**
	 * A free slug for a new page, from its name: the name's slug, else with
	 * the next free suffix.
	 *
	 * @param string $name The page's name, "Arktis – Personlig födelsetavla".
	 * @param string $lang The language.
	 */
	public static function generate( string $name, string $lang = PageTable::SITE_LANG ): string {
		$base = self::truncate( sanitize_title( $name ) );
		if ( '' === $base || self::is_reserved( $base ) ) {
			$base = '' === $base ? 'page' : $base . '-page';
		}
		if ( null === self::refusal( $base, $lang ) ) {
			return $base;
		}
		for ( $suffix = self::FIRST_SUFFIX; $suffix < self::FIRST_SUFFIX + self::MAX_SUFFIXES; $suffix++ ) {
			$candidate = $base . '-' . $suffix;
			if ( null === self::refusal( $candidate, $lang ) ) {
				return $candidate;
			}
		}
		return $base . '-' . wp_generate_password( self::SUFFIX_ROOM - 1, false, false );
	}

	/**
	 * Gives a page the slug a merchant chose. The slug it had stays as an
	 * old address, sending the shopper on to it (301).
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 * @param string $slug       The slug chosen.
	 * @param string $lang       The language.
	 * @return PageRow|WP_Error The page moved; `EMPTY`, `RESERVED`, `TAKEN` or `NOT_FOUND` when it could not be.
	 */
	public static function rename( int $product_id, string $page_key, string $slug, string $lang = PageTable::SITE_LANG ): PageRow|WP_Error {
		$page = PageTable::page( $product_id, $page_key, $lang );
		if ( null === $page ) {
			return new WP_Error( self::NOT_FOUND, __( 'The product has no such page.', 'pixonaut-for-woocommerce' ) );
		}
		$slug = self::truncate( sanitize_title( $slug ), PageTable::MAX_SLUG_LENGTH );
		if ( $slug === $page->slug ) {
			return $page;
		}
		$own     = PageTable::by_slug( $slug, $lang );
		$refusal = null !== $own && PageRow::OLD === $own->kind && $own->target_id === $page->id ? self::refusal_outside_pages( $slug ) : self::refusal( $slug, $lang );
		if ( null !== $refusal ) {
			return $refusal;
		}
		if ( ! PageTable::move( $page, $slug ) ) {
			return self::taken();
		}
		PagePurge::product( $product_id );
		return PageTable::page( $product_id, $page_key, $lang ) ?? $page;
	}

	/**
	 * Why a slug cannot be a page's address in a language; null when it can.
	 *
	 * @param string $slug A slug, as `sanitize_title()` makes it.
	 * @param string $lang The language.
	 */
	public static function refusal( string $slug, string $lang = PageTable::SITE_LANG ): ?WP_Error {
		return self::refusal_outside_pages( $slug ) ?? ( PageTable::slug_taken( $slug, $lang ) ? self::taken() : null );
	}

	/**
	 * Whether WordPress reads a slug as something other than a post at a
	 * post's place: a feed, an embed, a page of an archive, or all digits;
	 * or it is one the table holds aside while its product is in the trash.
	 *
	 * @param string $slug A slug.
	 */
	public static function is_reserved( string $slug ): bool {
		global $wp_rewrite;
		$feeds = $wp_rewrite instanceof \WP_Rewrite ? $wp_rewrite->feeds : array();
		// A slug held aside for a product in the trash is the table's own (`TrashedPages`).
		return in_array( $slug, array_merge( self::RESERVED_SLUGS, $feeds ), true ) || 1 === preg_match( '/^\d+$/', $slug ) || str_starts_with( $slug, PageTable::TRASHED_PREFIX );
	}

	/**
	 * Whether a product has a slug, or had it.
	 *
	 * @param string $slug A slug.
	 */
	public static function product_has( string $slug ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- asked when a page is made or renamed, which is rare; indexes answer both.
		$own = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'product' AND post_status <> 'auto-draft' LIMIT 1", $slug ) );
		$old = null === $own ? $wpdb->get_var( $wpdb->prepare( "SELECT old.post_id FROM {$wpdb->postmeta} old INNER JOIN {$wpdb->posts} post ON post.ID = old.post_id AND post.post_type = 'product' WHERE old.meta_key = '_wp_old_slug' AND old.meta_value = %s LIMIT 1", $slug ) ) : null;
		// phpcs:enable
		return null !== $own || null !== $old;
	}

	/**
	 * Why a slug cannot be a page's address whatever the pages hold.
	 *
	 * @param string $slug A slug.
	 */
	private static function refusal_outside_pages( string $slug ): ?WP_Error {
		if ( '' === $slug ) {
			return new WP_Error( self::EMPTY, __( 'Give the page an address.', 'pixonaut-for-woocommerce' ) );
		}
		if ( self::is_reserved( $slug ) ) {
			/* translators: %s: the address asked for, such as "feed" or "2024". */
			return new WP_Error( self::RESERVED, sprintf( __( 'WordPress uses “%s” for something else. Choose another address.', 'pixonaut-for-woocommerce' ), $slug ) );
		}
		return self::product_has( $slug ) ? self::taken() : null;
	}

	/**
	 * A slug cut to a length, by default one leaving room for a suffix,
	 * whole characters kept.
	 *
	 * @param string   $slug   A slug.
	 * @param int|null $length The longest it may be; null for room for a suffix.
	 */
	private static function truncate( string $slug, ?int $length = null ): string {
		$length ??= PageTable::MAX_SLUG_LENGTH - self::SUFFIX_ROOM;
		// WordPress 7.2 renamed its helper.
		return function_exists( 'wp_truncate_slug' ) ? wp_truncate_slug( $slug, $length ) : _truncate_post_slug( $slug, $length );
	}

	private static function taken(): WP_Error {
		return new WP_Error( self::TAKEN, __( 'Another product or page has this address. Choose another.', 'pixonaut-for-woocommerce' ) );
	}
}
