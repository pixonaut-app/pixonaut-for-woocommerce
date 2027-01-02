<?php
/**
 * The ability that works a product's pages out again.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Closure;
use Pixonaut\WooCommerce\Themes\Projection;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Queues the work that makes a product's pages from its templates' themes
 * and layouts (`Projection`), for up to `MAX_PRODUCTS` products: each page
 * made, its state, and whether search engines list it. It answers at once;
 * the pages follow within a minute. Whoever may edit every product named
 * may queue it.
 */
final class RebuildProductPages implements Ability {

	/**
	 * The most products one call queues.
	 */
	private const MAX_PRODUCTS = 50;

	/**
	 * @param Closure $projection Works the products' pages out.
	 * @phpstan-param Closure(): Projection $projection
	 */
	public function __construct( private readonly Closure $projection ) {
	}

	public function name(): string {
		return 'rebuild-product-pages';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Work out products’ pages again', 'pixonaut-for-woocommerce' ),
			'description'         => sprintf(
				/* translators: %d: the most products one call queues. */
				__( 'Queues working out the pages of up to %d products again from their Pixonaut templates\' themes and layouts: the pages made, their states, and whether search engines list them. It happens by itself after every change; use this when a product\'s pages look out of date. It answers at once with the products `queued`; read the result with `get-product-pages` a minute later.', 'pixonaut-for-woocommerce' ),
				self::MAX_PRODUCTS
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_ids' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => self::MAX_PRODUCTS,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'required'             => array( 'product_ids' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'queued' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( $this, 'can_edit_all' ),
			'annotations'         => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * Whether the user may edit every product named.
	 *
	 * @param mixed $input `product_ids`.
	 */
	public function can_edit_all( mixed $input = null ): bool {
		$ids = self::ids( $input );
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return false;
			}
		}
		return array() !== $ids;
	}

	/**
	 * @param mixed $input `product_ids`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$queued = array();
		foreach ( self::ids( $input ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && 'product' === get_post_type( $id ) ) {
				( $this->projection )()->queue( $product );
				$queued[] = $id;
			}
		}
		if ( array() === $queued ) {
			return new WP_Error( 'pixonaut_wc_ability_unknown_product', __( 'No product has these ids.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_REQUEST ) );
		}
		return array( 'queued' => $queued );
	}

	/**
	 * @param mixed $input `product_ids`.
	 * @return list<int>
	 */
	private static function ids( mixed $input ): array {
		$ids = is_array( $input ) && is_array( $input['product_ids'] ?? null ) ? $input['product_ids'] : array();
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX_PRODUCTS );
	}
}
