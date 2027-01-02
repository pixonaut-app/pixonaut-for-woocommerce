<?php
/**
 * How long a text is, and how alike two are.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * A text is read as the shopper reads it: its blocks' markup, tags and
 * shortcodes left out, its words in lower case. A word is a run of letters
 * and digits in any script, so "födelsetavla" and "30x40" count once.
 *
 * Two texts are as alike as the share of their three-word runs they have
 * in common (the Jaccard similarity of their shingles): 1 for the same
 * text, 0 for none in common. Changing words here and there keeps a copy
 * close to 1; a text written anew lands near 0.
 */
final class TextMeasure {

	/**
	 * Words in a run compared.
	 */
	private const SHINGLE_WORDS = 3;

	/**
	 * A word: letters and digits of any script.
	 */
	private const WORD = '/[\p{L}\p{N}]+/u';

	/**
	 * The words of a text, in lower case.
	 *
	 * @param string $text A text, in blocks or HTML.
	 * @return list<string>
	 */
	public static function words( string $text ): array {
		$plain = wp_strip_all_tags( strip_shortcodes( $text ) );
		$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return preg_match_all( self::WORD, mb_strtolower( $plain, 'UTF-8' ), $found ) > 0 ? $found[0] : array();
	}

	/**
	 * How many words a text has.
	 *
	 * @param string $text A text, in blocks or HTML.
	 */
	public static function count( string $text ): int {
		return count( self::words( $text ) );
	}

	/**
	 * How alike two texts are, from 0 to 1.
	 *
	 * @param string $a A text.
	 * @param string $b Another.
	 */
	public static function similarity( string $a, string $b ): float {
		$first  = self::shingles( $a );
		$second = self::shingles( $b );
		if ( array() === $first || array() === $second ) {
			return 0.0;
		}
		$shared = count( array_intersect_key( $first, $second ) );
		return $shared / count( $first + $second );
	}

	/**
	 * A text's three-word runs, as keys; a text shorter than one run is one run of its own.
	 *
	 * @param string $text A text.
	 * @return array<string, true>
	 */
	private static function shingles( string $text ): array {
		$words = self::words( $text );
		if ( count( $words ) < self::SHINGLE_WORDS ) {
			return array() === $words ? array() : array( implode( ' ', $words ) => true );
		}
		$runs = array();
		$last = count( $words ) - self::SHINGLE_WORDS;
		for ( $at = 0; $at <= $last; $at++ ) {
			$runs[ implode( ' ', array_slice( $words, $at, self::SHINGLE_WORDS ) ) ] = true;
		}
		return $runs;
	}
}
