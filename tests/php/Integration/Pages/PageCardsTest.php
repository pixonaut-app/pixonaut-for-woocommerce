<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Abilities\Abilities;
use Pixonaut\WooCommerce\Admin\ProductThemesField;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Pages\CardSettings;
use Pixonaut\WooCommerce\Pages\PageCards;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Themes\PageAvailability;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Tests\Support\RecordingLogger;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Order;
use WC_Order_Item_Product;
use WP_Ability;
use WP_Error;

/**
 * A product's sold pages are its cards, in one order: its pins, then its
 * sort, a capped listing showing them up to the cap and every pin.
 */
final class PageCardsTest extends PagesTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
				'skog'   => self::sold(),
			)
		);
	}

	public function test_sold_pages_are_cards_in_the_order_their_names_read(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => array( ProductThemes::UNAVAILABLE, ProductThemes::NOT_READY ),
				'skog'   => self::sold(),
			)
		);

		$this->assertSame(
			array(
				'theme:arktis' => 0,
				'theme:hav'    => PageRow::NOT_LISTED,
				'theme:skog'   => 1,
			),
			$this->ranks(),
			'a page not sold is no card'
		);
		$this->assertSame( array( 'theme:arktis', 'theme:skog' ), $this->capped(), 'no cap: every card' );
	}

	public function test_pins_come_first_beat_the_cap_and_are_the_default_page(): void {
		PagePins::set( $this->product_id, array( 'theme:skog', 'theme:hav' ) );
		$this->settings( new CardSettings( cap: 1 ) );

		$this->assertSame(
			array(
				'theme:arktis' => 2,
				'theme:hav'    => 1,
				'theme:skog'   => 0,
			),
			$this->ranks()
		);
		$this->assertSame( array( 'theme:hav', 'theme:skog' ), $this->capped(), 'both pins, past a cap of one' );
		$this->assertSame( 'theme:skog', PageTable::default_page( $this->product_id )?->page_key );
		$this->assertSame( 'skog', PageAvailability::of( $this->product(), null )->page, 'a link naming no page buys the pinned one' );

		PagePins::set( $this->product_id, array( 'theme:skog' ) );
		$this->settings( new CardSettings( cap: 2 ) );
		$this->assertSame( array( 'theme:arktis', 'theme:skog' ), $this->capped(), 'the pin counts towards the cap' );

		PagePins::set( $this->product_id, array() );
		$this->settings( new CardSettings( cap: 1 ) );
		$this->assertSame( array( 'theme:arktis' ), $this->capped() );
		$this->assertSame( 'theme:arktis', PageTable::default_page( $this->product_id )?->page_key, 'without a pin, the first by name' );
	}

	public function test_a_pin_not_sold_is_passed_over(): void {
		PagePins::set( $this->product_id, array( 'theme:hav' ) );
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => array( ProductThemes::EXCLUDED ),
				'skog'   => self::sold(),
			)
		);

		$this->assertSame( 'theme:arktis', PageTable::default_page( $this->product_id )?->page_key );
		$this->assertSame( 0, $this->ranks()['theme:arktis'] );
	}

	public function test_the_popular_sort_orders_by_quantity_sold_on_paid_orders(): void {
		$this->settings( new CardSettings( sort: CardSettings::POPULAR ) );
		$this->order( 'skog', 3, 'processing' );
		$this->order( 'hav', 2, 'completed' );
		$cancelled = $this->order( 'hav', 5, 'processing' );
		$this->order( 'arktis', 9, 'pending' );
		PageCards::rank( $this->product() );

		$this->assertSame( array( 'theme:hav', 'theme:skog', 'theme:arktis' ), $this->in_order(), 'hav 7, skog 3, an unpaid order counts nothing' );
		$this->assertSame( 7, PageTable::page( $this->product_id, 'theme:hav' )?->popularity );

		$cancelled->set_status( 'cancelled' );
		$cancelled->save();
		$this->assertTrue( as_has_scheduled_action( PageCards::POPULARITY_HOOK, array( $this->product_id, 1 ) ), 'a paid order cancelled ranks the product again' );
		$this->job()->run( $this->product_id );
		$this->assertSame( array( 'theme:skog', 'theme:hav', 'theme:arktis' ), $this->in_order() );
		$this->assertSame( 'theme:arktis', PageTable::default_page( $this->product_id )?->page_key, 'the best seller is never the default page' );
		as_unschedule_all_actions( PageCards::POPULARITY_HOOK );
	}

	public function test_sales_are_counted_only_for_the_popular_sort(): void {
		$this->order( 'skog', 3, 'processing' );

		$this->assertFalse( as_has_scheduled_action( PageCards::POPULARITY_HOOK ), 'no job for a product sorted by name' );
		PageCards::rank( $this->product() );
		$this->assertSame( 0, PageTable::page( $this->product_id, 'theme:skog' )?->popularity, 'not counted' );
		$this->settings( new CardSettings( sort: CardSettings::POPULAR ) );
		$this->assertSame( 'theme:skog', $this->in_order()[0] );
		$this->settings( new CardSettings() );
		$this->assertSame( 3, PageTable::page( $this->product_id, 'theme:skog' )?->popularity, 'kept as last counted' );
	}

	public function test_a_refused_sales_read_keeps_the_ranks_and_the_job_tries_again(): void {
		$this->settings( new CardSettings( sort: CardSettings::POPULAR ) );
		$this->order( 'skog', 3, 'processing' );
		PageCards::rank( $this->product() );
		$before = $this->ranks();
		$refuse = static fn ( string $query ): string => str_contains( $query, 'woocommerce_order_items' ) ? 'SELECT * FROM pixonaut_no_such_table' : $query;
		add_filter( 'query', $refuse );
		$logger = new RecordingLogger();
		try {
			( new PageCards( $logger ) )->run( $this->product_id );
		} finally {
			remove_filter( 'query', $refuse );
		}

		$this->assertSame( $before, $this->ranks(), 'the rows keep what they had' );
		$this->assertSame( 3, PageTable::page( $this->product_id, 'theme:skog' )?->popularity );
		$this->assertTrue( as_has_scheduled_action( PageCards::POPULARITY_HOOK, array( $this->product_id, 2 ) ), 'tried again' );
		$this->assertCount( 1, $logger->entries );
		$this->assertSame( 'warning', $logger->entries[0]['level'] );
		as_unschedule_all_actions( PageCards::POPULARITY_HOOK );
	}

	public function test_the_newest_and_manual_sorts(): void {
		$this->settings( new CardSettings( sort: CardSettings::NEWEST ) );
		$this->assertSame( array( 'theme:skog', 'theme:hav', 'theme:arktis' ), $this->in_order(), 'the page made last first' );

		$this->settings( new CardSettings( sort: CardSettings::MANUAL, order: array( 'theme:hav' ) ) );
		$this->assertSame( array( 'theme:hav', 'theme:arktis', 'theme:skog' ), $this->in_order(), 'the merchant\'s order, then the rest by name' );
	}

	public function test_a_collection_lists_its_first_cards(): void {
		PagePins::set( $this->product_id, array( 'theme:skog' ) );
		$this->settings( new CardSettings( collection: 2 ) );

		$listed = array();
		foreach ( PageTable::pages_of( $this->product_id ) as $page ) {
			if ( $page->in_collection ) {
				$listed[] = (string) $page->page_key;
			}
		}
		$this->assertSame( array( 'theme:arktis', 'theme:skog' ), $listed );
	}

	public function test_a_product_with_pages_writes_no_split_card_rows(): void {
		add_post_meta( $this->product_id, SplitCards::META, '12' );
		PageCards::rank( $this->product() );

		$this->assertFalse( SplitCards::has_rows( $this->product_id ) );
	}

	public function test_settings_keep_only_valid_values(): void {
		$settings = CardSettings::from_array(
			array(
				'cap'        => 0,
				'sort'       => 'random',
				'order'      => array( 'theme:hav', 'hav', 'theme:hav', 3 ),
				'collection' => -1,
			)
		);

		$this->assertSame( ( new CardSettings( order: array( 'theme:hav' ) ) )->to_array(), $settings->to_array() );
		$this->assertFalse( ( new CardSettings() )->save_to( $this->product_id ), 'the defaults are kept as none' );
		$this->assertSame( '', get_post_meta( $this->product_id, CardSettings::META_KEY, true ) );
	}

	public function test_the_themes_abilities_read_and_set_how_the_product_is_listed(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$set = wp_get_ability( Abilities::NAMESPACE . '/set-product-themes' );
		$get = wp_get_ability( Abilities::NAMESPACE . '/get-product-themes' );
		$this->assertInstanceOf( WP_Ability::class, $set );
		$this->assertInstanceOf( WP_Ability::class, $get );

		PagePins::set( $this->product_id, array( 'theme:skog' ) );
		$answer = $set->execute(
			array(
				'product_id' => $this->product_id,
				'listing'    => array( 'cap' => 1 ),
			)
		);

		$this->assertIsArray( $answer );
		$this->assertSame(
			array(
				'cap'        => 1,
				'sort'       => CardSettings::ALPHABETICAL,
				'order'      => array(),
				'collection' => CardSettings::DEFAULT_COLLECTION,
			),
			$answer['cards']['listing']
		);
		$this->assertSame(
			array(
				array(
					'page'   => 'theme:skog',
					'capped' => true,
				),
				array(
					'page'   => 'theme:arktis',
					'capped' => false,
				),
				array(
					'page'   => 'theme:hav',
					'capped' => false,
				),
			),
			$answer['cards']['order'],
			'ranked again at once'
		);
		$this->assertSame( 'skog', $answer['default_theme'], 'the pin is the page a link naming none opens on' );
		$this->assertSame( $answer['cards'], $get->execute( array( 'product_id' => $this->product_id ) )['cards'] ?? null );

		$refused = $set->execute(
			array(
				'product_id' => $this->product_id,
				'listing'    => array(
					'sort'  => CardSettings::MANUAL,
					'order' => array( 'theme:natt' ),
				),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $refused, 'the order names pages of the product' );
		$this->assertSame( CardSettings::ALPHABETICAL, CardSettings::of( $this->product_id )->sort, 'nothing is set' );
	}

	public function test_the_themes_section_saves_the_cap_sort_and_collection_cards(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		PagePins::set( $this->product_id, array( 'theme:hav' ) );
		$_POST = array(
			ProductThemesField::LISTED_FIELD     => array( 'themes' => array( 'arktis', 'hav', 'skog' ) ),
			ProductThemesField::THEMES_FIELD     => array( 'arktis', 'hav', 'skog' ),
			ProductThemesField::CAP_FIELD        => '',
			ProductThemesField::SORT_FIELD       => CardSettings::NEWEST,
			ProductThemesField::COLLECTION_FIELD => '2',
		);

		Plugin::instance()->product_themes_field()->save( $this->product_id );
		$_POST = array();

		$settings = CardSettings::of( $this->product_id );
		$this->assertNull( $settings->cap, 'empty: every card' );
		$this->assertSame( CardSettings::NEWEST, $settings->sort );
		$this->assertSame( 2, $settings->collection );
		$this->assertSame( array( 'theme:hav' ), PagePins::of( $this->product_id ), 'pins are the Pages section\'s to set' );
		$this->assertSame( array( 'theme:hav', 'theme:skog' ), array_slice( $this->in_order(), 0, 2 ), 'ranked again' );
	}

	/**
	 * The ranking job, with a logger nobody reads.
	 */
	private function job(): PageCards {
		return new PageCards( new RecordingLogger() );
	}

	/**
	 * Stores card settings and ranks the product's pages again, as saving them does.
	 *
	 * @param CardSettings $settings The settings.
	 */
	private function settings( CardSettings $settings ): void {
		$settings->save_to( $this->product_id );
		PageCards::rank( $this->product() );
	}

	/**
	 * Each page's place, by key.
	 *
	 * @return array<string, int>
	 */
	private function ranks(): array {
		$ranks = array();
		foreach ( PageTable::pages_of( $this->product_id ) as $page ) {
			$ranks[ (string) $page->page_key ] = $page->card_rank;
		}
		ksort( $ranks );
		return $ranks;
	}

	/**
	 * The cards, in their order.
	 *
	 * @return list<string>
	 */
	private function in_order(): array {
		$ranks = array_filter( $this->ranks(), static fn ( int $rank ): bool => PageRow::NOT_LISTED !== $rank );
		asort( $ranks );
		return array_map( 'strval', array_keys( $ranks ) );
	}

	/**
	 * The keys of the capped set, by key.
	 *
	 * @return list<string>
	 */
	private function capped(): array {
		$keys = array();
		foreach ( PageTable::pages_of( $this->product_id ) as $page ) {
			if ( $page->in_cap ) {
				$keys[] = (string) $page->page_key;
			}
		}
		sort( $keys );
		return $keys;
	}

	/**
	 * An order of the product, sold on a theme's page.
	 *
	 * @param string $theme    The theme key.
	 * @param int    $quantity How many.
	 * @param string $status   The order's status.
	 */
	private function order( string $theme, int $quantity, string $status ): WC_Order {
		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );
		$item = new WC_Order_Item_Product();
		$item->set_product( $this->product() );
		$item->set_quantity( $quantity );
		$item->add_meta_data( PageCheck::SOLD_THEME_META, $theme, true );
		$order->add_item( $item );
		$order->set_status( $status );
		$order->save();
		return $order;
	}
}
