<?php
/**
 * WordPress's sitemap of the shop's card pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Storefront;

use Pixonaut\WooCommerce\Catalogue\CardPages;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageUrls;
use WP_Sitemaps_Provider;

/**
 * Lists the pages of products that have pages (`PageTable`) and every
 * card's page (`CardPages`) in WordPress's own sitemap, beside the
 * products' pages its post provider lists. Of a product's pages only those
 * search engines may list are (`PageGate`), in each language, first; then
 * the cards.
 */
final class CardSitemapProvider extends WP_Sitemaps_Provider {

	/**
	 * The provider's name in the sitemap's address,
	 * `wp-sitemap-pixonautcards-1.xml`: WordPress takes lowercase letters only.
	 */
	public const NAME = 'pixonautcards';

	public function __construct() {
		$this->name        = self::NAME;
		$this->object_type = self::NAME;
	}

	/**
	 * A page of the sitemap.
	 *
	 * @param int    $page_num       The page, from 1.
	 * @param string $object_subtype Unused: the cards have no subtypes.
	 * @return array<int, array{loc: string, lastmod?: string}>
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		unset( $object_subtype );
		$per_page = wp_sitemaps_get_max_urls( self::NAME );
		$offset   = ( max( 1, (int) $page_num ) - 1 ) * $per_page;
		$pages    = PageTable::indexable_count();
		// The sitemap's pages are cut from the count, not from what is read, so no entry moves to another page.
		$of_pages = max( 0, min( $per_page, $pages - $offset ) );
		$listed   = 0 === $of_pages ? array() : array_filter( array_map( array( self::class, 'entry' ), PageTable::indexable( $of_pages, $offset ) ) );
		if ( $of_pages < $per_page ) {
			$listed = array_merge( $listed, CardPages::listed( $per_page - $of_pages, max( 0, $offset - $pages ) ) );
		}
		$entries = array();
		foreach ( $listed as $page ) {
			$entries[] = '' === $page['lastmod'] ? array( 'loc' => $page['loc'] ) : $page;
		}
		return $entries;
	}

	/**
	 * How many pages the sitemap has.
	 *
	 * @param string $object_subtype Unused: the cards have no subtypes.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		unset( $object_subtype );
		return (int) ceil( ( PageTable::indexable_count() + CardPages::count() ) / wp_sitemaps_get_max_urls( self::NAME ) );
	}

	/**
	 * A page's entry: its address, and when it or its text last changed;
	 * null when the product in its language is not published.
	 *
	 * @param PageRow $page A page.
	 * @return array{loc: string, lastmod: string}|null
	 */
	private static function entry( PageRow $page ): ?array {
		$post_id = PageRequest::rendered( $page );
		$url     = 'publish' === get_post_status( $post_id ) && '' === (string) get_post_field( 'post_password', $post_id ) ? PageUrls::address( $page ) : null;
		if ( null === $url ) {
			return null;
		}
		$changed = max( (int) get_post_timestamp( $post_id, 'modified' ), $page->text_post_id > 0 ? (int) get_post_timestamp( $page->text_post_id, 'modified' ) : 0 );
		return array(
			'loc'     => $url,
			'lastmod' => 0 === $changed ? '' : gmdate( DATE_W3C, $changed ),
		);
	}
}
