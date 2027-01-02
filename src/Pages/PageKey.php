<?php
/**
 * The key of a product's page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A page is one value of the product's page axis: a theme it sells, by the
 * theme's key, or, for a product whose templates have no themes but more
 * than one layout, a layout, by its handle. The key names the axis too,
 * `theme:hav` or `layout:storasyster`, so a theme and a layout that share
 * a word never share a page. It is the page's identity: the address, the
 * texts and the listings hang on it, never on the name.
 */
final class PageKey {

	public const THEME = 'theme';

	public const LAYOUT = 'layout';

	/**
	 * Between the axis and the value.
	 */
	private const SEPARATOR = ':';

	/**
	 * The key of a theme's page.
	 *
	 * @param string $theme_key The theme key.
	 */
	public static function theme( string $theme_key ): string {
		return self::THEME . self::SEPARATOR . $theme_key;
	}

	/**
	 * The key of a layout's page.
	 *
	 * @param string $handle The layout's handle.
	 */
	public static function layout( string $handle ): string {
		return self::LAYOUT . self::SEPARATOR . $handle;
	}

	/**
	 * The axis and the value a key names; null for a key of neither axis.
	 *
	 * @param string $key A page key.
	 * @return array{axis: string, value: string}|null
	 */
	public static function parse( string $key ): ?array {
		$parts = explode( self::SEPARATOR, $key, 2 );
		if ( 2 !== count( $parts ) || '' === $parts[1] || ! in_array( $parts[0], array( self::THEME, self::LAYOUT ), true ) ) {
			return null;
		}
		return array(
			'axis'  => $parts[0],
			'value' => $parts[1],
		);
	}
}
