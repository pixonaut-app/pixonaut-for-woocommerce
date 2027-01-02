<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Themes;

use Pixonaut\WooCommerce\Api\Answers\Design;
use Pixonaut\WooCommerce\ApprovalMode;
use Pixonaut\WooCommerce\Cart\CartCleanup;
use Pixonaut\WooCommerce\Cart\CartEditRoute;
use Pixonaut\WooCommerce\Cart\CartLine;
use Pixonaut\WooCommerce\Cart\EditRefused;
use Pixonaut\WooCommerce\Cart\OrderAgain;
use Pixonaut\WooCommerce\Fulfilment\LineDisplay;
use Pixonaut\WooCommerce\Fulfilment\LineState;
use Pixonaut\WooCommerce\Labels;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Refs;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Tests\Integration\Cart\PersonalisedCartTestCase;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use Pixonaut\WooCommerce\Themes\LineNames;
use Pixonaut\WooCommerce\Themes\PageAvailability;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use ReflectionMethod;
use stdClass;
use WC_Cart_Session;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_REST_Request;
use WP_REST_Response;
use WP_Term;

/**
 * A product sold as pages of its themes: an add must bring designs made in
 * the page's theme and a layout the product sells; the cart line and the
 * order item carry the page and read as it, and the order item keeps the
 * theme and layout as sold, which the store is shown; order again copies a
 * design exactly, in a theme retired since too; a cart edit stays in a
 * theme still sold, and a change of theme makes the line again in the new
 * page.
 */
final class PageLineTest extends PersonalisedCartTestCase {

	private const LAYOUT = 'med-bild';

	private const RETIRED_LAYOUT = 'stor';

	private const OTHER_TOKEN = 'eyJhdWQiOiJwcm9vZiIsIm4iOjJ9.c2lnbmF0dXJl';

	private const OTHER_DESIGN_ID = '2d1e0f9a-8b7c-4d6e-9f5a-3b2c1d0e9f8a';

	private const COPY_ID = '0b9e8d7c-6a5f-4e3d-8c2b-1a0f9e8d7c6b';

	/**
	 * Theme names by key, as Pixonaut reads them.
	 */
	private const NAMES = array(
		'arktis' => 'Arktis',
		'hav'    => 'Havet',
		'skog'   => 'Skogen',
	);

	public function set_up(): void {
		parent::set_up();
		ThemeAttribute::ensure();
		ThemeAttribute::term( 'hav', self::NAMES['hav'] );
		$this->record()->save_to( $this->product() );
	}

