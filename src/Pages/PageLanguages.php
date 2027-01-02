<?php
/**
 * The languages of a multilingual shop, as WPML or Polylang tell them.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A page's text can be translated with WPML or Polylang: each translation
 * is a `pixonaut_page` post of its own (`PageTexts`). Both answer WPML's
 * language API (`wpml_current_language`, `wpml_default_language`,
 * `wpml_post_language_details`), which is all this reads, and the only
 * hooks of another plugin's the plugin fires; without either, every post
 * is in the site's language.
 *
 * A language is named as the pages table names it: empty for the shop's
 * default language, otherwise the multilingual plugin's code (`en`).
 */
final class PageLanguages {

	/**
	 * What WPML answers for the request's language in the admin when it shows every language.
	 */
	private const ALL_LANGUAGES = 'all';

	/**
	 * The language the request is shown in.
	 */
	public static function current(): string {
		return self::own( apply_filters( 'wpml_current_language', null ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
	}

	/**
	 * The language a post is in.
	 *
	 * @param int $post_id The post.
	 */
	public static function of_post( int $post_id ): string {
		$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
		return self::own( is_array( $details ) ? ( $details['language_code'] ?? null ) : null );
	}

	/**
	 * A language as the pages table names it.
	 *
	 * @param mixed $code The multilingual plugin's code; null or empty for none.
	 */
	private static function own( mixed $code ): string {
		if ( ! is_string( $code ) || '' === $code || self::ALL_LANGUAGES === $code ) {
			return PageTable::SITE_LANG;
		}
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
		return $code === $default ? PageTable::SITE_LANG : sanitize_key( $code );
	}
}
