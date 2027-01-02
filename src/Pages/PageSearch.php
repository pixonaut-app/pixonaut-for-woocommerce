<?php
/**
 * The shop's search finding a product by the themes it sells.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WP_Query;

/**
 * A product search matches a product by its title and text, as WordPress
 * does, and by the name of a theme it sells, matched as WordPress matches
 * a word (`LIKE %word%`): "havet" finds "Personlig födelsetavla", sold in
 * Havet. Such a product is listed as its pages of the matching themes
 * (`ListingPlace`), first among the results; a product found by its own
 * text is listed as its capped set.
 */
final class PageSearch {

	/**
	 * The matching themes' page keys, by the search's words, worked out once a request.
	 *
	 * @var array<string, list<string>>
	 */
	private static array $matched = array();

	public function register(): void {
		add_filter( 'posts_search', array( $this, 'search' ), 10, 2 );
		add_filter( 'posts_search_orderby', array( $this, 'order' ), 10, 2 );
	}

	/**
	 * A product search's condition, also finding the products sold in a
	 * theme whose name matches one of its words.
	 *
	 * @param mixed $search The search's condition, beginning with ` AND `.
	 * @param mixed $query  The query.
	 * @return mixed
	 */
	public function search( mixed $search, mixed $query ): mixed {
		$sold_in = $query instanceof WP_Query && is_string( $search ) && '' !== trim( $search ) ? self::sold_in( $query ) : '';
		if ( '' === $sold_in ) {
			return $search;
		}
		global $wpdb;
		// WordPress ends a search with its own restriction to posts without a password for a visitor not logged in; it holds for the theme's products too.
		$password = " AND ({$wpdb->posts}.post_password = '') ";
		$own      = preg_replace( '/^\s*AND\s+/', '', (string) $search, 1 );
		$guarded  = str_contains( (string) $own, $password );
		$own      = str_replace( $password, '', (string) $own );
		return ' AND ( ' . $own . " OR {$sold_in} )" . ( $guarded ? $password : '' );
	}

	/**
	 * A product search's order, the products sold in a matching theme first.
	 *
	 * @param mixed $orderby The search's order.
	 * @param mixed $query   The query.
	 * @return mixed
	 */
	public function order( mixed $orderby, mixed $query ): mixed {
		$sold_in = $query instanceof WP_Query && is_string( $orderby ) ? self::sold_in( $query ) : '';
		if ( '' === $sold_in ) {
			return $orderby;
		}
		return "{$sold_in} DESC" . ( '' === trim( (string) $orderby ) ? '' : ', ' . $orderby );
	}

	/**
	 * The condition holding for the products sold in a theme whose name
	 * matches a word of a product search; empty for another query, or
	 * when no theme matches.
	 *
	 * @param WP_Query $query A query.
	 */
	private static function sold_in( WP_Query $query ): string {
		if ( ! self::searches_products( $query ) ) {
			return '';
		}
		$keys = self::matched( self::words( $query->query_vars ) );
		if ( array() === $keys ) {
			return '';
		}
		global $wpdb;
		$table = PageTable::table();
		$in    = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names and a placeholder per key.
		$sold_in = $wpdb->prepare( "{$wpdb->posts}.ID IN ( SELECT matched.product_id FROM {$table} AS matched WHERE matched.kind = %s AND matched.lang = %s AND matched.card_rank >= 0 AND matched.page_key IN ( {$in} ) )", PageRow::PAGE, PageTable::SITE_LANG, ...$keys );
		return is_string( $sold_in ) ? '( ' . $sold_in . ' )' : '';
	}

	/**
	 * Whether a query searches the shop's products.
	 *
	 * @param WP_Query $query A query.
	 */
	private static function searches_products( WP_Query $query ): bool {
		$types = (array) $query->get( 'post_type' );
		return ! is_admin() && $query->is_search() && in_array( 'product', $types, true );
	}

	/**
	 * The words a query searches for.
	 *
	 * @param array<array-key, mixed> $vars A query's variables.
	 * @return list<string>
	 */
	public static function words( array $vars ): array {
		$words = $vars['search_terms'] ?? null;
		return is_array( $words ) ? array_values( array_filter( array_map( 'strval', $words ), static fn ( string $word ): bool => '' !== $word ) ) : array();
	}

	/**
	 * The page keys of the themes whose names match any of some words.
	 *
	 * @param string[] $words Searched words.
	 * @phpstan-param list<string> $words
	 * @return list<string>
	 */
	public static function matched( array $words ): array {
		if ( array() === $words ) {
			return array();
		}
		$memo = implode( "\n", $words );
		if ( isset( self::$matched[ $memo ] ) ) {
			return self::$matched[ $memo ];
		}
		$keys = array();
		foreach ( $words as $word ) {
			$terms = get_terms(
				array(
					'taxonomy'   => ThemeAttribute::TAXONOMY,
					'name__like' => $word,
					'hide_empty' => false,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$keys[] = PageKey::theme( $term->slug );
			}
		}
		self::$matched[ $memo ] = array_values( array_unique( $keys ) );
		return self::$matched[ $memo ];
	}

	/**
	 * Forgets the themes matched this request, as a test needs.
	 */
	public static function forget(): void {
		self::$matched = array();
	}
}
