<?php
/**
 * The category a product belongs to first.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WP_Term;

/**
 * A product's own category is the one its address names: the primary
 * category Yoast SEO or Rank Math keeps for it, when it is one of the
 * product's, else the deepest of its categories (the first of those
 * deepest alike), as WooCommerce picks the `%product_cat%` of a product
 * permalink. Those plugins give WooCommerce's permalink the same primary
 * category, so a page's own category and its address agree. Its own
 * category and that category's ancestors list every page of the product
 * (`ListingPlace`); any other category lists its capped set.
 */
final class OwnCategory {

	/**
	 * The product meta each SEO plugin keeps a product's primary category in.
	 */
	private const PRIMARY_META = array( '_yoast_wpseo_primary_product_cat', 'rank_math_primary_product_cat' );

	public const TAXONOMY = 'product_cat';

	/**
	 * The term ids of a product's own category and its ancestors; none for
	 * a product in no category.
	 *
	 * @param int $product_id A product.
	 * @return list<int>
	 */
	public static function with_ancestors( int $product_id ): array {
		$own = self::of( $product_id );
		if ( null === $own ) {
			return array();
		}
		return array_values( array_merge( array( $own->term_id ), array_map( 'intval', get_ancestors( $own->term_id, self::TAXONOMY, 'taxonomy' ) ) ) );
	}

	/**
	 * A product's own category; null for a product in none.
	 *
	 * @param int $product_id A product.
	 */
	public static function of( int $product_id ): ?WP_Term {
		$terms = get_the_terms( $product_id, self::TAXONOMY );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return null;
		}
		$terms = array_values( $terms );
		foreach ( self::PRIMARY_META as $meta ) {
			$primary = (int) get_post_meta( $product_id, $meta, true );
			foreach ( $terms as $term ) {
				if ( $primary > 0 && $term->term_id === $primary ) {
					return $term;
				}
			}
		}
		$deepest = null;
		$depth   = -1;
		foreach ( $terms as $term ) {
			$ancestors = 0 === $term->parent ? 0 : count( get_ancestors( $term->term_id, self::TAXONOMY, 'taxonomy' ) );
			if ( $ancestors > $depth ) {
				$deepest = $term;
				$depth   = $ancestors;
			}
		}
		return $deepest;
	}
}