	public function tear_down(): void {
		unset( $_REQUEST[ PageCheck::FIELD ], $_POST[ PageCheck::FIELD ], $_REQUEST[ OrderAgain::ITEM_KEY ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_designs_made_in_the_pages_theme_join_the_cart_on_the_page_with_their_layout(): void {
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->script_commit( self::look( 'hav' ) );

		$this->assertTrue( $this->post_add_to_cart() );

		$item = $this->only_line();
		$this->assertSame( 'hav', $item[ PageCheck::CART_KEY ] );
		$this->assertSame( self::LAYOUT, $item[ PageCheck::CART_LAYOUT_KEY ] );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function looks_not_of_the_page(): array {
		return array(
			'another theme'              => array( self::look( 'arktis' ) ),
			'the template\'s own look'   => array( self::look( null ) ),
			'a layout retired'           => array( self::look( 'hav', self::RETIRED_LAYOUT ) ),
			'a layout the product lacks' => array( self::look( 'hav', 'liggande' ) ),
		);
	}

	/**
	 * @dataProvider looks_not_of_the_page
	 *
	 * @param array<string, mixed> $look The design's look.
	 */
	public function test_designs_not_in_the_pages_look_are_refused_and_deleted( array $look ): void {
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->script_commit( $look );
		$this->recorder->raw( 204, '', 'application/json' );

		$this->assertFalse( $this->post_add_to_cart() );

		$this->assertSame( array( $this->plugin->labels()->get( Labels::DESIGN_MISMATCH ) ), self::errors() );
		$this->assertSame( array( 'DELETE', '/v1/designs/' . DesignFixture::ID ), array( $this->recorder->requests[2]['method'], (string) wp_parse_url( $this->recorder->requests[2]['url'], PHP_URL_PATH ) ) );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	public function test_an_add_naming_no_page_needs_designs_in_the_default_page(): void {
		$this->script_commit( self::look( 'arktis' ) );

		$this->assertTrue( $this->post_add_to_cart() );

		$this->assertSame( 'arktis', $this->only_line()[ PageCheck::CART_KEY ], 'the first theme sold' );
	}

	public function test_the_product_page_posts_the_page_it_shows(): void {
		global $product, $wp_query;
		$product = $this->product();
		$wp_query->set( PageCheck::FIELD, 'hav' );

		ob_start();
		$this->plugin->page_check()->form_field();
		$field = (string) ob_get_clean();
		$wp_query->set( PageCheck::FIELD, '' );

		$this->assertSame( '<input type="hidden" name="pixonaut_page" value="hav" />', $field );
	}

	public function test_the_cart_names_the_line_as_its_page_and_shows_no_theme_row(): void {
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->script_commit( self::look( 'hav' ) );
		$this->assertTrue( $this->post_add_to_cart() );
		$item  = $this->only_line();
		$names = new LineNames();

		$this->assertSame( '<a href="https://shop.example/tee">Havet – Personalised tee</a>', $names->classic_name( '<a href="https://shop.example/tee">Personalised tee</a>', $item ) );
		$this->assertSame( 'Havet – Personalised tee', $item['data']->get_title(), 'the Store API names a line by its product\'s title' );
		$this->assertSame( 'Personalised tee', $this->product()->get_title(), 'another object of the same product' );
		$this->assertStringNotContainsString( 'Havet', wc_get_formatted_cart_item_data( $item, true ), 'no row names the theme' );
	}

	public function test_the_order_item_is_named_as_its_page_and_keeps_the_theme_and_layout_as_sold(): void {
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->script_commit( self::look( 'hav' ) );
		$this->assertTrue( $this->post_add_to_cart() );
		$term = get_term_by( 'slug', 'hav', ThemeAttribute::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $term );
		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'name' => 'Havsblå' ) );

		$item = $this->order_item();

		$this->assertSame( 'Havsblå – Personalised tee', $item->get_name(), 'the theme as the shop names it' );
		$this->assertSame(
			array( 'hav', 'Havsblå', self::LAYOUT, 'Med bild' ),
			array(
				$item->get_meta( PageCheck::SOLD_THEME_META ),
				$item->get_meta( PageCheck::SOLD_THEME_NAME_META ),
				$item->get_meta( PageCheck::SOLD_LAYOUT_META ),
				$item->get_meta( PageCheck::SOLD_LAYOUT_NAME_META ),
			)
		);
	}

	public function test_the_theme_is_shown_to_the_store_alone_and_its_meta_hidden_from_the_order_screen(): void {
		$item = new WC_Order_Item_Product();
		$item->set_name( 'Havet – Personlig födelsetavla' );
		$item->add_meta_data( PageCheck::SOLD_THEME_META, 'hav' );
		$item->add_meta_data( PageCheck::SOLD_THEME_NAME_META, 'Havet' );
		$item->add_meta_data( PageCheck::SOLD_LAYOUT_META, self::LAYOUT );
		$item->add_meta_data( PageCheck::SOLD_LAYOUT_NAME_META, 'Med bild' );
		$item->save();
		$display = new LineDisplay( $this->plugin->labels(), $this->plugin->settings(), $this->plugin->templates() );
		$shown   = static fn ( array $rows ): array => array_map( static fn ( stdClass $row ): string => $row->display_key . ': ' . $row->display_value, $rows );

		$this->assertSame( array(), $display->add_rows( array(), $item ), 'My Account and the order received page' );

		$display->enter_store_document();
		$this->assertSame(
			array(
				LineDisplay::THEME_ROW  => 'Theme: Havet',
				LineDisplay::LAYOUT_ROW => 'Style: Med bild',
			),
			$shown( $display->add_rows( array(), $item ) ),
			'an order email or a packing slip'
		);
		$display->leave_store_document();

		ob_start();
		$display->admin_rows( $item->get_id(), $item );
		$admin = (string) ob_get_clean();
		$this->assertStringContainsString( 'Havet', $admin );
		$this->assertStringContainsString( 'Med bild', $admin );

		$hidden = $display->hide_meta( array() );
		foreach ( PageCheck::SOLD_META as $key ) {
			$this->assertContains( $key, $hidden );
		}
	}

	public function test_a_store_email_and_a_packing_slip_name_the_theme_and_a_customers_documents_do_not(): void {
		$item = new WC_Order_Item_Product();
		$item->add_meta_data( PageCheck::SOLD_THEME_NAME_META, 'Havet' );
		$display = new LineDisplay( $this->plugin->labels(), $this->plugin->settings(), $this->plugin->templates() );
		$display->register();

		$order = wc_create_order();

		$this->assertArrayHasKey( LineDisplay::THEME_ROW, self::rows_in( $display, $item, 'woocommerce_email_before_order_table', 'woocommerce_email_after_order_table', $order, true ), 'a store email' );
		$this->assertSame( array(), self::rows_in( $display, $item, 'woocommerce_email_before_order_table', 'woocommerce_email_after_order_table', $order, false ), 'a customer email' );
		$this->assertArrayHasKey( LineDisplay::THEME_ROW, self::rows_in( $display, $item, 'wpo_wcpdf_before_html', 'wpo_wcpdf_after_html', 'packing-slip' ), 'a packing slip' );
		$this->assertSame( array(), self::rows_in( $display, $item, 'wpo_wcpdf_before_html', 'wpo_wcpdf_after_html', 'invoice' ), 'an invoice' );
		$this->assertSame( array(), $display->add_rows( array(), $item ) );
	}

	public function test_order_again_copies_a_design_exactly_in_a_theme_retired_since(): void {
		$order = $this->ordered_in( 'skog', self::RETIRED_LAYOUT );
		$this->script_copy(
			self::look( 'skog', self::RETIRED_LAYOUT ) + array(
				// Made before the template's last two versions, with values the product sells no more.
				'templateVersion' => self::PREVIOUS_VERSION - 1,
				'valueSetId'      => 'vs_0a1b2c3d4e5f6a7b8c9d0e1f',
			)
		);

		$cart = $this->order_again( $order );

		$this->assertSame( array(), self::errors() );
		$this->assertCount( 1, $cart );
		$item = array_values( $cart )[0];
		$this->assertSame( 'skog', $item[ PageCheck::CART_KEY ] );
		$this->assertSame( self::RETIRED_LAYOUT, $item[ PageCheck::CART_LAYOUT_KEY ] );
		$this->assertSame( self::COPY_ID, CartLine::of( $item )?->sides[0]->design_id );
	}

	public function test_order_again_refuses_a_copy_in_another_look_than_the_order_item_was_sold_in(): void {
		$order = $this->ordered_in( 'skog', self::RETIRED_LAYOUT );
		$this->script_copy( self::look( 'skog', self::LAYOUT ) );
		$this->recorder->raw( 204, '', 'application/json' );

		$this->assertSame( array(), $this->order_again( $order ) );

		$this->assertContains( $this->plugin->labels()->get( Labels::DESIGN_MISMATCH ), self::errors() );
		$this->assertSame( 1, ActionSchedulerRunner::run_pending( CartCleanup::ACTION ) );
	}

	public function test_only_a_customers_own_order_item_makes_an_exact_copy(): void {
		$order = $this->ordered_in( 'skog', self::RETIRED_LAYOUT );
		$item  = $this->personalised_item( $order );
		$check = $this->plugin->page_check();

		$_REQUEST[ OrderAgain::ITEM_KEY ] = (string) $item->get_id();
		$_REQUEST[ PageCheck::FIELD ]     = 'skog';
		$this->assertFalse( $check->validate( true, $this->product_id ), 'a retired page posted with an order item named in the request' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		unset( $_REQUEST[ PageCheck::FIELD ] );
		$this->assertTrue( $check->validate( true, $this->product_id, 1, 0, array(), array( OrderAgain::ITEM_KEY => $item->get_id() ) ), 'another customer\'s item buys the default page' );
		$made = static fn ( array $look ): array => array(
			array(
				'side'   => 'front',
				'design' => Design::from_answer( DesignFixture::design( $look ) ),
			),
		);
		$this->assertNull( $check->look_mismatch( $this->product(), $made( self::look( 'arktis' ) ) ) );
		$this->assertSame( PageAvailability::DESIGN_DIFFERS, $check->look_mismatch( $this->product(), $made( self::look( 'skog', self::RETIRED_LAYOUT ) ) ), 'no copy of the retired look' );
	}

	public function test_a_side_without_themes_goes_with_the_lines_page_and_its_layout_with_the_other_sides(): void {
		$record = $this->record();
		$sides  = $record->sides + array(
			$this->product_id . ':back' => array(
				'template' => 'plain-back@1',
				'themes'   => array(),
				'layouts'  => array(),
			),
		);
		( new ProductThemes( $record->excluded_themes, $record->excluded_layouts, $sides, $record->themes, $record->layouts, $record->configs ) )->save_to( $this->product() );
		$check = $this->plugin->page_check();
		$made  = static fn ( array $front, array $back ): array => array(
			array(
				'side'   => 'front',
				'design' => Design::from_answer( DesignFixture::design( $front ) ),
			),
			array(
				'side'   => 'back',
				'design' => Design::from_answer( DesignFixture::design( $back ) ),
			),
		);
		$plain = array(
			'layout' => null,
			'theme'  => null,
		);

		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->assertTrue( $check->validate( true, $this->product_id ) );
		$this->assertNull( $check->look_mismatch( $this->product(), $made( self::look( 'hav' ), $plain ) ) );
		$this->assertTrue( $check->validate( true, $this->product_id ) );
		$this->assertSame( PageAvailability::DESIGN_DIFFERS, $check->look_mismatch( $this->product(), $made( self::look( 'hav' ), array( 'theme' => null ) + self::look( 'hav', self::RETIRED_LAYOUT ) ) ), 'two layouts in one line' );
		$this->assertTrue( $check->validate( true, $this->product_id ) );
		$this->assertSame( PageAvailability::DESIGN_DIFFERS, $check->look_mismatch( $this->product(), $made( self::look( 'hav' ), self::look( 'hav' ) ) ), 'a theme on a side without themes' );
		unset( $_REQUEST[ PageCheck::FIELD ] );

		$item = $this->personalised_item( $this->ordered_in( 'skog', self::RETIRED_LAYOUT ) );
		$this->assertTrue( $check->validate( true, $this->product_id, 1, 0, array(), array( OrderAgain::ITEM_KEY => $item->get_id() ) ) );
		$this->assertNull( $check->look_mismatch( $this->product(), $made( self::look( 'skog', self::RETIRED_LAYOUT ), $plain ) ), 'an exact copy in a retired theme, its plain side with it' );
	}

	public function test_a_line_in_a_theme_no_longer_sold_is_not_corrected_in_it(): void {
		$key = $this->line_in( 'hav' );
		$this->retire( 'hav' );

		try {
			$this->plugin->cart_edit()->update( $key, 'front', 'eyJjb3JyZWN0aW9uIjp0cnVlfQ.c2ln', false );
			$this->fail( 'A design in a retired theme was corrected.' );
		} catch ( EditRefused $refused ) {
			$this->assertSame( EditRefused::PAGE_NOT_SOLD, $refused->reason );
			$this->assertSame( Labels::EDIT_PAGE_NOT_SOLD, $refused->label() );
		}
		$this->assertSame( array(), array_slice( $this->recorder->requests, 2 ), 'Pixonaut was not asked' );
	}

	public function test_a_change_of_theme_makes_the_line_again_in_the_new_page(): void {
		$key      = $this->line_in( 'hav' );
		$quantity = 2;
		WC()->cart->set_quantity( $key, $quantity );
		$this->script_commit_of( self::OTHER_DESIGN_ID, self::OTHER_TOKEN, self::look( 'arktis' ) );

		$line = $this->plugin->cart_edit()->remake( $key, 'arktis', array( 'front' => self::OTHER_TOKEN ), false );

		$item = WC()->cart->get_cart()[ $key ];
		$this->assertSame( 'arktis', $item[ PageCheck::CART_KEY ] );
		$this->assertSame( $quantity, $item['quantity'] );
		$this->assertSame( self::OTHER_DESIGN_ID, CartLine::of( $item )?->sides[0]->design_id );
		$this->assertSame( $line->to_array(), $item[ CartLine::KEY ] );
		$this->assertSame( 'Arktis – Personalised tee', $item['data']->get_title(), 'the line reads as its new page' );
		$this->assertSame( 1, count( ActionSchedulerRunner::pending( CartCleanup::ACTION ) ), 'the design it held is deleted' );
	}

	public function test_a_change_of_theme_asks_approval_in_the_products_mode_now(): void {
		$key = $this->line_in( 'hav' );
		$this->plugin->settings()->set( Settings::DEFAULT_APPROVAL_MODE, ApprovalMode::CHECKBOX );

		try {
			$this->plugin->cart_edit()->remake( $key, 'arktis', array( 'front' => self::OTHER_TOKEN ), false );
			$this->fail( 'A line was made again without the approval its product asks now.' );
		} catch ( EditRefused $refused ) {
			$this->assertSame( EditRefused::APPROVAL_REQUIRED, $refused->reason );
		}
		$this->assertSame( array(), array_slice( $this->recorder->requests, 2 ), 'Pixonaut was not asked' );
	}

	public function test_a_change_of_theme_with_the_lines_own_tokens_keeps_its_designs(): void {
		$key    = $this->line_in( 'hav' );
		$before = WC()->cart->get_cart()[ $key ][ CartLine::KEY ];
		$this->script_commit_of( DesignFixture::ID, self::TOKEN, self::look( 'hav' ) );

		try {
			$this->plugin->cart_edit()->remake( $key, 'arktis', array( 'front' => self::TOKEN ), false );
			$this->fail( 'The line\'s own designs made it again.' );
		} catch ( EditRefused $refused ) {
			$this->assertSame( EditRefused::DESIGNS_REFUSED, $refused->reason );
		}

		$this->assertSame( $before, WC()->cart->get_cart()[ $key ][ CartLine::KEY ] );
		$this->assertNotContains( 'DELETE', array_column( $this->recorder->requests, 'method' ) );
		$this->assertSame( array(), ActionSchedulerRunner::pending( CartCleanup::ACTION ) );
	}

	public function test_a_change_of_theme_refused_leaves_the_line_as_it_was(): void {
		$key    = $this->line_in( 'hav' );
		$before = WC()->cart->get_cart()[ $key ];

		try {
			$this->plugin->cart_edit()->remake( $key, 'skog', array( 'front' => self::OTHER_TOKEN ), false );
			$this->fail( 'A line was made again in a retired theme.' );
		} catch ( EditRefused $refused ) {
			$this->assertSame( EditRefused::PAGE_NOT_SOLD, $refused->reason );
		}
		$this->script_commit_of( self::OTHER_DESIGN_ID, self::OTHER_TOKEN, self::look( 'hav' ) );
		$this->recorder->raw( 204, '', 'application/json' );
		try {
			$this->plugin->cart_edit()->remake( $key, 'arktis', array( 'front' => self::OTHER_TOKEN ), false );
			$this->fail( 'Designs of another theme made the line again.' );
		} catch ( EditRefused $refused ) {
			$this->assertSame( EditRefused::DESIGNS_REFUSED, $refused->reason );
			$this->assertSame( Labels::DESIGN_MISMATCH, $refused->label() );
		}

		$this->assertSame( $before[ CartLine::KEY ], WC()->cart->get_cart()[ $key ][ CartLine::KEY ] );
		$this->assertSame( 'hav', WC()->cart->get_cart()[ $key ][ PageCheck::CART_KEY ] );
	}

	public function test_the_page_route_makes_the_line_again_and_answers_a_refusal_with_its_message(): void {
		$key = $this->line_in( 'hav' );
		$this->script_commit_of( self::OTHER_DESIGN_ID, self::OTHER_TOKEN, self::look( 'arktis' ) );
		$post = static function ( string $page ) use ( $key ): WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/' . Plugin::REST_NAMESPACE . CartEditRoute::PAGE_ROUTE );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body(
				(string) wp_json_encode(
					array(
						'key'     => $key,
						'page'    => $page,
						'designs' => array( 'front' => self::OTHER_TOKEN ),
					)
				)
			);
			return rest_do_request( $request );
		};

		$made = $post( 'arktis' );
		$this->assertSame( 200, $made->get_status() );
		$this->assertSame( array( 'redirectUrl' => wc_get_cart_url() ), $made->get_data() );
		$this->assertSame( 'arktis', WC()->cart->get_cart()[ $key ][ PageCheck::CART_KEY ] );

		$refused = $post( 'skog' );
		$this->assertSame( 409, $refused->get_status() );
		$data = (array) $refused->get_data();
		$this->assertSame( EditRefused::PAGE_NOT_SOLD, $data['code'] ?? null );
		$this->assertSame( $this->plugin->labels()->get( Labels::EDIT_PAGE_NOT_SOLD ), $data['message'] ?? null );
	}

	/**
	 * The rows a document shows for an order item, between the hooks that
	 * open and close it.
	 *
	 * @param LineDisplay           $display The display.
	 * @param WC_Order_Item_Product $item    The order item.
	 * @param non-empty-string      $start   The hook opening the document.
	 * @param non-empty-string      $end     The hook closing it.
	 * @param mixed                 ...$args The hooks' arguments.
	 * @return array<mixed>
	 */
	private static function rows_in( LineDisplay $display, WC_Order_Item_Product $item, string $start, string $end, mixed ...$args ): array {
		do_action( $start, ...$args );
		$rows = $display->add_rows( array(), $item );
		do_action( $end, ...$args );
		return $rows;
	}

	/**
	 * The product's record: Havet and Arktis sold, Skogen retired; the
	 * layout Med bild sold, Stor retired.
	 */
	private function record(): ProductThemes {
		$sold    = static fn ( string $name ): array => array(
			'name'   => $name,
			'state'  => ProductThemes::SOLD,
			'reason' => null,
		);
		$retired = static fn ( string $name ): array => array(
			'name'   => $name,
			'state'  => ProductThemes::UNAVAILABLE,
			'reason' => ProductThemes::RETIRED,
		);
		return new ProductThemes(
			sides: array(
				$this->product_id . ':front' => array(
					'template' => DesignFixture::TEMPLATE_BASE_ID . '@' . DesignFixture::LIVE_VERSION,
					'themes'   => array_keys( self::NAMES ),
					'layouts'  => array( self::LAYOUT, self::RETIRED_LAYOUT ),
				),
			),
			themes: array(
				'arktis' => $sold( self::NAMES['arktis'] ),
				'hav'    => $sold( self::NAMES['hav'] ),
				'skog'   => $retired( self::NAMES['skog'] ),
			),
			layouts: array(
				self::LAYOUT         => $sold( 'Med bild' ),
				self::RETIRED_LAYOUT => $retired( 'Stor' ),
			),
			configs: array( $this->product_id => array( 'arktis', 'hav' ) ),
		);
	}

	/**
	 * Retires a theme the product sold.
	 *
	 * @param string $key The theme key.
	 */
	private function retire( string $key ): void {
		$record         = $this->record();
		$themes         = $record->themes;
		$themes[ $key ] = array(
			'name'   => self::NAMES[ $key ],
			'state'  => ProductThemes::UNAVAILABLE,
			'reason' => ProductThemes::RETIRED,
		);
		( new ProductThemes( $record->excluded_themes, $record->excluded_layouts, $record->sides, $themes, $record->layouts, array( $this->product_id => array_values( array_diff( $record->configs[ $this->product_id ], array( $key ) ) ) ) ) )->save_to( $this->product() );
	}

	/**
	 * The fields of a design answer naming its look.
	 *
	 * @param string|null $theme  The theme key; null for the template's own look.
	 * @param string      $layout The layout's handle.
	 * @return array<string, mixed>
	 */
	private static function look( ?string $theme, string $layout = self::LAYOUT ): array {
		return array(
			'layout' => array(
				'id'     => 'lay_' . $layout,
				'handle' => $layout,
				'name'   => self::LAYOUT === $layout ? 'Med bild' : 'Stor',
			),
			'theme'  => null === $theme ? null : array(
				'id'     => 'thm_' . $theme,
				'key'    => $theme,
				'handle' => $theme,
				'name'   => self::NAMES[ $theme ],
			),
		);
	}

	/**
	 * A line added in a page, its key.
	 *
	 * @param string $page The page's theme key.
	 */
	private function line_in( string $page ): string {
		$_REQUEST[ PageCheck::FIELD ] = $page;
		$this->script_commit( self::look( $page ) );
		$this->assertTrue( $this->post_add_to_cart() );
		unset( $_REQUEST[ PageCheck::FIELD ] );
		return (string) array_key_first( WC()->cart->get_cart() );
	}

	/**
	 * Scripts Pixonaut's commit of a proof token as a design, and its read.
	 *
	 * @param string               $design_id The design made.
	 * @param string               $token     The proof token.
	 * @param array<string, mixed> $design    Fields of its read.
	 */
	private function script_commit_of( string $design_id, string $token, array $design ): void {
		$this->recorder
			->json(
				201,
				array(
					'designId'      => $design_id,
					'printFloorDpi' => 150,
					'lowResolution' => array(),
				)
			)
			->json(
				200,
				DesignFixture::design(
					$design + array(
						'id'          => $design_id,
						'externalRef' => self::cart_ref( $token ),
					)
				)
			);
	}

	/**
	 * Scripts Pixonaut copying the order item's design, its read and its new reference.
	 *
	 * @param array<string, mixed> $copy Fields of the copy's read.
	 */
	private function script_copy( array $copy ): void {
		$this->recorder
			->json( 201, array( 'designId' => self::COPY_ID ) )
			->json(
				200,
				DesignFixture::design(
					$copy + array(
						'id'             => self::COPY_ID,
						'duplicatedFrom' => DesignFixture::ID,
					)
				)
			)
			->json(
				200,
				array(
					'designId'    => self::COPY_ID,
					'externalRef' => Refs::cart_ref( self::SITE, Refs::line_key( array( 'front' => self::COPY_ID ), (string) WC()->session->get_customer_id() ) ),
				)
			);
	}

	/**
	 * A completed order of the signed-in customer whose line was sold in a
	 * page, with the look given.
	 *
	 * @param string $theme  The theme key it was sold in.
	 * @param string $layout The layout handle it was sold in.
	 */
	private function ordered_in( string $theme, string $layout ): WC_Order {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->script_commit( self::look( 'hav' ) );
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		$this->assertTrue( $this->post_add_to_cart() );
		unset( $_REQUEST[ PageCheck::FIELD ] );
		add_action(
			'woocommerce_checkout_order_created',
			function ( WC_Order $order ): void {
				$this->recorder->json(
					200,
					array(
						'designId'    => DesignFixture::ID,
						'externalRef' => Refs::order_item_ref( self::SITE, $order->get_id(), $this->personalised_item( $order )->get_id() ),
					)
				);
			},
			1
		);
		$order_id = WC()->checkout()->create_order(
			array(
				'payment_method'     => 'cod',
				'billing_first_name' => 'Alexandra',
				'billing_last_name'  => 'Lind',
				'billing_email'      => 'alexandra@example.org',
				'billing_country'    => 'SE',
			)
		);
		$this->assertIsInt( $order_id );
		$order = wc_get_order( $order_id );
		$this->assertInstanceOf( WC_Order::class, $order );
		$order->set_customer_id( get_current_user_id() );
		$order->set_status( 'completed' );
		$item = $this->personalised_item( $order );
		// Sold in the look given: a theme and layout since retired, say.
		$item->update_meta_data( PageCheck::SOLD_THEME_META, $theme );
		$item->update_meta_data( PageCheck::SOLD_LAYOUT_META, $layout );
		$item->save();
		$order->save();
		WC()->cart->empty_cart();
		wc_clear_notices();
		$this->recorder->requests = array();
		return $order;
	}

	private function personalised_item( WC_Order $order ): WC_Order_Item_Product {
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && LineState::is_tracked( $item ) ) {
				return $item;
			}
		}
		$this->fail( 'The order has no personalised line.' );
	}

