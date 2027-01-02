<?php
/**
 * The ability that reads the pages of every product in a theme.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Admin\CatalogueSearch;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageNames;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageUrls;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Reads the pages of one key across the shop's products, such as every
 * product's page in the theme Havet (`theme:hav`), a page of them at a
 * time: each with its product, name, address, state and whether search
 * engines list it. A product the user may not edit is left out.
 */
final class GetThemePages implements Ability {

	/**
	 * The most pages one call reads.
	 */
	private const MAX_PER_PAGE = 100;

	/**
	 * Pages one call reads when it does not say.
	 */
	private const DEFAULT_PER_PAGE = 50;

	public function name(): string {
		return 'get-theme-pages';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Read the pages of every product in a theme', 'pixonaut-for-woocommerce' ),
			'description'         => __( 'Reads the pages of one `key` across the shop\'s products: `theme:<theme key>` for every product\'s page in a theme (such as `theme:hav` for Havet), or `layout:<handle>`. Each page has its `product_id`, `product` (the product\'s name), `name`, `url`, `state` and `indexable` (whether search engines list it). Paged by `per_page` and `page` (from 1); `more` says whether a later page has more. Read and change one product\'s pages with `get-product-pages` and the tools it names.', 'pixonaut-for-woocommerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'key'      => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_PER_PAGE,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'key' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'key'   => array( 'type' => 'string' ),
					'pages' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'product_id' => array( 'type' => 'integer' ),
								'product'    => array( 'type' => 'string' ),
								'name'       => array( 'type' => 'string' ),
								'url'        => array( 'type' => array( 'string', 'null' ) ),
								'state'      => array( 'type' => 'string' ),
								'indexable'  => array( 'type' => 'boolean' ),
							),
						),
					),
					'more'  => array( 'type' => 'boolean' ),
				),
			),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => static fn (): bool => current_user_can( CatalogueSearch::CAPABILITY ),
			'annotations'         => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * @param mixed $input `key`, and `per_page` and `page`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$key = is_array( $input ) && is_string( $input['key'] ?? null ) ? sanitize_text_field( $input['key'] ) : '';
		if ( null === PageKey::parse( $key ) ) {
			return new WP_Error( 'pixonaut_wc_page_key', __( 'Give a page key: theme:<theme key> or layout:<handle>.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_REQUEST ) );
		}
		$per_page = min( self::MAX_PER_PAGE, max( 1, Abilities::integer( $input, 'per_page', self::DEFAULT_PER_PAGE ) ) );
		$page     = max( 1, Abilities::integer( $input, 'page', 1 ) );
		// One more than asked, to tell whether a later page has more.
		$rows  = PageTable::with_key( $key, $per_page + 1, ( $page - 1 ) * $per_page );
		$more  = count( $rows ) > $per_page;
		$pages = array();
		foreach ( array_slice( $rows, 0, $per_page ) as $row ) {
			$product = wc_get_product( $row->product_id );
			if ( ! $product instanceof WC_Product || ! current_user_can( 'edit_post', $row->product_id ) || PageRow::GONE === $row->state ) {
				continue;
			}
			$pages[] = array(
				'product_id' => $row->product_id,
				'product'    => $product->get_name(),
				'name'       => PageNames::name( $product, $key ),
				'url'        => PageUrls::of_row( $row ),
				'state'      => $row->state,
				'indexable'  => $row->indexable,
			);
		}
		return array(
			'key'   => $key,
			'pages' => $pages,
			'more'  => $more,
		);
	}
}
