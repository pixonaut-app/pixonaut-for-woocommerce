<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Catalogue\PictureQueue;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Catalogue\ProductVariants;
use Pixonaut\WooCommerce\Catalogue\SharedPictures;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageLook;
use Pixonaut\WooCommerce\Pages\PagePicture;
use Pixonaut\WooCommerce\Pages\PagePictureFiles;
use Pixonaut\WooCommerce\Pages\PagePictureRoute;
use Pixonaut\WooCommerce\Pages\PagePictures;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Integration\Catalogue\PicturedProducts;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * On a page of a product, each of the product's pictures shows drawn in
 * the page's theme: its gallery, and the picture of the variation a
 * customer picks; the pictures are files of the store's, not attachments.
 */
final class PagePicturesTest extends WP_UnitTestCase {

	use PicturedProducts;

	private const OAK = 'v_oak';

	private const BLACK = 'v_black';

	private const PRICE = '299';

	private const NOT_FOUND = 404;

	private const FOUND = 302;

	private WC_Product $poster;

	private WC_Product $oak;

	private WC_Product $black;

	public function set_up(): void {
		parent::set_up();
		$this->set_up_pictures();
		self::empty_directory();
		$this->poster = $this->framed_poster();
		$this->sell( array( 'hav', 'arktis' ) );
	}

	public function tear_down(): void {
		PageRequest::forget();
		$_GET = array();
		unset( $GLOBALS['wp_rest_server'] );
		self::empty_directory();
		delete_option( PictureQueue::BACKFILL_OPTION );
		$this->tear_down_pictures();
		parent::tear_down();
	}

