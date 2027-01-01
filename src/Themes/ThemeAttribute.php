<?php
/**
 * The global "Tema" attribute each themed product carries on its parent.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Schema;
use WC_Product;
use WC_Product_Attribute;
use WP_Error;
use WP_Term;

/**
 * `pa_tema` is a global attribute the plugin makes the first time a product
 * sells a theme, with archives, so `/tema/hav/` lists every product in the
 * theme and the shop's attribute filter can offer it. Its terms are theme
 * keys: the slug is the key and never changes, and the name is the theme's
 * as Pixonaut reads it, kept in step until the merchant renames the term.
 * A product carries it on its parent, listing the themes it sells, never
 * for its variations: a theme is a page of the product, not something made.
 * The plugin writes the row every time it works out the product's themes,
 * so the row always says what the product sells.
 */
final class ThemeAttribute {

	/**
	 * The attribute's slug, which names its taxonomy and its archives' address.
	 */
	public const SLUG = 'tema';

	public const TAXONOMY = 'pa_' . self::SLUG;

	/**
	 * Term meta holding the name the plugin last gave the term.
	 */
	public const WRITTEN_NAME_META = Schema::THEME_TERM_NAME_META;

	/**
	 * The attribute's id, made when there is none yet; 0 when it could not be made.
	 */
	public static function ensure(): int {
		$id = wc_attribute_taxonomy_id_by_name( self::SLUG );
		if ( $id < 1 ) {
			if ( taxonomy_exists( self::TAXONOMY ) ) {
				// Left registered by an attribute deleted since: WooCommerce refuses a slug whose taxonomy exists.
				unregister_taxonomy( self::TAXONOMY );
			}
			$made = wc_create_attribute(
				array(
					/* translators: Name of the product attribute the plugin makes for the themes products are sold in, such as Havet or Arktis. Shoppers read it in the shop's filters and on product pages. */
					'name'         => __( 'Theme', 'pixonaut-for-woocommerce' ),
					'slug'         => self::SLUG,
					'type'         => 'select',
					'order_by'     => 'name',
					'has_archives' => true,
				)
			);
			if ( $made instanceof WP_Error ) {
				return 0;
			}
			$id = $made;
		}
		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			// WooCommerce registers attribute taxonomies on `init`, before this one existed.
			$permalinks = wc_get_permalink_structure();
			register_taxonomy(
				self::TAXONOMY,
				array( 'product' ),
				array(
					'labels'                => array( 'name' => wc_attribute_label( self::TAXONOMY ) ),
					'hierarchical'          => false,
					'update_count_callback' => '_update_post_term_count',
					'show_ui'               => false,
					'public'                => true,
					'query_var'             => true,
					'rewrite'               => array(
						'slug'         => trailingslashit( $permalinks['attribute_rewrite_slug'] ) . self::SLUG,
						'with_front'   => false,
						'hierarchical' => true,
					),
				)
			);
		}
		return $id;
	}

	/**
	 * The term of a theme key, made with its name when there is none; its
	 * name follows the one given while it still holds the one last written.
	 * Null when it could not be made.
	 *
	 * @param string $key  The theme key.
	 * @param string $name Its name, as Pixonaut reads it.
	 */
	public static function term( string $key, string $name ): ?WP_Term {
		$term = get_term_by( 'slug', $key, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			$made = wp_insert_term( $name, self::TAXONOMY, array( 'slug' => $key ) );
			if ( $made instanceof WP_Error ) {
				return null;
			}
			update_term_meta( (int) $made['term_id'], self::WRITTEN_NAME_META, $name );
			$term = get_term( (int) $made['term_id'], self::TAXONOMY );
			return $term instanceof WP_Term ? $term : null;
		}
		$written = get_term_meta( $term->term_id, self::WRITTEN_NAME_META, true );
		if ( $name !== $term->name && ( '' === $written || $written === $term->name ) ) {
			// Renamed in Pixonaut, and not by the merchant since.
			wp_update_term( $term->term_id, self::TAXONOMY, array( 'name' => $name ) );
			update_term_meta( $term->term_id, self::WRITTEN_NAME_META, $name );
			$fresh = get_term( $term->term_id, self::TAXONOMY );
			$term  = $fresh instanceof WP_Term ? $fresh : $term;
		}
		return $term;
	}

	/**
	 * Sets a product's row of the attribute to the themes it sells, or
	 * takes the row away when it sells none. Saves the product only when
	 * the row changed. A row used for variations is the shop's own and is
	 * left as it is.
	 *
	 * @param WC_Product            $product A product, not a variation.
	 * @param array<string, string> $sold    The themes sold, names by key, in order.
	 * @return bool Whether the product changed.
	 */
	public static function apply( WC_Product $product, array $sold ): bool {
		$attributes = $product->get_attributes();
		$current    = $attributes[ self::TAXONOMY ] ?? null;
		if ( $current instanceof WC_Product_Attribute && $current->get_variation() ) {
			// The shop's own attribute of the same name, used for its variations: not the plugin's to change.
			return false;
		}
		if ( array() === $sold ) {
			if ( ! $current instanceof WC_Product_Attribute ) {
				return false;
			}
			unset( $attributes[ self::TAXONOMY ] );
			$product->set_attributes( $attributes );
			$product->save();
			return true;
		}
		$id = self::ensure();
		if ( $id < 1 ) {
			return false;
		}
		$term_ids = array();
		foreach ( $sold as $key => $name ) {
			$term = self::term( (string) $key, $name );
			if ( null !== $term ) {
				$term_ids[] = $term->term_id;
			}
		}
		if ( $current instanceof WC_Product_Attribute && $current->get_options() === $term_ids && $current->get_visible() && ! $current->get_variation() ) {
			return false;
		}
		$row = new WC_Product_Attribute();
		$row->set_id( $id );
		$row->set_name( self::TAXONOMY );
		$row->set_options( $term_ids );
		$row->set_visible( true );
		$row->set_variation( false );
		$row->set_position( $current instanceof WC_Product_Attribute ? $current->get_position() : count( $attributes ) );
		// WooCommerce's objects are shared with the product's cached copy: a new row, never one changed in place.
		$attributes[ self::TAXONOMY ] = $row;
		$product->set_attributes( $attributes );
		$product->save();
		return true;
	}

	/**
	 * The products in a theme, newest first.
	 *
	 * @param int $term_id The theme's term.
	 * @param int $limit   How many at most.
	 * @return list<int> Product ids.
	 */
	public static function products_in( int $term_id, int $limit ): array {
		$ids = get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one term's products, on its own admin screen.
				'tax_query'        => array(
					array(
						'taxonomy' => self::TAXONOMY,
						'terms'    => array( $term_id ),
					),
				),
			)
		);
		return array_values( array_map( 'intval', $ids ) );
	}
}
