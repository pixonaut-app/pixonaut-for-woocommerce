<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Conversion;

use Closure;
use Pixonaut\WooCommerce\Api\CheckSlowdown;
use Pixonaut\WooCommerce\Catalogue\BlankPictureGenerations;
use Pixonaut\WooCommerce\Catalogue\PictureQueue;
use Pixonaut\WooCommerce\Catalogue\PictureView;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\ProductVariant;
use Pixonaut\WooCommerce\Catalogue\ShowcaseImages;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use Pixonaut\WooCommerce\Conversion\BlankIdsCommand;
use Pixonaut\WooCommerce\Conversion\RewriteRefused;
use Pixonaut\WooCommerce\Conversion\ShopIdList;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\DesignFixture;
use WC_Product;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

final class BlankIdsTest extends WP_UnitTestCase {

	private const WORKSPACE = 'tenant_fixture';

	private const BLANK = DesignFixture::BLANK_ID;

	private const SHARED_PHOTO = 'ph_shared';

	private const FRONT = 'view_front';

	private const BACK = 'view_back';

	/**
	 * The view a row that needs a fit of its own goes to.
	 */
	private const FRONT_FIT = 'view_front_fit';

	/**
	 * The meta keys a product may keep a blank's ids in, and two more that
	 * the rewrite must leave alone.
	 */
	private const WATCHED = array( Schema::PRODUCT_BLANK_INDEX_META, Schema::PRODUCT_VARIANT_META, Schema::PRODUCT_CONFIG_META, Schema::PICTURE_VIEW_META, Schema::PRODUCT_SHOWCASE_IMAGES_META, Schema::PRODUCT_PICTURE_GENERATION_META, '_price' );

	/**
	 * A shop of 700 products holds about 3,600 entries.
	 */
	private const LARGE_SHOP_PRODUCTS = 700;

	/** A blank the conversion converted that no stored id names. */
	private const UNREWRITTEN_BLANK = 'blank_unrewritten';

	/** The jobs that draw pictures, or queue their drawing. */
	private const DRAWING_HOOKS = array( ProductPictures::ACTION, PictureQueue::QUEUE_ACTION, PictureQueue::VARIATIONS_ACTION );

	/** How many products the redraw's template follow re-checks, in these tests. */
	private const FOLLOWED = 3;

	/**
	 * Seconds Pixonaut holds the store's checks back for, in these tests.
	 */
	private const CHECKS_HELD_SECONDS = 600;

	/**
	 * Queries a plan may make, whatever the shop's size: the rows, and the
	 * posts the report names.
	 */
	private const PLAN_QUERIES = 2;

	/**
	 * Queries each value written may make: its update, and the caches of
	 * its post cleared.
	 */
	private const QUERIES_PER_WRITE = 12;

	private Plugin $plugin;

	/**
	 * @var list<string>
	 */
	private array $printed = array();

	private int $requests = 0;

	private WC_Product_Simple $tee;

	private WC_Product_Variable $hoodie;

	private WC_Product_Variation $red;

	private WC_Product_Variation $blue;

