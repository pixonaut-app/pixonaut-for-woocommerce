<?php
/**
 * The ability that drafts the texts of a product's pages in bulk.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageTexts;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Writes drafts of the own texts of up to `GetPageTexts::MAX_PAGES` pages
 * of a product, in the site's language. A draft never shows in the shop:
 * the page keeps what it shows, its approved text included, until the
 * draft is approved (`approve-page-texts`, or the product's Pages
 * section). Whoever may edit the product may write them.
 */
final class SetPageTexts implements Ability {

	public function name(): string {
		return 'set-page-texts';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Draft the texts of a product’s pages', 'pixonaut-for-woocommerce' ),
			'description'         => sprintf(
				/* translators: 1: the most pages one call drafts. 2: the tool that approves drafts. */
				__( 'Writes drafts of the own texts of up to %1$d of a product\'s pages, by page `key` (`theme:hav`, as `get-product-pages` lists them), in the shop\'s own language. Each text may give `title` (the page\'s name, such as "Havet – Personlig födelsetavla"; empty for the one made for it), `heading`, `body` (the description, as HTML or block markup) and `excerpt` (the short description); a field left out keeps what the draft, or else the approved text, says. A draft changes nothing in the shop: the page shows its approved text, or the product\'s, until the merchant approves the draft, or `%2$s` does. Write each page\'s own text: search engines list a page only when its approved text is unlike the product\'s description and the other pages\' texts. `results` says, per page, the draft written or why not.', 'pixonaut-for-woocommerce' ),
				GetPageTexts::MAX_PAGES,
				Abilities::tool( 'approve-page-texts' )
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'texts'      => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => GetPageTexts::MAX_PAGES,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'key'     => array(
									'type'      => 'string',
									'minLength' => 1,
								),
								'title'   => array(
									'type'      => 'string',
									'maxLength' => PageTexts::MAX_TITLE_LENGTH,
								),
								'heading' => array(
									'type'      => 'string',
									'maxLength' => PageTexts::MAX_TITLE_LENGTH,
								),
								'body'    => array( 'type' => 'string' ),
								'excerpt' => array( 'type' => 'string' ),
							),
							'required'             => array( 'key' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'product_id', 'texts' ),
				'additionalProperties' => false,
			),
			'output_schema'       => self::results_schema(),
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
	 * @param mixed $input `product_id` and `texts`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = GetProductPages::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		$texts = is_array( $input ) && is_array( $input['texts'] ?? null ) ? array_slice( $input['texts'], 0, GetPageTexts::MAX_PAGES ) : array();
		if ( array() === $texts ) {
			return new WP_Error( 'pixonaut_wc_no_page_texts', __( 'Give at least one text.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_REQUEST ) );
		}
		$results = array();
		foreach ( $texts as $text ) {
			$key = is_array( $text ) && is_string( $text['key'] ?? null ) ? sanitize_text_field( $text['key'] ) : '';
			if ( null === PageKey::parse( $key ) || null === PageTable::page( $product->get_id(), $key ) ) {
				$results[] = self::result( $key, null, __( 'The product has no such page.', 'pixonaut-for-woocommerce' ) );
				continue;
			}
			$fields = array();
			foreach ( array( 'title', 'heading', 'body', 'excerpt' ) as $field ) {
				if ( is_string( $text[ $field ] ?? null ) ) {
					$fields[ $field ] = $text[ $field ];
				}
			}
			$written   = PageTexts::write_draft( $product->get_id(), $key, $fields );
			$results[] = $written instanceof WP_Error ? self::result( $key, null, $written->get_error_message() ) : self::result( $key, $written->post_id, null );
		}
		return array(
			'product_id' => $product->get_id(),
			'results'    => $results,
		);
	}

	/**
	 * One page's result.
	 *
	 * @param string      $key     The page's key.
	 * @param int|null    $post_id The draft written; null for none.
	 * @param string|null $error   Why not; null when it was.
	 * @return array<string, mixed>
	 */
	private static function result( string $key, ?int $post_id, ?string $error ): array {
		return array(
			'key'      => $key,
			'draft_id' => $post_id,
			'error'    => $error,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function results_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'product_id' => array( 'type' => 'integer' ),
				'results'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'key'      => array( 'type' => 'string' ),
							'draft_id' => array( 'type' => array( 'integer', 'null' ) ),
							'error'    => array( 'type' => array( 'string', 'null' ) ),
						),
					),
				),
			),
		);
	}
}
