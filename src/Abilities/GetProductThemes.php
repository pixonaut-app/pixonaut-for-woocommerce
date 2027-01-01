<?php
/**
 * The ability that reads the themes and layouts a product sells.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Admin\ProductThemesField;
use Pixonaut\WooCommerce\Themes\PageAvailability;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WP_Error;

/**
 * Reads the themes and layouts a product's templates have, as its Themes
 * section lists them: each sold, excluded, or not sold and why, the page a
 * link naming none opens on, and, when a newer template version was not
 * taken, what it lacks. Whoever may edit the product may read it.
 */
final class GetProductThemes implements Ability {

	public function name(): string {
		return 'get-product-themes';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Read the themes a product sells', 'pixonaut-for-woocommerce' ),
			'description'         => __( 'Reads the themes (such as Havet) and layouts a product\'s Pixonaut templates are drawn in, by theme key and layout handle. Each theme sold is a page of the product, listed under its Theme attribute (`pa_tema`). `state` is `sold`; `excluded`, which the product does not sell by the store\'s choice; or `unavailable`, with `reason`: `retired` in Pixonaut (only reorders of designs made in it), `not_ready`, or `not_on_every_side` (a printed side has no such theme). `default_theme` is the page a link naming none opens on. `held` says why the product stays on its templates\' previous versions: the newer version lacks a theme or layout it sells; null when it does not. Change what it sells with `set-product-themes`.', 'pixonaut-for-woocommerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => self::output_schema(),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( ProductLinks::class, 'can_edit' ),
			'annotations'         => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * @param mixed $input `product_id`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = ProductLinks::product( $input );
		return $product instanceof WC_Product ? self::answer( $product ) : $product;
	}

	/**
	 * What a product sells, as this ability and `set-product-themes` answer it.
	 *
	 * @param WC_Product $product A product.
	 * @return array<string, mixed>
	 */
	public static function answer( WC_Product $product ): array {
		$record = ProductThemes::of( $product );
		return array(
			'product_id'    => $product->get_id(),
			'themes'        => self::looks( $record->themes ),
			'layouts'       => self::looks( $record->layouts ),
			'default_theme' => PageAvailability::of( $product, null )->page,
			'held'          => null === $record->held ? null : array(
				'template' => $record->held['template'],
				'missing'  => $record->held['missing'],
				'message'  => ProductThemesField::held_text( $record->held ),
			),
		);
	}

	/**
	 * @param array<string, array{name: string, state: string, reason: string|null}> $looks By key.
	 * @return list<array{key: string, name: string, state: string, reason: string|null}>
	 */
	private static function looks( array $looks ): array {
		$list = array();
		foreach ( $looks as $key => $look ) {
			$list[] = array( 'key' => (string) $key ) + $look;
		}
		return $list;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function output_schema(): array {
		$look = array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'key'    => array( 'type' => 'string' ),
					'name'   => array( 'type' => 'string' ),
					'state'  => array(
						'type' => 'string',
						'enum' => array( ProductThemes::SOLD, ProductThemes::EXCLUDED, ProductThemes::UNAVAILABLE ),
					),
					'reason' => array(
						'type' => array( 'string', 'null' ),
						'enum' => array( ProductThemes::RETIRED, ProductThemes::NOT_READY, ProductThemes::NOT_ON_EVERY_SIDE, null ),
					),
				),
			),
		);
		return array(
			'type'       => 'object',
			'properties' => array(
				'product_id'    => array( 'type' => 'integer' ),
				'themes'        => $look,
				'layouts'       => $look,
				'default_theme' => array( 'type' => array( 'string', 'null' ) ),
				'held'          => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array(
						'template' => array( 'type' => 'string' ),
						'missing'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'kind' => array(
										'type' => 'string',
										'enum' => array( ProductThemes::THEME, ProductThemes::LAYOUT ),
									),
									'key'  => array( 'type' => 'string' ),
									'name' => array( 'type' => 'string' ),
								),
							),
						),
						'message'  => array( 'type' => 'string' ),
					),
				),
			),
		);
	}
}
