<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Cart;

use Pixonaut\WooCommerce\Cart\CartCleanup;
use Pixonaut\WooCommerce\Cart\CartLine;
use Pixonaut\WooCommerce\Cart\CheckoutCheck;
use Pixonaut\WooCommerce\Cart\PictureView;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use Pixonaut\WooCommerce\Conversion\BlankIdsCommand;
use Pixonaut\WooCommerce\Conversion\Place;
use Pixonaut\WooCommerce\Conversion\RewriteRefused;
use Pixonaut\WooCommerce\Conversion\ShopIdList;
use Pixonaut\WooCommerce\Fulfilment\LineState;
use Pixonaut\WooCommerce\Migrations\CheckLinkedProducts;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Proofs\ProofPicture;
use Pixonaut\WooCommerce\Proofs\ProofUrls;
use Pixonaut\WooCommerce\Refs;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WC_Cart_Session;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_Error;

/**
 * A cart a customer filled before the shop moved to the rebuilt blanks.
 *
 * The update empties kept answers and pages. Then the conversion's rewrite
 * moves the product's view, and the variant it sells, to new ids.
 *
 * The line keeps its place in the cart. Its picture shows the moved view
 * on the moved variant. Checkout lets it through, and its order line names
 * the variant by its new id.
 */
final class OpenCartAcrossUpdateTest extends PersonalisedCartTestCase {

	private const MOVED_VIEW = 'view_front_fit';

	private const MOVED_VARIANT = 'v_tee_fit';

	private const CHECKOUT = array(
		'billing_first_name' => 'Alexandra',
		'billing_last_name'  => 'Lind',
		'billing_email'      => 'alexandra@example.org',
		'billing_country'    => 'SE',
		'payment_method'     => '',
	);

	public function set_up(): void {
		parent::set_up();
		as_unschedule_all_actions( CartCleanup::ACTION );
		$this->plugin->settings()->set( Settings::LINE_PICTURE_VIEW, PictureView::FIRST );
		self::config()->with_views( array( BlankFixture::VIEW_ID ), BlankFixture::VIEW_ID )->save_to( $this->product() );
		$this->script_commit();
		$this->assertTrue( $this->post_add_to_cart() );
		WC()->cart->set_session();
		wc_clear_notices();
		$item = (array) reset( WC()->cart->cart_contents );
		$this->assertSame( BlankFixture::VARIANT_REF, CartLine::of( $item )?->variant, 'The line is sold as the variant before the conversion.' );
		$this->recorder->requests = array();

		$this->update();
	}

	public function tear_down(): void {
		as_unschedule_all_actions( CartCleanup::ACTION );
		parent::tear_down();
	}

	public function test_the_line_is_still_in_the_cart(): void {
		$product = $this->product();
		$this->assertSame( array( self::MOVED_VIEW ), ProductConfig::config_for( $product )->views, 'The conversion moved the product\'s view.' );
		$this->assertSame( self::MOVED_VARIANT, ProductVariant::sold_on( $product, ProductConfig::config_for( $product ) )?->ref, 'The conversion moved the variant the product sells.' );

		self::reload_cart();

		$this->assertCount( 1, WC()->cart->get_cart() );
		$this->assertSame( array(), wc_get_notices() );
		$this->assertSame( array(), ActionSchedulerRunner::pending( CartCleanup::ACTION ), 'Its design is kept.' );
	}

	public function test_the_line_shows_its_design_in_the_moved_view_on_the_moved_variant(): void {
		self::reload_cart();
		$cart = WC()->cart->get_cart();
		$key  = (string) array_key_first( $cart );

		$html = (string) apply_filters( 'woocommerce_cart_item_thumbnail', '<img src="product.jpg" />', $cart[ $key ], $key );

		preg_match( '/<img[^>]+src="([^"]+)"/', $html, $src );
		$url = html_entity_decode( $src[1] ?? '' );
		$this->assertStringStartsWith( rest_url( Plugin::REST_NAMESPACE . ProofUrls::ROUTE . '/' . DesignFixture::ID ), rawurldecode( $url ) );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( ProofPicture::on_blank( self::MOVED_VIEW, self::MOVED_VARIANT )->query(), $query['p'] ?? null );
	}

