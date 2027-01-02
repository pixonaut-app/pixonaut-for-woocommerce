<?php
/**
 * The box of a page's text in its editor.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Pages\PageGate;
use Pixonaut\WooCommerce\Pages\PageLanguages;
use Pixonaut\WooCommerce\Pages\PageNames;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Templates;
use WC_Product;
use WP_Post;

/**
 * The editor of a page's text (`PageTexts`) has a box naming the page it
 * is the text of, linking to it, with the page's own heading, whether
 * search engines may list it, and whether they do and why not
 * (`PageGate`), in the text's language. A new text takes its page from the
 * address the product's Pages section opened it at.
 *
 * Publishing a draft written over an approved text makes it the page's
 * approved text: the one it replaces goes to the trash.
 */
final class PageTextBox {

	/**
	 * The box's nonce action and field.
	 */
	private const NONCE_ACTION = 'pixonaut_wc_page_text';

	private const NONCE_FIELD = 'pixonaut_page_text_nonce';

	/**
	 * The posted fields.
	 */
	public const HEADING_FIELD = 'pixonaut_page_heading';

	public const INDEX_FIELD = 'pixonaut_page_index';

	public const PRODUCT_FIELD = 'pixonaut_page_product';

	public const PAGE_FIELD = 'pixonaut_page_key';

	/**
	 * Before `PageTexts` judges the product's pages again, at 10.
	 */
	private const SAVE_PRIORITY = 5;

	/**
	 * Arguments of `transition_post_status`.
	 */
	private const TRANSITION_ARGS = 3;

	/**
	 * @param Templates $templates Renders the box.
	 */
	public function __construct( private readonly Templates $templates ) {
	}

	public function register(): void {
		add_action( 'add_meta_boxes_' . PageTexts::POST_TYPE, array( $this, 'add' ) );
		add_action( 'save_post_' . PageTexts::POST_TYPE, array( $this, 'save' ), self::SAVE_PRIORITY );
		add_action( 'transition_post_status', array( $this, 'published' ), 10, self::TRANSITION_ARGS );
	}

