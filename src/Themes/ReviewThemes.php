<?php
/**
 * Labels a review of a line bought in a theme with the theme.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Labels;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageUrls;
use WC_Email;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_Comment;
use WP_Comment_Query;

/**
 * A product's reviews are one pool, whatever page of it they were written
 * on. A review written from the link under a line sold in a theme, in the
 * customer's Completed order email, is labelled with that theme:
 *
 * - The link opens the line's page at its reviews and carries the line
 *   (`ReviewLine`), which the review form posts back.
 * - A request carrying a line of a paid order counts as a purchase of the
 *   product, so a guest may review where only verified owners may, and
 *   WooCommerce marks the review verified.
 * - The review keeps the theme's key and its name as the line was sold in
 *   it, and shows "Theme: Havet" above its text. A review without a line
 *   is not labelled, even from a customer who bought the product: which of
 *   their purchases it is about only the link says.
 *
 * A page lists its own theme's reviews first, then the rest, each in
 * WordPress's order, on the classic review template and the Product
 * Reviews block alike. With reviews split into pages, the order holds
 * within each. One line makes one verified review, and a page opened with
 * a line is kept out of page caches, its form carrying the line.
 */
final class ReviewThemes {

	/**
	 * The review meta holding the theme key of the line reviewed.
	 */
	public const THEME_META = PageCheck::SOLD_THEME_META;

	/**
	 * The review meta holding the theme's name as the line was sold in it.
	 */
	public const THEME_NAME_META = PageCheck::SOLD_THEME_NAME_META;

	/**
	 * WooCommerce's Completed order email, the one sent once the items are
	 * on their way.
	 */
	private const COMPLETED_EMAIL = 'customer_completed_order';

	/**
	 * Where WooCommerce's tabs script opens the reviews tab.
	 */
	private const REVIEWS_ANCHOR = 'reviews';

	/** `woocommerce_email_before_order_table` passes the order, whether it goes to the store, whether it is plain text, then the email. */
	private const EMAIL_TABLE_ARGS = 4;

	/** `woocommerce_order_item_meta_end` passes the item's id, the item, the order, then whether it is plain text. */
	private const ITEM_META_ARGS = 4;

	/** `woocommerce_pre_customer_bought_product` passes the answer, the email, the user, then the product. */
	private const BOUGHT_ARGS = 4;

	/** `the_comments` passes the comments, then the query. */
	private const COMMENTS_ARGS = 2;

	/** `comment_text` passes the text, then the comment. */
	private const TEXT_ARGS = 2;

	/**
	 * Around an order email's item table, as late and as early as possible.
	 */
	private const EMAIL_TABLE_START_PRIORITY = 1;
	private const EMAIL_TABLE_END_PRIORITY   = 99;

	/**
	 * After WooCommerce's own review meta, at 1 and 10.
	 */
	private const COMMENT_POST_PRIORITY = 20;

	/**
	 * Whether the customer's Completed order email is printing its items.
	 *
	 * @var bool
	 */
	private bool $in_completed_email = false;

	/**
	 * @param Labels $labels The customer-facing texts.
	 */
	public function __construct( private readonly Labels $labels ) {
	}