	public function test_checkout_lets_the_line_through(): void {
		self::reload_cart();
		$this->recorder->json( 200, DesignFixture::design( array( 'externalRef' => self::cart_ref() ) ) );
		$errors = new WP_Error();

		// The classic checkout's validation, as it runs before placing the order.
		do_action( 'woocommerce_after_checkout_validation', self::CHECKOUT, $errors );

		$this->assertSame( array(), $errors->get_error_messages( CheckoutCheck::ERROR ) );
		$this->assertCount( 1, $this->recorder->requests, 'Pixonaut was asked whether the design can still be ordered.' );
	}

	public function test_the_order_line_names_the_variant_by_its_new_id(): void {
		self::reload_cart();
		add_action(
			'woocommerce_checkout_order_created',
			function ( WC_Order $order ): void {
				$this->recorder->json(
					200,
					array(
						'designId'    => DesignFixture::ID,
						'externalRef' => Refs::order_item_ref( self::SITE, $order->get_id(), self::personalised_item( $order )->get_id() ),
					)
				);
			},
			1
		);

		$order_id = WC()->checkout()->create_order( self::CHECKOUT );

		$this->assertIsInt( $order_id );
		$order = wc_get_order( $order_id );
		$this->assertInstanceOf( WC_Order::class, $order );
		$line = LineState::of( self::personalised_item( $order ) );
		$this->assertSame( DesignFixture::ID, $line->side_ref( 'front', LineState::SIDE_DESIGN_ID ) );
		$this->assertSame( self::MOVED_VARIANT, $line->variant(), 'Its printshop order names the variant as Pixonaut knows it now.' );
	}

	/**
	 * The update, then the conversion's rewrite of the shop's ids.
	 */
	private function update(): void {
		( new CheckLinkedProducts() )->up();
		$product = (string) $this->product_id;
		$moved   = static fn ( string $where, string $field, string $from, string $to ): array => array(
			'blankId' => DesignFixture::BLANK_ID,
			'on'      => ShopIdList::entry_name( untrailingslashit( home_url() ), $product, null, $where ),
			'field'   => $field,
			'from'    => $from,
			'to'      => $to,
			'why'     => null,
		);
		$file    = (string) wp_tempnam( 'pixonaut-conversion' );
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file.
			$file,
			(string) wp_json_encode(
				array(
					'workspaceId' => self::TENANT,
					'dryRun'      => false,
					'shop'        => array(
						$moved( '_pixonaut_config.views[0]', Place::VIEW_ID, BlankFixture::VIEW_ID, self::MOVED_VIEW ),
						$moved( '_pixonaut_config.initialView', Place::VIEW_ID, BlankFixture::VIEW_ID, self::MOVED_VIEW ),
						$moved( '_pixonaut_variant.views[0]', Place::VIEW_ID, BlankFixture::VIEW_ID, self::MOVED_VIEW ),
						$moved( Place::VARIANT, Place::VARIANT_REF, BlankFixture::VARIANT_REF, self::MOVED_VARIANT ),
					),
				)
			)
		);
		( new BlankIdsCommand(
			fn (): ?StoredConnection => $this->plugin->connection_store()->load(),
			static function (): void {},
			static function ( string $reason ): void {
				throw new RewriteRefused( $reason );
			}
		) )->rewrite( array( $file ), array( 'write' => true ) );
		wp_delete_file( $file );
	}

	private function product(): WC_Product {
		$product = wc_get_product( $this->product_id );
		$this->assertInstanceOf( WC_Product::class, $product );
		return $product;
	}

	private static function personalised_item( WC_Order $order ): WC_Order_Item_Product {
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				return $item;
			}
		}
		self::fail( 'The order has no product line.' );
	}

	/**
	 * Loads the cart from the session, as the customer's next request does.
	 */
	private static function reload_cart(): void {
		WC()->cart->set_cart_contents( array() );
		( new WC_Cart_Session( WC()->cart ) )->get_cart_from_session();
	}
}
