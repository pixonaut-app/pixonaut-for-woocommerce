<?php
/**
 * The variation a variable product's page opens on.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Storefront;

use Pixonaut\WooCommerce\Catalogue\ApplicableAttributes;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Reads the attribute values a variable product's add-to-cart form opens on,
 * as WooCommerce chooses them: the request's `attribute_*` values, else the
 * product's defaults, which its own page fills in to a whole variation
 * (`OpeningDefaults`). A split card's link chooses some of them this way.
 */
final class OpeningChoice {

	/**
	 * The value the form opens each attribute on, by its field name, as
	 * `wc_dropdown_variation_attribute_options()` chooses it; an empty
	 * string for an attribute it opens on no value of.
	 *
	 * @param WC_Product $product A variable product.
	 * @return array<string, string>
	 */
	public static function values( WC_Product $product ): array {
		if ( ! $product instanceof WC_Product_Variable ) {
			return array();
		}
		$requested = self::requested( $product );
		$chosen    = array();
		foreach ( array_keys( $product->get_variation_attributes() ) as $name ) {
			$attribute                           = sanitize_title( (string) $name );
			$chosen[ 'attribute_' . $attribute ] = $requested[ $attribute ] ?? $product->get_variation_default_attribute( (string) $name );
		}
		return $chosen;
	}

	/**
	 * The values the request names for the product's attributes, by
	 * attribute as a variation keeps it (`pa_colour`), as
	 * `wc_dropdown_variation_attribute_options()` reads them: an attribute
	 * named with no value opens on none, whatever its default.
	 *
	 * @param WC_Product $product A variable product.
	 * @return array<string, string>
	 */
	public static function requested( WC_Product $product ): array {
		if ( ! $product instanceof WC_Product_Variable ) {
			return array();
		}
		$requested = array();
		foreach ( array_keys( $product->get_variation_attributes() ) as $name ) {
			$attribute = sanitize_title( (string) $name );
			$field     = 'attribute_' . $attribute;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read as WooCommerce reads it to choose the option; nothing is changed.
			if ( isset( $_REQUEST[ $field ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
				$requested[ $attribute ] = sanitize_text_field( wp_unslash( (string) $_REQUEST[ $field ] ) );
			}
		}
		return $requested;
	}

	/**
	 * Whether each of some values is empty or one the product offers, as
	 * its variations keep it, and the values together are held by one of
	 * its enabled variations (an attribute of "any" value holding all).
	 * What a page opens on is kept between requests only then
	 * (`ProductPageCache`), so no address makes up a key of its own.
	 *
	 * @param WC_Product            $product A variable product.
	 * @param array<string, string> $values  Values by attribute as a variation keeps it (`pa_colour`), or by field name (`attribute_pa_colour`).
	 */
	public static function offers_all( WC_Product $product, array $values ): bool {
		if ( ! $product instanceof WC_Product_Variable ) {
			return false;
		}
		$offered = array();
		foreach ( $product->get_variation_attributes() as $name => $options ) {
			$offered[ 'attribute_' . sanitize_title( (string) $name ) ] = array_map( 'strval', (array) $options );
		}
		$named = array();
		foreach ( $values as $attribute => $value ) {
			$field = str_starts_with( (string) $attribute, 'attribute_' ) ? (string) $attribute : 'attribute_' . $attribute;
			if ( '' === $value ) {
				continue;
			}
			if ( ! in_array( $value, $offered[ $field ] ?? array(), true ) ) {
				return false;
			}
			$named[ $field ] = $value;
		}
		if ( array() === $named ) {
			return true;
		}
		foreach ( ApplicableAttributes::kept_variations( $product ) as $attributes ) {
			$held = array_filter( $named, static fn ( string $value, string $field ): bool => '' === ( $attributes[ $field ] ?? '' ) || $attributes[ $field ] === $value, ARRAY_FILTER_USE_BOTH );
			if ( count( $held ) === count( $named ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The first of `$variations` the product's page opens on: one whose
	 * attributes hold every value the form opens on, an attribute of "any"
	 * value holding all, and that the form offers. 0 for none, for a choice
	 * of no value at all, and anywhere but the product's own page.
	 *
	 * @param WC_Product             $product    The variable product.
	 * @param array<int, WC_Product> $variations Its variations by id, in the order to try them.
	 */
	public static function variation_among( WC_Product $product, array $variations ): int {
		if ( ! is_product() || get_queried_object_id() !== $product->get_id() ) {
			return 0;
		}
		$chosen = array_filter( self::values( $product ), static fn ( string $value ): bool => '' !== $value );
		if ( array() === $chosen ) {
			return 0;
		}
		$first = 0;
		foreach ( $variations as $id => $variation ) {
			if ( ! $variation instanceof WC_Product_Variation || ! self::offered( $variation ) ) {
				continue;
			}
			$attributes = $variation->get_variation_attributes();
			$held       = array_filter( $chosen, static fn ( string $value, string $field ): bool => '' === (string) ( $attributes[ $field ] ?? '' ) || 0 === strcasecmp( (string) $attributes[ $field ], $value ), ARRAY_FILTER_USE_BOTH );
			if ( count( $held ) !== count( $chosen ) ) {
				continue;
			}
			// Of the ones agreeing, the one its blank's photos show: a garment opens at the size they show.
			if ( true === ProductVariant::stored_on( $variation )?->shown ) {
				return (int) $id;
			}
			$first = 0 === $first ? (int) $id : $first;
		}
		return $first;
	}

	/**
	 * The first of the variations the form offers that agrees with what is
	 * chosen and that its blank's photos show (`ProductVariant::$shown`);
	 * null for none.
	 *
	 * @param array                 $variations The product's variations, in their order.
	 * @param array<string, string> $chosen     What is chosen, by attribute as a variation keeps it.
	 * @phpstan-param list<WC_Product_Variation> $variations
	 */
	public static function shown_among( array $variations, array $chosen ): ?WC_Product_Variation {
		foreach ( $variations as $variation ) {
			if ( ! self::offered( $variation ) || true !== ProductVariant::stored_on( $variation )?->shown ) {
				continue;
			}
			$held = array_map( 'strval', $variation->get_attributes() );
			$off  = array_filter( $chosen, static fn ( string $value, string $attribute ): bool => '' !== ( $held[ $attribute ] ?? '' ) && $held[ $attribute ] !== $value, ARRAY_FILTER_USE_BOTH );
			if ( array() === $off ) {
				return $variation;
			}
		}
		return null;
	}

	/**
	 * Whether the add-to-cart form offers the variation, as
	 * `WC_Product_Variable::get_available_variations()` decides: a variation
	 * out of stock while the store hides those, or one not visible, is left
	 * out of the form, which then opens on none.
	 *
	 * @param WC_Product_Variation $variation A variation.
	 */
	public static function offered( WC_Product_Variation $variation ): bool {
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $variation->is_in_stock() ) {
			return false;
		}
		return $variation->exists() && $variation->variation_is_visible();
	}
}
