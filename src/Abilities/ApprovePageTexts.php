<?php
/**
 * The ability that approves drafts of a product's page texts in bulk.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Pages\PageGate;
use Pixonaut\WooCommerce\Pages\PageNames;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Approves the drafts waiting on up to `GetPageTexts::MAX_PAGES` pages of
 * a product, as the Approve boxes of its Pages section do: each shows in
 * the shop at once, in place of the page's approved text or the product's.
 * Approving always succeeds; whether search engines list the page is
 * then the gate's (`PageGate`), which the answer gives per page. Whoever
 * may edit the product and publish its texts may approve them; so may the
 * store's credential, which runs as no user.
 */
final class ApprovePageTexts implements Ability {

	/**
	 * @param bool $for_store Whether the store's credential calls it, as a shop tool: the switch let Pixonaut in, so no user's right to publish each text is asked.
	 */
	public function __construct( private readonly bool $for_store = false ) {
	}

	public function name(): string {
		return 'approve-page-texts';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Approve drafts of a product’s page texts', 'pixonaut-for-woocommerce' ),
			'description'         => sprintf(
				/* translators: %d: the most pages one call approves. */
				__( 'Approves the drafts waiting on up to %d of a product\'s pages, by page `key`: each shows in the shop at once, in place of what the page showed. Only approve a text the merchant has read and accepted. `results` gives, per page, whether it was `approved` (or the `error`), and `index`: whether search engines now list the page, or why not (`too_short`, `too_similar` with `similar_to`, …), as `get-product-pages` reads it.', 'pixonaut-for-woocommerce' ),
				GetPageTexts::MAX_PAGES
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'page_keys'  => GetPageTexts::keys_schema() + array( 'minItems' => 1 ),
				),
				'required'             => array( 'product_id', 'page_keys' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'product_id' => array( 'type' => 'integer' ),
					'results'    => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'key'      => array( 'type' => 'string' ),
								'approved' => array( 'type' => 'boolean' ),
								'error'    => array( 'type' => array( 'string', 'null' ) ),
								'index'    => array_merge( GetProductPages::index_schema(), array( 'type' => array( 'object', 'null' ) ) ),
							),
						),
					),
				),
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
	 * @param mixed $input `product_id` and `page_keys`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = GetProductPages::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		$keys = GetPageTexts::keys( $input ) ?? array();
		if ( array() === $keys ) {
			return new WP_Error( 'pixonaut_wc_no_page_keys', __( 'Give at least one page key.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_REQUEST ) );
		}
		PageTexts::forget();
		$outcomes = array();
		foreach ( $keys as $key ) {
			$draft = PageText::waiting( PageTexts::of( $product->get_id(), $key )['draft'] );
			if ( null === $draft ) {
				$outcomes[ $key ] = __( 'The page has no draft waiting.', 'pixonaut-for-woocommerce' );
				continue;
			}
			if ( ! $this->for_store && ! current_user_can( 'publish_post', $draft->post_id ) ) {
				$outcomes[ $key ] = __( 'You may not approve this text.', 'pixonaut-for-woocommerce' );
				continue;
			}
			$approved         = PageTexts::approve( $draft );
			$outcomes[ $key ] = $approved instanceof WP_Error ? $approved->get_error_message() : null;
		}
		$results = array();
		foreach ( $outcomes as $key => $error ) {
			$page      = PageTable::page( $product->get_id(), (string) $key );
			$index     = null === $page ? null : PageGate::of_page( $page );
			$results[] = array(
				'key'      => (string) $key,
				'approved' => null === $error,
				'error'    => $error,
				'index'    => null === $index ? null : $index->to_array() + array( 'message' => $index->text( static fn ( string $other ): string => PageNames::name( $product, $other ) ) ),
			);
		}
		return array(
			'product_id' => $product->get_id(),
			'results'    => $results,
		);
	}
}
