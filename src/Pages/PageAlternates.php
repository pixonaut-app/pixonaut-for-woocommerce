<?php
/**
 * A page's addresses in the shop's other languages, for search engines.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A page of a product translated with WPML or Polylang has a row in each
 * language (`PageRows`). On a page search engines may list, the head names
 * the same page, by product and page key, in every language where search
 * engines may list it too, with `hreflang`; `x-default` is the shop's own
 * language's page, when it is one of them. A page they may not list names
 * none, and neither does a page no other language has.
 *
 * WPML and Polylang name the product's own translations instead, whose
 * addresses only send the shopper on to a page: on a page's request theirs
 * are left out, so the plugin is the only one naming them.
 */
final class PageAlternates {

	/**
	 * With the other links in the head, before the theme's tags.
	 */
	private const HEAD_PRIORITY = 2;

	/**
	 * The `hreflang` of the page for a language not listed.
	 */
	private const X_DEFAULT = 'x-default';

	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_links' ), self::HEAD_PRIORITY );
		add_filter( 'wpml_hreflangs', array( $this, 'none_of_theirs' ) );
		add_filter( 'wpml_hreflangs_html', array( $this, 'none_of_theirs_html' ) );
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'none_of_theirs' ) );
	}

	/**
	 * Prints the page's `hreflang` links.
	 */
	public function print_links(): void {
		foreach ( self::of_request() as $hreflang => $url ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $hreflang ), esc_url( $url ) );
		}
	}

	/**
	 * WPML's or Polylang's `hreflang` addresses: none on a page's request.
	 *
	 * @param mixed $alternates Their addresses, by language.
	 * @return mixed
	 */
	public function none_of_theirs( mixed $alternates ): mixed {
		return null === PageRequest::shown() ? $alternates : array();
	}

	/**
	 * WPML's `hreflang` links: none on a page's request.
	 *
	 * @param mixed $html The links.
	 * @return mixed
	 */
	public function none_of_theirs_html( mixed $html ): mixed {
		return null === PageRequest::shown() ? $html : '';
	}

	/**
	 * The request's page's addresses by `hreflang`, the page's own among
	 * them; none when it has no other language search engines may list.
	 *
	 * @return array<string, string>
	 */
	public static function of_request(): array {
		$page = PageRequest::shown();
		if ( null === $page || ! PageGate::of_page( $page, $page->lang )->indexable ) {
			return array();
		}
		$alternates = array();
		$default    = null;
		foreach ( PageTable::rows_of( $page->product_id ) as $row ) {
			$listed = $row->id === $page->id || ( $row->indexable && PageRow::SOLD === $row->state );
			if ( ! $row->is_page() || $row->page_key !== $page->page_key || ! $listed || 'publish' !== get_post_status( PageRequest::rendered( $row ) ) ) {
				continue;
			}
			$url = PageUrls::address( $row );
			if ( null === $url ) {
				continue;
			}
			$alternates[ PageLanguages::tag( $row->lang ) ] = $url;
			if ( PageTable::SITE_LANG === $row->lang ) {
				$default = $url;
			}
		}
		if ( count( $alternates ) < 2 ) {
			return array();
		}
		if ( null !== $default ) {
			$alternates[ self::X_DEFAULT ] = $default;
		}
		return $alternates;
	}
}
