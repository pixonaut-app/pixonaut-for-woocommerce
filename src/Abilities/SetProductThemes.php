<?php
/**
 * The ability that sets which themes and layouts a product does not sell.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Closure;
use Pixonaut\WooCommerce\Admin\ProductThemesField;
use Pixonaut\WooCommerce\Pages\CardSettings;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Sets the themes and layouts a product excludes, as unticking them in its
 * Themes section does. The product's Theme attribute and its report to
 * Pixonaut follow shortly after, as a job. Excluding a theme or layout a
 * newer template version lacks lets the product move to that version.
 * Whoever may edit the product may set them.
 */
final class SetProductThemes implements Ability {

	/**
	 * The most themes or layouts one call excludes.
	 */
	private const MAX_LOOKS = 200;

	/**
	 * @param Closure $field Stores the exclusions.
	 * @phpstan-param Closure(): ProductThemesField $field
	 */
	public function __construct( private readonly Closure $field ) {
	}

	public function name(): string {
		return 'set-product-themes';
	}

	public function definition(): array {
		$keys = array(
			'type'     => 'array',
			'maxItems' => self::MAX_LOOKS,
			'items'    => array(
				'type'      => 'string',
				'minLength' => 1,
			),
		);
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Set the themes a product does not sell', 'pixonaut-for-woocommerce' ),
			'description'         => __( 'Sets the themes, by theme key, and layouts, by handle, a product does not sell, as `get-product-themes` lists them: `excluded_themes` and `excluded_layouts` replace the product\'s lists; one left out keeps its list. `listing` sets how the product is listed, as `get-product-themes` describes it under `cards`: each setting given replaces the product\'s, one left out is kept; the manual order names the product\'s page keys. Every theme and layout of its templates not excluded is sold once Pixonaut has it ready on every printed side. The product\'s Theme attribute follows within a minute. Excluding a theme or layout a newer template version lacks (`held`) lets the product move to that version at its next check, which is queued. The answer is what the product has now, as `get-product-themes` gives it; its states follow the change once the product\'s themes are worked out again.', 'pixonaut-for-woocommerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'excluded_themes'  => $keys,
					'excluded_layouts' => $keys,
					'listing'          => GetProductThemes::listing_schema(),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => GetProductThemes::output_schema(),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( ProductLinks::class, 'can_edit' ),
			'annotations'         => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * @param mixed $input `product_id`, and `excluded_themes`, `excluded_layouts` or both.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = ProductLinks::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		if ( $product->get_parent_id() > 0 ) {
			return new WP_Error( 'pixonaut_wc_themes_on_variation', __( 'Themes are sold by the product, not by one of its variations: give the product\'s id.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_REQUEST ) );
		}
		$record  = ProductThemes::of( $product );
		$themes  = self::keys( $input, 'excluded_themes' ) ?? $record->excluded_themes;
		$layouts = self::keys( $input, 'excluded_layouts' ) ?? $record->excluded_layouts;
		if ( is_array( $input['listing'] ?? null ) ) {
			$listing = $input['listing'];
			foreach ( array( 'order' ) as $field ) {
				if ( is_array( $listing[ $field ] ?? null ) ) {
					$unknown = array_values( array_filter( $listing[ $field ], static fn ( mixed $key ): bool => ! is_string( $key ) || null === PageTable::page( $product->get_id(), $key ) ) );
					if ( array() !== $unknown ) {
						/* translators: 1: the setting, order; 2: the page keys, comma separated. */
						return new WP_Error( 'pixonaut_wc_unknown_page', sprintf( __( 'The product has no page %2$s, named in %1$s: use the page keys `get-product-themes` lists under `cards`.', 'pixonaut-for-woocommerce' ), $field, implode( ', ', array_map( 'strval', $unknown ) ) ), array( 'status' => WP_Http::BAD_REQUEST ) );
					}
				}
			}
			( $this->field )()->list_as( $product, CardSettings::of( $product->get_id() )->with( $listing ) );
		}
		( $this->field )()->exclude( $product, $themes, $layouts );
		return GetProductThemes::answer( $product );
	}

	/**
	 * The keys given for a field; null when it was left out.
	 *
	 * @param mixed  $input The call's input.
	 * @param string $field `excluded_themes` or `excluded_layouts`.
	 * @return list<string>|null
	 */
	private static function keys( mixed $input, string $field ): ?array {
		if ( ! is_array( $input ) || ! is_array( $input[ $field ] ?? null ) ) {
			return null;
		}
		return array_values( array_unique( array_map( static fn ( mixed $key ): string => sanitize_key( (string) $key ), $input[ $field ] ) ) );
	}
}