	/**
	 * Runs WooCommerce's "Order again" on an order.
	 *
	 * @param WC_Order $order The order.
	 * @return array<string, array<string, mixed>> The cart it rebuilds.
	 */
	private function order_again( WC_Order $order ): array {
		$session  = new WC_Cart_Session( WC()->cart );
		$populate = new ReflectionMethod( $session, 'populate_cart_from_order' );
		$populate->setAccessible( true );
		$cart = $populate->invoke( $session, $order->get_id(), array() );
		$this->assertIsArray( $cart );
		return $cart;
	}

	/**
	 * The order item the cart's only line makes at checkout.
	 */
	private function order_item(): WC_Order_Item_Product {
		$item   = new WC_Order_Item_Product();
		$values = $this->only_line();
		$item->set_name( $values['data']->get_name() );
		$this->plugin->page_check()->order_line( $item, (string) array_key_first( WC()->cart->get_cart() ), $values );
		return $item;
	}

	/**
	 * @return array<string, mixed> The cart's only line.
	 */
	private function only_line(): array {
		$cart = WC()->cart->get_cart();
		$this->assertCount( 1, $cart );
		return array_values( $cart )[0];
	}

	private function product(): WC_Product {
		$product = wc_get_product( $this->product_id );
		$this->assertInstanceOf( WC_Product::class, $product );
		return $product;
	}
}
