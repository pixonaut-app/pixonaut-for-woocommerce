<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\TextMeasure;
use WP_UnitTestCase;

/**
 * A text's words are counted as the shopper reads them, and two texts are
 * as alike as the three-word runs they share.
 */
final class TextMeasureTest extends WP_UnitTestCase {

	public function test_words_leave_out_markup_and_shortcodes_and_count_any_script(): void {
		$text = '<!-- wp:paragraph --><p>En <strong>Födelsetavla</strong> i 30x40 &amp; [gallery ids="1"] ПОСТЕР</p><!-- /wp:paragraph -->';

		$this->assertSame( array( 'en', 'födelsetavla', 'i', '30x40', 'постер' ), TextMeasure::words( $text ) );
		$this->assertSame( 5, TextMeasure::count( $text ) );
	}

	public function test_a_short_text_copied_out_of_a_longer_one_counts_as_a_copy(): void {
		$long  = implode( ' ', array_map( static fn ( int $at ): string => 'ord' . $at, range( 1, 500 ) ) );
		$short = implode( ' ', array_map( static fn ( int $at ): string => 'ord' . $at, range( 101, 220 ) ) );

		$this->assertSame( 1.0, TextMeasure::similarity( $short, $long ) );
		$this->assertLessThan( 0.5, TextMeasure::similarity( $long, $short ), 'measured from the text judged' );
	}

	public function test_the_same_text_is_alike_and_a_new_one_is_not(): void {
		$text = 'havet slår mot klipporna där fyren lyser över vågorna i natten';

		$this->assertSame( 1.0, TextMeasure::similarity( $text, '<p>' . mb_strtoupper( $text ) . '</p>' ) );
		$this->assertSame( 0.0, TextMeasure::similarity( $text, 'skogen står tyst med mossa under granarna och svampar' ) );
		$this->assertGreaterThan( 0.5, TextMeasure::similarity( $text . ' och stjärnorna', $text . ' och månen' ) );
		$this->assertSame( 0.0, TextMeasure::similarity( $text, '' ) );
	}
}