	/**
	 * Adds the box.
	 */
	public function add(): void {
		add_meta_box(
			'pixonaut-page-text',
			/* translators: Heading of the box, in the editor of a product page's text, naming the page and whether search engines list it. */
			__( 'Product page', 'pixonaut-for-woocommerce' ),
			array( $this, 'render' ),
			PageTexts::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Prints the box.
	 *
	 * @param mixed $post The text's post.
	 */
	public function render( mixed $post ): void {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		list( $product_id, $page_key ) = self::page_of( $post );
		$product                       = $product_id > 0 ? wc_get_product( $product_id ) : null;
		$page                          = $product instanceof WC_Product && '' !== $page_key ? PageTable::page( $product_id, $page_key ) : null;
		$text                          = PageText::from_post( $post );
		$index                         = null === $page ? null : PageGate::of_page( $page, PageLanguages::of_post( $post->ID ) );
		$this->templates->render(
			'admin/page-text-box.php',
			array(
				'nonce'         => wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, true, false ),
				'product_field' => self::PRODUCT_FIELD,
				'page_field'    => self::PAGE_FIELD,
				'heading_field' => self::HEADING_FIELD,
				'index_field'   => self::INDEX_FIELD,
				'product_id'    => $product_id,
				'page_key'      => $page_key,
				'page_name'     => $product instanceof WC_Product && null !== $page ? PageNames::made( $product, $page_key ) : '',
				'page_url'      => null === $page ? '' : (string) PageUrls::of_row( $page ),
				'product_url'   => $product instanceof WC_Product ? (string) get_edit_post_link( $product_id, 'raw' ) : '',
				'heading'       => $text->heading,
				'index'         => $text->index,
				'listed'        => null === $index ? '' : $index->text( static fn ( string $other ): string => PageNames::made( $product, $other ) ),
				'rewrite'       => $text->rewrite_of > 0 && ! $text->approved,
			)
		);
	}

	/**
	 * Stores the box's fields, and, for a new text, its page.
	 *
	 * @param mixed $post_id The post.
	 */
	public function save( mixed $post_id ): void {
		$post_id = (int) $post_id;
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( '' === (string) get_post_meta( $post_id, Schema::PAGE_TEXT_KEY_META, true ) ) {
			$product_id = isset( $_POST[ self::PRODUCT_FIELD ] ) ? absint( wp_unslash( $_POST[ self::PRODUCT_FIELD ] ) ) : 0;
			$page_key   = isset( $_POST[ self::PAGE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::PAGE_FIELD ] ) ) : '';
			// Only a page of a product the user may edit.
			if ( $product_id > 0 && current_user_can( 'edit_post', $product_id ) && null !== PageTable::page( $product_id, $page_key ) ) {
				update_post_meta( $post_id, Schema::PAGE_TEXT_PRODUCT_META, $product_id );
				update_post_meta( $post_id, Schema::PAGE_TEXT_KEY_META, $page_key );
			}
		}
		if ( isset( $_POST[ self::HEADING_FIELD ] ) ) {
			update_post_meta( $post_id, Schema::PAGE_TEXT_HEADING_META, mb_substr( sanitize_text_field( wp_unslash( $_POST[ self::HEADING_FIELD ] ) ), 0, PageTexts::MAX_TITLE_LENGTH ) );
		}
		$index = isset( $_POST[ self::INDEX_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::INDEX_FIELD ] ) ) : PageText::INDEX_AUTO;
		update_post_meta( $post_id, Schema::PAGE_TEXT_INDEX_META, PageText::INDEX_NEVER === $index ? PageText::INDEX_NEVER : PageText::INDEX_AUTO );
		PageTexts::forget();
	}

	/**
	 * A draft written over an approved text, published in the editor,
	 * takes its place with the page's settings: the approved one goes to
	 * the trash, with its revisions.
	 *
	 * @param mixed $new_status The status now.
	 * @param mixed $old_status The status before.
	 * @param mixed $post       The post.
	 */
	public function published( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof WP_Post || PageTexts::POST_TYPE !== $post->post_type || ! is_string( $new_status ) || ! PageText::is_approved_status( $new_status ) || $new_status === $old_status ) {
			return;
		}
		$old = PageTexts::rewritten( $post->ID );
		delete_post_meta( $post->ID, Schema::PAGE_TEXT_REWRITE_OF_META );
		if ( ! $old instanceof WP_Post ) {
			return;
		}
		// The gallery order is set on the approved text while a draft waits; the search engine setting came with the draft, from its box.
		$gallery = get_post_meta( $old->ID, Schema::PAGE_TEXT_GALLERY_META, true );
		if ( is_string( $gallery ) && '' !== $gallery ) {
			update_post_meta( $post->ID, Schema::PAGE_TEXT_GALLERY_META, wp_slash( $gallery ) );
		}
		wp_trash_post( $old->ID );
		PageTexts::forget();
	}

	/**
	 * The product and the page key a text is of, or, for a new one, the
	 * ones the address it was opened at names.
	 *
	 * @param WP_Post $post The text's post.
	 * @return array{0: int, 1: string}
	 */
	private static function page_of( WP_Post $post ): array {
		$product_id = PageTexts::product_of( $post );
		$page_key   = (string) get_post_meta( $post->ID, Schema::PAGE_TEXT_KEY_META, true );
		if ( $product_id > 0 && '' !== $page_key ) {
			return array( $product_id, $page_key );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which page a new text's editor was opened for; saving checks the box's nonce and the product's capability.
		$product_id = isset( $_GET[ ProductPagesField::PRODUCT_ARG ] ) ? absint( wp_unslash( $_GET[ ProductPagesField::PRODUCT_ARG ] ) ) : 0;
		$page_key   = isset( $_GET[ ProductPagesField::PAGE_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ ProductPagesField::PAGE_ARG ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $product_id > 0 && current_user_can( 'edit_post', $product_id ) ? array( $product_id, $page_key ) : array( 0, '' );
	}
}
