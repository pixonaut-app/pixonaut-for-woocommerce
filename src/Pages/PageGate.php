<?php
/**
 * Whether search engines may list a page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;

/**
 * A product can have a page per theme, and most of them say what their
 * siblings say. Only a page with something of its own is offered to search
 * engines; every other page is sold and linked all the same, but is
 * `noindex, follow` and out of the sitemap. A page is listed when all hold:
 *
 * - it is sold (`PageRow::SOLD`), and the merchant did not turn listing off;
 * - it has an approved text of its own with at least `MIN_WORDS` words;
 * - less than `MAX_SIMILARITY` of that text is found in the product's own
 *   description or in any sibling page's text approved before it, so of
 *   two near copies the one approved first keeps its place;
 * - it has a picture drawn in its own look (`PagePictures`).
 *
 * Nothing lets a page past these: a merchant can keep a page out, never
 * put one in.
 */
final class PageGate {

	/**
	 * The fewest words of a page's own text.
	 */
	public const MIN_WORDS = 120;

	/**
	 * The share of a page's text its product's or an earlier sibling's may have too, below which it counts as its own (`TextMeasure::similarity`).
	 */
	public const MAX_SIMILARITY = 0.5;

	/**
	 * Why a page is not listed: it is not sold.
	 */
	public const NOT_SOLD = 'not_sold';

	/**
	 * Why a page is not listed: the merchant turned listing off.
	 */
	public const TURNED_OFF = 'turned_off';

	/**
	 * Why a page is not listed: it has no approved text of its own.
	 */
	public const NO_TEXT = 'no_text';

	/**
	 * Why a page is not listed: its text is shorter than `MIN_WORDS`.
	 */
	public const TOO_SHORT = 'too_short';

	/**
	 * Why a page is not listed: its text is too like another's.
	 */
	public const TOO_SIMILAR = 'too_similar';

	/**
	 * Why a page is not listed: no picture is drawn in its look.
	 */
	public const NO_PICTURE = 'no_picture';

	/**
	 * What a text too like the product's own description is too like.
	 */
	public const PRODUCT_TEXT = 'product';

	/**
	 * Judges every page of a product in a language.
	 *
	 * @param WC_Product    $product The product.
	 * @param ProductThemes $record  Its record.
	 * @param string        $lang    The language.
	 * @return array<string, PageIndex> By page key, for every look of its page axis.
	 */
	public static function judge_all( WC_Product $product, ProductThemes $record, string $lang = PageTable::SITE_LANG ): array {
		$texts  = PageTexts::of_product( $product->get_id(), $lang );
		$own    = PageRows::own_text( $product );
		$judged = array();
		$states = array();
		foreach ( PageTable::pages_of( $product->get_id() ) as $row ) {
			$states[ (string) $row->page_key ] = $row->state;
		}
		foreach ( array_keys( PageRows::axis( $record ) ) as $page_key ) {
			$judged[ $page_key ] = self::judge( (string) $page_key, $states[ $page_key ] ?? PageRow::UNCHECKED, $texts, $own, $record );
		}
		return $judged;
	}

	/**
	 * Judges a page in a language.
	 *
	 * @param PageRow $page The page.
	 * @param string  $lang The language.
	 */
	public static function of_page( PageRow $page, string $lang = PageTable::SITE_LANG ): PageIndex {
		$product    = wc_get_product( $page->product_id );
		$translated = wc_get_product( PageLanguages::translation( $page->product_id, $lang ) ?? $page->product_id );
		if ( ! $product instanceof WC_Product || ! $translated instanceof WC_Product || null === $page->page_key ) {
			return PageIndex::refused( self::NOT_SOLD );
		}
		return self::judge( $page->page_key, $page->state, PageTexts::of_product( $page->product_id, $lang ), PageRows::own_text( $translated ), ProductThemes::of( $product ) );
	}

	/**
	 * Judges one page.
	 *
	 * @param string                                                              $page_key The page's key.
	 * @param string                                                              $state    Its state (`PageRow`).
	 * @param array<string, array{approved: PageText|null, draft: PageText|null}> $texts    The texts of the product's pages, by key.
	 * @param string                                                              $own      The product's own description.
	 * @param ProductThemes                                                       $record   The product's record.
	 */
	public static function judge( string $page_key, string $state, array $texts, string $own, ProductThemes $record ): PageIndex {
		$text     = $texts[ $page_key ]['approved'] ?? null;
		$settings = $text ?? $texts[ $page_key ]['draft'] ?? null;
		if ( PageRow::SOLD !== $state ) {
			return PageIndex::refused( self::NOT_SOLD );
		}
		if ( null !== $settings && PageText::INDEX_NEVER === $settings->index ) {
			return PageIndex::refused( self::TURNED_OFF );
		}
		if ( null === $text || '' === trim( wp_strip_all_tags( $text->body ) ) ) {
			return PageIndex::refused( self::NO_TEXT );
		}
		$words = TextMeasure::count( $text->body );
		if ( $words < self::MIN_WORDS ) {
			return PageIndex::refused( self::TOO_SHORT, words: $words );
		}
		if ( '' !== $own && TextMeasure::similarity( $text->body, $own ) >= self::MAX_SIMILARITY ) {
			return PageIndex::refused( self::TOO_SIMILAR, self::PRODUCT_TEXT, $words );
		}
		foreach ( $texts as $other_key => $other ) {
			$earlier = $other['approved'];
			if ( (string) $other_key === $page_key || null === $earlier || ! self::before( $earlier, $text ) ) {
				continue;
			}
			if ( TextMeasure::similarity( $text->body, $earlier->body ) >= self::MAX_SIMILARITY ) {
				return PageIndex::refused( self::TOO_SIMILAR, (string) $other_key, $words );
			}
		}
		if ( ! PagePictures::has_own( $record, $page_key ) ) {
			return PageIndex::refused( self::NO_PICTURE, words: $words );
		}
		return new PageIndex( true, null, null, $words );
	}

	/**
	 * Whether one text was approved before another; of two approved at once, the older post.
	 *
	 * @param PageText $a A text.
	 * @param PageText $b Another.
	 */
	private static function before( PageText $a, PageText $b ): bool {
		return array( $a->approved_at, $a->post_id ) < array( $b->approved_at, $b->post_id );
	}
}
