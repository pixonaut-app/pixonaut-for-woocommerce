<?php
/**
 * Which of a product's pages a listing shows.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WP_Query;
use WP_Term;

/**
 * Where a listing is decides which of a product's cards (`PageCards`) it
 * admits:
 *
 * - a capped place (the shop page, a tag's, an attribute's, a category
 *   that is not the product's own) admits the product's capped set;
 * - the product's own category (`OwnCategory`), or one of its ancestors,
 *   admits every card;
 * - a theme's archive (`/tema/hav/`) and a filter by theme admit the
 *   cards of the chosen themes, whatever the cap;
 * - a search whose words match a theme's name admits a product's cards of
 *   the matching themes, when it has any (`PageSearch`), and the capped
 *   set of any other product it finds;
 * - a Product Collection with a query of its own admits the first cards
 *   of the product's collection (`CardSettings::$collection`).
 *
 * Other filters, of what is made (a frame, a size), do not lift the cap:
 * they apply to each page alike, so they keep or leave out the product as
 * a whole. The listing's SQL (`condition()`) and its counts (`admits()`)
 * read the same rule.
 */
final class ListingPlace {

	/**
	 * The products with pages of each category of their own, by category id, worked out once a request.
	 *
	 * @var array<int, list<int>>
	 */
	private static array $own_products = array();

	/**
	 * @param bool     $capped     Whether a product not otherwise admitting every card shows its capped set.
	 * @param int|null $category   The category listed; its products of their own category list every card.
	 * @param string[] $themes     The page keys of the chosen themes: a product having any lists those.
	 * @phpstan-param list<string> $themes
	 * @param bool     $collection Whether it is a collection with a query of its own.
	 */
	public function __construct(
		public readonly bool $capped = true,
		public readonly ?int $category = null,
		public readonly array $themes = array(),
		public readonly bool $collection = false,
	) {
	}

	/**
	 * The place of a collection with a query of its own.
	 */
	public static function collection(): self {
		return new self( true, null, array(), true );
	}

	/**
	 * The place of a listing by its query's variables.
	 *
	 * @param array<array-key, mixed>  $vars   The query's variables.
	 * @param array<string, list<int>> $chosen The attribute filters' values, term ids by taxonomy.
	 */
	public static function of_vars( array $vars, array $chosen ): self {
		$themes = array();
		foreach ( $chosen[ ThemeAttribute::TAXONOMY ] ?? array() as $term_id ) {
			$term = get_term( $term_id, ThemeAttribute::TAXONOMY );
			if ( $term instanceof WP_Term ) {
				$themes[] = PageKey::theme( $term->slug );
			}
		}
		$archive = $vars[ ThemeAttribute::TAXONOMY ] ?? null;
		if ( is_string( $archive ) && '' !== $archive ) {
			foreach ( explode( ',', $archive ) as $slug ) {
				$themes[] = PageKey::theme( sanitize_title( $slug ) );
			}
		}
		if ( array() !== $themes ) {
			return new self( false, null, array_values( array_unique( $themes ) ) );
		}
		$category = $vars['product_cat'] ?? null;
		$term     = is_string( $category ) && '' !== $category && ! str_contains( $category, ',' ) && ! str_contains( $category, '+' ) ? get_term_by( 'slug', $category, 'product_cat' ) : false;
		return new self( true, $term instanceof WP_Term ? $term->term_id : null, PageSearch::matched( PageSearch::words( $vars ) ) );
	}

	/**
	 * The place of a listing's query.
	 *
	 * @param WP_Query                 $query  The listing's query.
	 * @param array<string, list<int>> $chosen The attribute filters' values, term ids by taxonomy.
	 */
	public static function of_query( WP_Query $query, array $chosen ): self {
		return self::of_vars( $query->query_vars, $chosen );
	}

	/**
	 * Whether the place shows one of a product's pages.
	 *
	 * @param PageRow   $page  A page of the product.
	 * @param PageRow[] $pages All its pages.
	 * @phpstan-param list<PageRow> $pages
	 */
	public function admits( PageRow $page, array $pages ): bool {
		if ( ! $page->is_listed() || ! $page->is_page() || PageTable::SITE_LANG !== $page->lang ) {
			return false;
		}
		if ( $this->collection ) {
			return $page->in_collection;
		}
		if ( array() !== $this->themes ) {
			foreach ( $pages as $other ) {
				if ( $other->is_listed() && in_array( $other->page_key, $this->themes, true ) ) {
					return in_array( $page->page_key, $this->themes, true );
				}
			}
		}
		if ( ! $this->capped || $page->in_cap ) {
			return true;
		}
		return null !== $this->category && in_array( $this->category, OwnCategory::with_ancestors( $page->product_id ), true );
	}

