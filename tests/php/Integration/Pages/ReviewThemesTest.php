<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Labels;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ReviewLine;
use Pixonaut\WooCommerce\Themes\ReviewThemes;
use WC_Email;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product_Simple;
use WP_Comment;

/**
 * A review written from the link under a line sold in a theme, in the
 * customer's Completed order email, keeps the line's theme and shows it;
 * a review without a line shows none; a page lists its own theme's
 * reviews first.
 */
final class ReviewThemesTest extends PagesTestCase {

	private const CUSTOMER_EMAIL = 'kund@example.com';

	public function set_up(): void {
		parent::set_up();
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		update_option( 'woocommerce_enable_reviews', 'yes' );
		update_option( 'woocommerce_review_rating_verification_required', 'yes' );
		// Reviews posted a moment apart are a flood to WordPress.
		remove_action( 'check_comment_flood', 'check_comment_flood_db' );
		remove_filter( 'wp_is_comment_flood', 'wp_check_comment_flood' );
		WC()->mailer()->init();
		add_action( 'woocommerce_email_order_details', array( WC()->mailer(), 'order_details' ), 10, 4 );
	}

	public function tear_down(): void {
		unset( $_POST[ ReviewLine::FIELD ] );
		delete_option( 'woocommerce_review_rating_verification_required' );
		parent::tear_down();
	}

