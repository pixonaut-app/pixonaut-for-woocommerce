<?php
/**
 * The shop's card pages in its sitemaps.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Storefront;

use Pixonaut\WooCommerce\Pages\PageLanguages;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageUrls;
use WP_Post;
use WP_Query;
use WP_Sitemaps_Renderer;

/**
 * A sitemap lists a product's page once. Each card of a split product has a
 * page of its own (`CardPages`), which the sitemap lists too, in a sitemap
 * of the cards (`CardSitemapProvider`): WordPress's own index names it, and
 * so do Yoast SEO's and Rank Math's, which replace WordPress's sitemaps with
 * theirs. For those the plugin serves the cards' sitemap itself, a page at a
 * time, at `/?pixonaut_wc_card_sitemap=<page>`. Only the cards' pages are
 * listed, never an address choosing a size or another value on top of a
 * card's: those name the card's page as their canonical one.
 *
 * A product that has pages (`PageUrls`) is listed by its pages alone: its
 * own address only sends the shopper on, so it leaves the products'
 * sitemap, WordPress's, Yoast SEO's and Rank Math's alike.
 */
final class CardSitemaps {

	/**
	 * The query parameter naming a page of the cards' sitemap the plugin serves.
	 */
	public const PAGE_ARG = 'pixonaut_wc_card_sitemap';

	/**
	 * What a missing page of the sitemap answers.
	 */
	private const NOT_FOUND = 404;

	/**
	 * The WordPress release that stopped giving sitemaps a stylesheet, and
	 * deprecated the filters that named it.
	 */
	private const STYLESHEETS_REMOVED_IN = '7.2';

	/**
	 * Arguments of Yoast SEO's and Rank Math's sitemap entry filters.
	 */
	private const ENTRY_ARGS = 3;

	/**
	 * The query argument marking WordPress's sitemap query of products.
	 */
	private const WITHOUT_PAGES_ARG = 'pixonaut_wc_without_pages';

	public function register(): void {
		add_action( 'init', array( $this, 'provide' ) );
		add_filter( 'wpseo_sitemap_index', array( $this, 'index' ) );
		add_filter( 'rank_math/sitemap/index', array( $this, 'index' ) );
		add_action( 'template_redirect', array( $this, 'serve' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'without_paged_products' ), 10, 2 );
		add_filter( 'posts_where', array( $this, 'where_without_pages' ), 10, 2 );
		add_filter( 'wpseo_sitemap_entry', array( $this, 'entry' ), 10, self::ENTRY_ARGS );
		add_filter( 'rank_math/sitemap/entry', array( $this, 'entry' ), 10, self::ENTRY_ARGS );
	}

	/**
	 * The query of WordPress's sitemap of products, without the products
	 * that have pages (`where_without_pages()`), nor, in a multilingual
	 * shop, their translations, which only the multilingual plugin knows
	 * of and which are looked up one by one.
	 *
	 * @param mixed $args      The query's arguments.
	 * @param mixed $post_type The post type the sitemap lists.
	 * @return mixed
	 */
	public function without_paged_products( mixed $args, mixed $post_type = '' ): mixed {
		if ( 'product' !== $post_type || ! is_array( $args ) ) {
			return $args;
		}
		$args[ self::WITHOUT_PAGES_ARG ] = true;
		$others                          = PageLanguages::others();
		if ( array() === $others ) {
			return $args;
		}
		$ids = array();
		foreach ( PageTable::products_with_pages() as $product_id ) {
			foreach ( $others as $lang ) {
				$ids[] = PageLanguages::translation( $product_id, $lang );
			}
		}
		$ids = array_filter( $ids );
		if ( array() !== $ids ) {
			$args['post__not_in'] = array_values( array_unique( array_merge( array_map( 'intval', (array) ( $args['post__not_in'] ?? array() ) ), $ids ) ) );
		}
		return $args;
	}

