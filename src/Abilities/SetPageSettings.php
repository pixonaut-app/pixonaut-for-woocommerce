<?php
/**
 * The ability that changes the settings of a product's pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use WC_Product;
use WP_Error;

/**
 * Changes what the product's Pages section sets, besides what a page's
 * text says: the pages pinned, and per page its slug, whether search
 * engines may list it, and the order of its gallery. Whoever may edit the
 * product may change them. Stopping selling a page is `set-product-themes`.
 */
final class SetPageSettings implements Ability {

	public function name(): string {
		return 'set-page-settings';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Change the settings of a product’s pages', 'pixonaut-for-woocommerce' ),
			'description'         => sprintf(
				/* translators: 1: the most pages one product pins. 2: the tool that stops selling a page. */
				__( 'Changes the settings of a product\'s pages. `pins` replaces the pages pinned, by page key, in order (at most %1$d): listings show them first, and the first one sold is the page the product\'s address opens. `pages` changes pages by `key`: `slug`, the last part of the page\'s address (its old address then moves to the new one); `index`, `auto` to let search engines list the page once it qualifies, or `noindex` to keep it out (nothing lets a page in that does not qualify); `gallery`, the order of the page\'s pictures by picture key (`attachment:<id>` for one from the media library). The answer is the product\'s pages as `get-product-pages` reads them, and `errors` for what was refused. To stop selling a page, use `%2$s`.', 'pixonaut-for-woocommerce' ),
				PagePins::MAX_PINS,
				Abilities::tool( 'set-product-themes' )
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'pins'       => array(
						'type'     => 'array',
						'maxItems' => PagePins::MAX_PINS,
						'items'    => array(
							'type'      => 'string',
							'minLength' => 1,
						),
					),
					'pages'      => array(
						'type'     => 'array',
						'maxItems' => GetPageTexts::MAX_PAGES,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'key'     => array(
									'type'      => 'string',
									'minLength' => 1,
								),
								'slug'    => array(
									'type'      => 'string',
									'minLength' => 1,
									'maxLength' => PageTable::MAX_SLUG_LENGTH,
								),
								'index'   => array(
									'type' => 'string',
									'enum' => array( PageText::INDEX_AUTO, PageText::INDEX_NEVER ),
								),
								'gallery' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
							),
							'required'             => array( 'key' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array_merge_recursive(
				GetProductPages::output_schema(),
				array(
					'properties' => array(
						'errors' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'key'   => array( 'type' => 'string' ),
									'error' => array( 'type' => 'string' ),
								),
							),
						),
					),
				)
			),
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
	 * @param mixed $input `product_id`, and `pins`, `pages` or both.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = GetProductPages::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		$id   = $product->get_id();
		$pins = GetPageTexts::keys( $input, 'pins' );
		if ( null !== $pins ) {
			PagePins::set( $id, $pins );
		}
		$errors = array();
		$pages  = is_array( $input ) && is_array( $input['pages'] ?? null ) ? array_slice( $input['pages'], 0, GetPageTexts::MAX_PAGES ) : array();
		foreach ( $pages as $change ) {
			$key = is_array( $change ) && is_string( $change['key'] ?? null ) ? sanitize_text_field( $change['key'] ) : '';
			if ( null === PageKey::parse( $key ) || null === PageTable::page( $id, $key ) ) {
				$errors[] = self::error( $key, __( 'The product has no such page.', 'pixonaut-for-woocommerce' ) );
				continue;
			}
			if ( is_string( $change['slug'] ?? null ) ) {
				$moved = PageSlugs::rename( $id, $key, $change['slug'] );
				if ( $moved instanceof WP_Error ) {
					$errors[] = self::error( $key, $moved->get_error_message() );
				}
			}
			$settings = array();
			if ( is_string( $change['index'] ?? null ) ) {
				$settings['index'] = $change['index'];
			}
			if ( is_array( $change['gallery'] ?? null ) ) {
				$settings['gallery'] = array_values( array_filter( array_map( static fn ( mixed $picture ): string => is_string( $picture ) ? sanitize_text_field( $picture ) : '', $change['gallery'] ) ) );
			}
			if ( array() !== $settings ) {
				$set = PageTexts::set_settings( $id, $key, $settings );
				if ( $set instanceof WP_Error ) {
					$errors[] = self::error( $key, $set->get_error_message() );
				}
			}
		}
		return GetProductPages::answer( $product ) + array( 'errors' => $errors );
	}

	/**
	 * @param string $key   The page's key.
	 * @param string $error Why its change was refused.
	 * @return array{key: string, error: string}
	 */
	private static function error( string $key, string $error ): array {
		return array(
			'key'   => $key,
			'error' => $error,
		);
	}
}
