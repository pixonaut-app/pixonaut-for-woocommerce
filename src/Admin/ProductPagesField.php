<?php
/**
 * The Pages section of a product's Pixonaut tab.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Pages\PageGate;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageNames;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Templates;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Admin_Meta_Boxes;
use WC_Product;
use WP_Error;

/**
 * Lists a product's pages, one row each: its name and address, whether it
 * is sold (a box to stop selling it, the Themes section's own), whether
 * search engines list it and why not (`PageGate`), a box to pin it, its
 * slug, and its text: write it, edit it, or approve the draft waiting.
 * Saved with the product.
 */
final class ProductPagesField {

	/**
	 * The posted fields: the page keys pinned, and the slugs and drafts approved, by page key.
	 */
	public const PINS_FIELD = 'pixonaut_page_pins';

	public const SLUGS_FIELD = 'pixonaut_page_slugs';

	public const APPROVE_FIELD = 'pixonaut_page_approve';

	/**
	 * The posted field saying the section was on the form, so no box ticked reads as none pinned.
	 */
	public const LISTED_FIELD = 'pixonaut_pages_listed';

	/**
	 * The query arguments a new text's editor reads its page from.
	 */
	public const PRODUCT_ARG = 'pixonaut_product';

	public const PAGE_ARG = 'pixonaut_page_key';

	/**
	 * The admin-post action opening a new draft over a page's approved text, and its nonce.
	 */
	public const REWRITE_ACTION = 'pixonaut_wc_page_rewrite';

	/**
	 * After the Themes section stores what the product sells, at 20.
	 */
	private const SAVE_PRIORITY = 25;

	/**
	 * @param Templates $templates Renders the section.
	 */
	public function __construct( private readonly Templates $templates ) {
	}

