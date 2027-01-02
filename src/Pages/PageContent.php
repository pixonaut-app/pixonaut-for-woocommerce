<?php
/**
 * What a product's page says.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product;
use WP_Term;

/**
 * A product's page shows the product, in its own words or in words made
 * for it:
 *
 * | Part | With an approved text (`PageTexts`) | Without one |
 * |---|---|---|
 * | Name (title, heading) | the text's title, else as made | "<Theme> – <product>" (`PageNames`) |
 * | Description | the text's body, in blocks | the product's description, then its theme's "About the theme" (the Theme term's description) |
 * | Short description | the text's excerpt, else the product's | the product's |
 *
 * A draft shows nowhere but in the editor. Only the page's own product
 * page changes, in the request's language: the description and short
 * description WooCommerce prints there, whether a classic template or a
 * block prints them. The product itself is left as it is everywhere else.
 */
final class PageContent {

	/**
	 * Before blocks are rendered, at 9, so a text's blocks are.
	 */
	private const CONTENT_PRIORITY = 1;

	/**
	 * After WooCommerce's own tabs, at 10 and 20.
	 */
	private const TABS_PRIORITY = 30;

	/**
	 * The description tab's place, as WooCommerce puts it.
	 */
	private const DESCRIPTION_TAB_PRIORITY = 10;

	/**
	 * Whether the description is being replaced, so the text's own is not.
	 *
	 * @var bool
	 */
	private static bool $replacing = false;

	public function register(): void {
		add_filter( 'the_content', array( $this, 'description' ), self::CONTENT_PRIORITY );
		add_filter( 'woocommerce_short_description', array( $this, 'short_description' ) );
		add_filter( 'woocommerce_product_tabs', array( $this, 'tabs' ), self::TABS_PRIORITY );
	}

	/**
	 * The page's description in place of the product's.
	 *
	 * @param mixed $content The post's content.
	 * @return mixed
	 */
	public function description( mixed $content ): mixed {
		$page = self::showing();
		if ( self::$replacing || null === $page || ! is_string( $content ) || get_the_ID() !== $page->product_id ) {
			return $content;
		}
		self::$replacing = true;
		try {
			return self::body( $page, $content );
		} finally {
			self::$replacing = false;
		}
	}

	/**
	 * The page's short description in place of the product's.
	 *
	 * @param mixed $excerpt The product's short description.
	 * @return mixed
	 */
	public function short_description( mixed $excerpt ): mixed {
		$page = self::showing();
		if ( null === $page || ! is_string( $excerpt ) || get_the_ID() !== $page->product_id ) {
			return $excerpt;
		}
		$text = PageTexts::of( $page->product_id, (string) $page->page_key, PageLanguages::current() )['approved'];
		return null === $text || '' === trim( $text->excerpt ) ? $excerpt : wpautop( wp_kses_post( $text->excerpt ) );
	}

	/**
	 * The Description tab, on a page that has a description of its own
	 * when the product has none.
	 *
	 * @param mixed $tabs The product's tabs.
	 * @return mixed
	 */
	public function tabs( mixed $tabs ): mixed {
		$page = self::showing();
		if ( null === $page || ! is_array( $tabs ) || isset( $tabs['description'] ) || '' === trim( self::body( $page, '' ) ) ) {
			return $tabs;
		}
		$tabs['description'] = array(
			'title'    => __( 'Description', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own tab, named as WooCommerce names it.
			'priority' => self::DESCRIPTION_TAB_PRIORITY,
			'callback' => 'woocommerce_product_description_tab',
		);
		return $tabs;
	}

	/**
	 * A page's description: its approved text's body, else the product's
	 * description and its theme's.
	 *
	 * @param PageRow $page    The page.
	 * @param string  $content The product's description.
	 */
	public static function body( PageRow $page, string $content ): string {
		$text = PageTexts::of( $page->product_id, (string) $page->page_key, PageLanguages::current() )['approved'];
		if ( null !== $text && '' !== trim( $text->body ) ) {
			return $text->body;
		}
		$about = self::about_theme( $page );
		return '' === $about ? $content : $content . "\n" . $about;
	}

	/**
	 * The "About the theme" part of a theme's page: its Theme term's
	 * description under a heading naming it; empty for a layout's page,
	 * or a theme without one.
	 *
	 * @param PageRow $page The page.
	 */
	private static function about_theme( PageRow $page ): string {
		$key = PageKey::parse( (string) $page->page_key );
		if ( null === $key || PageKey::THEME !== $key['axis'] ) {
			return '';
		}
		$term = get_term_by( 'slug', $key['value'], ThemeAttribute::TAXONOMY );
		if ( ! $term instanceof WP_Term || '' === trim( $term->description ) ) {
			return '';
		}
		return sprintf(
			'<h2 class="pixonaut-page-about">%s</h2>%s',
			/* translators: %s: a theme's name, such as Havet. Heading of the theme's own description on the product's page in the theme. */
			esc_html( sprintf( __( 'About the theme %s', 'pixonaut-for-woocommerce' ), $term->name ) ),
			wpautop( wp_kses_post( $term->description ) )
		);
	}

	/**
	 * The page the request's product page shows; null on any other page.
	 */
	private static function showing(): ?PageRow {
		$page = PageRequest::current();
		if ( null === $page || ! $page->shows() || null === $page->page_key || did_action( 'wp' ) < 1 || ! is_singular( 'product' ) || get_queried_object_id() !== $page->product_id ) {
			return null;
		}
		$product = wc_get_product( $page->product_id );
		return $product instanceof WC_Product && ! post_password_required( $page->product_id ) ? $page : null;
	}
}