	public function set_up(): void {
		parent::set_up();
		$this->plugin = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		$this->plugin->connection_store()->save( self::connection() );
		add_filter( 'pre_http_request', array( $this, 'count_request' ), 1 );
		$this->shop();
		$this->requests = 0;
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'count_request' ), 1 );
		$this->plugin->connection_store()->clear();
		parent::tear_down();
	}

	/**
	 * Counts a request the commands make, and refuses it.
	 *
	 * @return \WP_Error
	 */
	public function count_request(): \WP_Error {
		++$this->requests;
		return new \WP_Error( 'blocked', 'No request leaves a test.' );
	}

	public function test_the_list_names_every_place_a_product_or_variation_keeps_a_blanks_ids(): void {
		$list = $this->listed();

		$tee    = (string) $this->tee->get_id();
		$hoodie = (string) $this->hoodie->get_id();
		$red    = (string) $this->red->get_id();
		$blue   = (string) $this->blue->get_id();
		$entry  = static fn ( string $product, ?string $variation, string $where, ?string $variant, ?string $view, ?string $photo ): array => array(
			'workspaceId' => self::WORKSPACE,
			'store'       => self::store(),
			'productId'   => $product,
			'variationId' => $variation,
			'where'       => $where,
			'blankId'     => self::BLANK,
			'variantRef'  => $variant,
			'viewId'      => $view,
			'photoId'     => $photo,
		);
		$this->assertSame( ShopIdList::FORMAT, $list['format'] );
		$this->assertSame(
			array(
				$entry( $tee, null, '_pixonaut_variant', 'v_tee', null, null ),
				$entry( $tee, null, '_pixonaut_variant.views[0]', 'v_tee', self::FRONT, null ),
				$entry( $tee, null, '_pixonaut_picture_view', 'v_tee', self::FRONT, self::SHARED_PHOTO ),
				$entry( $tee, null, '_pixonaut_showcase_images[1]', 'v_tee', self::FRONT, self::SHARED_PHOTO ),
				$entry( $tee, null, '_pixonaut_config.views[0]', 'v_tee', self::FRONT, null ),
				$entry( $tee, null, '_pixonaut_config.views[1]', 'v_tee', self::BACK, null ),
				$entry( $tee, null, '_pixonaut_config.initialView', 'v_tee', self::FRONT, null ),
				$entry( $hoodie, $red, '_pixonaut_variant', 'v_red', null, null ),
				$entry( $hoodie, $red, '_pixonaut_variant.views[0]', 'v_red', self::FRONT, null ),
				$entry( $hoodie, $red, '_pixonaut_picture_view', 'v_red', self::FRONT, self::SHARED_PHOTO ),
				$entry( $hoodie, $blue, '_pixonaut_variant', 'v_blue', null, null ),
				$entry( $hoodie, $blue, '_pixonaut_variant.views[0]', 'v_blue', self::FRONT, null ),
				$entry( $hoodie, $blue, '_pixonaut_picture_view', 'v_blue', self::FRONT, self::SHARED_PHOTO ),
			),
			$list['entries']
		);
		$this->assertSame( array( 'Entries listed: 13, of products 2, for workspace tenant_fixture, shop ' . self::store() . '.' ), $this->printed );
		$this->assertSame( 0, $this->requests );
	}

	public function test_the_list_leaves_out_variations_whose_product_is_gone(): void {
		foreach ( array(
			$this->red->get_id()  => 0,
			$this->blue->get_id() => 999999,
		) as $variation => $parent ) {
			wp_update_post(
				array(
					'ID'          => $variation,
					'post_parent' => $parent,
				)
			);
			add_post_meta( $variation, Schema::PRODUCT_BLANK_INDEX_META, self::BLANK );
		}

		$listed = array_column( $this->listed()['entries'], 'variationId' );

		$this->assertNotContains( (string) $this->red->get_id(), $listed );
		$this->assertNotContains( (string) $this->blue->get_id(), $listed );
	}

	public function test_the_list_is_not_written_with_a_text_the_conversion_refuses(): void {
		PictureView::save(
			$this->reload( $this->red ),
			array(
				'kind' => PictureView::MOCKUP,
				'view' => str_repeat( 'v', ShopIdList::MAX_TEXT + 1 ),
			)
		);

		$this->expectException( RewriteRefused::class );
		$this->expectExceptionMessage( 'Entry 10 (product ' . $this->hoodie->get_id() . ', _pixonaut_picture_view) holds a text the conversion refuses' );
		$this->listed();
	}

	public function test_an_entry_the_conversion_could_not_check_is_listed_and_left(): void {
		$report           = $this->report();
		$report['shop'][] = self::moved( (string) $this->tee->get_id(), null, '_pixonaut_variant', 'blankId', self::BLANK, null, 'the blank was not converted' );
		$before           = $this->meta();

		$this->rewrite( $report );

		$this->assertSame( $before, $this->meta() );
		$this->assertContains( 'Ids without a rewrite (to: null), left as they are: 2.', $this->printed );
		$this->assertContains( '  product ' . $this->tee->get_id() . ' _pixonaut_variant blankId ' . self::BLANK . ': the blank was not converted', $this->printed );
	}

	public function test_a_dry_run_counts_what_it_would_write_and_writes_nothing(): void {
		$before = $this->meta();

		$this->rewrite( $this->report() );

		$this->assertSame( $before, $this->meta() );
		$this->assertSame(
			array(
				'Entries in the report: 8.',
				'To write: ids 7, in meta values 5, of products 2.',
				'Ids holding them already: 0.',
				'Ids holding another id, left as they are: 0.',
				'Ids without a rewrite (to: null), left as they are: 1.',
				'  product ' . $this->hoodie->get_id() . ' variation ' . $this->blue->get_id() . ' _pixonaut_variant.views[0] viewId view_front: it names no view of the blank',
				'Dry run: nothing was written. Add --write to write.',
			),
			$this->printed
		);
		$this->assertSame( 0, $this->requests );
	}

	public function test_a_run_writes_each_id_that_moved_and_leaves_the_rest_as_it_was(): void {
		$this->rewrite( $this->report(), array( 'write' => true ) );

		$tee = $this->reload( $this->tee );
		$this->assertSame(
			array(
				'kind'  => PictureView::MOCKUP,
				'view'  => self::FRONT_FIT,
				'photo' => 'ph_tee',
			),
			PictureView::on( $tee )
		);
		$this->assertSame( array( self::FRONT_FIT, self::BACK ), ProductConfig::stored_on( $tee )->views );
		$this->assertSame( self::FRONT_FIT, ProductConfig::stored_on( $tee )->initial_view );
		$this->assertSame( self::FRONT_FIT, ProductVariant::from_document( ProductVariant::document_on( $tee ) )?->views[0]['id'] );
		$this->assertSame( 'ph_tee', ShowcaseImages::on( $tee )[1]['photo'] ?? null );
		$this->assertSame( 'ph_red', PictureView::on( $this->reload( $this->red ) )['photo'] ?? null );
		// Named nothing the blank holds: left as it is.
		$this->assertSame( self::SHARED_PHOTO, PictureView::on( $this->reload( $this->blue ) )['photo'] ?? null );
		$this->assertContains( 'Written: ids 7, in meta values 5, of products 2.', $this->printed );
		$this->assertSame( 0, $this->requests );
	}

	public function test_a_second_run_finds_nothing_to_write(): void {
		$this->rewrite( $this->report(), array( 'write' => true ) );
		$after         = $this->meta();
		$this->printed = array();

		$this->rewrite( $this->report(), array( 'write' => true ) );

		$this->assertSame( $after, $this->meta() );
		$this->assertContains( 'Written: ids 0, in meta values 0, of products 0.', $this->printed );
		$this->assertContains( 'Ids holding them already: 7.', $this->printed );
	}

	public function test_a_run_forward_then_back_leaves_every_meta_value_as_it_was_byte_for_byte(): void {
		$before = $this->meta();

		$this->rewrite( $this->report(), array( 'write' => true ) );
		$this->assertNotSame( $before, $this->meta() );
		$this->rewrite(
			$this->report(),
			array(
				'write' => true,
				'back'  => true,
			)
		);

		$this->assertSame( $before, $this->meta() );
		$this->assertContains( 'Put back: ids 7, in meta values 5, of products 2.', $this->printed );
	}

	public function test_back_writes_only_where_the_place_still_holds_what_the_run_wrote(): void {
		$this->rewrite( $this->report(), array( 'write' => true ) );
		// The store manager chose another photo since.
		PictureView::save(
			$this->reload( $this->red ),
			array(
				'kind'  => PictureView::MOCKUP,
				'view'  => self::FRONT,
				'photo' => 'ph_chosen',
			)
		);
		$this->printed = array();

		$this->rewrite(
			$this->report(),
			array(
				'write' => true,
				'back'  => true,
			)
		);

		$this->assertSame( 'ph_chosen', PictureView::on( $this->reload( $this->red ) )['photo'] ?? null );
		$this->assertContains( 'Put back: ids 6, in meta values 4, of products 1.', $this->printed );
		$this->assertContains( 'Ids holding another id, left as they are: 1.', $this->printed );
	}

	public function test_it_stops_before_any_write_on_a_report_of_another_workspace(): void {
		$report                = $this->report();
		$report['workspaceId'] = 'tenant_other';

		$this->assert_refused( $report, 'The report is of workspace tenant_other; this shop is connected to workspace tenant_fixture.' );
	}

	public function test_it_stops_before_any_write_on_a_report_of_another_shop(): void {
		$report                  = $this->report();
		$report['shop'][3]['on'] = str_replace( self::store(), 'https://another.example', (string) $report['shop'][3]['on'] );

		$this->assert_refused( $report, 'Entry 4 names another shop than this one, ' . self::store() . '.' );
	}

	public function test_it_stops_before_any_write_naming_each_product_and_variation_the_shop_does_not_have(): void {
		$report           = $this->report();
		$gone             = $this->blue->get_id();
		$report['shop'][] = array(
			'blankId' => self::BLANK,
			'on'      => ShopIdList::entry_name( self::store(), '999999', null, '_pixonaut_picture_view' ),
			'field'   => 'photoId',
			'from'    => self::SHARED_PHOTO,
			'to'      => 'ph_x',
			'why'     => null,
		);
		wp_delete_post( $gone, true );

		$this->assert_refused( $report, 'The report names what this shop does not have: product ' . $this->hoodie->get_id() . ' variation ' . $gone . ', product 999999.' );
	}

	public function test_it_stops_on_a_report_naming_an_order_as_a_product(): void {
		$order = wc_create_order();
		$this->assertInstanceOf( \WC_Order::class, $order );
		$report           = $this->report();
		$report['shop'][] = self::moved( (string) $order->get_id(), null, '_pixonaut_picture_view', 'photoId', self::SHARED_PHOTO, 'ph_x' );

		$this->assert_refused( $report, 'The report names what this shop does not have: product ' . $order->get_id() . '.' );
	}

	public function test_it_stops_on_a_report_of_a_dry_run(): void {
		$report           = $this->report();
		$report['dryRun'] = true;

		$this->assert_refused( $report, 'The report is of a dry run: Pixonaut kept none of its ids.' );
	}

	public function test_it_stops_on_a_place_the_plugin_keeps_no_id_in(): void {
		$report                  = $this->report();
		$report['shop'][0]['on'] = ShopIdList::entry_name( self::store(), (string) $this->tee->get_id(), null, '_pixonaut_picture' );

		$this->assert_refused( $report, 'Entry 1 names _pixonaut_picture, where the plugin keeps no blank id.' );
	}

	public function test_a_value_it_cannot_write_back_word_for_word_is_left_and_named(): void {
		$spaced = '{"kind": "mockup", "view": "view_front", "photo": "ph_shared"}';
		update_post_meta( $this->red->get_id(), Schema::PICTURE_VIEW_META, wp_slash( $spaced ) );

		$this->rewrite( $this->report(), array( 'write' => true ) );

		$this->assertSame( $spaced, get_post_meta( $this->red->get_id(), Schema::PICTURE_VIEW_META, true ) );
		$this->assertContains( 'Written: ids 6, in meta values 4, of products 1.', $this->printed );
		$this->assertContains( 'Meta values not stored as the plugin writes them, left as they are: 1.', $this->printed );
		$this->assertContains( '  post ' . $this->red->get_id() . ' _pixonaut_picture_view: 1 ids', $this->printed );
	}

	public function test_a_value_stored_with_unescaped_slashes_goes_forward_and_back_word_for_word(): void {
		$stored = '{"kind":"mockup","view":"view/front","photo":"ph_shared"}';
		update_post_meta( $this->red->get_id(), Schema::PICTURE_VIEW_META, wp_slash( $stored ) );
		$report = array(
			'workspaceId' => self::WORKSPACE,
			'dryRun'      => false,
			'shop'        => array( self::moved( (string) $this->hoodie->get_id(), (string) $this->red->get_id(), '_pixonaut_picture_view', 'viewId', 'view/front', 'view/fit' ) ),
		);

		$this->rewrite( $report, array( 'write' => true ) );
		$this->assertSame( '{"kind":"mockup","view":"view/fit","photo":"ph_shared"}', get_post_meta( $this->red->get_id(), Schema::PICTURE_VIEW_META, true ) );
		$this->rewrite(
			$report,
			array(
				'write' => true,
				'back'  => true,
			)
		);

		$this->assertSame( $stored, get_post_meta( $this->red->get_id(), Schema::PICTURE_VIEW_META, true ) );
	}

	public function test_a_variant_and_the_store_managers_pick_of_it_are_written_together_and_put_back(): void {
		( new ProductVariant( self::BLANK, 'v_tee', 'v_tee', 'Label', null, array(), null ) )->save_to( $this->reload( $this->tee ) );
		$before = $this->meta();
		$report = array(
			'workspaceId' => self::WORKSPACE,
			'dryRun'      => false,
			'shop'        => array(
				self::moved( (string) $this->tee->get_id(), null, '_pixonaut_variant', 'variantRef', 'v_tee', 'v_tee_2' ),
				self::moved( (string) $this->tee->get_id(), null, '_pixonaut_picture_view', 'variantRef', 'v_tee', 'v_tee_2' ),
			),
		);

		$this->rewrite( $report, array( 'write' => true ) );
		$variant = ProductVariant::from_document( ProductVariant::document_on( $this->reload( $this->tee ) ) );
		$this->assertSame( array( 'v_tee_2', 'v_tee_2' ), array( $variant?->ref, $variant?->pick ) );
		$this->assertContains( 'Written: ids 1, in meta values 1, of products 1.', $this->printed );
		$this->rewrite(
			$report,
			array(
				'write' => true,
				'back'  => true,
			)
		);

		$this->assertSame( $before, $this->meta() );
	}

	public function test_a_products_designer_views_gain_the_views_its_variations_moved_to_and_lose_them_back(): void {
		$before = $this->meta();
		$report = $this->designer_views( self::FRONT . ',' . self::BACK, self::FRONT . ',' . self::FRONT_FIT . ',' . self::BACK );

		$this->rewrite( $report, array( 'write' => true ) );
		$this->assertSame( array( self::FRONT, self::FRONT_FIT, self::BACK ), ProductConfig::stored_on( $this->reload( $this->tee ) )->views );
		$this->assertContains( 'Written: ids 1, in meta values 1, of products 1.', $this->printed );
		$this->rewrite(
			$report,
			array(
				'write' => true,
				'back'  => true,
			)
		);

		$this->assertSame( $before, $this->meta() );
	}

	public function test_designer_views_that_are_not_the_reports_list_are_left_as_they_are(): void {
		$before = $this->meta();

		$this->rewrite( $this->designer_views( self::FRONT, self::FRONT . ',' . self::FRONT_FIT ), array( 'write' => true ) );

		$this->assertSame( $before, $this->meta() );
		$this->assertContains( 'Ids holding another id, left as they are: 1.', $this->printed );
	}

	public function test_no_write_and_a_false_write_are_dry_runs(): void {
		$before = $this->meta();

		$this->rewrite( $this->report(), array( 'write' => false ) );
		$this->rewrite( $this->report(), array( 'write' => '0' ) );

		$this->assertSame( $before, $this->meta() );
	}

	public function test_the_rewrite_queues_no_picture_and_the_redraw_moves_each_changed_products_generation(): void {
		$generations = fn (): array => array( ProductPictures::product_generation( $this->reload( $this->tee ) ), ProductPictures::product_generation( $this->reload( $this->hoodie ) ) );
		$before      = $generations();
		$queued      = count(
			as_get_scheduled_actions(
				array(
					'hook'     => ProductPictures::ACTION,
					'status'   => 'pending',
					'per_page' => -1,
				),
				'ids'
			)
		);

		$this->rewrite( $this->report(), array( 'write' => true ) );

		$this->assertSame( $before, $generations() );
		$this->assertCount(
			$queued,
			as_get_scheduled_actions(
				array(
					'hook'     => ProductPictures::ACTION,
					'status'   => 'pending',
					'per_page' => -1,
				),
				'ids'
			)
		);

		$this->command()->redraw( array( $this->file( $this->report() ) ) );
		$this->assertSame( $before, $generations() );
		$this->assertContains( 'Pictures to draw again: products 2.', $this->printed );

		$this->command()->redraw( array( $this->file( $this->report() ) ), array( 'write' => true ) );
		$this->assertSame( array( $before[0] + 1, $before[1] + 1 ), $generations() );
		$this->assertContains( 'Pictures queued to be drawn again: products 2.', $this->printed );
		$this->assertSame( 0, $this->requests );
	}

	public function test_the_redraw_moves_the_reported_blanks_so_their_conversion_events_draw_nothing_again(): void {
		// Pixonaut's events of the conversion, made well before the redraw that follows it.
		$converted_at = time() - 2 * BlankPictureGenerations::COVERED_SECONDS;
		$this->rewrite( $this->report(), array( 'write' => true ) );
		$this->command()->redraw( array( $this->file( $this->report() ) ) );
		$this->assertSame( 0, BlankPictureGenerations::of( self::BLANK ), 'a dry run moves nothing' );

		$this->command()->redraw( array( $this->file( $this->report() ) ), array( 'write' => true ) );

		$this->assertSame( 1, BlankPictureGenerations::of( self::BLANK ) );
		$this->assertFalse( BlankPictureGenerations::changed( self::BLANK, $converted_at * BlankPictureGenerations::MS_PER_SECOND ), 'the conversion\'s own event is drawn already' );
		$this->assertSame( 1, BlankPictureGenerations::of( self::BLANK ) );
	}

	public function test_the_redraw_moves_every_blank_the_conversion_converted_with_no_id_to_rewrite_too(): void {
		$converted_at = time() - 2 * BlankPictureGenerations::COVERED_SECONDS;
		$report       = $this->report() + array(
			'converted' => array(
				array( 'blankId' => self::BLANK ),
				array( 'blankId' => self::UNREWRITTEN_BLANK ),
			),
		);

		$this->command()->redraw( array( $this->file( $report ) ), array( 'write' => true ) );

		$this->assertSame( 1, BlankPictureGenerations::of( self::UNREWRITTEN_BLANK ) );
		$this->assertSame( 1, BlankPictureGenerations::of( self::BLANK ), 'a blank named twice moves once' );
		$this->assertFalse( BlankPictureGenerations::changed( self::UNREWRITTEN_BLANK, $converted_at * BlankPictureGenerations::MS_PER_SECOND ) );
		$this->assertContains( 'Blanks whose products are checked for pictures to draw again: 2.', $this->printed );
	}

	public function test_the_redraw_moves_the_products_onto_the_live_templates_before_it_queues_a_drawing(): void {
		$this->rewrite( $this->report(), array( 'write' => true ) );
		// The drawings the shop's own saves queued: none is the redraw's.
		foreach ( self::DRAWING_HOOKS as $hook ) {
			as_unschedule_all_actions( $hook );
		}
		$this->printed = array();
		$followed      = array();
		$command       = $this->command(
			function ( bool $write ) use ( &$followed ): array {
				$followed[] = array( $write, self::drawings_queued() );
				// Pixonaut holds checks back meanwhile, for other products: these all moved.
				CheckSlowdown::note( self::CHECKS_HELD_SECONDS );
				return array(
					'followed' => self::FOLLOWED,
					'left'     => 0,
				);
			}
		);

		try {
			$command->redraw( array( $this->file( $this->report() ) ) );
			$command->redraw( array( $this->file( $this->report() ) ), array( 'write' => true ) );
		} finally {
			delete_option( CheckSlowdown::OPTION );
		}

		$this->assertSame( array( array( false, 0 ), array( true, 0 ) ), $followed, 'counted on a dry run, followed before any drawing is queued' );
		$this->assertGreaterThan( 0, self::drawings_queued() );
		$this->assertContains( sprintf( 'Products to move onto their templates\' live versions first: %d.', self::FOLLOWED ), $this->printed );
		$this->assertContains( sprintf( 'Products moved onto their templates\' live versions first: %d.', self::FOLLOWED ), $this->printed );
	}

	public function test_the_redraw_draws_nothing_while_a_product_is_left_behind_its_templates_live_versions(): void {
		$this->rewrite( $this->report(), array( 'write' => true ) );
		foreach ( self::DRAWING_HOOKS as $hook ) {
			as_unschedule_all_actions( $hook );
		}
		$moved_at = BlankPictureGenerations::of( self::BLANK );
		$command  = $this->command(
			// Pixonaut held one back, and the wait has passed since.
			static fn ( bool $write ): array => array(
				'followed' => self::FOLLOWED,
				'left'     => $write ? 1 : 0,
			)
		);

		try {
			$command->redraw( array( $this->file( $this->report() ) ), array( 'write' => true ) );
			$this->fail( 'The redraw went on.' );
		} catch ( RewriteRefused $refused ) {
			$this->assertStringContainsString( '1 products are not yet on their templates\' live versions', $refused->getMessage() );
			$this->assertStringContainsString( 'run the redraw again', $refused->getMessage() );
		}

		$this->assertSame( 0, self::drawings_queued() );
		$this->assertSame( $moved_at, BlankPictureGenerations::of( self::BLANK ), 'no blank moved, so the redraw run again moves it once' );
	}

	public function test_a_shop_of_700_products_is_planned_in_two_queries_and_written_a_few_queries_a_value(): void {
		global $wpdb;
		$entries = array();
		for ( $i = 0; $i < self::LARGE_SHOP_PRODUCTS; ++$i ) {
			$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
			add_post_meta( $id, Schema::PRODUCT_BLANK_INDEX_META, self::BLANK );
			add_post_meta(
				$id,
				Schema::PICTURE_VIEW_META,
				wp_slash(
					(string) wp_json_encode(
						array(
							'kind'  => 'mockup',
							'view'  => self::FRONT,
							'photo' => self::SHARED_PHOTO,
						)
					)
				)
			);
			add_post_meta(
				$id,
				Schema::PRODUCT_SHOWCASE_IMAGES_META,
				wp_slash(
					(string) wp_json_encode(
						array_fill(
							0,
							4,
							array(
								'id'   => 's',
								'name' => 'S',
								'kind' => 'mockup',
								'view' => self::FRONT,
							)
						)
					)
				)
			);
			$entries[] = self::moved( (string) $id, null, '_pixonaut_picture_view', 'photoId', self::SHARED_PHOTO, 'ph_new' );
			for ( $n = 0; $n < 4; ++$n ) {
				$entries[] = self::moved( (string) $id, null, "_pixonaut_showcase_images[{$n}]", 'viewId', self::FRONT, self::FRONT_FIT );
			}
		}
		$report = array(
			'workspaceId' => self::WORKSPACE,
			'dryRun'      => false,
			'shop'        => $entries,
		);
		$file   = $this->file( $report );

		$queries = $wpdb->num_queries;
		$this->command()->rewrite( array( $file ) );
		$this->assertLessThanOrEqual( self::PLAN_QUERIES, $wpdb->num_queries - $queries );
		$this->assertContains( 'To write: ids 3500, in meta values 1400, of products 700.', $this->printed );

		$queries = $wpdb->num_queries;
		$this->command()->rewrite( array( $file ), array( 'write' => true ) );
		$this->assertLessThanOrEqual( self::PLAN_QUERIES + self::QUERIES_PER_WRITE * 1400, $wpdb->num_queries - $queries );
		$this->assertContains( 'Written: ids 3500, in meta values 1400, of products 700.', $this->printed );
	}

	public function test_it_stops_when_the_shop_is_not_connected(): void {
		$this->plugin->connection_store()->clear();

		$this->expectException( RewriteRefused::class );
		$this->expectExceptionMessage( 'The shop is not connected to Pixonaut, or its connection cannot be read.' );
		$this->command()->list_ids( array( $this->file( array() ) ) );
	}

	/**
	 * A tee sold as one variant, on a blank's view and photo, with two
	 * showcase images and two views in its designer; a hoodie whose red
	 * and blue variations are drawn on one photo; and a post that is no
	 * product, holding a picture view.
	 */
	private function shop(): void {
		$config    = new ProductConfig( personalise: true, blank_id: self::BLANK, sides: array( new Side( 'front', 'Front', DesignFixture::PLACEMENT_ID, null, DesignFixture::TEMPLATE_BASE_ID, DesignFixture::LIVE_VERSION, null, 'Mini tee' ) ) );
		$on_photo  = array(
			'kind'  => PictureView::MOCKUP,
			'view'  => self::FRONT,
			'photo' => self::SHARED_PHOTO,
		);
		$this->tee = new WC_Product_Simple();
		$this->tee->set_name( 'Tee' );
		$this->tee->set_regular_price( '20' );
		$this->tee->save();
		$config->with_views( array( self::FRONT, self::BACK ), self::FRONT )->save_to( $this->tee );
		$this->variant( $this->tee, 'v_tee' );
		PictureView::save( $this->tee, $on_photo );
		ShowcaseImages::save(
			$this->tee,
			array(
				array(
					'id'   => 'showcase-asa',
					'name' => 'Åsa / Bo',
					'kind' => ShowcaseImages::MOCKUP,
				),
				array(
					'id'   => 'showcase-bo',
					'name' => 'Bo "B" \\ Åsa',
					'kind' => ShowcaseImages::MOCKUP,
				) + $on_photo,
			)
		);

		$this->hoodie = new WC_Product_Variable();
		$this->hoodie->set_name( 'Hoodie' );
		$this->hoodie->save();
		$config->save_to( $this->hoodie );
		foreach ( array( 'red', 'blue' ) as $colour ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $this->hoodie->get_id() );
			$variation->set_regular_price( '40' );
			$variation->save();
			$this->variant( $variation, 'v_' . $colour );
			PictureView::save( $variation, $on_photo );
			$this->{$colour} = $variation;
		}

		$post = self::factory()->post->create();
		add_post_meta( $post, Schema::PICTURE_VIEW_META, wp_slash( (string) wp_json_encode( $on_photo ) ) );
	}

	private function variant( WC_Product $product, string $ref ): void {
		( new ProductVariant(
			self::BLANK,
			null,
			$ref,
			'Label',
			null,
			array(
				array(
					'id'        => self::FRONT,
					'placement' => DesignFixture::PLACEMENT_ID,
					'label'     => 'Front',
				),
			),
			array()
		) )->save_to( $product );
	}

	/**
	 * The conversion's report of the shop as it lists it: the tee's front
	 * view goes to a view of its own and its shared photo to one of its
	 * own; the red hoodie's photo to one of its own; the blue hoodie's
	 * variant names a view the blank no longer has.
	 *
	 * @return array{workspaceId: string, dryRun: bool, shop: list<array<string, string|null>>}
	 */
	private function report(): array {
		$tee    = (string) $this->tee->get_id();
		$hoodie = (string) $this->hoodie->get_id();
		return array(
			'workspaceId' => self::WORKSPACE,
			'dryRun'      => false,
			'shop'        => array(
				self::moved( $tee, null, '_pixonaut_variant.views[0]', 'viewId', self::FRONT, self::FRONT_FIT ),
				self::moved( $tee, null, '_pixonaut_picture_view', 'viewId', self::FRONT, self::FRONT_FIT ),
				self::moved( $tee, null, '_pixonaut_picture_view', 'photoId', self::SHARED_PHOTO, 'ph_tee' ),
				self::moved( $tee, null, '_pixonaut_showcase_images[1]', 'photoId', self::SHARED_PHOTO, 'ph_tee' ),
				self::moved( $tee, null, '_pixonaut_config.views[0]', 'viewId', self::FRONT, self::FRONT_FIT ),
				self::moved( $tee, null, '_pixonaut_config.initialView', 'viewId', self::FRONT, self::FRONT_FIT ),
				self::moved( $hoodie, (string) $this->red->get_id(), '_pixonaut_picture_view', 'photoId', self::SHARED_PHOTO, 'ph_red' ),
				self::moved( $hoodie, (string) $this->blue->get_id(), '_pixonaut_variant.views[0]', 'viewId', self::FRONT, null, 'it names no view of the blank' ),
			),
		);
	}

	/**
	 * A report rewriting the tee's whole list of designer views.
	 *
	 * @param string $from The list today, joined by commas.
	 * @param string $to   The list once converted.
	 * @return array<string, mixed>
	 */
	private function designer_views( string $from, string $to ): array {
		return array(
			'workspaceId' => self::WORKSPACE,
			'dryRun'      => false,
			'shop'        => array( self::moved( (string) $this->tee->get_id(), null, '_pixonaut_config.views', 'views', $from, $to ) ),
		);
	}

	/**
	 * An entry of the report's shop list.
	 *
	 * @param string      $product   The product.
	 * @param string|null $variation The variation; null for the product's own.
	 * @param string      $where     The place.
	 * @param string      $field     The field.
	 * @param string      $from      The id it names today.
	 * @param string|null $to        What it names once converted; null for nothing.
	 * @param string|null $why       Why it names nothing.
	 * @return array<string, string|null>
	 */
	private static function moved( string $product, ?string $variation, string $where, string $field, string $from, ?string $to, ?string $why = null ): array {
		return array(
			'blankId' => self::BLANK,
			'on'      => ShopIdList::entry_name( self::store(), $product, $variation, $where ),
			'field'   => $field,
			'from'    => $from,
			'to'      => $to,
			'why'     => $why,
		);
	}

	/**
	 * @param array<string, mixed> $report The report.
	 * @param string               $reason Why it stops.
	 */
	private function assert_refused( array $report, string $reason ): void {
		$before = $this->meta();
		try {
			$this->rewrite( $report, array( 'write' => true ) );
			$this->fail( 'The rewrite did not stop.' );
		} catch ( RewriteRefused $e ) {
			$this->assertSame( $reason, $e->getMessage() );
		}
		$this->assertSame( $before, $this->meta() );
	}

	/**
	 * @param array<string, mixed>       $report     The report.
	 * @param array<string, bool|string> $assoc_args The flags.
	 */
	private function rewrite( array $report, array $assoc_args = array() ): void {
		$this->command()->rewrite( array( $this->file( $report ) ), $assoc_args );
	}

	/**
	 * @return array<mixed>
	 */
	private function listed(): array {
		$file = $this->file( array() );
		$this->command()->list_ids( array( $file ) );
		$list = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$this->assertIsArray( $list );
		return $list;
	}

	/**
	 * How many drawings, and checks that queue drawings, wait to run.
	 */
	private static function drawings_queued(): int {
		$queued = 0;
		foreach ( self::DRAWING_HOOKS as $hook ) {
			$queued += count( ActionSchedulerRunner::pending( $hook ) );
		}
		return $queued;
	}

	/**
	 * @param Closure|null $follow Moves the products onto the live templates, as the redraw does first.
	 */
	private function command( ?Closure $follow = null ): BlankIdsCommand {
		return new BlankIdsCommand(
			fn (): ?StoredConnection => $this->plugin->connection_store()->load(),
			function ( string $line ): void {
				$this->printed[] = $line;
			},
			static function ( string $reason ): void {
				throw new RewriteRefused( $reason );
			},
			follow: $follow
		);
	}

	/**
	 * @param array<string, mixed> $data What to write.
	 * @return string A file holding it as JSON.
	 */
	private function file( array $data ): string {
		$file = (string) wp_tempnam( 'blank-ids' );
		file_put_contents( $file, (string) wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temporary file.
		return $file;
	}

	/**
	 * Every meta row of the watched keys, as stored.
	 *
	 * @return array<mixed>
	 */
	private function meta(): array {
		global $wpdb;
		$keys = implode( ', ', array_fill( 0, count( self::WATCHED ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the keys' placeholders are built from WATCHED.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ( {$keys} ) ORDER BY meta_id", ...self::WATCHED ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param WC_Product $product A product.
	 */
	private function reload( WC_Product $product ): WC_Product {
		$fresh = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product::class, $fresh );
		return $fresh;
	}

	/**
	 * The shop, as its store connection names it.
	 */
	private static function store(): string {
		return untrailingslashit( home_url() );
	}

	private static function connection(): StoredConnection {
		return new StoredConnection(
			'site_fixture',
			home_url( '/' ),
			1_800_000_000,
			self::WORKSPACE,
			'Fixture Prints',
			StoredConnection::LIVE,
			'conn_main',
			'ik_live_fixture_main',
			'ik_id',
			'WooCommerce · example.org',
			'pk_live_fixture_main',
			'pk_id',
			array( self::store() ),
			'wh_fixture_main',
			self::store() . '/wp-json/pixonaut/v1/webhook',
			'whsec_fixture_main'
		);
	}
}
