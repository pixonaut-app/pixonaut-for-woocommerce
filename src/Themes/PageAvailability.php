<?php
/**
 * Whether a product's page can be bought: one theme of the product.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Pages\PagePins;
use WC_Product;

/**
 * The one answer to "can this be bought": a page of a product (a theme it
 * sells, by key), a variation of it, and the look of a design made for it,
 * when there is one. Every path into the cart asks it: the product form,
 * the Store API, the hosted designer's return and order again.
 *
 * - A product whose templates have no themes has no pages: it is bought as
 *   itself, and a page named for it is not found.
 * - No page named (a link such as `?add-to-cart=<id>`, a feed's or a
 *   quick-order plugin's cart, a line an admin adds) means the product's
 *   default page: the first theme sold.
 * - A page excluded, not ready, or of a theme no template of the product
 *   has, is not sold. One retired is not sold either, except to reorder a
 *   design made in it (`REORDER_ONLY`).
 * - A variation with a setup of its own sells only the themes ready on its
 *   own sides.
 * - A design's look (its theme, and its layout where the product sells
 *   layouts) must be the page's.
 */
final class PageAvailability {

	public const SOLD = 'sold';

	/**
	 * Only an exact copy of a design made in it may be bought: a retired theme's or layout's.
	 */
	public const REORDER_ONLY = 'reorder_only';

	public const NOT_SOLD = 'not_sold';

	public const PAGE_NOT_FOUND = 'page_not_found';

	public const PAGE_EXCLUDED = 'page_excluded';

	public const PAGE_RETIRED = 'page_retired';

	public const PAGE_NOT_READY = 'page_not_ready';

	public const NO_PAGE_SOLD = 'no_page_sold';

	public const NOT_ON_VARIATION = 'not_on_variation';

	public const DESIGN_DIFFERS = 'design_differs';

	public const LAYOUT_NOT_SOLD = 'layout_not_sold';

	/**
	 * @param string      $state  `SOLD`, `REORDER_ONLY` or `NOT_SOLD`.
	 * @param string|null $page   The page bought: the theme key named, or the default one; null for a product without pages.
	 * @param string|null $reason Why it is not sold; null when it is.
	 */
	private function __construct(
		public readonly string $state,
		public readonly ?string $page,
		public readonly ?string $reason,
	) {
	}

	/**
	 * Whether a page can be bought.
	 *
	 * @param WC_Product                                            $product   A product, or a variation of one.
	 * @param string|null                                           $page      The theme key of the page; null or empty for the default page.
	 * @param WC_Product|null                                       $variation The variation bought, if any.
	 * @param array{theme?: string|null, layout?: string|null}|null $design The look of the design bought, by theme key and layout handle; null when there is none yet.
	 */
	public static function of( WC_Product $product, ?string $page, ?WC_Product $variation = null, ?array $design = null ): self {
		$record = ProductThemes::of( $product );
		$page   = null === $page || '' === $page ? null : $page;
		if ( ! $record->has_themes() ) {
			return null === $page ? new self( self::SOLD, null, null ) : new self( self::NOT_SOLD, $page, self::PAGE_NOT_FOUND );
		}
		$page ??= PagePins::default_theme( ProductThemes::product_id( $product ), $record );
		if ( null === $page ) {
			return new self( self::NOT_SOLD, null, self::NO_PAGE_SOLD );
		}
		$theme = $record->themes[ $page ] ?? null;
		if ( null === $theme ) {
			return new self( self::NOT_SOLD, $page, self::PAGE_NOT_FOUND );
		}
		$design_theme = $design['theme'] ?? null;
		if ( null !== $design_theme && $design_theme !== $page ) {
			return new self( self::NOT_SOLD, $page, self::DESIGN_DIFFERS );
		}
		$state = self::SOLD;
		if ( ProductThemes::EXCLUDED === $theme['state'] ) {
			return new self( self::NOT_SOLD, $page, self::PAGE_EXCLUDED );
		}
		if ( ProductThemes::UNAVAILABLE === $theme['state'] ) {
			if ( ProductThemes::RETIRED !== $theme['reason'] ) {
				return new self( self::NOT_SOLD, $page, self::PAGE_NOT_READY );
			}
			if ( $design_theme !== $page ) {
				return new self( self::NOT_SOLD, $page, self::PAGE_RETIRED );
			}
			$state = self::REORDER_ONLY;
		}
		$layout_state = self::layout_state( $record, $design['layout'] ?? null );
		if ( self::NOT_SOLD === $layout_state ) {
			return new self( self::NOT_SOLD, $page, self::LAYOUT_NOT_SOLD );
		}
		if ( self::REORDER_ONLY === $layout_state ) {
			$state = self::REORDER_ONLY;
		}
		// Sold is ready on every side of some setup; the one bought must be it.
		if ( self::SOLD === $state && ! in_array( $page, $record->configs[ self::config_of( $product, $variation ) ] ?? array(), true ) ) {
			return new self( self::NOT_SOLD, $page, self::NOT_ON_VARIATION );
		}
		return new self( $state, $page, null );
	}

	/**
	 * Whether it may be bought: sold, or an exact copy of a design in a retired look.
	 */
	public function buyable(): bool {
		return self::NOT_SOLD !== $this->state;
	}

	/**
	 * What the shopper is told when it cannot be bought.
	 *
	 * @param string $product_name The product's name.
	 */
	public function message( string $product_name ): string {
		if ( self::NO_PAGE_SOLD === $this->reason ) {
			/* translators: %s: the product's name. Notice in the cart or on the product page when none of the product's themes, such as Havet, can be bought now. */
			return sprintf( __( '%s cannot be bought right now.', 'pixonaut-for-woocommerce' ), $product_name );
		}
		/* translators: %s: the product's name. Notice in the cart or on the product page when the theme chosen, such as Havet, is not sold any more. */
		return sprintf( __( '%s is not sold in this theme. Choose another theme.', 'pixonaut-for-woocommerce' ), $product_name );
	}

	/**
	 * Whether the design's layout may be bought; `SOLD` too when the design
	 * names none or the product sells no layouts.
	 *
	 * @param ProductThemes $record The product's record.
	 * @param string|null   $layout The design's layout handle.
	 */
	private static function layout_state( ProductThemes $record, ?string $layout ): string {
		if ( null === $layout || array() === $record->layouts ) {
			return self::SOLD;
		}
		$look = $record->layouts[ $layout ] ?? null;
		if ( null === $look || ProductThemes::EXCLUDED === $look['state'] ) {
			return self::NOT_SOLD;
		}
		if ( ProductThemes::UNAVAILABLE === $look['state'] ) {
			return ProductThemes::RETIRED === $look['reason'] ? self::REORDER_ONLY : self::NOT_SOLD;
		}
		return self::SOLD;
	}

	/**
	 * Which configuration a purchase is made on: a variation's own setup, or
	 * the product's; `ProductThemes::$configs` and `$sides` are keyed by it.
	 *
	 * @param WC_Product      $product   A product or variation.
	 * @param WC_Product|null $variation The variation bought.
	 */
	public static function config_of( WC_Product $product, ?WC_Product $variation ): int {
		$variation ??= $product->is_type( 'variation' ) ? $product : null;
		if ( null !== $variation && null !== ProductConfig::document_on( $variation ) && ProductConfig::stored_on( $variation )->override ) {
			return $variation->get_id();
		}
		return ProductThemes::product_id( $product );
	}
}
