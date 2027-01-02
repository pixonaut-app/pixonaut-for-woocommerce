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
 * A text is as alike another as the share of its own three-word runs
 * (shingles) the other has too: 1 for a copy, even of a part of a longer
 * text, 0 for none in common. Changing words here and there keeps a copy
 * close to 1; a text written anew lands near 0. It is measured from the
 * text being judged, so a short page copied out of a long description
 * counts as the copy it is.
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
	 * How much of a text another has too, from 0 to 1.
	 *
	 * @param string $text  The text judged.
	 * @param string $other The text it may copy.
	 */
	public static function similarity( string $text, string $other ): float {
		$own    = self::shingles( $text );
		$theirs = self::shingles( $other );
		if ( array() === $own || array() === $theirs ) {
			return 0.0;
		}
		return count( array_intersect_key( $own, $theirs ) ) / count( $own );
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
