<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Themes;

use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Migrations\ProjectProductThemes;
use Pixonaut\WooCommerce\Tests\Integration\Cart\PersonalisedCartTestCase;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use Pixonaut\WooCommerce\Tests\Support\OpenApiAssert;
use Pixonaut\WooCommerce\Tests\Support\RecordingLogger;
use Pixonaut\WooCommerce\Tests\Support\VerdictAnswers;
use Pixonaut\WooCommerce\Api\Catalogue;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\PageAvailability;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\Projection;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use Pixonaut\WooCommerce\Themes\UsageReport;
use Pixonaut\WooCommerce\Admin\ProductThemesField;
use WC_Order_Item_Product;
use WC_Product_Simple;
use WP_REST_Request;
use WC_Product;

/**
 * A product sells the themes its templates have, ready on every printed
 * side, as pages listed under its Theme attribute; it moves to a newer
 * template version only when that version keeps every theme it sells; a
 * page that is not sold is refused on every path into the cart; and
 * Pixonaut is told what each product sells.
 */
final class ProductThemesTest extends PersonalisedCartTestCase {

	private const NEW_VERSION = DesignFixture::LIVE_VERSION + 1;

	private const LAYOUT = 'portrait';

	private const OTHER_LAYOUT = 'landscape';

	/**
	 * Layout names by handle, as Pixonaut reads them.
	 */
	private const LAYOUT_NAMES = array(
		self::LAYOUT       => 'Stående',
		self::OTHER_LAYOUT => 'Liggande',
	);

	/**
	 * Theme names by key, as Pixonaut reads them.
	 */
	private const NAMES = array(
		'hav'    => 'Havet',
		'arktis' => 'Arktis',
		'skog'   => 'Skogen',
		'natt'   => 'Natten',
	);

	private const RETIRED = 'retired';

	private const DRAFT = 'draft';

	private const READY = 'ready';

	public function set_up(): void {
		parent::set_up();
		as_unschedule_all_actions( ProductRecheck::QUEUE_ACTION );
		delete_option( ProductRecheck::BACKFILL_OPTION );
	}

	public function tear_down(): void {
		delete_option( UsageReport::PENDING_OPTION );
		unset( $_REQUEST[ PageCheck::FIELD ] );
		parent::tear_down();
	}