	public function test_the_completed_email_links_each_line_sold_in_a_theme_to_its_page_carrying_the_line(): void {
		$order                = $this->ordered( array( 'hav', 'arktis', null ) );
		list( $hav, $arktis ) = array_values( $order->get_items() );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $hav );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $arktis );

		$html = $this->email( 'WC_Email_Customer_Completed_Order', $order )->get_content_html();

		$this->assertStringContainsString( esc_url( home_url( '/produkt/havet-personlig-fodelsetavla/?pixonaut_review=' . rawurlencode( ReviewLine::token( $hav, $order ) ) . '#reviews' ) ), $html );
		$this->assertStringContainsString( esc_url( home_url( '/produkt/arktis-personlig-fodelsetavla/?pixonaut_review=' . rawurlencode( ReviewLine::token( $arktis, $order ) ) . '#reviews' ) ), $html );
		$this->assertSame( 2, substr_count( $html, 'class="pixonaut-review-link"' ), 'the line sold in no theme has no link' );
		$this->assertStringContainsString( 'Review this item: ' . home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->email( 'WC_Email_Customer_Completed_Order', $order )->get_content_plain() );
	}

	public function test_no_other_email_carries_a_review_link(): void {
		$order = $this->ordered( array( 'hav' ) );

		$this->assertStringNotContainsString( ReviewLine::FIELD, $this->email( 'WC_Email_Customer_Processing_Order', $order )->get_content_html(), 'the items are not there yet' );
		$this->assertStringNotContainsString( ReviewLine::FIELD, $this->email( 'WC_Email_New_Order', $order )->get_content_html(), 'the store' );
	}

	public function test_a_product_taking_no_reviews_gets_no_link(): void {
		$order = $this->ordered( array( 'hav' ) );
		$item  = $this->first_item( $order );
		$this->assertNotNull( ReviewThemes::link( $item, $order ) );

		update_option( 'woocommerce_enable_reviews', 'no' );
		$this->assertNull( ReviewThemes::link( $item, $order ), 'the shop takes none' );
		update_option( 'woocommerce_enable_reviews', 'yes' );
		$product = $this->product();
		$product->set_reviews_allowed( false );
		$product->save();
		$this->assertNull( ReviewThemes::link( $item, $order ), 'the product takes none' );
	}

	public function test_a_guests_review_from_the_link_is_verified_and_labelled_with_the_lines_theme(): void {
		$order = $this->ordered( array( 'hav' ) );
		$token = ReviewLine::token( $this->first_item( $order ), $order );

		$this->assertFalse( wc_customer_bought_product( '', 0, $this->product_id ), 'a guest without the link' );
		$_REQUEST[ ReviewLine::FIELD ] = $token;
		$this->assertTrue( wc_customer_bought_product( '', 0, $this->product_id ), 'the link lets the guest review where only verified owners may' );
		$this->assertStringContainsString( sprintf( 'name="%s" value="%s"', ReviewLine::FIELD, esc_attr( $token ) ), $this->form(), 'the form posts the line' );

		$review = $this->review( $token, 'another@example.com' );

		$this->assertSame( 'hav', get_comment_meta( $review->comment_ID, ReviewThemes::THEME_META, true ) );
		$this->assertSame( 'Havet', get_comment_meta( $review->comment_ID, ReviewThemes::THEME_NAME_META, true ) );
		$this->assertSame( '1', get_comment_meta( $review->comment_ID, 'verified', true ), 'WooCommerce marks it verified, whatever email the guest typed' );
		$this->assertStringStartsWith( '<p class="pixonaut-review-theme">Theme: Havet</p>', $this->text( $review ) );
	}

	public function test_each_of_a_customers_purchases_labels_the_review_written_from_its_own_link(): void {
		$first                = $this->ordered( array( 'hav', 'arktis' ) );
		$second               = $this->ordered( array( 'hav' ) );
		list( $hav, $arktis ) = array_values( $first->get_items() );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $hav );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $arktis );

		$this->assertSame( 'arktis', get_comment_meta( $this->review( ReviewLine::token( $arktis, $first ) )->comment_ID, ReviewThemes::THEME_META, true ) );
		$this->assertSame( 'hav', get_comment_meta( $this->review( ReviewLine::token( $hav, $first ) )->comment_ID, ReviewThemes::THEME_META, true ) );
		$this->assertSame( 'hav', get_comment_meta( $this->review( ReviewLine::token( $this->first_item( $second ), $second ) )->comment_ID, ReviewThemes::THEME_META, true ) );
	}

	public function test_a_review_without_a_line_it_counts_for_has_no_label(): void {
		$order = $this->ordered( array( 'hav' ) );
		$item  = $this->first_item( $order );
		$other = new WC_Product_Simple();
		$other->set_name( 'Mugg' );
		$other->save();
		$unpaid  = $this->ordered( array( 'hav' ), 'pending' );
		$no_page = $this->ordered( array( null ) );

		$reviews = array(
			'no link'            => $this->review( null, 'another@example.com' ),
			'the buyer, no link' => $this->review( null ),
			'a forged hash'      => $this->review( $item->get_id() . '.' . str_repeat( 'a', 32 ) ),
			'an unpaid order'    => $this->review( ReviewLine::token( $this->first_item( $unpaid ), $unpaid ) ),
			'a line in no page'  => $this->review( ReviewLine::token( $this->first_item( $no_page ), $no_page ) ),
		);
		$this->assertNull( ReviewLine::of( ReviewLine::token( $item, $order ), $other->get_id() ), 'another product' );

		foreach ( $reviews as $what => $review ) {
			$this->assertSame( '', get_comment_meta( $review->comment_ID, ReviewThemes::THEME_META, true ), $what );
			$this->assertStringNotContainsString( 'pixonaut-review-theme', $this->text( $review ), $what );
		}
		$this->assertSame( '0', get_comment_meta( $reviews['no link']->comment_ID, 'verified', true ), 'unverified' );
		$this->assertSame( '1', get_comment_meta( $reviews['the buyer, no link']->comment_ID, 'verified', true ), 'verified by the order\'s email, with no line to label it by' );
	}

	public function test_a_page_lists_its_own_themes_reviews_first(): void {
		$order                = $this->ordered( array( 'hav', 'arktis' ) );
		list( $hav, $arktis ) = array_values( $order->get_items() );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $hav );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $arktis );
		$plain     = $this->review( null, self::CUSTOMER_EMAIL, '2026-12-01 10:00:00' );
		$of_arktis = $this->review( ReviewLine::token( $arktis, $order ), self::CUSTOMER_EMAIL, '2026-12-02 10:00:00' );
		$of_hav    = $this->review( ReviewLine::token( $hav, $order ), self::CUSTOMER_EMAIL, '2026-12-03 10:00:00' );
		$again     = $this->ordered( array( 'hav' ) );
		$older_hav = $this->review( ReviewLine::token( $this->first_item( $again ), $again ), self::CUSTOMER_EMAIL, '2026-11-30 10:00:00' );
		$ids       = static fn ( WP_Comment ...$reviews ): array => array_map( static fn ( WP_Comment $review ): int => (int) $review->comment_ID, $reviews );
		$listed    = fn (): array => array_map(
			'intval',
			wp_list_pluck(
				get_comments(
					array(
						'post_id' => $this->product_id,
						'orderby' => 'comment_date_gmt',
						'order'   => 'ASC',
					)
				),
				'comment_ID'
			)
		);

		$this->assertNull( $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ) );
		$this->assertSame( $ids( $older_hav, $of_hav, $plain, $of_arktis ), $listed(), 'Havet first, each part in the query\'s order' );

		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ) );
		$this->assertSame( $ids( $of_arktis, $older_hav, $plain, $of_hav ), $listed(), 'the same query, cached, on another page' );

		update_option( 'comment_order', 'desc' );
		$this->assertNull( $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ) );
		$this->assertSame( $ids( $plain, $of_arktis, $older_hav, $of_hav ), $listed(), 'newer first: the review list reverses the query, so Havet goes last in it' );
		delete_option( 'comment_order' );

		PageRequest::forget();
		$this->assertSame( $ids( $older_hav, $plain, $of_arktis, $of_hav ), $listed(), 'no page: the pool as it is' );
	}

	public function test_a_line_makes_one_verified_review_until_that_review_is_trashed(): void {
		$order = $this->ordered( array( 'hav' ) );
		$item  = $this->first_item( $order );
		$token = ReviewLine::token( $item, $order );
		$first = $this->review( $token, 'another@example.com' );

		$second = $this->review( $token, 'third@example.com' );
		$this->assertSame( '', get_comment_meta( $second->comment_ID, ReviewThemes::THEME_META, true ), 'the link made its review' );
		$this->assertSame( '0', get_comment_meta( $second->comment_ID, 'verified', true ) );
		$this->assertContains( ReviewLine::REVIEW_META, apply_filters( 'woocommerce_hidden_order_itemmeta', array() ), 'the order screen does not list it' );

		wp_trash_comment( (int) $first->comment_ID );
		$this->assertSame( 'hav', get_comment_meta( $this->review( $token, 'third@example.com' )->comment_ID, ReviewThemes::THEME_META, true ), 'a trashed review frees the line' );
	}

	public function test_a_page_opened_with_a_line_is_kept_out_of_page_caches(): void {
		$order = $this->ordered( array( 'hav' ) );
		$page  = home_url( '/produkt/havet-personlig-fodelsetavla/' );

		$reviews = new ReviewThemes( new Labels() );
		$this->open( $page );
		$reviews->private_page();
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'without a line' );

		// Page caches read the constant; the headers sent with it cannot be seen once PHPUnit has printed.
		$token                         = ReviewLine::token( $this->first_item( $order ), $order );
		$_REQUEST[ ReviewLine::FIELD ] = $token;
		$this->open( add_query_arg( ReviewLine::FIELD, rawurlencode( $token ), $page ) );
		$reviews->private_page();
		$this->assertSame( true, constant( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A paid guest order with a line of the product per theme given; null
	 * for a line sold in none.
	 *
	 * @param list<string|null> $themes The lines' themes.
	 * @param string            $status The order's status.
	 */
	private function ordered( array $themes, string $status = 'completed' ): WC_Order {
		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );
		$order->set_billing_email( self::CUSTOMER_EMAIL );
		foreach ( $themes as $theme ) {
			$item = new WC_Order_Item_Product();
			$item->set_product( $this->product() );
			$item->set_quantity( 1 );
			if ( null !== $theme ) {
				$item->add_meta_data( PageCheck::SOLD_THEME_META, $theme );
				$item->add_meta_data( PageCheck::SOLD_THEME_NAME_META, self::NAMES[ $theme ] );
			}
			$order->add_item( $item );
		}
		$order->set_status( $status );
		$order->save();
		return $order;
	}

	private function first_item( WC_Order $order ): WC_Order_Item_Product {
		$item = current( $order->get_items() );
		$this->assertInstanceOf( WC_Order_Item_Product::class, $item );
		return $item;
	}

	/**
	 * One of WooCommerce's emails, about an order.
	 *
	 * @param string   $email_class The email's class.
	 * @param WC_Order $order The order.
	 */
	private function email( string $email_class, WC_Order $order ): WC_Email {
		$email = WC()->mailer()->get_emails()[ $email_class ] ?? null;
		$this->assertInstanceOf( WC_Email::class, $email );
		$email->object = $order;
		return $email;
	}

	/**
	 * The review form of the product, as its page prints it.
	 */
	private function form(): string {
		ob_start();
		comment_form( array(), $this->product_id );
		return (string) ob_get_clean();
	}

	/**
	 * A guest's review of the product, posted through the review form.
	 *
	 * @param string|null $token The line the form posted; null for none.
	 * @param string      $email The email the guest typed.
	 * @param string|null $date  When it was written; now for null.
	 */
	private function review( ?string $token, string $email = self::CUSTOMER_EMAIL, ?string $date = null ): WP_Comment {
		unset( $_POST[ ReviewLine::FIELD ], $_REQUEST[ ReviewLine::FIELD ] );
		if ( null !== $token ) {
			$_POST[ ReviewLine::FIELD ]    = $token;
			$_REQUEST[ ReviewLine::FIELD ] = $token;
		}
		$data = array(
			'comment_post_ID'      => $this->product_id,
			'comment_author'       => 'Kund',
			'comment_author_email' => $email,
			'comment_author_url'   => '',
			'comment_content'      => 'Fin tavla ' . wp_generate_password( 8, false ),
			'comment_type'         => 'review',
		);
		if ( null !== $date ) {
			$data['comment_date']     = $date;
			$data['comment_date_gmt'] = $date;
		}
		$id = wp_new_comment( $data, true );
		unset( $_POST[ ReviewLine::FIELD ], $_REQUEST[ ReviewLine::FIELD ] );
		$this->assertIsInt( $id );
		$review = get_comment( $id );
		$this->assertInstanceOf( WP_Comment::class, $review );
		return $review;
	}

	/**
	 * A review's text as the shop prints it.
	 *
	 * @param WP_Comment $review The review.
	 */
	private function text( WP_Comment $review ): string {
		return (string) apply_filters( 'comment_text', $review->comment_content, $review, array() );
	}
}
