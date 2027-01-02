<?php
/**
 * The look a product's page draws its templates in.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\TemplateLooks;

/**
 * A theme's page draws every side's template in that theme (by its key,
 * which names the same look on every template that has it) and the
 * template's default layout; a layout's page, on a product whose templates
 * have no themes, in that layout (by its handle) and the template's own
 * look. Pixonaut's picture routes take both (`layout`, `theme`).
 *
 * The designer on a page opens in the look the product sells there
 * (`sold()`): a theme's page in its theme and in the first layout the
 * product sells, as a product may leave its template's first layout out.
 */
final class PageLook {

	/**
	 * @param string|null $layout The layout's handle; null for the template's default.
	 * @param string|null $theme  The theme key; null for the template's own look.
	 */
	private function __construct(
		public readonly ?string $layout,
		public readonly ?string $theme,
	) {
	}

	/**
	 * The look a page key names; null for a key of neither axis.
	 *
	 * @param string $page_key A page key (`PageKey`).
	 */
	public static function of_key( string $page_key ): ?self {
		$parsed = PageKey::parse( $page_key );
		if ( null === $parsed ) {
			return null;
		}
		return PageKey::THEME === $parsed['axis'] ? new self( null, $parsed['value'] ) : new self( $parsed['value'], null );
	}

	/**
	 * A look by its layout and theme; null when it names neither, the
	 * template's own look in its default layout, which is no page's.
	 *
	 * @param string|null $layout The layout's handle; null for the template's default.
	 * @param string|null $theme  The theme key; null for the template's own look.
	 */
	public static function named( ?string $layout, ?string $theme ): ?self {
		return null === $layout && null === $theme ? null : new self( $layout, $theme );
	}

	/**
	 * The look a product sells on one of its pages, which its designer opens
	 * in: a layout's page in its layout; a theme's page in its theme and the
	 * first layout the product sells, none when its templates have no
	 * layouts. Null for a key of neither axis.
	 *
	 * @param ProductThemes $record   The product's record.
	 * @param string        $page_key A page key (`PageKey`).
	 */
	public static function sold( ProductThemes $record, string $page_key ): ?self {
		$parsed = PageKey::parse( $page_key );
		if ( null === $parsed ) {
			return null;
		}
		if ( PageKey::LAYOUT === $parsed['axis'] ) {
			return new self( $parsed['value'], null );
		}
		$layout = array_key_first( $record->sold_layouts() );
		return new self( null === $layout ? null : (string) $layout, $parsed['value'] );
	}

	/**
	 * The look the product sells on the page the request shows (`sold()`);
	 * null for a request that shows none.
	 */
	public static function mounted(): ?self {
		$page = PageRequest::current();
		return null === $page || null === $page->page_key || ! $page->shows() ? null : self::sold( ProductThemes::of_id( $page->product_id ), $page->page_key );
	}

	/**
	 * The parts of the look a template has, by its read: its layout and its
	 * theme, each where the template has one by that handle or key. Null
	 * when it has neither, or has them as it is read without a look.
	 *
	 * @param TemplateLooks $looks The template's looks.
	 */
	public function on( TemplateLooks $looks ): ?self {
		$layout = null !== $this->layout && null !== $looks->layout( $this->layout ) ? $this->layout : null;
		$theme  = null !== $this->theme && null !== $looks->theme( $this->theme ) ? $this->theme : null;
		return $looks->is_default( $layout ) && null === $theme ? null : self::named( $layout, $theme );
	}

	/**
	 * The look of the page the request shows; null for a request that
	 * shows none.
	 */
	public static function current(): ?self {
		$page = PageRequest::current();
		return null === $page || null === $page->page_key || ! $page->shows() ? null : self::of_key( $page->page_key );
	}

	/**
	 * The query naming the look on Pixonaut's picture routes.
	 *
	 * @return array{layout?: string, theme?: string}
	 */
	public function query(): array {
		return array_filter(
			array(
				'layout' => $this->layout,
				'theme'  => $this->theme,
			),
			'is_string'
		);
	}
}