	/**
	 * A sitemap query's condition, without the products that have pages,
	 * read by the database from the pages table.
	 *
	 * @param mixed $where The query's condition.
	 * @param mixed $query The query.
	 * @return mixed
	 */
	public function where_without_pages( mixed $where, mixed $query = null ): mixed {
		if ( ! is_string( $where ) || ! $query instanceof WP_Query || true !== $query->get( self::WITHOUT_PAGES_ARG ) ) {
			return $where;
		}
		global $wpdb;
		return $where . " AND {$wpdb->posts}.ID NOT IN (" . PageTable::products_with_pages_sql() . ')';
	}

	/**
	 * An entry of Yoast SEO's or Rank Math's sitemap of posts: none for a
	 * product that has pages, or a translation of one.
	 *
	 * @param mixed $url  The entry.
	 * @param mixed $type What it lists: `post` for a post.
	 * @param mixed $post The post.
	 * @return mixed
	 */
	public function entry( mixed $url, mixed $type = '', mixed $post = null ): mixed {
		if ( 'post' !== $type || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return $url;
		}
		return PageUrls::has_pages( PageLanguages::original( $post->ID ) ) ? false : $url;
	}

	/**
	 * Adds the cards' sitemap to WordPress's own.
	 */
	public function provide(): void {
		wp_register_sitemap_provider( CardSitemapProvider::NAME, new CardSitemapProvider() );
	}

	/**
	 * The address of a page of the cards' sitemap as the plugin serves it.
	 *
	 * @param int $page The page, from 1.
	 */
	public static function url( int $page ): string {
		return add_query_arg( self::PAGE_ARG, (string) $page, home_url( '/' ) );
	}

	/**
	 * An SEO plugin's sitemap index, naming each page of the cards' sitemap
	 * after its own sitemaps.
	 *
	 * @param mixed $index The index entries other plugins added.
	 * @return mixed
	 */
	public function index( mixed $index ): mixed {
		if ( ! is_string( $index ) ) {
			return $index;
		}
		$pages = ( new CardSitemapProvider() )->get_max_num_pages();
		for ( $page = 1; $page <= $pages; $page++ ) {
			$index .= "\t<sitemap>\n\t\t<loc>" . esc_xml( self::url( $page ) ) . "</loc>\n\t</sitemap>\n";
		}
		return $index;
	}

	/**
	 * The page of the cards' sitemap a request asks the plugin for; 0 for
	 * any other request.
	 */
	public static function requested(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public sitemap, read by its page number.
		return isset( $_GET[ self::PAGE_ARG ] ) ? absint( wp_unslash( $_GET[ self::PAGE_ARG ] ) ) : 0;
	}

	/**
	 * A page of the cards' sitemap, as XML; null for a page it does not have.
	 *
	 * @param int $page The page, from 1.
	 */
	public static function page( int $page ): ?string {
		$entries = $page > 0 ? ( new CardSitemapProvider() )->get_url_list( $page ) : array();
		if ( array() === $entries ) {
			return null;
		}
		// Sitemaps have no stylesheet since WordPress 7.2, so there is none to turn off.
		if ( is_wp_version_compatible( self::STYLESHEETS_REMOVED_IN ) ) {
			$xml = ( new WP_Sitemaps_Renderer() )->get_sitemap_xml( $entries );
		} else {
			// WordPress's stylesheet is served only by its own sitemaps, which an SEO plugin turns off.
			add_filter( 'wp_sitemaps_stylesheet_url', '__return_empty_string' );
			$xml = ( new WP_Sitemaps_Renderer() )->get_sitemap_xml( $entries );
			remove_filter( 'wp_sitemaps_stylesheet_url', '__return_empty_string' );
		}
		return is_string( $xml ) && '' !== $xml ? $xml : null;
	}

	/**
	 * Answers a request for a page of the cards' sitemap.
	 */
	public function serve(): void {
		$page = self::requested();
		if ( 0 === $page ) {
			return;
		}
		$xml = self::page( $page );
		if ( null === $xml ) {
			status_header( self::NOT_FOUND );
			nocache_headers();
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML escaped by WordPress's sitemap renderer.
		echo $xml;
		exit;
	}
}