	public function register(): void {
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ), self::SAVE_PRIORITY );
		add_action( 'admin_post_' . self::REWRITE_ACTION, array( $this, 'rewrite' ) );
	}

	/**
	 * Opens a draft over a page's approved text, made from it, so that
	 * editing leaves the page as it is until the draft is approved.
	 */
	public function rewrite(): void {
		check_admin_referer( self::REWRITE_ACTION );
		$product_id = isset( $_GET[ self::PRODUCT_ARG ] ) ? absint( wp_unslash( $_GET[ self::PRODUCT_ARG ] ) ) : 0;
		$page_key   = isset( $_GET[ self::PAGE_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PAGE_ARG ] ) ) : '';
		if ( $product_id <= 0 || ! current_user_can( 'edit_post', $product_id ) || null === PageTable::page( $product_id, $page_key ) ) {
			wp_die( esc_html__( 'You may not edit this text.', 'pixonaut-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$draft = PageTexts::write_draft( $product_id, $page_key, array() );
		if ( $draft instanceof WP_Error ) {
			wp_die( esc_html( $draft->get_error_message() ) );
		}
		wp_safe_redirect( (string) get_edit_post_link( $draft->post_id, 'raw' ) );
		exit;
	}

	/**
	 * The address opening a draft over a page's approved text.
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 */
	public static function rewrite_url( int $product_id, string $page_key ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'          => self::REWRITE_ACTION,
					self::PRODUCT_ARG => $product_id,
					self::PAGE_ARG    => rawurlencode( $page_key ),
				),
				admin_url( 'admin-post.php' )
			),
			self::REWRITE_ACTION
		);
	}

	/**
	 * The section for a product; empty when it has no pages.
	 *
	 * @param WC_Product            $product       A product.
	 * @param array<string, string> $sold_fields The Themes section's fields: `field` the looks sold are posted in, `listed` the looks listed.
	 */
	public function html( WC_Product $product, array $sold_fields ): string {
		$record = ProductThemes::of( $product );
		$axis   = PageRows::axis( $record );
		$pages  = PageTable::pages_of( $product->get_id() );
		if ( array() === $axis || array() === $pages ) {
			return '';
		}
		$judged  = PageGate::judge_all( $product, $record );
		$texts   = PageTexts::of_product( $product->get_id() );
		$pins    = PagePins::of( $product->get_id() );
		$reasons = ProductThemesField::reasons();
		$rows    = array();
		foreach ( $pages as $page ) {
			$key = (string) $page->page_key;
			if ( ! isset( $axis[ $key ], $judged[ $key ] ) ) {
				continue;
			}
			$parsed = PageKey::parse( $key );
			$text   = $texts[ $key ] ?? array(
				'approved' => null,
				'draft'    => null,
			);
			$rows[] = array(
				'key'      => $key,
				'value'    => (string) ( $parsed['value'] ?? '' ),
				'kind'     => PageKey::THEME === ( $parsed['axis'] ?? null ) ? 'themes' : 'layouts',
				'name'     => PageNames::name( $product, $key ),
				'url'      => (string) PageUrls::of_row( $page ),
				'slug'     => $page->slug,
				'look'     => $axis[ $key ],
				'reason'   => $reasons[ (string) $axis[ $key ]['reason'] ] ?? '',
				'index'    => $judged[ $key ]->text( static fn ( string $other ): string => PageNames::name( $product, $other ) ),
				'listed'   => $judged[ $key ]->indexable,
				'pinned'   => in_array( $key, $pins, true ),
				'text'     => null === $text['approved'] ? ( null === PageText::waiting( $text['draft'] ) ? 'none' : 'draft' ) : ( null === PageText::waiting( $text['draft'] ) ? 'approved' : 'rewrite' ),
				'edit_url' => self::edit_url( $product->get_id(), $key, $text ),
			);
		}
		return $this->templates->html(
			'admin/product-pages.php',
			array(
				'rows'          => $rows,
				'sold_field'    => $sold_fields['field'] ?? '',
				'listed_field'  => $sold_fields['listed'] ?? '',
				'pins_field'    => self::PINS_FIELD,
				'slugs_field'   => self::SLUGS_FIELD,
				'approve_field' => self::APPROVE_FIELD,
				'pages_listed'  => self::LISTED_FIELD,
			)
		);
	}

	/**
	 * Where a page's text is edited: its draft, else a new draft over its
	 * approved text, else a new text.
	 *
	 * @param int                                                  $product_id The product.
	 * @param string                                               $page_key   The page's key.
	 * @param array{approved: PageText|null, draft: PageText|null} $text Its texts.
	 */
	private static function edit_url( int $product_id, string $page_key, array $text ): string {
		if ( null !== $text['draft'] ) {
			return (string) get_edit_post_link( $text['draft']->post_id, 'raw' );
		}
		return null === $text['approved'] ? self::new_text_url( $product_id, $page_key ) : self::rewrite_url( $product_id, $page_key );
	}

	/**
	 * The editor of a new text for a page.
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 */
	public static function new_text_url( int $product_id, string $page_key ): string {
		return add_query_arg(
			array(
				'post_type'       => PageTexts::POST_TYPE,
				self::PRODUCT_ARG => $product_id,
				self::PAGE_ARG    => rawurlencode( $page_key ),
			),
			admin_url( 'post-new.php' )
		);
	}

	/**
	 * Stores the pins, the slugs changed and the drafts approved.
	 *
	 * @param mixed $product_id The product saved.
	 */
	public function save( mixed $product_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ProductPanel checked the tab's nonce; WooCommerce checked the product form's.
		$product_id = (int) $product_id;
		if ( ! isset( $_POST[ self::LISTED_FIELD ] ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		$pins    = isset( $_POST[ self::PINS_FIELD ] ) && is_array( $_POST[ self::PINS_FIELD ] ) ? array_map( 'strval', map_deep( wp_unslash( $_POST[ self::PINS_FIELD ] ), 'sanitize_text_field' ) ) : array();
		$slugs   = isset( $_POST[ self::SLUGS_FIELD ] ) && is_array( $_POST[ self::SLUGS_FIELD ] ) ? map_deep( wp_unslash( $_POST[ self::SLUGS_FIELD ] ), 'sanitize_title' ) : array();
		$approve = isset( $_POST[ self::APPROVE_FIELD ] ) && is_array( $_POST[ self::APPROVE_FIELD ] ) ? array_map( 'strval', map_deep( wp_unslash( $_POST[ self::APPROVE_FIELD ] ), 'sanitize_text_field' ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::pin( $product_id, array_values( $pins ) );
		foreach ( $slugs as $key => $slug ) {
			$page = PageTable::page( $product_id, (string) $key );
			if ( null !== $page && is_string( $slug ) && '' !== $slug && $slug !== $page->slug ) {
				self::report( PageSlugs::rename( $product_id, (string) $key, $slug ) );
			}
		}
		foreach ( $approve as $key ) {
			$draft = PageText::waiting( PageTexts::of( $product_id, $key )['draft'] );
			if ( null !== $draft && current_user_can( 'publish_post', $draft->post_id ) ) {
				self::report( PageTexts::approve( $draft ) );
			}
		}
	}

	/**
	 * Pins the pages ticked: the ones pinned before in their order, then the new ones.
	 *
	 * @param int      $product_id The product.
	 * @param string[] $ticked     The page keys ticked, in the order listed.
	 * @phpstan-param list<string> $ticked
	 */
	public static function pin( int $product_id, array $ticked ): void {
		$kept = array_values( array_intersect( PagePins::of( $product_id ), $ticked ) );
		PagePins::set( $product_id, array_values( array_unique( array_merge( $kept, $ticked ) ) ) );
	}

	/**
	 * Tells the merchant a change that was refused.
	 *
	 * @param mixed $result What the change answered.
	 */
	private static function report( mixed $result ): void {
		if ( $result instanceof WP_Error && class_exists( WC_Admin_Meta_Boxes::class ) ) {
			WC_Admin_Meta_Boxes::add_error( $result->get_error_message() );
		}
	}
}
