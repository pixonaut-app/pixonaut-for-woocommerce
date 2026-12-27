<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Admin\Notices;
use Pixonaut\WooCommerce\Api\Catalogue;
use Pixonaut\WooCommerce\Api\Deprecations;
use Pixonaut\WooCommerce\Api\HookListener;
use Pixonaut\WooCommerce\Api\Pixonaut;
use Pixonaut\WooCommerce\Api\WcLogger;
use Pixonaut\WooCommerce\Catalogue\CatalogueCache;
use Pixonaut\WooCommerce\Catalogue\LinkCheck;
use Pixonaut\WooCommerce\Catalogue\PictureView;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Migrations\CheckLinkedProducts;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Support\BlankFixture;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use Pixonaut\WooCommerce\Tests\Support\HttpRecorder;
use Pixonaut\WooCommerce\Tests\Support\ScriptedClient;
use WC_Product;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * The check an update asks for reads each blank the shop's products name,
 * reports what it cannot find, and changes nothing.
 */
final class LinkCheckTest extends WP_UnitTestCase {

	private const BASE_URL = 'http://127.0.0.1:9';

	/**
	 * Sorts after `DesignFixture::BLANK_ID`, so it is read second.
	 */
	private const GONE_BLANK = 'blank_zz_gone';

	/**
	 * The view and photo `BlankFixture::mockups()` lists for the placement.
	 */
	private const VIEW = 'view-front';

	private const PHOTO = 'mock-front';

	private HttpRecorder $recorder;

	private Notices $notices;

	private WC_Product_Simple $tee;

	private WC_Product_Variable $hoodie;

	private WC_Product_Variation $red;

	private WC_Product_Simple $mug;

	public function set_up(): void {
		parent::set_up();
		$plugin         = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		$this->notices  = $plugin->notices();
		$this->recorder = ( new HttpRecorder( self::BASE_URL ) )->start();
		delete_option( Notices::OPTION );
		delete_option( LinkCheck::OPTION );
		$this->shop();
	}

	public function tear_down(): void {
		$this->recorder->stop();
		delete_option( Notices::OPTION );
		delete_option( LinkCheck::OPTION );
		parent::tear_down();
	}

	public function test_the_update_drops_kept_answers_and_pages_and_asks_for_the_check(): void {
		$cache = (int) get_option( CatalogueCache::GENERATION_OPTION, 0 );
		// The product page generation is a time: let it move on.
		update_option( Schema::PRODUCT_PAGE_GENERATION_OPTION, 1, true );

		( new CheckLinkedProducts() )->up();

		$this->assertSame( $cache + 1, (int) get_option( CatalogueCache::GENERATION_OPTION ) );
		$this->assertNotSame( 1, get_option( Schema::PRODUCT_PAGE_GENERATION_OPTION ) );
		$this->assertIsArray( get_option( LinkCheck::OPTION ) );
	}

	public function test_every_place_naming_what_pixonaut_does_not_have_is_reported_and_nothing_changes(): void {
		// The job runs without a user; the notice is shown to a store manager.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = $this->meta();
		LinkCheck::ask();
		$this->answer_blank();
		$this->recorder->json( 404, array( 'error' => 'not_found' ) );

		$this->check()->run();

		$this->assertSame( $before, $this->meta() );
		$this->assertFalse( get_option( LinkCheck::OPTION ) );
		$notice = $this->notices->all()[ LinkCheck::NOTICE ] ?? null;
		$this->assertIsArray( $notice );
		$this->assertSame( 'warning', $notice['type'] );
		$text = $notice['message'];
		$this->assertStringContainsString( 'Nothing was changed.', $text );
		$this->assertStringContainsString( 'Tee</a>: the view view_gone', $text );
		$this->assertStringContainsString( 'Tee</a>: the photo mock-gone', $text );
		$this->assertStringContainsString( 'Hoodie, variation #' . $this->red->get_id() . '</a>: the blank variant v_gone', $text );
		$this->assertStringContainsString( 'Mug</a>: the blank ' . self::GONE_BLANK, $text );
		$this->assertStringNotContainsString( 'the view ' . self::VIEW . '<', $text );
		$this->assertStringNotContainsString( 'the photo ' . self::PHOTO, $text );
		$this->assertStringContainsString( esc_url( (string) get_edit_post_link( $this->tee->get_id(), 'raw' ) ), $text );
	}

	public function test_a_shop_whose_products_are_all_found_is_told_so(): void {
		$this->mug->delete( true );
		$this->tee->delete( true );
		$this->red->delete( true );
		LinkCheck::ask();
		$this->answer_blank();

		$this->check()->run();

		$notice = $this->notices->all()[ LinkCheck::NOTICE ] ?? null;
		$this->assertIsArray( $notice );
		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( 'checked the 1 product linked to a blank', $notice['message'] );
	}

