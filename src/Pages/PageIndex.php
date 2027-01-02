<?php
/**
 * Whether search engines may list a page, and why not.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

/**
 * What `PageGate` made of a page.
 */
final class PageIndex {

	/**
	 * @param bool        $indexable  Whether search engines may list it.
	 * @param string|null $reason     Why not (`PageGate::NOT_SOLD` …); null when they may.
	 * @param string|null $similar_to For `PageGate::TOO_SIMILAR`, the page key its text is too like, or `PageGate::PRODUCT_TEXT`.
	 * @param int         $words      How many words its approved text has; 0 for none judged.
	 */
	public function __construct(
		public readonly bool $indexable,
		public readonly ?string $reason = null,
		public readonly ?string $similar_to = null,
		public readonly int $words = 0,
	) {
	}

	/**
	 * A page kept out of search engines.
	 *
	 * @param string      $reason     Why.
	 * @param string|null $similar_to What its text is too like.
	 * @param int         $words      How many words its text has.
	 */
	public static function refused( string $reason, ?string $similar_to = null, int $words = 0 ): self {
		return new self( false, $reason, $similar_to, $words );
	}

	/**
	 * What a shop manager reads of it: that it is listed, or why not.
	 *
	 * @param callable(string): string $name_of Names a sibling page by its key.
	 */
	public function text( callable $name_of ): string {
		return match ( $this->reason ) {
			null                   => __( 'Shown in search engines', 'pixonaut-for-woocommerce' ),
			PageGate::NOT_SOLD     => __( 'Not in search engines: the page is not sold', 'pixonaut-for-woocommerce' ),
			PageGate::TURNED_OFF   => __( 'Not in search engines: turned off for this page', 'pixonaut-for-woocommerce' ),
			PageGate::NO_TEXT      => __( 'Not in search engines: the page has no approved text of its own', 'pixonaut-for-woocommerce' ),
			/* translators: 1: how many words the page's approved text has. 2: how many it needs. Why a product's page is kept out of search engines, in the product's Pages section. */
			PageGate::TOO_SHORT    => sprintf( __( 'Not in search engines: its text has %1$d words, and needs at least %2$d', 'pixonaut-for-woocommerce' ), $this->words, PageGate::MIN_WORDS ),
			PageGate::TOO_SIMILAR  => PageGate::PRODUCT_TEXT === $this->similar_to
				? __( 'Not in search engines: its text is too like the product’s own description', 'pixonaut-for-woocommerce' )
				/* translators: %s: the name of another page of the product, such as "Arktis – Personal birth poster". Why a product's page is kept out of search engines. */
				: sprintf( __( 'Not in search engines: its text is too like the text of %s', 'pixonaut-for-woocommerce' ), $name_of( (string) $this->similar_to ) ),
			PageGate::NO_PICTURE   => __( 'Not in search engines: no picture is drawn in its theme yet', 'pixonaut-for-woocommerce' ),
			default                => __( 'Not in search engines', 'pixonaut-for-woocommerce' ),
		};
	}

	/**
	 * @return array{indexable: bool, reason: string|null, similar_to: string|null, words: int}
	 */
	public function to_array(): array {
		return array(
			'indexable'  => $this->indexable,
			'reason'     => $this->reason,
			'similar_to' => $this->similar_to,
			'words'      => $this->words,
		);
	}
}
