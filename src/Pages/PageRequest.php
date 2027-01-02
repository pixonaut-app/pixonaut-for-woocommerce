<?php
/**
 * A request for a product's page.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Storefront\QueryNames;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product;
use WP_Post;

/**
 * Reads a page's address as the product's page, so WooCommerce renders
 * its ordinary product page, with the page as the request's state
 * (`current()`). WordPress parses a page's slug where a product's goes;
 * the `request` filter finds it in the pages table and puts the product's
 * own slug in its place, leaving every other part of the request (a
 * `%product_cat%`, the options a link chooses) as it came.
 *
 * What the address answers (`answer()`):
 *
 * | The page | Answer |
 * |---|---|
 * | sold | 200 |
 * | not checked yet | 200; it cannot be bought, and search engines leave it out |
 * | retired or excluded | 301 to the product's default page (302 to the product while none shows) |
 * | its look or its product gone | 410 |
 * | an old address of a page | 301 to the page |
 * | the product not public | as the product answers, redirects too: WordPress shows it only to whoever may see it |
 *
 * The product's own address answers 302 to its default page, or 301 to
 * the page its query names (`?pixonaut_page=…`, or the Theme attribute's
 * name, as links to a page were made before pages had addresses); it
 * shows the product itself only while no page of it shows.
 */
final class PageRequest {

	/**
	 * Before WooCommerce's own canonical redirect, at 5.
	 */
	private const REDIRECT_PRIORITY = 1;

	/**
	 * Arguments of `redirect_canonical`.
	 */
	private const CANONICAL_ARGS = 2;

	private const MOVED = 301;

	private const FOUND = 302;

	private const GONE = 410;

	/**
	 * The page the request is for; null for any other request.
	 *
	 * @var PageRow|null
	 */
	private static ?PageRow $current = null;

	/**
	 * The row the request's address found: a page or an old address.
	 *
	 * @var PageRow|null
	 */
	private static ?PageRow $found = null;

	public function register(): void {
		add_filter( 'request', array( $this, 'resolve' ) );
		add_action( 'template_redirect', array( $this, 'redirect' ), self::REDIRECT_PRIORITY );
		add_filter( 'redirect_canonical', array( $this, 'canonical' ), 10, self::CANONICAL_ARGS );
	}

	/**
	 * The page the request shows, or was for; null for any other request.
	 */
	public static function current(): ?PageRow {
		return self::$current;
	}

	/**
	 * Whether the request shows a page of a product, or of a variation's
	 * product, that is not checked yet, and so cannot be bought here.
	 *
	 * @param WC_Product $product A product or variation.
	 */
	public static function unchecked_for( WC_Product $product ): bool {
		return null !== self::$current && PageRow::UNCHECKED === self::$current->state && ProductThemes::product_id( $product ) === self::$current->product_id;
	}

	/**
	 * Forgets the request's page, as a new request starts without one.
	 */
	public static function forget(): void {
		self::$current = null;
		self::$found   = null;
	}

