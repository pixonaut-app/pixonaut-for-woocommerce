<?php
/**
 * The heading of a product's page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use WC_Product;

/**
 * A product's page is headed by the page's heading (`PageNames`): its
 * name, as its title is, unless its text gives one of its own, not by
 * the product's. Only the product page's own heading
 * changes: WooCommerce's single product title (classic themes print it
 * on `woocommerce_single_product_summary`) and the Title block showing
 * the product the page is of. The product's name stays everywhere else:
 * menus, related products, the admin.
 */
final class PageHeading {

	/**
	 * Arguments of `the_title`.
	 */
	private const TITLE_ARGS = 2;

	/**
	 * Arguments of `render_block_data`.
	 */
	private const BLOCK_DATA_ARGS = 1;

	/**
	 * The Title block.
	 */
	private const TITLE_BLOCK = 'core/post-title';

	/**
	 * How many Title blocks are rendering now.
	 *
	 * @var int
	 */
	private int $titles = 0;

	public function register(): void {
		add_filter( 'the_title', array( $this, 'title' ), 10, self::TITLE_ARGS );
		add_filter( 'render_block_data', array( $this, 'block_starts' ), 10, self::BLOCK_DATA_ARGS );
		add_filter( 'render_block_' . self::TITLE_BLOCK, array( $this, 'block_ends' ) );
	}

	/**
	 * The page's name in place of the product's, in the page's own heading.
	 *
	 * @param mixed $title   The post's title.
	 * @param mixed $post_id The post.
	 * @return mixed
	 */
	public function title( mixed $title, mixed $post_id = 0 ): mixed {
		$page = PageRequest::current();
		if ( null === $page || ! $page->shows() || null === $page->page_key || (int) $post_id !== $page->product_id || ! $this->in_heading() || get_queried_object_id() !== $page->product_id ) {
			return $title;
		}
		$product = wc_get_product( $page->product_id );
		return $product instanceof WC_Product ? esc_html( PageNames::heading( $product, $page->page_key ) ) : $title;
	}

	/**
	 * Counts a Title block starting to render.
	 *
	 * @param mixed $block The parsed block.
	 * @return mixed
	 */
	public function block_starts( mixed $block ): mixed {
		if ( is_array( $block ) && self::TITLE_BLOCK === ( $block['blockName'] ?? null ) ) {
			++$this->titles;
		}
		return $block;
	}

	/**
	 * Counts a Title block done rendering.
	 *
	 * @param mixed $content The block's HTML.
	 * @return mixed
	 */
	public function block_ends( mixed $content ): mixed {
		$this->titles = max( 0, $this->titles - 1 );
		return $content;
	}

	/**
	 * Whether the title is read for the product page's own heading.
	 */
	private function in_heading(): bool {
		return doing_action( 'woocommerce_single_product_summary' ) || $this->titles > 0;
	}
}
