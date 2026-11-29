<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\TermPictures;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Storefront\SwatchLooks;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * A value of a global attribute carries a picture (#4322): the shop tools
 * set it through the attribute terms route's `pixonaut_picture` field, the
 * store keeps a copy in its media library, and the product form draws the
 * attribute's values with their pictures.
 */
final class TermPicturesTest extends WP_UnitTestCase {

	private const MOTIF = 'Motiv';

	private const PICTURE_URL = 'https://cdn.example.test/motifs/rymden.png';

	/** A signed address that names no file. */
	private const SIGNED_URL = 'https://cdn.example.test/v1/assets/up_1/content?sig=abc';

	private const MISSING_URL = 'https://cdn.example.test/motifs/gone.png';

	private const TEXT_URL = 'https://cdn.example.test/motifs/notes.png';

	private const NOT_FOUND = 404;

	/** A one-pixel PNG, what the fake answers the picture's URL with. */
	private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

	private const OK = 200;

	private const BAD_REQUEST = 400;

	private Settings $settings;

	private int $attribute = 0;

	private string $taxonomy = '';

	/** @var array<string, int> Each motif's term id, by slug. */
	private array $terms = array();

	public function set_up(): void {
		parent::set_up();
		$plugin         = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		$this->settings = $plugin->settings();
		$attribute      = wc_create_attribute( array( 'name' => self::MOTIF ) );
		$this->assertIsInt( $attribute );
		$this->attribute = $attribute;
		$this->taxonomy  = wc_attribute_taxonomy_name( self::MOTIF );
		register_taxonomy( $this->taxonomy, array( 'product', 'product_variation' ) );
		$GLOBALS['wc_product_attributes'][ $this->taxonomy ] = current( wp_list_filter( wc_get_attribute_taxonomies(), array( 'attribute_id' => $this->attribute ) ) );
		foreach ( array( 'Rymden', 'Safari' ) as $name ) {
			$term = wp_insert_term( $name, $this->taxonomy );
			$this->assertIsArray( $term );
			$this->terms[ sanitize_title( $name ) ] = (int) $term['term_id'];
		}
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertIsInt( $admin );
		wp_set_current_user( $admin );
		add_filter( 'pre_http_request', array( $this, 'answer_picture' ), 10, 3 );
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer_picture' ) );
		unregister_taxonomy( $this->taxonomy );
		unset( $GLOBALS['wc_product_attributes'][ $this->taxonomy ] );
		delete_transient( 'wc_attribute_taxonomies' );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	/**
	 * Answers the picture's URL with a PNG, written where `download_url()`
	 * streams it; any other request is left alone.
	 *
	 * @param mixed               $pre  What answers the request so far.
	 * @param array<string,mixed> $args The request's arguments.
	 * @param string              $url  The URL requested.
	 * @return mixed
	 */
	public function answer_picture( $pre, $args, $url ) {
		$bodies = array(
			self::PICTURE_URL => (string) base64_decode( self::PNG_BASE64 ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a fixture.
			self::SIGNED_URL  => (string) base64_decode( self::PNG_BASE64 ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a fixture.
			self::TEXT_URL    => 'not a picture',
		);
		if ( self::MISSING_URL === $url ) {
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => self::NOT_FOUND,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		if ( ! isset( $bodies[ $url ] ) ) {
			return $pre;
		}
		$body = $bodies[ $url ];
		if ( is_string( $args['filename'] ?? null ) ) {
			file_put_contents( $args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- download_url()'s temporary file.
		}
		return array(
			'headers'  => array( 'content-type' => 'image/png' ),
			'body'     => $body,
			'response' => array(
				'code'    => self::OK,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => $args['filename'] ?? null,
		);
	}

	/**
	 * Changes the term through the attribute terms route.
	 *
	 * @param string               $slug   The term, by its slug.
	 * @param array<string, mixed> $fields The fields to change.
	 */
	private function update_term( string $slug, array $fields ): \WP_REST_Response {
		$request = new WP_REST_Request( 'PUT', '/wc/v3/products/attributes/' . $this->attribute . '/terms/' . $this->terms[ $slug ] );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $fields ) );
		return rest_do_request( $request );
	}

	public function test_a_picture_given_by_its_address_is_kept_in_the_media_library_and_read_back(): void {
		$response = $this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) );

		$this->assertSame( self::OK, $response->get_status() );
		$picture = $response->get_data()[ TermPictures::FIELD ] ?? null;
		$this->assertIsArray( $picture );
		$this->assertIsInt( $picture['id'] ?? null );
		$this->assertSame( 'attachment', get_post_type( $picture['id'] ) );
		$this->assertSame( TermPictures::url_of( $this->terms['rymden'] ), $picture['src'] ?? null );
		$this->assertStringEndsWith( '.png', (string) $picture['src'] );
	}

	public function test_an_empty_one_takes_the_picture_off(): void {
		$this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) );

		$response = $this->update_term( 'rymden', array( TermPictures::FIELD => new \stdClass() ) );

		$this->assertSame( self::OK, $response->get_status() );
		$this->assertNull( $response->get_data()[ TermPictures::FIELD ] ?? null );
		$this->assertNull( TermPictures::url_of( $this->terms['rymden'] ) );
	}

	public function test_a_picture_without_an_address_is_refused_and_an_empty_one_clears_nothing(): void {
		$this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) );
		$kept = TermPictures::url_of( $this->terms['rymden'] );

		foreach ( array( 'ftp://cdn.example.test/a.png', '' ) as $src ) {
			$response = $this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => $src ) ) );
			$this->assertSame( self::BAD_REQUEST, $response->get_status(), $src );
		}
		$this->assertNotNull( $kept );
		$this->assertSame( $kept, TermPictures::url_of( $this->terms['rymden'] ) );
	}

	public function test_a_picture_that_cannot_be_had_refuses_the_whole_change(): void {
		foreach ( array( self::MISSING_URL, self::TEXT_URL ) as $src ) {
			$response = $this->update_term(
				'rymden',
				array(
					'name'              => 'Rymden 2',
					TermPictures::FIELD => array( 'src' => $src ),
				)
			);
			$this->assertSame( self::BAD_REQUEST, $response->get_status(), $src );
		}
		$this->assertNull( TermPictures::url_of( $this->terms['rymden'] ) );
		$this->assertSame( 'Rymden', get_term( $this->terms['rymden'] )->name ?? null );
	}

	public function test_a_signed_address_is_named_for_its_picture_type(): void {
		$response = $this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::SIGNED_URL ) ) );

		$this->assertSame( self::OK, $response->get_status() );
		$this->assertStringEndsWith( '.png', (string) TermPictures::url_of( $this->terms['rymden'] ) );
	}

	public function test_a_replaced_copy_leaves_the_library_and_a_member_without_uploads_is_refused(): void {
		$first  = $this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) )->get_data()[ TermPictures::FIELD ]['id'] ?? 0;
		$second = $this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) )->get_data()[ TermPictures::FIELD ]['id'] ?? 0;

		$this->assertNotSame( $first, $second );
		$this->assertNull( get_post( $first ) );
		$this->assertSame( 'attachment', get_post_type( $second ) );

		$editor = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$this->assertIsInt( $editor );
		$member = get_userdata( $editor );
		$this->assertInstanceOf( \WP_User::class, $member );
		$member->add_cap( 'upload_files', false );
		wp_set_current_user( $editor );
		$response = $this->update_term( 'safari', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) );
		$this->assertContains( $response->get_status(), array( 401, 403 ) );
		$this->assertNull( TermPictures::url_of( $this->terms['safari'] ) );
	}

	public function test_a_product_draws_the_values_with_their_pictures_without_a_blank(): void {
		$this->update_term( 'rymden', array( TermPictures::FIELD => array( 'src' => self::PICTURE_URL ) ) );

		$looks = SwatchLooks::for_product( $this->calendar(), array(), $this->settings );

		$this->assertSame(
			array(
				'kind' => 'image',
				'url'  => TermPictures::url_of( $this->terms['rymden'] ),
			),
			$looks['attribute_pa_motiv']['looks']['rymden'] ?? null
		);
		$this->assertArrayNotHasKey( 'safari', $looks['attribute_pa_motiv']['looks'] );
	}

	private function calendar(): WC_Product_Variable {
		$motif = new WC_Product_Attribute();
		$motif->set_id( $this->attribute );
		$motif->set_name( $this->taxonomy );
		$motif->set_options( array_values( $this->terms ) );
		$motif->set_variation( true );
		$product = new WC_Product_Variable();
		$product->set_name( 'Familjekalender' );
		$product->set_attributes( array( $motif ) );
		$product->save();
		foreach ( array_keys( $this->terms ) as $slug ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( $this->taxonomy => $slug ) );
			$variation->set_regular_price( '349' );
			$variation->save();
		}
		return new WC_Product_Variable( $product->get_id() );
	}
}
