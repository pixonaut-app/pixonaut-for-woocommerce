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
 * is a `pixonaut_page` post of its own (`PageTexts`). A product is
 * translated the same way, as a post of its own in each language, and its
 * pages have an address in each language it is translated into
 * (`PageRows`), keyed by the product in the shop's default language. Both
 * answer WPML's language API (`wpml_current_language`,
 * `wpml_default_language`, `wpml_active_languages`,
 * `wpml_post_language_details`, `wpml_object_id`), which is all this
 * reads, and the only hooks of another plugin's the plugin fires; without
 * either, every post is in the site's language.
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
	 * The shop's languages other than its default one, as the pages table
	 * names them; none without a multilingual plugin.
	 *
	 * @return list<string>
	 */
	public static function others(): array {
		$others = array();
		foreach ( array_keys( self::active() ) as $code ) {
			$lang = self::own( $code );
			if ( PageTable::SITE_LANG !== $lang ) {
				$others[] = $lang;
			}
		}
		return array_values( array_unique( $others ) );
	}

	/**
	 * A post's translation into a language: the post itself in its own
	 * language, the translation's id in another, and null for a language
	 * it is not translated into.
	 *
	 * @param int    $post_id A post in the shop's default language.
	 * @param string $lang    The language, as the pages table names it.
	 * @param string $type    The post's type, or a taxonomy for a term.
	 */
	public static function translation( int $post_id, string $lang, string $type = 'product' ): ?int {
		if ( PageTable::SITE_LANG === $lang ) {
			return $post_id;
		}
		$found = apply_filters( 'wpml_object_id', $post_id, $type, false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
		// Without a multilingual plugin the filter answers the post itself, which is in no other language.
		return is_numeric( $found ) && (int) $found > 0 && ( (int) $found !== $post_id || ! post_type_exists( $type ) || self::of_post( $post_id ) === $lang ) ? (int) $found : null;
	}

	/**
	 * The post in the shop's default language a post translates: itself
	 * when it is in that language, or has no original.
	 *
	 * @param int $post_id A post.
	 */
	public static function original( int $post_id ): int {
		if ( PageTable::SITE_LANG === self::of_post( $post_id ) ) {
			return $post_id;
		}
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
		$found   = is_string( $default ) ? apply_filters( 'wpml_object_id', $post_id, (string) get_post_type( $post_id ), true, $default ) : $post_id; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- as above.
		return is_numeric( $found ) && (int) $found > 0 ? (int) $found : $post_id;
	}

	/**
	 * A language's tag for `hreflang`, such as `en-US`, as the
	 * multilingual plugin gives it; the site's own locale's for the
	 * default language without one.
	 *
	 * @param string $lang The language, as the pages table names it.
	 */
	public static function tag( string $lang ): string {
		foreach ( self::active() as $code => $language ) {
			if ( self::own( $code ) !== $lang || ! is_array( $language ) ) {
				continue;
			}
			$tag = $language['tag'] ?? $language['default_locale'] ?? $code;
			return str_replace( '_', '-', is_string( $tag ) && '' !== $tag ? $tag : (string) $code );
		}
		return str_replace( '_', '-', PageTable::SITE_LANG === $lang ? get_locale() : $lang );
	}

	/**
	 * The multilingual plugin's languages, by its code.
	 *
	 * @return array<string, mixed>
	 */
	private static function active(): array {
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML's language API, which Polylang answers too.
		$active    = array();
		foreach ( is_array( $languages ) ? $languages : array() as $code => $language ) {
			$code = is_array( $language ) && is_string( $language['code'] ?? null ) ? $language['code'] : (string) $code;
			if ( '' !== $code ) {
				$active[ $code ] = $language;
			}
		}
		return $active;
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