	public function test_a_product_sells_the_themes_ready_on_its_template_and_lists_them_under_its_theme_attribute(): void {
		$record = $this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
				'skog'   => self::RETIRED,
				'natt'   => self::DRAFT,
			)
		);

		$this->assertSame(
			array(
				'arktis' => 'Arktis',
				'hav'    => 'Havet',
			),
			$record->sold_themes(),
			'sold in the order their names read'
		);
		$this->assertSame( ProductThemes::RETIRED, $record->themes['skog']['reason'] );
		$this->assertSame( ProductThemes::NOT_READY, $record->themes['natt']['reason'] );
		$this->assertSame( array( 'arktis', 'hav' ), $this->theme_slugs() );
		$this->assertSame( 'arktis', $record->default_theme() );
		$this->assertSame( array( $this->product_id ), UsageReport::pending() );
		$this->assertSame(
			array(
				PageKey::theme( 'arktis' ) => PageRow::SOLD,
				PageKey::theme( 'hav' )    => PageRow::SOLD,
				PageKey::theme( 'natt' )   => PageRow::UNCHECKED,
				PageKey::theme( 'skog' )   => PageRow::RETIRED,
			),
			array_column( array_map( static fn ( PageRow $page ): array => array( (string) $page->page_key, $page->state ), PageTable::pages_of( $this->product_id ) ), 1, 0 ),
			'each theme has a page, in the order their names read'
		);
	}

	public function test_working_the_themes_out_again_changes_nothing_when_nothing_changed(): void {
		$this->project( array( 'hav' => self::READY ) );
		$modified = $this->product()->get_date_modified();

		$this->project( array( 'hav' => self::READY ) );

		$this->assertEquals( $modified, $this->product()->get_date_modified(), 'the product is not saved again' );
	}

	public function test_an_excluded_theme_leaves_the_attribute_and_the_report_names_it(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->plugin->product_themes_field()->exclude( $this->product(), array( 'arktis' ), array() );
		$record = $this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);

		$this->assertSame( ProductThemes::EXCLUDED, $record->themes['arktis']['state'] );
		$this->assertSame( array( 'hav' ), $this->theme_slugs() );
		$report = UsageReport::product( $this->product_id );
		$this->assertSame(
			array(
				'sold'     => array( 'hav' ),
				'excluded' => array( 'arktis' ),
			),
			$report['themes']
		);
	}

	public function test_a_theme_the_merchant_renamed_keeps_its_name_and_one_renamed_in_pixonaut_follows(): void {
		$this->project( array( 'hav' => self::READY ) );
		$term = get_term_by( 'slug', 'hav', ThemeAttribute::TAXONOMY );
		$this->assertInstanceOf( \WP_Term::class, $term );
		$this->assertSame( 'Havet', $term->name );

		$this->assertSame( 'Havet blå', ThemeAttribute::term( 'hav', 'Havet blå' )?->name, 'renamed in Pixonaut' );
		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'name' => 'Vid havet' ) );

		$kept = ThemeAttribute::term( 'hav', 'Havet igen' );
		$this->assertInstanceOf( \WP_Term::class, $kept );
		$this->assertSame( array( 'Vid havet', 'hav' ), array( $kept->name, $kept->slug ), 'the merchant’s name stays' );
	}

	public function test_the_report_tells_pixonaut_the_version_each_side_sells_and_the_looks(): void {
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::RETIRED,
			)
		);
		$this->recorder->empty_body( 204 );

		$this->plugin->usage_report()->send();

		$request = end( $this->recorder->requests );
		$this->assertIsArray( $request );
		$this->assertSame( 'PUT', $request['method'] );
		$this->assertStringEndsWith( '/v1/connect/template-usage', $request['url'] );
		$this->assertSame(
			array(
				'products' => array(
					array(
						'storeProductId' => (string) $this->product_id,
						'name'           => 'Personalised tee',
						'sides'          => array(
							array(
								'side'       => 'front',
								'templateId' => DesignFixture::TEMPLATE_BASE_ID . '@' . DesignFixture::LIVE_VERSION,
							),
						),
						'layouts'        => array(
							'sold'     => array( self::LAYOUT ),
							'excluded' => array(),
						),
						'themes'         => array(
							'sold'     => array( 'hav' ),
							'excluded' => array(),
						),
					),
				),
			),
			json_decode( (string) $request['body'], true )
		);
		$this->assertSame( array(), UsageReport::pending() );
	}

	public function test_a_product_naming_a_version_pixonaut_does_not_know_is_left_out_of_the_report(): void {
		$this->project( array( 'hav' => self::READY ) );
		$this->recorder->json(
			422,
			array(
				'error'      => 'template_not_found',
				'message'    => 'No such template version.',
				'templateId' => DesignFixture::TEMPLATE_BASE_ID . '@' . DesignFixture::LIVE_VERSION,
			)
		);

		$this->plugin->usage_report()->send();

		$this->assertCount( 1, array_filter( $this->recorder->requests, static fn ( array $request ): bool => str_ends_with( $request['url'], '/v1/connect/template-usage' ) ) );
		$this->assertSame( array(), UsageReport::pending(), 'not sent again and again' );
	}

	public function test_a_trashed_product_is_reported_as_selling_nothing(): void {
		$this->project( array( 'hav' => self::READY ) );
		delete_option( UsageReport::PENDING_OPTION );

		wp_trash_post( $this->product_id );

		$this->assertSame( array( $this->product_id ), UsageReport::pending() );
		$this->assertSame( array(), UsageReport::product( $this->product_id )['sides'] );
	}

	public function test_a_newer_version_without_a_theme_the_product_sells_keeps_it_on_the_version_it_sold(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->script_recheck( array( 'arktis' => self::READY ) );

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );

		$this->assertSame( DesignFixture::LIVE_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version );
		$held = ProductThemes::of( $this->product() )->held;
		$this->assertIsArray( $held );
		$this->assertSame( array( 'hav' ), array_column( $held['missing'], 'key' ) );
		$this->assertStringContainsString( 'no theme Havet', ProductThemesField::held_text( $held ) );
	}

	public function test_excluding_the_missing_theme_lets_the_product_move_on(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->script_recheck( array( 'arktis' => self::READY ) );
		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );
		$this->plugin->product_themes_field()->exclude( $this->product(), array( 'hav' ), array() );
		$this->script_recheck( array( 'arktis' => self::READY ) );

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );

		$this->assertSame( self::NEW_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version );
		$this->assertNull( ProductThemes::of( $this->product() )->held );
	}

	public function test_a_newer_version_that_retires_a_theme_is_taken_and_stops_selling_it(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->script_recheck(
			array(
				'hav'    => self::RETIRED,
				'arktis' => self::READY,
			)
		);

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );
		$record = $this->project(
			array(
				'hav'    => self::RETIRED,
				'arktis' => self::READY,
			)
		);

		$this->assertSame( self::NEW_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version );
		$this->assertSame( ProductThemes::RETIRED, $record->themes['hav']['reason'] );
		$this->assertSame( array( 'arktis' ), $this->theme_slugs() );
	}

	public function test_a_newer_version_with_a_new_theme_is_taken_and_sells_it(): void {
		$this->project( array( 'hav' => self::READY ) );
		$this->script_recheck(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );
		$record = $this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);

		$this->assertSame( self::NEW_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version );
		$this->assertNull( $record->held );
		$this->assertSame( array( 'arktis', 'hav' ), $this->theme_slugs() );
	}

	public function test_a_newer_version_without_a_layout_the_product_sells_keeps_it_on_the_version_it_sold(): void {
		$both = array(
			self::LAYOUT       => self::READY,
			self::OTHER_LAYOUT => self::READY,
		);
		$this->project( array( 'hav' => self::READY ), $both );
		$this->script_recheck( array( 'hav' => self::READY ) );

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );

		$this->assertSame( DesignFixture::LIVE_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version );
		$held = ProductThemes::of( $this->product() )->held;
		$this->assertIsArray( $held );
		$this->assertSame(
			array(
				array(
					'kind' => ProductThemes::LAYOUT,
					'key'  => self::OTHER_LAYOUT,
					'name' => 'Liggande',
				),
			),
			$held['missing']
		);
		$this->assertStringContainsString( 'no layout Liggande', ProductThemesField::held_text( $held ) );
	}

	public function test_the_theme_page_lists_every_product_sold_in_the_theme(): void {
		$mug = new WC_Product_Simple();
		$mug->set_name( 'Mug' );
		$mug->set_regular_price( '12' );
		$mug->set_status( 'publish' );
		$mug->save();
		self::config()->save_to( $mug );
		$poster = $this->product();
		$poster->set_status( 'publish' );
		$poster->save();
		$this->project( array( 'hav' => self::READY ) );
		$this->project( array( 'hav' => self::READY ), array( self::LAYOUT => self::READY ), $mug );

		$this->go_to( add_query_arg( ThemeAttribute::TAXONOMY, 'hav', home_url( '/' ) ) );

		$this->assertTrue( is_tax( ThemeAttribute::TAXONOMY, 'hav' ) );
		$listed = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		sort( $listed );
		$this->assertSame( array( $this->product_id, $mug->get_id() ), $listed );
	}

	public function test_a_store_api_add_of_a_page_not_sold_is_refused(): void {
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::RETIRED,
			)
		);
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_param( PageCheck::FIELD, 'skog' );

		apply_filters(
			'woocommerce_store_api_add_to_cart_data',
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			),
			$request
		);

		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, $this->product_id, 1 ) );
	}

	public function test_a_page_is_bought_only_while_it_is_sold(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
				'skog'   => self::RETIRED,
			)
		);
		$this->plugin->product_themes_field()->exclude( $this->product(), array( 'arktis' ), array() );
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
				'skog'   => self::RETIRED,
			)
		);
		$product = $this->product();

		$default = PageAvailability::of( $product, null );
		$this->assertSame( array( PageAvailability::SOLD, 'hav' ), array( $default->state, $default->page ), 'a link naming no page buys the default one' );
		$this->assertSame( PageAvailability::PAGE_EXCLUDED, PageAvailability::of( $product, 'arktis' )->reason );
		$this->assertSame( PageAvailability::PAGE_RETIRED, PageAvailability::of( $product, 'skog' )->reason );
		$this->assertSame( PageAvailability::PAGE_NOT_FOUND, PageAvailability::of( $product, 'sol' )->reason );
		$this->assertSame( PageAvailability::REORDER_ONLY, PageAvailability::of( $product, 'skog', null, array( 'theme' => 'skog' ) )->state, 'a design made in a retired theme is reordered' );
		$this->assertSame( PageAvailability::DESIGN_DIFFERS, PageAvailability::of( $product, 'hav', null, array( 'theme' => 'skog' ) )->reason );
	}

	public function test_an_add_to_cart_of_a_page_not_sold_is_refused_with_a_notice(): void {
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::RETIRED,
			)
		);
		$_REQUEST[ PageCheck::FIELD ] = 'skog';

		$this->assertFalse( apply_filters( 'woocommerce_add_to_cart_validation', true, $this->product_id, 1 ) );

		$this->assertSame( array( 'Personalised tee is not sold in this theme. Choose another theme.' ), self::errors() );
	}

	public function test_an_add_to_cart_naming_no_page_buys_the_default_page(): void {
		$this->project( array( 'hav' => self::READY ) );

		$this->assertTrue( ( new PageCheck() )->validate( true, $this->product_id ) );
	}

	public function test_pages_the_database_refuses_are_logged_and_projected_again_later(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->plugin->product_themes_field()->exclude( $this->product(), array( 'arktis' ), array() );
		as_unschedule_all_actions( Projection::ACTION );
		$this->plugin->catalogue_cache()->flush();
		$this->script_looks(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$table  = PageTable::table();
		$broken = static fn ( string $query ): string => str_starts_with( $query, "UPDATE `{$table}`" ) ? 'UPDATE pixonaut_no_such_table SET state = 1' : $query;
		$logger = new RecordingLogger();
		add_filter( 'query', $broken );

		( new Projection( $this->plugin->catalogue(), $this->plugin->usage_report(), $logger ) )->run( $this->product_id, 1 );
		remove_filter( 'query', $broken );

		$this->assertSame( PageRow::SOLD, PageTable::page( $this->product_id, PageKey::theme( 'arktis' ) )?->state, 'the page stays as it was' );
		$this->assertSame( array( 'warning' ), array_column( $logger->entries, 'level' ) );
		$this->assertStringContainsString( 'theme:arktis', $logger->entries[0]['message'] );
		$this->assertSame( array( 'product' => $this->product_id ), $logger->entries[0]['context'] );
		$this->assertNotFalse(
			as_next_scheduled_action(
				Projection::ACTION,
				array(
					'product_id' => $this->product_id,
					'attempt'    => 2,
				),
				Projection::GROUP
			),
			'the product is projected again later'
		);
	}

	public function test_a_newer_version_whose_looks_cannot_be_read_is_not_taken(): void {
		$this->project(
			array(
				'hav'    => self::READY,
				'arktis' => self::READY,
			)
		);
		$this->script_recheck( array(), array(), false );

		$this->plugin->product_recheck()->recheck( array( $this->product_id ) );

		$this->assertSame( DesignFixture::LIVE_VERSION, ProductConfig::stored_on( $this->product() )->sides[0]->template_version, 'checked again once its looks are read' );
	}

	public function test_a_store_api_page_is_asked_of_its_own_add_only(): void {
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::RETIRED,
			)
		);
		$check   = new PageCheck();
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_param( PageCheck::FIELD, 'skog' );
		$check->store_api_page(
			array(
				'id'       => $this->product_id,
				'quantity' => 1,
			),
			$request
		);
		$this->assertFalse( $check->validate( true, $this->product_id ) );
		wc_clear_notices();

		$this->assertTrue( $check->validate( true, $this->product_id ), 'the next add names no page' );
	}

	public function test_order_again_reorders_the_page_an_order_bought_once_it_is_retired(): void {
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::READY,
			)
		);
		$check                        = new PageCheck();
		$_REQUEST[ PageCheck::FIELD ] = 'skog';
		$this->assertTrue( $check->validate( true, $this->product_id ) );
		$line = $check->cart_item_data( array(), $this->product_id );
		$this->assertSame( array( PageCheck::CART_KEY => 'skog' ), $line );
		$order = wc_create_order();
		$this->assertInstanceOf( \WC_Order::class, $order );
		$item = new WC_Order_Item_Product();
		$item->set_product( $this->product() );
		$check->order_line( $item, 'line', $line + array( 'data' => $this->product() ) );
		$order->add_item( $item );
		$order->save();
		unset( $_REQUEST[ PageCheck::FIELD ] );
		$this->project(
			array(
				'hav'  => self::READY,
				'skog' => self::RETIRED,
			)
		);

		// Order again of a design copied exactly in it: `PageLineTest`.
		$this->assertSame( 'skog', $item->get_meta( PageCheck::SOLD_THEME_META ) );
		$this->assertSame( array( PageCheck::CART_KEY => 'skog' ), $check->order_again_data( array(), $item ) );
	}

	public function test_a_theme_attribute_the_shop_uses_for_variations_is_left_as_it_is(): void {
		ThemeAttribute::ensure();
		$term = wp_insert_term( 'Röd', ThemeAttribute::TAXONOMY, array( 'slug' => 'rod' ) );
		$this->assertIsArray( $term );
		$own = new \WC_Product_Attribute();
		$own->set_id( wc_attribute_taxonomy_id_by_name( ThemeAttribute::TAXONOMY ) );
		$own->set_name( ThemeAttribute::TAXONOMY );
		$own->set_options( array( (int) $term['term_id'] ) );
		$own->set_variation( true );
		$product = $this->product();
		$product->set_attributes( array( $own ) );
		$product->save();

		$this->project( array( 'hav' => self::READY ) );

		$this->assertSame( array( 'rod' ), $this->theme_slugs() );
	}

	public function test_a_theme_keeps_its_key_when_its_term_is_edited(): void {
		$this->project( array( 'hav' => self::READY ) );
		$term = get_term_by( 'slug', 'hav', ThemeAttribute::TAXONOMY );
		$this->assertInstanceOf( \WP_Term::class, $term );

		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'slug' => 'ocean' ) );

		$this->assertSame( array( 'hav' ), $this->theme_slugs() );
	}

	public function test_a_report_pixonaut_could_not_take_is_sent_again_later(): void {
		$this->project( array( 'hav' => self::READY ) );
		as_unschedule_all_actions( UsageReport::ACTION );
		$this->recorder->json(
			500,
			array(
				'error'   => 'internal_error',
				'message' => 'Try again later.',
			)
		);

		$this->plugin->usage_report()->send();

		$this->assertSame( array( $this->product_id ), UsageReport::pending() );
		$this->assertNotFalse( as_next_scheduled_action( UsageReport::ACTION ) );
	}

	public function test_a_refusal_naming_a_version_no_product_sells_is_not_sent_again_and_again(): void {
		$this->project( array( 'hav' => self::READY ) );
		$this->recorder->json(
			422,
			array(
				'error'      => 'template_not_found',
				'message'    => 'No such template version.',
				'templateId' => 'tpl_other@1',
			)
		);

		$this->plugin->usage_report()->send();

		$this->assertCount( 1, array_filter( $this->recorder->requests, static fn ( array $request ): bool => str_ends_with( $request['url'], '/v1/connect/template-usage' ) ) );
		$this->assertSame( array( $this->product_id ), UsageReport::pending() );
	}

	public function test_products_set_up_before_the_update_have_their_themes_worked_out(): void {
		as_unschedule_all_actions( Projection::ACTION );

		( new ProjectProductThemes() )->up();
		do_action( Projection::BACKFILL_ACTION, 0 );

		$this->assertNotFalse( as_next_scheduled_action( Projection::ACTION ) );
	}

	/**
	 * Works the product's themes out, Pixonaut reading its template version with the looks given.
	 *
	 * @param array<string, string> $themes  Theme statuses by key.
	 * @param array<string, string> $layouts Layout statuses by handle.
	 * @param WC_Product|null       $product The product; the fixture's when null.
	 */
	private function project( array $themes, array $layouts = array( self::LAYOUT => self::READY ), ?WC_Product $product = null ): ProductThemes {
		$this->plugin->catalogue_cache()->flush();
		$this->script_looks( $themes, $layouts );
		return ( new Projection( $this->plugin->catalogue(), $this->plugin->usage_report(), new RecordingLogger() ) )->project( $product ?? $this->product() );
	}

	/**
	 * Scripts a re-check onto the newer version, then the read of its looks.
	 *
	 * @param array<string, string> $themes  Theme statuses by key, on the newer version.
	 * @param array<string, string> $layouts Layout statuses by handle, on the newer version.
	 * @param bool                  $readable Whether Pixonaut answers the read of its looks.
	 */
	private function script_recheck( array $themes, array $layouts = array( self::LAYOUT => self::READY ), bool $readable = true ): void {
		$this->plugin->catalogue_cache()->flush();
		$this->recorder->json(
			200,
			array(
				'items'    => array(
					array(
						'id'                   => DesignFixture::TEMPLATE_BASE_ID . '@' . self::NEW_VERSION,
						'baseId'               => DesignFixture::TEMPLATE_BASE_ID,
						'name'                 => DesignFixture::TEMPLATE_BASE_ID,
						'latestVersion'        => self::NEW_VERSION,
						'ratio'                => array(
							'w' => DesignFixture::WIDTH_MM,
							'h' => DesignFixture::HEIGHT_MM,
						),
						'ratioTolerance'       => 0,
						'fieldKeys'            => array(),
						'previewUrl'           => 'https://api.pixonaut.test/i/preview',
						'offersProperties'     => true,
						'backgroundSeeThrough' => null,
					),
				),
				'total'    => 1,
				'page'     => 1,
				'pageSize' => Catalogue::LIST_PAGE_SIZE,
			)
		);
		$this->recorder->json( 200, BlankFixture::answer() );
		$this->recorder->json( 200, array( 'verdicts' => array( VerdictAnswers::LEGAL ) ) );
		if ( ! $readable ) {
			$this->recorder->json(
				500,
				array(
					'error'   => 'internal_error',
					'message' => 'Try again later.',
				)
			);
			return;
		}
		$this->script_looks( $themes, $layouts );
	}

	/**
	 * Scripts Pixonaut's read of a template version with the themes and layouts given, each pair ready when both are.
	 *
	 * @param array<string, string> $themes  Theme statuses by key.
	 * @param array<string, string> $layouts Layout statuses by handle.
	 */
	private function script_looks( array $themes, array $layouts = array( self::LAYOUT => self::READY ) ): void {
		$theme_list  = array();
		$layout_list = array();
		$pairs       = array();
		foreach ( $themes as $key => $status ) {
			$theme_list[] = array(
				'id'     => 'thm_' . $key,
				'handle' => $key,
				'key'    => $key,
				'name'   => self::NAMES[ $key ],
				'status' => $status,
			);
		}
		foreach ( $layouts as $handle => $layout_status ) {
			$layout_list[] = array(
				'id'     => 'lay_' . $handle,
				'handle' => $handle,
				'name'   => self::LAYOUT_NAMES[ $handle ],
				'status' => $layout_status,
			);
			foreach ( $themes as $key => $status ) {
				$ready   = self::READY === $status && self::READY === $layout_status;
				$pair    = array(
					'layout'     => 'lay_' . $handle,
					'theme'      => 'thm_' . $key,
					'status'     => $ready ? 'ready' : 'unavailable',
					'previewUrl' => 'https://api.pixonaut.test/i/pair-' . $handle . '-' . $key,
				);
				$pairs[] = $ready ? $pair : $pair + array( 'reason' => self::RETIRED === $status ? 'theme_retired' : 'cell_not_ready' );
			}
		}
		$this->recorder->raw(
			200,
			OpenApiAssert::example(
				'GET',
				'/v1/templates/{id}',
				200,
				array(
					'layout'  => 'lay_' . array_key_first( $layouts ),
					'theme'   => null,
					'layouts' => $layout_list,
					'themes'  => $theme_list,
					'pairs'   => $pairs,
				)
			),
			'application/json'
		);
	}

	private function product(): WC_Product {
		$product = wc_get_product( $this->product_id );
		$this->assertInstanceOf( WC_Product::class, $product );
		return $product;
	}

	/**
	 * @return list<string> The product's Theme attribute values, by slug.
	 */
	private function theme_slugs(): array {
		$slugs = wc_get_product_terms( $this->product_id, ThemeAttribute::TAXONOMY, array( 'fields' => 'slugs' ) );
		sort( $slugs );
		return $slugs;
	}
}