	public function test_a_blank_pixonaut_cannot_answer_for_is_read_again_then_reported_as_not_checked(): void {
		$this->mug->delete( true );
		LinkCheck::ask();
		$this->recorder->fail();

		$this->check()->run();

		$progress = get_option( LinkCheck::OPTION );
		$this->assertIsArray( $progress );
		$this->assertSame( 1, $progress['tries'] );
		$this->assertSame( array(), $progress['done'] );
		$this->assertArrayNotHasKey( LinkCheck::NOTICE, $this->notices->all() );
		$this->assertNotFalse( as_next_scheduled_action( LinkCheck::HOOK ) );

		for ( $try = 1; $try < LinkCheck::MAX_TRIES; $try++ ) {
			$this->recorder->fail();
			$this->check()->run();
		}

		$this->assertFalse( get_option( LinkCheck::OPTION ) );
		$notice = $this->notices->all()[ LinkCheck::NOTICE ] ?? null;
		$this->assertIsArray( $notice );
		$this->assertStringContainsString( 'could not be asked about 1 blank', $notice['message'] );
	}

	private function check(): LinkCheck {
		$client = ( new Pixonaut( ScriptedClient::credentials(), new WcLogger(), new HookListener( new Deprecations() ), null, self::BASE_URL ) )->sdk();
		return new LinkCheck( static fn (): Catalogue => new Catalogue( $client ), $this->notices, new WcLogger() );
	}

	/**
	 * Answers the reads of the fixture's blank: the blank, its mockups (one
	 * view, `VIEW`, with its photo `PHOTO`) and its variants (`v_tee` and
	 * `v_red`).
	 */
	private function answer_blank(): void {
		$this->recorder->json( 200, BlankFixture::answer() );
		$this->recorder->json( 200, BlankFixture::mockups( self::BASE_URL ) );
		$this->recorder->json( 200, BlankFixture::variants( array( array(), array( 'ref' => 'v_red' ) ) ) );
	}

	/**
	 * A tee whose designer shows a view the blank no longer has and whose
	 * picture is on a photo it no longer has; a hoodie whose red variation
	 * is sold as a variant the blank no longer has; a mug on a blank
	 * Pixonaut no longer has.
	 */
	private function shop(): void {
		$side      = new Side( 'front', 'Front', DesignFixture::PLACEMENT_ID, null, DesignFixture::TEMPLATE_BASE_ID, DesignFixture::LIVE_VERSION, null, 'Mini tee' );
		$config    = new ProductConfig( personalise: true, blank_id: DesignFixture::BLANK_ID, sides: array( $side ) );
		$this->tee = $this->simple( 'Tee' );
		$config->with_views( array( self::VIEW, 'view_gone' ), self::VIEW )->save_to( $this->tee );
		$this->variant( $this->tee, DesignFixture::BLANK_ID, BlankFixture::VARIANT_REF );
		PictureView::save(
			$this->tee,
			array(
				'kind'  => PictureView::MOCKUP,
				'view'  => self::VIEW,
				'photo' => 'mock-gone',
			)
		);

		$this->hoodie = new WC_Product_Variable();
		$this->hoodie->set_name( 'Hoodie' );
		$this->hoodie->save();
		$config->save_to( $this->hoodie );
		$this->red = new WC_Product_Variation();
		$this->red->set_parent_id( $this->hoodie->get_id() );
		$this->red->set_regular_price( '40' );
		$this->red->save();
		$this->variant( $this->red, DesignFixture::BLANK_ID, 'v_gone' );

		$this->mug = $this->simple( 'Mug' );
		( new ProductConfig( personalise: true, blank_id: self::GONE_BLANK, sides: array( $side ) ) )->save_to( $this->mug );
		$this->variant( $this->mug, self::GONE_BLANK, 'v_mug' );
	}

	private function simple( string $name ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( '20' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 7 );
		$product->save();
		return $product;
	}

	private function variant( WC_Product $product, string $blank, string $ref ): void {
		( new ProductVariant(
			$blank,
			null,
			$ref,
			'Label',
			null,
			array(
				array(
					'id'        => self::VIEW,
					'placement' => DesignFixture::PLACEMENT_ID,
					'label'     => 'Front',
				),
			),
			array()
		) )->save_to( $product );
	}

	/**
	 * Every meta row and the post row of each product and variation.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function meta(): array {
		$all = array();
		foreach ( array( $this->tee, $this->hoodie, $this->red, $this->mug ) as $product ) {
			wp_cache_flush();
			$all[ $product->get_id() ] = array(
				'meta' => get_post_meta( $product->get_id() ),
				'post' => get_post( $product->get_id(), ARRAY_A ),
			);
		}
		return $all;
	}
}
