<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Cart;

use Pixonaut\WooCommerce\Cart\CartCleanup;
use Pixonaut\WooCommerce\Catalogue\PictureView;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use Pixonaut\WooCommerce\Conversion\BlankIdsCommand;
use Pixonaut\WooCommerce\Conversion\RewriteRefused;
use Pixonaut\WooCommerce\Conversion\ShopIdList;
use Pixonaut\WooCommerce\Fulfilment\LineState;
use Pixonaut\WooCommerce\Migrations\CheckLinkedProducts;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Proofs\ProofUrls;
use Pixonaut\WooCommerce\Refs;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WC_Cart_Session;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * A cart a customer filled before the shop moved to the rebuilt blanks:
 * the update empties kept answers and pages, and the conversion moves the
 * product's views to new ids. The line keeps its place in the cart, its
 * picture and its way to an order, since it names the designs and the
 * variant it was sold as, which the conversion keeps.
 */
final class OpenCartAcrossUpdateTest extends PersonalisedCartTestCase {

	private const VIEW = 'view-front';

	private const MOVED_VIEW = 'view-front-fit';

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
		$product = $this->product();
		self::config()->with_views( array( self::VIEW ), self::VIEW )->save_to( $product );
		PictureView::save(
			$product,
			array(
				'kind' => PictureView::MOCKUP,
				'view' => self::VIEW,
			)
		);
		$this->script_commit();
		$this->assertTrue( $this->post_add_to_cart() );
		WC()->cart->set_session();
		wc_clear_notices();
		$this->recorder->requests = array();

		$this->update();
	}

	public function tear_down(): void {
		as_unschedule_all_actions( CartCleanup::ACTION );
		parent::tear_down();
	}

	public function test_the_line_is_still_in_the_cart(): void {
		$this->assertSame( array( self::MOVED_VIEW ), ProductConfig::config_for( $this->product() )->views, 'The conversion moved the product\'s view.' );

		self::reload_cart();

		$this->assertCount( 1, WC()->cart->get_cart() );
		$this->assertSame( array(), wc_get_notices() );
		$this->assertSame( array(), ActionSchedulerRunner::pending( CartCleanup::ACTION ), 'Its design is kept.' );
	}

	public function test_the_line_shows_its_design(): void {
		self::reload_cart();
		$cart = WC()->cart->get_cart();
		$key  = (string) array_key_first( $cart );

		$html = (string) apply_filters( 'woocommerce_cart_item_thumbnail', '<img src="product.jpg" />', $cart[ $key ], $key );

		preg_match( '/<img[^>]+src="([^"]+)"/', $html, $src );
		$this->assertStringStartsWith( rest_url( Plugin::REST_NAMESPACE . ProofUrls::ROUTE . '/' . DesignFixture::ID ), rawurldecode( html_entity_decode( $src[1] ?? '' ) ) );
	}

	public function test_the_line_is_ordered_with_its_designs_and_variant(): void {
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
		$state = LineState::of( self::personalised_item( $order ) );
		$this->assertSame( LineState::COMMITTED, $state->state() );
		$this->assertSame( DesignFixture::ID, $state->side_ref( 'front', LineState::SIDE_DESIGN_ID ) );
		$this->assertSame( BlankFixture::VARIANT_REF, $state->ref( LineState::REF_VARIANT ) );
	}

	/**
	 * The update, then the conversion's rewrite of the shop's ids.
	 */
	private function update(): void {
		( new CheckLinkedProducts() )->up();
		$product = (string) $this->product_id;
		$moved   = static fn ( string $where ): array => array(
			'blankId' => DesignFixture::BLANK_ID,
			'on'      => ShopIdList::entry_name( untrailingslashit( home_url() ), $product, null, $where ),
			'field'   => 'viewId',
			'from'    => self::VIEW,
			'to'      => self::MOVED_VIEW,
			'why'     => null,
		);
		$file    = (string) wp_tempnam( 'pixonaut-conversion' );
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file.
			$file,
			(string) wp_json_encode(
				array(
					'workspaceId' => self::TENANT,
					'dryRun'      => false,
					'shop'        => array( $moved( '_pixonaut_config.views[0]' ), $moved( '_pixonaut_config.initialView' ), $moved( '_pixonaut_picture_view' ) ),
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
		wp_cache_flush();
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