	/**
	 * How many of a product's pages the place shows: one, the product
	 * itself, while none is ranked.
	 *
	 * @param int $product_id A product with pages.
	 */
	public function count( int $product_id ): int {
		$pages = PageTable::pages_of( $product_id );
		if ( ! self::ranked( $pages ) ) {
			return 1;
		}
		return count( array_filter( $pages, fn ( PageRow $page ): bool => $this->admits( $page, $pages ) ) );
	}

	/**
	 * Whether a product's pages are ranked: a page not gone has a rank.
	 * Its pages are all ranked at once, or none.
	 *
	 * @param PageRow[] $pages A product's pages.
	 * @phpstan-param list<PageRow> $pages
	 */
	public static function ranked( array $pages ): bool {
		foreach ( $pages as $page ) {
			if ( PageRow::GONE !== $page->state && PageRow::UNRANKED !== $page->card_rank ) {
				return true;
			}
		}
		return array() === $pages;
	}

	/**
	 * The condition of `admits()` on a joined page row, in SQL.
	 *
	 * @param string $alias The joined page rows' alias.
	 */
	public function condition( string $alias ): string {
		global $wpdb;
		$table = PageTable::table();
		if ( $this->collection ) {
			return "{$alias}.in_collection = 1";
		}
		$base = $this->capped ? "{$alias}.in_cap = 1" : '1 = 1';
		if ( $this->capped && null !== $this->category ) {
			$own = self::own_products( $this->category );
			if ( array() !== $own ) {
				$base = "( {$base} OR {$alias}.product_id IN ( " . implode( ', ', array_map( 'intval', $own ) ) . ' ) )';
			}
		}
		if ( array() === $this->themes ) {
			return $base;
		}
		$in = implode( ', ', array_fill( 0, count( $this->themes ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table names, a constant alias and a placeholder per key.
		$themed = $wpdb->prepare(
			"( {$alias}.page_key IN ( {$in} ) OR ( {$base} AND NOT EXISTS ( SELECT 1 FROM {$table} AS themed WHERE themed.product_id = {$alias}.product_id AND themed.kind = %s AND themed.lang = %s AND themed.card_rank >= 0 AND themed.page_key IN ( {$in} ) ) ) )",
			...array_merge( $this->themes, array( PageRow::PAGE, PageTable::SITE_LANG ), $this->themes )
		);
		// phpcs:enable
		return is_string( $themed ) ? $themed : $base;
	}

	/**
	 * The products with pages whose own category is a category or one of
	 * its descendants: of those filed under it, as a product's own category
	 * is one of its own.
	 *
	 * @param int $category A category.
	 * @return list<int>
	 */
	private static function own_products( int $category ): array {
		if ( isset( self::$own_products[ $category ] ) ) {
			return self::$own_products[ $category ];
		}
		global $wpdb;
		$table = PageTable::table();
		$terms = array_merge( array( $category ), array_map( 'intval', (array) get_term_children( $category, OwnCategory::TAXONOMY ) ) );
		$in    = implode( ', ', array_fill( 0, count( $terms ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own table and WordPress's term tables, read once a request; a placeholder per term.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT page.product_id FROM {$table} AS page
				INNER JOIN {$wpdb->term_relationships} AS filed ON filed.object_id = page.product_id
				INNER JOIN {$wpdb->term_taxonomy} AS term ON term.term_taxonomy_id = filed.term_taxonomy_id AND term.taxonomy = %s AND term.term_id IN ( {$in} )
				WHERE page.kind = %s AND page.card_rank >= 0",
				OwnCategory::TAXONOMY,
				...array_merge( $terms, array( PageRow::PAGE ) )
			)
		);
		// phpcs:enable
		$own = array();
		foreach ( is_array( $ids ) ? array_map( 'intval', $ids ) : array() as $product_id ) {
			if ( in_array( $category, OwnCategory::with_ancestors( $product_id ), true ) ) {
				$own[] = $product_id;
			}
		}
		self::$own_products[ $category ] = $own;
		return $own;
	}

	/**
	 * Forgets what was read this request, as a test needs.
	 */
	public static function forget(): void {
		self::$own_products = array();
	}
}
