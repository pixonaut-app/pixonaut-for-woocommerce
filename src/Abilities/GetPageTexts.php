<?php
/**
 * The ability that reads the texts of a product's pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WP_Error;

/**
 * Reads the own texts of a product's pages in the site's language, all of
 * them or the pages named: each page's approved text and the draft
 * waiting, with its name, heading, description (blocks) and short
 * description. A page without a text of its own reads as none; it shows
 * the product's. Whoever may edit the product may read them.
 */
final class GetPageTexts implements Ability {

	/**
	 * The most pages one call names, and one bulk write or approval takes.
	 */
	public const MAX_PAGES = 50;

	public function name(): string {
		return 'get-page-texts';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Read the texts of a product’s pages', 'pixonaut-for-woocommerce' ),
			'description'         => __( 'Reads the own texts of a product\'s pages (one page per theme, by `key` such as `theme:hav`, as `get-product-pages` lists them), all of them or the `page_keys` given. Each page has its `approved` text and the `draft` waiting for approval, each null for none, with `title` (the page\'s name; empty for the one made for it), `heading` (empty for its name), `body` (the description, in block markup), `excerpt` (the short description) and, for an approved text, `approved_at` (GMT). Only an approved text shows in the shop and counts for search engines. The texts are in the shop\'s own language.', 'pixonaut-for-woocommerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'page_keys'  => self::keys_schema(),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'product_id' => array( 'type' => 'integer' ),
					'texts'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'key'      => array( 'type' => 'string' ),
								'approved' => self::text_schema(),
								'draft'    => self::text_schema(),
							),
						),
					),
				),
			),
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
	 * @param mixed $input `product_id`, and `page_keys`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = GetProductPages::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		PageTexts::forget();
		$axis  = PageRows::axis( ProductThemes::of( $product ) );
		$keys  = self::keys( $input ) ?? array_map( 'strval', array_keys( $axis ) );
		$texts = array();
		foreach ( $keys as $key ) {
			$text    = PageTexts::of( $product->get_id(), $key );
			$texts[] = array(
				'key'      => $key,
				'approved' => self::text( $text['approved'] ),
				'draft'    => self::text( PageText::waiting( $text['draft'] ) ),
			);
		}
		return array(
			'product_id' => $product->get_id(),
			'texts'      => $texts,
		);
	}

	/**
	 * The page keys an input names; null when it names none.
	 *
	 * @param mixed  $input The ability's input.
	 * @param string $field Its field.
	 * @return list<string>|null
	 */
	public static function keys( mixed $input, string $field = 'page_keys' ): ?array {
		if ( ! is_array( $input ) || ! is_array( $input[ $field ] ?? null ) ) {
			return null;
		}
		$keys = array_filter( array_map( static fn ( mixed $key ): string => is_string( $key ) ? sanitize_text_field( $key ) : '', $input[ $field ] ), static fn ( string $key ): bool => null !== PageKey::parse( $key ) );
		return array_slice( array_values( array_unique( $keys ) ), 0, self::MAX_PAGES );
	}

	/**
	 * A text as this ability answers it; null for none.
	 *
	 * @param PageText|null $text The text.
	 * @return array<string, mixed>|null
	 */
	public static function text( ?PageText $text ): ?array {
		return null === $text ? null : array(
			'title'       => $text->title,
			'heading'     => $text->heading,
			'body'        => $text->body,
			'excerpt'     => $text->excerpt,
			'approved_at' => '' === $text->approved_at ? null : $text->approved_at,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function keys_schema(): array {
		return array(
			'type'     => 'array',
			'maxItems' => self::MAX_PAGES,
			'items'    => array(
				'type'      => 'string',
				'minLength' => 1,
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function text_schema(): array {
		return array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'title'       => array( 'type' => 'string' ),
				'heading'     => array( 'type' => 'string' ),
				'body'        => array( 'type' => 'string' ),
				'excerpt'     => array( 'type' => 'string' ),
				'approved_at' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}
}