	public function register(): void {
		add_action( 'woocommerce_email_before_order_table', array( $this, 'enter_email' ), self::EMAIL_TABLE_START_PRIORITY, self::EMAIL_TABLE_ARGS );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'leave_email' ), self::EMAIL_TABLE_END_PRIORITY );
		add_action( 'woocommerce_order_item_meta_end', array( $this, 'email_link' ), 10, self::ITEM_META_ARGS );
		add_filter( 'woocommerce_pre_customer_bought_product', array( $this, 'bought' ), 10, self::BOUGHT_ARGS );
		add_action( 'template_redirect', array( $this, 'private_page' ) );
		add_action( 'comment_form', array( $this, 'form_field' ) );
		add_action( 'comment_post', array( $this, 'remember' ), self::COMMENT_POST_PRIORITY );
		add_filter( 'comment_text', array( $this, 'label' ), 10, self::TEXT_ARGS );
		add_filter( 'the_comments', array( $this, 'own_theme_first' ), 10, self::COMMENTS_ARGS );
	}

	/**
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Whether the email goes to the store.
	 * @param mixed $plain_text    Whether the email is plain text.
	 * @param mixed $email         The email.
	 */
	public function enter_email( mixed $order = null, mixed $sent_to_admin = false, mixed $plain_text = false, mixed $email = null ): void {
		unset( $order, $plain_text );
		$this->in_completed_email = true !== $sent_to_admin && $email instanceof WC_Email && self::COMPLETED_EMAIL === $email->id;
	}

	public function leave_email(): void {
		$this->in_completed_email = false;
	}

	/**
	 * Prints the review link under a line sold in a theme, in the
	 * customer's Completed order email.
	 *
	 * @param mixed $item_id    The item's id.
	 * @param mixed $item       The item.
	 * @param mixed $order      The order.
	 * @param mixed $plain_text Whether the email is plain text.
	 */
	public function email_link( mixed $item_id, mixed $item, mixed $order, mixed $plain_text = false ): void {
		unset( $item_id );
		$url = $this->in_completed_email && $item instanceof WC_Order_Item_Product && $order instanceof WC_Order ? self::link( $item, $order ) : null;
		if ( null === $url ) {
			return;
		}
		$text = $this->labels->get( Labels::REVIEW_LINK, array( 'item_id' => $item->get_id() ) );
		if ( true === $plain_text ) {
			echo "\n" . esc_html( $text ) . ': ' . esc_url_raw( $url ) . "\n";
			return;
		}
		printf( '<p class="pixonaut-review-link"><a href="%s">%s</a></p>', esc_url( $url ), esc_html( $text ) );
	}

	/**
	 * The review link of a line sold in a theme: its page, at the reviews,
	 * carrying the line. Null where the line was sold in none, or where its
	 * product takes no reviews.
	 *
	 * @param WC_Order_Item_Product $item  The order line.
	 * @param WC_Order              $order Its order.
	 */
	public static function link( WC_Order_Item_Product $item, WC_Order $order ): ?string {
		$theme   = $item->get_meta( PageCheck::SOLD_THEME_META );
		$product = wc_get_product( $item->get_product_id() );
		$address = PageUrls::of_item( $item );
		if ( ! is_string( $theme ) || '' === $theme || ! $product instanceof WC_Product || ! wc_reviews_enabled() || ! $product->get_reviews_allowed() || null === $address ) {
			return null;
		}
		return add_query_arg( ReviewLine::FIELD, rawurlencode( ReviewLine::token( $item, $order ) ), $address ) . '#' . self::REVIEWS_ANCHOR;
	}

	/**
	 * A request carrying a line of the product counts as its purchase.
	 *
	 * @param mixed $bought     The answer so far; null to let WooCommerce look.
	 * @param mixed $email      The customer's email.
	 * @param mixed $user_id    The customer.
	 * @param mixed $product_id The product.
	 * @return mixed True for a request carrying a line of the product; `$bought` otherwise.
	 */
	public function bought( mixed $bought, mixed $email = '', mixed $user_id = 0, mixed $product_id = 0 ): mixed {
		unset( $email, $user_id );
		return null === $bought && is_numeric( $product_id ) && null !== ReviewLine::requested( (int) $product_id ) ? true : $bought;
	}

	/**
	 * Posts the line the page was opened for with the review form.
	 *
	 * @param mixed $post_id The product the form reviews.
	 */
	public function form_field( mixed $post_id = 0 ): void {
		$item  = is_numeric( $post_id ) ? ReviewLine::requested( (int) $post_id ) : null;
		$order = null === $item ? null : $item->get_order();
		if ( null === $item || ! $order instanceof WC_Order ) {
			return;
		}
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( ReviewLine::FIELD ), esc_attr( ReviewLine::token( $item, $order ) ) );
	}

	/**
	 * Keeps the theme of the line a review was posted for.
	 *
	 * @param mixed $comment_id The review.
	 */
	public function remember( mixed $comment_id ): void {
		$comment = is_numeric( $comment_id ) ? get_comment( (int) $comment_id ) : null;
		if ( ! $comment instanceof WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
			return;
		}
		$item = ReviewLine::requested( (int) $comment->comment_post_ID );
		if ( null === $item ) {
			return;
		}
		$theme = (string) $item->get_meta( PageCheck::SOLD_THEME_META );
		$name  = $item->get_meta( PageCheck::SOLD_THEME_NAME_META );
		update_comment_meta( (int) $comment->comment_ID, self::THEME_META, $theme );
		update_comment_meta( (int) $comment->comment_ID, self::THEME_NAME_META, is_string( $name ) && '' !== $name ? $name : $theme );
		ReviewLine::reviewed( $item, (int) $comment->comment_ID );
	}

	/**
	 * Keeps a page opened with a line out of page caches: its review form
	 * carries the line, which must reach no other visitor.
	 */
	public function private_page(): void {
		$product = is_singular( 'product' ) ? get_queried_object_id() : 0;
		if ( $product <= 0 || null === ReviewLine::requested( $product ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant page-caching plugins read to skip a page.
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}

	/**
	 * Puts a review's theme above its text, in the shop.
	 *
	 * @param mixed $text    The review's text, as HTML.
	 * @param mixed $comment The review.
	 * @return mixed
	 */
	public function label( mixed $text, mixed $comment = null ): mixed {
		if ( ! is_string( $text ) || ! $comment instanceof WP_Comment || is_admin() ) {
			return $text;
		}
		$name = get_comment_meta( (int) $comment->comment_ID, self::THEME_NAME_META, true );
		if ( ! is_string( $name ) || '' === $name ) {
			return $text;
		}
		$label = sprintf( $this->labels->get( Labels::REVIEW_THEME, array( 'comment_id' => (int) $comment->comment_ID ) ), $name );
		return sprintf( '<p class="pixonaut-review-theme">%s</p>', esc_html( $label ) ) . $text;
	}

	/**
	 * Lists the reviews of the page's own theme first, on a page of a theme.
	 *
	 * @param mixed $comments The comments found.
	 * @param mixed $query    The query.
	 * @return mixed
	 */
	public function own_theme_first( mixed $comments, mixed $query = null ): mixed {
		$theme = self::page_theme();
		if ( null === $theme || ! is_array( $comments ) || ! $query instanceof WP_Comment_Query || is_admin() ) {
			return $comments;
		}
		$page = PageRequest::current();
		if ( null === $page || (int) ( $query->query_vars['post_id'] ?? 0 ) !== $page->product_id ) {
			return $comments;
		}
		$own   = array();
		$other = array();
		foreach ( $comments as $comment ) {
			$id = $comment instanceof WP_Comment ? (int) $comment->comment_ID : 0;
			if ( $id > 0 && get_comment_meta( $id, self::THEME_META, true ) === $theme ) {
				$own[] = $comment;
			} else {
				$other[] = $comment;
			}
		}
		// The classic review list and the Product Reviews block both reverse the list while newer comments show first.
		return 'desc' === get_option( 'comment_order' ) ? array_merge( $other, $own ) : array_merge( $own, $other );
	}

	/**
	 * The theme of the page the request shows; null for a layout's page
	 * or any other request.
	 */
	private static function page_theme(): ?string {
		$key    = PageRequest::current()?->page_key;
		$parsed = null === $key ? null : PageKey::parse( $key );
		return null !== $parsed && PageKey::THEME === $parsed['axis'] ? $parsed['value'] : null;
	}
}
