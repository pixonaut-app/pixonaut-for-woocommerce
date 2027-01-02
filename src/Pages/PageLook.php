<?php
/**
 * The look a product's page draws its templates in.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A theme's page draws every side's template in that theme (by its key,
 * which names the same look on every template that has it) and the
 * template's default layout; a layout's page, on a product whose templates
 * have no themes, in that layout (by its handle) and the template's own
 * look. Pixonaut's picture routes take both (`layout`, `theme`).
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