	/**
	 * Reads a page's slug as its product's.
	 *
	 * @param mixed $vars The request's query variables.
	 * @return mixed
	 */
	public function resolve( mixed $vars ): mixed {
		self::forget();
		$slug = is_array( $vars ) && is_string( $vars['product'] ?? null ) ? $vars['product'] : '';
		if ( '' === $slug || is_admin() ) {
			return $vars;
		}
		$row = PageTable::by_slug( $slug );
		if ( null === $row ) {
			return $vars;
		}
		self::$found = $row;
		$page        = $row->is_page() ? $row : PageTable::by_id( $row->target_id );
		$post        = null === $page ? null : get_post( $page->product_id );
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || ( $row->is_page() && PageRow::GONE === $row->state ) ) {
			return array( 'error' => '404' );
		}
		self::$current     = $page;
		$vars['product']   = $post->post_name;
		$vars['post_type'] = 'product';
		$vars['name']      = $post->post_name;
		return $vars;
	}

	/**
	 * The answer the request gets before its page renders: a status and
	 * the address to go to; null for the page itself (200), or for a
	 * request that is no page's.
	 *
	 * @return array{status: int, location: string|null}|null
	 */
	public static function answer(): ?array {
		if ( null !== self::$found ) {
			return self::page_answer( self::$found );
		}
		$post = is_singular( 'product' ) ? get_queried_object() : null;
		if ( ! $post instanceof WP_Post || is_preview() || ! PageUrls::has_pages( $post->ID ) ) {
			return null;
		}
		// The product's own address.
		$named = self::named_in_query( $post->ID );
		if ( null !== $named && $named->shows() ) {
			return self::go( self::MOVED, self::with_query( PageUrls::of_row( $named ) ) );
		}
		$default = PageTable::default_page( $post->ID );
		return null === $default ? null : self::go( self::FOUND, self::with_query( PageUrls::of_row( $default ) ) );
	}

	/**
	 * Answers the request as `answer()` says.
	 */
	public function redirect(): void {
		$answer = self::answer();
		if ( null === $answer ) {
			return;
		}
		if ( null === $answer['location'] ) {
			status_header( $answer['status'] );
			nocache_headers();
			return;
		}
		if ( wp_safe_redirect( $answer['location'], $answer['status'] ) ) {
			exit;
		}
	}

	/**
	 * Keeps WordPress from sending a page's address on to the product's.
	 *
	 * @param mixed $redirect_url  Where WordPress would send the request.
	 * @param mixed $requested_url The address asked for.
	 * @return mixed
	 */
	public function canonical( mixed $redirect_url, mixed $requested_url = null ): mixed {
		unset( $requested_url );
		return null === self::$found ? $redirect_url : false;
	}

	/**
	 * What a page's address, or an old one, answers.
	 *
	 * @param PageRow $row The row the address found.
	 * @return array{status: int, location: string|null}|null
	 */
	private static function page_answer( PageRow $row ): ?array {
		$page = self::$current;
		if ( null === $page ) {
			return self::go( self::GONE, null );
		}
		if ( ! self::readable( $page->product_id ) ) {
			// WordPress answers for a product the visitor may not see, so no redirect gives its page's address away.
			return null;
		}
		if ( ! $row->is_page() ) {
			return self::go( self::MOVED, self::with_query( PageUrls::of_row( $page ) ) );
		}
		if ( PageRow::GONE === $page->state ) {
			return self::go( self::GONE, null );
		}
		if ( $page->shows() ) {
			return null;
		}
		$default = PageTable::default_page( $page->product_id );
		return null === $default ? self::go( self::FOUND, self::with_query( PageUrls::bare( $page->product_id ) ) ) : self::go( self::MOVED, self::with_query( PageUrls::of_row( $default ) ) );
	}

	/**
	 * Whether the visitor may see a product: it is public, or they may read it.
	 *
	 * @param int $product_id The product.
	 */
	private static function readable( int $product_id ): bool {
		return is_post_publicly_viewable( $product_id ) || current_user_can( 'read_post', $product_id );
	}

	/**
	 * The page a product's own address names in its query: by its key, or
	 * by its theme's key under the Theme attribute's name.
	 *
	 * @param int $product_id The product.
	 */
	private static function named_in_query( int $product_id ): ?PageRow {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a link naming a page, which changes nothing.
		foreach ( self::naming_fields() as $name ) {
			$value = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
			$key   = PageUrls::line_page_key( $value );
			$page  = null === $key ? null : PageTable::page( $product_id, $key );
			if ( null !== $page ) {
				return $page;
			}
		}
		// phpcs:enable
		return null;
	}

	/**
	 * The query fields a link names a page by: its key, or its theme's
	 * key under the Theme attribute's names.
	 *
	 * @return list<string>
	 */
	private static function naming_fields(): array {
		$names = array( PageCheck::FIELD, 'attribute_' . ThemeAttribute::TAXONOMY );
		$id    = wc_attribute_taxonomy_id_by_name( ThemeAttribute::TAXONOMY );
		if ( $id > 0 ) {
			$names[] = QueryNames::of( $id );
		}
		return array_values( array_unique( array_filter( $names ) ) );
	}

	/**
	 * An address with the query the request came with, less what named the page.
	 *
	 * @param string|null $url The address.
	 */
	private static function with_query( ?string $url ): ?string {
		if ( null === $url ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the options a link chooses, carried on as they came.
		$query = array_diff_key( wp_unslash( $_GET ), array_flip( array_merge( self::naming_fields(), array( 'product', 'post_type', 'name' ) ) ) );
		$query = array_filter( $query, 'is_string' );
		return array() === $query ? $url : add_query_arg( array_map( 'rawurlencode', $query ), $url );
	}

	/**
	 * @param int         $status   The status.
	 * @param string|null $location Where to; null for none.
	 * @return array{status: int, location: string|null}
	 */
	private static function go( int $status, ?string $location ): array {
		return array(
			'status'   => $status,
			'location' => $location,
		);
	}
}