	public function test_a_pages_gallery_shows_each_picture_drawn_in_the_pages_theme(): void {
		$picture = (int) $this->poster->get_image_id();

		$this->open( 'hav' );
		$sea = wc_get_gallery_image_html( $picture, true );
		$this->open( 'arktis' );
		$arctic = wc_get_gallery_image_html( $picture, true );
		$this->go_to( home_url( '/' ) );
		$own = wc_get_gallery_image_html( $picture, true );

		// The gallery prints it escaped as an attribute.
		$this->assertStringContainsString( str_replace( '&', '&#038;', $this->route( $picture ) ), $sea );
		$this->assertStringContainsString( 'theme=hav', $sea );
		$this->assertStringContainsString( 'theme=arktis', $arctic );
		$this->assertDoesNotMatchRegularExpression( '/srcset="[^"]/', $sea, 'no sizes of the template\'s own look' );
		$this->assertStringNotContainsString( ltrim( PagePictureRoute::ROUTE, '/' ), $own );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $picture ), $own );
	}

	public function test_a_picked_frame_shows_that_frame_in_the_pages_theme(): void {
		$this->open( 'hav' );
		$parent = wc_get_product( $this->poster->get_id() );
		$this->assertInstanceOf( WC_Product_Variable::class, $parent );

		$oak   = $parent->get_available_variation( $this->reload( $this->oak ) );
		$black = $parent->get_available_variation( $this->reload( $this->black ) );

		$this->assertIsArray( $oak );
		$this->assertIsArray( $black );
		$this->assertStringContainsString( $this->route( (int) $this->oak->get_image_id() ), $oak['image']['src'] );
		$this->assertStringContainsString( $this->route( (int) $this->black->get_image_id() ), $black['image']['src'] );
		$this->recorder->requests = array();
		$this->recorder->raw( 200, self::png(), 'image/png' );
		$this->assertSame( 200, $this->load( $oak['image']['full_src'] )->get_status() );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		$this->assertSame( 200, $this->load( $black['image']['full_src'] )->get_status() );
		$drawn = $this->drawn();
		$this->assertCount( 2, $drawn );
		$this->assertStringContainsString( '&variant=' . self::OAK . '&', $drawn[0] );
		$this->assertStringContainsString( '&variant=' . self::BLACK . '&', $drawn[1] );
		foreach ( $drawn as $url ) {
			$this->assertStringContainsString( '/t/mini-tee%402/mockup.png?', $url );
			$this->assertStringContainsString( '&size=' . PagePictures::LARGE_EDGE . '&theme=hav', $url );
		}
	}

	public function test_a_pages_picture_is_kept_as_a_file_and_no_attachment_is_added(): void {
		$picture     = (int) $this->poster->get_image_id();
		$attachments = self::attachments();
		$this->open( 'hav' );
		$address                  = (string) wp_get_attachment_image_url( $picture, 'woocommerce_single' );
		$this->recorder->requests = array();
		$this->recorder->raw( 200, self::png(), 'image/png' );

		$drawn = $this->load( $address );
		$again = $this->load( $address );

		$this->assertSame( 200, $drawn->get_status() );
		$this->assertSame( 'image/webp', $drawn->get_headers()['Content-Type'] );
		$this->assertStringContainsString( 'immutable', $drawn->get_headers()['Cache-Control'] );
		$this->assertSame( 200, $again->get_status() );
		$this->assertCount( 1, $this->recorder->requests, 'drawn once' );
		$this->open( 'hav' );
		$kept = (string) wp_get_attachment_image_url( $picture, 'woocommerce_single' );
		$this->assertStringContainsString( '/' . PagePictureFiles::DIRECTORY . '/' . $picture . '-', $kept );
		$this->assertStringEndsWith( '-' . PagePictures::LARGE_EDGE . '.webp', $kept );
		$this->assertSame( $picture, (int) $this->reload( $this->poster )->get_image_id(), 'the featured image is the attachment' );
		$this->assertSame( $attachments, self::attachments() );
	}

	public function test_a_thumbnail_is_drawn_smaller(): void {
		$this->open( 'hav' );

		$thumbnail = wp_get_attachment_image_src( (int) $this->poster->get_image_id(), 'woocommerce_gallery_thumbnail' );

		$this->assertIsArray( $thumbnail );
		$this->assertStringContainsString( 'edge=' . PagePictures::SMALL_EDGE, $thumbnail[0] );
	}

	public function test_an_address_the_store_did_not_sign_draws_nothing(): void {
		$picture = (int) $this->poster->get_image_id();
		$this->open( 'hav' );
		$address                  = (string) wp_get_attachment_image_url( $picture, 'full' );
		$this->recorder->requests = array();

		$forged  = $this->load( str_replace( 'theme=hav', 'theme=arktis', $address ) );
		$another = (int) ( $picture === (int) $this->oak->get_image_id() ? $this->black : $this->oak )->get_image_id();
		$other   = $this->load( str_replace( 'page-picture%2F' . $picture . '&', 'page-picture%2F' . $another . '&', $address ) );

		$this->assertSame( self::NOT_FOUND, $forged->get_status() );
		$this->assertSame( self::NOT_FOUND, $other->get_status() );
		$this->assertSame( array(), $this->recorder->requests );
	}

	public function test_an_address_printed_before_the_picture_was_drawn_again_draws_nothing(): void {
		$picture = (int) $this->poster->get_image_id();
		$this->open( 'hav' );
		$printed = (string) wp_get_attachment_image_url( $picture, 'full' );
		$drawn   = json_decode( (string) get_post_meta( $picture, PagePictures::DRAWN_FROM_META, true ), true );
		$this->assertIsArray( $drawn );
		update_post_meta( $picture, PagePictures::DRAWN_FROM_META, wp_slash( (string) wp_json_encode( array( 'showcase' => 'set_other' ) + $drawn ) ) );
		$this->recorder->requests = array();

		$stale = $this->load( $printed );

		$this->assertSame( self::FOUND, $stale->get_status() );
		$this->assertSame( 'no-store', $stale->get_headers()['Cache-Control'] );
		$this->assertSame( array(), $this->recorder->requests );
		$this->open( 'hav' );
		$this->assertNotSame( $printed, (string) wp_get_attachment_image_url( $picture, 'full' ) );
	}

	public function test_a_picture_kept_while_its_hold_was_taken_is_not_drawn_again(): void {
		$picture = (int) $this->poster->get_image_id();
		$this->open( 'hav' );
		$address = (string) wp_get_attachment_image_url( $picture, 'full' );
		$kept    = PagePicture::of( $picture, PageLook::of_key( 'theme:hav' ) ?? $this->fail( 'no look' ), (string) $this->plugin->connection_store()->load()?->connection_id );
		$this->assertNotNull( $kept );
		// Another request keeps the picture just before this one takes the hold.
		$keep = static function ( string $query ) use ( $kept ): string {
			static $done = false;
			if ( ! $done && str_contains( $query, 'INSERT IGNORE' ) && str_contains( $query, Schema::PAGE_PICTURE_HOLD_OPTION_PREFIX ) ) {
				$done = true;
				( new PagePictureFiles() )->keep( $kept, PagePictures::LARGE_EDGE, self::png() );
			}
			return $query;
		};
		add_filter( 'query', $keep );
		$this->recorder->requests = array();

		$answer = $this->load( $address );
		remove_filter( 'query', $keep );

		$this->assertSame( 200, $answer->get_status() );
		$this->assertSame( array(), $this->recorder->requests );
		$this->assertFalse( get_option( Schema::PAGE_PICTURE_HOLD_OPTION_PREFIX . $kept->name( PagePictures::LARGE_EDGE ) ), 'the hold is let go' );
	}

	public function test_a_look_pixonaut_refuses_shows_the_picture_in_its_own_look_and_is_not_asked_for_again(): void {
		$picture = (int) $this->poster->get_image_id();
		$this->open( 'hav' );
		$address                  = (string) wp_get_attachment_image_url( $picture, 'full' );
		$this->recorder->requests = array();
		$this->recorder->json( self::NOT_FOUND, array( 'error' => 'theme_not_found' ) );

		$refused = $this->load( $address );
		$again   = $this->load( $address );

		$this->assertSame( self::FOUND, $refused->get_status() );
		$this->assertStringStartsWith( dirname( (string) wp_get_attachment_url( $picture ) ), $refused->get_headers()['Location'] );
		$this->assertSame( 'no-store', $refused->get_headers()['Cache-Control'] );
		$this->assertSame( self::FOUND, $again->get_status() );
		$this->assertCount( 1, $this->recorder->requests );
	}

	public function test_a_picture_pixonaut_could_not_draw_now_is_not_asked_for_again_for_a_minute(): void {
		$this->open( 'hav' );
		$address                  = (string) wp_get_attachment_image_url( (int) $this->poster->get_image_id(), 'full' );
		$this->recorder->requests = array();
		$this->recorder->json( 503, array( 'error' => 'unavailable' ) );

		$failed = $this->load( $address );
		$again  = $this->load( $address );

		$this->assertSame( self::FOUND, $failed->get_status() );
		$this->assertSame( self::FOUND, $again->get_status() );
		$this->assertCount( 1, $this->recorder->requests );
	}

	public function test_the_picture_job_records_what_each_picture_is_drawn_from(): void {
		$picture = (int) $this->oak->get_image_id();
		delete_post_meta( $picture, PagePictures::DRAWN_FROM_META );

		// Drawn again from the same: the picture stays, and its record is written again.
		PictureQueue::schedule( $this->oak->get_id() );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$this->assertSame( $picture, (int) $this->reload( $this->oak )->get_image_id() );
		$drawn = json_decode( (string) get_post_meta( $picture, PagePictures::DRAWN_FROM_META, true ), true );
		$this->assertIsArray( $drawn );
		$this->assertSame( 'mini-tee@2', $drawn['template'] );
		$this->assertSame( DesignFixture::BLANK_ID, $drawn['blank'] );
		$this->assertSame( DesignFixture::PLACEMENT_ID, $drawn['placement'] );
		$this->assertSame( BlankFixture::VIEW_ID, $drawn['view'] );
		$this->assertSame( self::OAK, $drawn['variant'] );
	}

	public function test_the_record_carries_the_showcase_set_a_shared_picture_was_drawn_with(): void {
		$picture = (int) $this->oak->get_image_id();
		// As a picture its family drew with the template's defaults once the set was gone.
		update_post_meta( $picture, SharedPictures::SHOWCASE_META, '' );
		update_post_meta( $picture, PagePictures::DRAWN_FROM_META, wp_slash( (string) wp_json_encode( array( 'showcase' => 'set_gone' ) ) ) );

		PictureQueue::schedule( $this->oak->get_id() );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$drawn = json_decode( (string) get_post_meta( $picture, PagePictures::DRAWN_FROM_META, true ), true );
		$this->assertIsArray( $drawn );
		$this->assertArrayNotHasKey( 'showcase', $drawn );

		update_post_meta( $picture, SharedPictures::SHOWCASE_META, 'set_drawn' );
		PictureQueue::schedule( $this->oak->get_id() );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );

		$drawn = json_decode( (string) get_post_meta( $picture, PagePictures::DRAWN_FROM_META, true ), true );
		$this->assertIsArray( $drawn );
		$this->assertSame( 'set_drawn', $drawn['showcase'] ?? null );
	}

	public function test_a_picture_without_its_record_shows_as_it_is(): void {
		$picture = (int) $this->poster->get_image_id();
		delete_post_meta( $picture, PagePictures::DRAWN_FROM_META );
		$this->open( 'hav' );

		$this->assertStringNotContainsString( ltrim( PagePictureRoute::ROUTE, '/' ), wc_get_gallery_image_html( $picture, true ) );
	}

	public function test_the_store_managers_own_images_show_as_they_are(): void {
		$this->open( 'hav' );

		$this->assertSame( wp_get_attachment_url( $this->own_image ), wp_get_attachment_url( $this->own_image ) );
		$this->assertStringNotContainsString( ltrim( PagePictureRoute::ROUTE, '/' ), wc_get_gallery_image_html( $this->own_image ) );
	}

	public function test_another_products_picture_shows_as_it_is_on_a_page(): void {
		$other = $this->product( self::config() );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );
		$picture = (int) $this->reload( $other )->get_image_id();
		$this->assertNotSame( $this->own_image, $picture );
		$this->open( 'hav' );

		$this->assertStringNotContainsString( ltrim( PagePictureRoute::ROUTE, '/' ), wc_get_gallery_image_html( $picture ) );
	}

	public function test_a_pictures_page_pictures_go_with_it(): void {
		$picture = (int) $this->poster->get_image_id();
		$this->open( 'hav' );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		$this->load( (string) wp_get_attachment_image_url( $picture, 'full' ) );
		$this->assertNotEmpty( self::files() );

		wp_delete_attachment( $picture, true );

		$this->assertSame( array(), self::files() );
	}

	/**
	 * A framed poster in two frames, oak and black, each a variation
	 * selling its own variant of the blank, its pictures drawn.
	 */
	private function framed_poster(): WC_Product {
		$product   = new WC_Product_Variable();
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Ram' );
		$attribute->set_options( array( 'Ek', 'Svart' ) );
		$attribute->set_variation( true );
		$product->set_name( 'Personlig födelsetavla' );
		$product->set_attributes( array( $attribute ) );
		$product->set_status( 'publish' );
		$product->save();
		self::config()->save_to( $product );
		$this->oak   = $this->frame( $product, 'Ek', self::OAK );
		$this->black = $this->frame( $product, 'Svart', self::BLACK );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		ActionSchedulerRunner::run_pending( ProductPictures::ACTION );
		$this->oak   = $this->reload( $this->oak );
		$this->black = $this->reload( $this->black );
		$this->assertNotSame( 0, (int) $this->oak->get_image_id() );
		$this->assertNotSame( (int) $this->oak->get_image_id(), (int) $this->black->get_image_id() );
		return $this->reload( $product );
	}

	private function frame( WC_Product $product, string $frame, string $variant ): WC_Product {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->set_attributes( array( 'ram' => $frame ) );
		$variation->set_regular_price( self::PRICE );
		$variation->save();
		( new ProductVariant( DesignFixture::BLANK_ID, null, $variant, '', null, BlankFixture::VARIANT_VIEWS, ProductVariants::attributes( $variation ) ) )->save_to( $variation );
		return $this->reload( $variation );
	}

	/**
	 * Sells the poster's template's themes as pages.
	 *
	 * @param string[] $themes Theme keys.
	 * @phpstan-param list<string> $themes
	 */
	private function sell( array $themes ): void {
		$looks = array();
		foreach ( $themes as $key ) {
			$looks[ $key ] = array(
				'name'   => ucfirst( $key ),
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		$sides = array(
			'1:front' => array(
				'template' => 'mini-tee@2',
				'themes'   => $themes,
				'layouts'  => array(),
			),
		);
		( new ProductThemes( sides: $sides, themes: $looks, configs: array( $this->poster->get_id() => $themes ) ) )->save_to( $this->poster );
		PageRows::project( $this->poster );
	}

	/**
	 * Opens the poster's page of a theme.
	 *
	 * @param string $theme The theme key.
	 */
	private function open( string $theme ): void {
		$page = PageTable::page( $this->poster->get_id(), PageKey::theme( $theme ) );
		$this->assertNotNull( $page, 'the page of ' . $theme );
		PageRequest::forget();
		$this->go_to( add_query_arg( 'product', $page->slug, home_url( '/' ) ) );
		$this->assertSame( $page->id, PageRequest::current()?->id );
	}

	/**
	 * The store's address of a picture, as a page prints it, up to its query.
	 *
	 * @param int $attachment The picture.
	 */
	private function route( int $attachment ): string {
		return rawurlencode( '/' . Plugin::REST_NAMESPACE . PagePictureRoute::ROUTE . '/' . $attachment ) . '&';
	}

	/**
	 * Loads a picture's address as a browser would, through the REST server.
	 *
	 * @param string $address A picture's address, as a page prints it.
	 */
	private function load( string $address ): WP_REST_Response {
		PageRequest::forget();
		$GLOBALS['wp_rest_server'] = new WP_REST_Server();
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
		$parts = wp_parse_url( html_entity_decode( $address ) );
		parse_str( $parts['query'] ?? '', $query );
		$route = is_string( $query['rest_route'] ?? null ) ? $query['rest_route'] : substr( (string) ( $parts['path'] ?? '' ), strlen( (string) wp_parse_url( rest_url(), PHP_URL_PATH ) ) - 1 );
		unset( $query['rest_route'] );
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $query );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The addresses of the pictures Pixonaut was asked to draw.
	 *
	 * @return list<string>
	 */
	private function drawn(): array {
		return array_column( $this->recorder->requests, 'url' );
	}

	/**
	 * Every attachment's id.
	 *
	 * @return list<int>
	 */
	private static function attachments(): array {
		$ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			)
		);
		return array_values( $ids );
	}

	/**
	 * The page pictures kept.
	 *
	 * @return list<string>
	 */
	private static function files(): array {
		$files = glob( (string) PagePictureFiles::directory() . '/*' );
		return false === $files ? array() : $files;
	}

	private static function empty_directory(): void {
		foreach ( self::files() as $file ) {
			wp_delete_file( $file );
		}
	}
}
