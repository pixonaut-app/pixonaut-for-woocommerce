<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Pages\PageFeed;
use Pixonaut\WooCommerce\Pages\PageFeeds;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageOfferIds;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageStructuredData;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use SimpleXMLElement;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * The shopping feed of the products' pages: each page sold lists the
 * variations it sells in its theme, in the layout it opens on, as its
 * structured data describes them, and the feed is built again when what
 * a page shows changes.
 */
final class PageFeedTest extends PagesTestCase {

	/**
	 * A variation's attribute, and its values with their prices.
	 */
	private const SIZE = 'Storlek';

	private const SIZES = array(
		'30x40' => '199',
		'50x70' => '299',
	);

	/**
	 * The layouts of a themed poster: with a picture, and without.
	 */
	private const LAYOUTS = array(
		'med'  => 'Med bild',
		'utan' => 'Utan bild',
	);

	private WC_Product_Variable $poster;

	/**
	 * Its variations, by size.
	 *
	 * @var array<string, WC_Product_Variation>
	 */
	private array $variations = array();

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		PageTexts::forget();
		as_unschedule_all_actions( PageFeeds::ACTION );
		delete_option( Schema::FEEDS_OPTION );
	}

	public function tear_down(): void {
		as_unschedule_all_actions( PageFeeds::ACTION );
		delete_option( Schema::FEEDS_OPTION );
		$file = PageFeeds::file( PageTable::SITE_LANG );
		if ( null !== $file && is_file( $file ) ) {
			wp_delete_file( $file );
		}
		PageTexts::forget();
		parent::tear_down();
	}

	public function test_each_page_sold_lists_each_variation_in_its_theme_once_in_its_group(): void {
		$this->poster_in( array( 'hav', 'arktis', 'skog' ) );
		$next_queued = null;
		$watch       = function ( array $item ) use ( &$next_queued ): array {
			$next_queued ??= $this->queued_within( PageFeeds::REFRESH_SECONDS );
			return $item;
		};
		add_filter( 'pixonaut_wc_pages_feed_item', $watch );

		$items = $this->built();
		remove_filter( 'pixonaut_wc_pages_feed_item', $watch );

		$this->assertTrue( $next_queued, 'the next build is queued as a build starts, so a build that dies leaves one' );

		$group = PageOfferIds::group( $this->poster->get_id(), 'med' );
		$ids   = array_column( $items, 'id' );
		$this->assertSame( array_unique( $ids ), $ids, 'no id twice' );
		$expected = array();
		foreach ( array( 'hav', 'arktis' ) as $theme ) {
			foreach ( $this->variations as $variation ) {
				$expected[] = $variation->get_id() . '-' . $theme . '-med';
			}
		}
		$this->assertEqualsCanonicalizing( $expected, $ids, 'each variation in each theme sold, in the layout the page opens on; no unchecked theme, no other layout' );
		$this->assertSame( array( $group ), array_values( array_unique( array_column( $items, 'item_group_id' ) ) ) );
		$havet = $this->item( $items, $this->variations['30x40']->get_id() . '-hav-med' );
		$this->assertSame( 'Havet', $havet['pattern'] );
		$this->assertSame( '30x40', $havet['size'] );
		$this->assertSame( 'Havet – ' . self::PRODUCT_NAME . ', 30x40', $havet['title'] );
		$this->assertSame( 'new', $havet['condition'] );
		$this->assertSame( 'no', $havet['identifier_exists'] );
		$this->assertGreaterThanOrEqual( count( $items ), PageFeeds::built()['']['items'], 'the count kept' );
	}

	public function test_an_items_landing_page_describes_it_with_the_same_price_and_stock(): void {
		$this->poster_in( array( 'hav', 'arktis' ) );
		$this->variations['50x70']->set_sale_price( '249' );
		$this->variations['50x70']->save();
		$this->variations['30x40']->set_stock_status( 'outofstock' );
		$this->variations['30x40']->save();

		$items = $this->built();

		$this->assertNotEmpty( $items );
		foreach ( $items as $item ) {
			$page = PageTable::by_slug( (string) basename( (string) wp_parse_url( $item['link'], PHP_URL_PATH ) ) );
			$this->assertInstanceOf( PageRow::class, $page );
			$this->assertNull( $this->open( $item['link'] ), 'the link opens its page' );
			$shown = PageRequest::shown();
			$this->assertInstanceOf( PageRow::class, $shown );
			$described = $this->variant( $shown, $item['id'] );
			$this->assertSame( $described['url'], $item['link'] );
			$this->assertSame( $described['offers']['price'] . ' ' . get_woocommerce_currency(), $item['price'] );
			$this->assertSame( 'https://schema.org/' . ( 'in_stock' === $item['availability'] ? 'InStock' : 'OutOfStock' ), $described['offers']['availability'] );
			$this->assertSame( $item['item_group_id'], PageOfferIds::group( $this->poster->get_id(), 'med' ) );
		}
		$this->assertSame( '249.00 ' . get_woocommerce_currency(), $this->item( $items, $this->variations['50x70']->get_id() . '-hav-med' )['price'], 'the price the page sells at' );
		$this->assertSame( 'out_of_stock', $this->item( $items, $this->variations['30x40']->get_id() . '-arktis-med' )['availability'] );
	}

	public function test_a_change_builds_the_feed_again_after_it(): void {
		$this->poster_in( array( 'hav', 'arktis' ) );
		$this->built();
		$this->assertFalse( $this->queued_within( PageFeeds::DELAY_SECONDS ), 'only the daily build waits' );

		$this->variations['30x40']->set_regular_price( '219' );
		$this->variations['30x40']->save();
		PagePurge::flush();

		$this->assertTrue( $this->queued_within( PageFeeds::MIN_INTERVAL_SECONDS ), 'a build is queued' );
		$this->assertSame( '219.00 ' . get_woocommerce_currency(), $this->item( $this->built(), $this->variations['30x40']->get_id() . '-hav-med' )['price'] );

		( new ProductThemes( sides: self::sides(), themes: $this->looks( array( 'hav' ) ), layouts: $this->layouts(), configs: array( $this->poster->get_id() => array( 'hav' ) ) ) )->save_to( $this->poster );
		PageRows::project( $this->poster );
		$this->assertSame( array(), array_filter( array_column( $this->built(), 'id' ), static fn ( string $id ): bool => str_contains( $id, '-arktis-' ) ), 'a theme no longer sold leaves the feed' );
	}

	public function test_a_feed_that_cannot_be_read_keeps_its_last_file(): void {
		$this->poster_in( array( 'hav', 'arktis' ) );
		$first = count( $this->built() );
		$file  = (string) PageFeeds::file( PageTable::SITE_LANG );
		$kept  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the feed's file.
		$count = PageFeeds::built()['']['items'];
		$this->assertGreaterThan( 0, $first );
		$this->variations['30x40']->set_regular_price( '219' );
		$this->variations['30x40']->save();
		$missing = static fn ( string $query ): string => str_starts_with( $query, 'SELECT page.* FROM ' . PageTable::table() . ' ' ) ? str_replace( PageTable::table(), PageTable::table() . '_missing', $query ) : $query;
		add_filter( 'query', $missing );
		global $wpdb;
		$shown = $wpdb->suppress_errors();

		PageRequest::forget();
		PageFeeds::build_all();
		$wpdb->suppress_errors( $shown );
		remove_filter( 'query', $missing );

		$this->assertSame( $kept, (string) file_get_contents( $file ), 'the last good feed stays' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the feed's file.
		$this->assertSame( $count, PageFeeds::built()['']['items'], 'its count kept' );
		$this->assertTrue( $this->queued_within( PageFeeds::MIN_INTERVAL_SECONDS ), 'the build runs again soon, not only the next day' );
		$this->assertSame( array(), $this->writing(), 'no half-written file left' );
	}

	public function test_a_build_started_over_by_a_later_one_puts_nothing_in_place(): void {
		$this->poster_in( array( 'hav', 'arktis' ) );
		$this->built();
		$file  = (string) PageFeeds::file( PageTable::SITE_LANG );
		$kept  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the feed's file.
		$built = PageFeeds::built()['']['built'];
		$this->variations['30x40']->set_regular_price( '219' );
		$this->variations['30x40']->save();
		$later = static function ( array $item ): array {
			$state        = (array) get_option( Schema::FEEDS_OPTION, array() );
			$state['ran'] = time() + PageFeeds::MIN_INTERVAL_SECONDS;
			update_option( Schema::FEEDS_OPTION, $state, false );
			return $item;
		};
		add_filter( 'pixonaut_wc_pages_feed_item', $later );

		PageRequest::forget();
		PageFeeds::build_all();
		remove_filter( 'pixonaut_wc_pages_feed_item', $later );

		$this->assertSame( $kept, (string) file_get_contents( $file ), 'the later build publishes, not this one' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the feed's file.
		$this->assertSame( $built, PageFeeds::built()['']['built'], 'nothing recorded' );
		$this->assertSame( array(), $this->writing(), 'its own file deleted' );
	}

	public function test_a_layouts_page_lists_its_own_layout(): void {
		$product = new WC_Product_Simple();
		$product->set_name( 'Syskontröja' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '249' );
		$product->save();
		$looks    = array();
		$siblings = array(
			'storasyster' => 'Storasyster',
			'storebror'   => 'Storebror',
		);
		foreach ( $siblings as $handle => $name ) {
			$looks[ $handle ] = array(
				'name'   => $name,
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		( new ProductThemes( sides: self::sides(), layouts: $looks ) )->save_to( $product );
		PageRows::project( $product );

		$page = PageTable::page( $product->get_id(), PageKey::layout( 'storebror' ) );
		$this->assertInstanceOf( PageRow::class, $page );
		$items = PageFeed::items( $page );

		$this->assertSame( array( $product->get_id() . '-storebror' ), array_column( $items, 'id' ) );
		$this->assertSame( $product->get_id() . '-storebror', $items[0]['item_group_id'] );
		$this->assertArrayNotHasKey( 'pattern', $items[0], 'no theme' );
		$this->assertSame( PageUrls::of_row( $page ), $items[0]['link'] );
	}

	public function test_a_filter_adds_fields_but_keeps_the_pages_own(): void {
		$this->poster_in( array( 'hav' ) );
		$filter = static function ( array $item ): array {
			$item['brand'] = 'Personlig Present';
			$item['price'] = '1.00 SEK';
			$item['g:bad'] = 'dropped';
			return $item;
		};
		add_filter( 'pixonaut_wc_pages_feed_item', $filter );
		$items = PageFeed::items( $this->page( 'hav', $this->poster->get_id() ) );
		remove_filter( 'pixonaut_wc_pages_feed_item', $filter );

		$this->assertSame( 'Personlig Present', $items[0]['brand'] );
		$this->assertSame( '199.00 ' . get_woocommerce_currency(), $items[0]['price'] );
		$this->assertArrayNotHasKey( 'g:bad', $items[0] );
	}

	public function test_google_for_woocommerce_syncs_no_product_with_pages(): void {
		$this->poster_in( array( 'hav' ) );
		$plain = new WC_Product_Simple();
		$plain->set_name( 'Mugg' );
		$plain->set_status( 'publish' );
		$plain->save();

		$products = array( $this->poster, $this->variations['30x40'], $plain );

		$before = apply_filters( 'woocommerce_gla_get_sync_ready_products_pre_filter', $products ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Google for WooCommerce's filter.
		$this->built();
		$ready = apply_filters( 'woocommerce_gla_get_sync_ready_products_pre_filter', $products ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- Google for WooCommerce's filter.

		$this->assertSame( $products, $before, 'before any feed is built, every product syncs' );
		$this->assertSame( array( $plain ), $ready );
	}

	/**
	 * A variable poster in its sizes, selling these themes (the third not
	 * checked yet) in two layouts.
	 *
	 * @param string[] $themes Theme keys.
	 * @phpstan-param list<string> $themes
	 */
	private function poster_in( array $themes ): void {
		$product   = new WC_Product_Variable();
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( self::SIZE );
		$attribute->set_options( array_keys( self::SIZES ) );
		$attribute->set_variation( true );
		$attribute->set_visible( true );
		$product->set_name( self::PRODUCT_NAME );
		$product->set_attributes( array( $attribute ) );
		$product->set_status( 'publish' );
		$product->save();
		foreach ( self::SIZES as $size => $price ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( sanitize_title( self::SIZE ) => $size ) );
			$variation->set_regular_price( $price );
			$variation->save();
			$this->variations[ $size ] = $variation;
		}
		$reloaded = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product_Variable::class, $reloaded );
		$this->poster = $reloaded;
		$looks        = $this->looks( $themes );
		$ready        = array_keys( array_filter( $looks, static fn ( array $look ): bool => ProductThemes::SOLD === $look['state'] ) );
		( new ProductThemes( sides: self::sides(), themes: $looks, layouts: $this->layouts(), configs: array( $product->get_id() => $ready ) ) )->save_to( $this->poster );
		PageRows::project( $this->poster );
	}

	/**
	 * Themes as a record holds them, the third not checked yet.
	 *
	 * @param string[] $themes Theme keys.
	 * @phpstan-param list<string> $themes
	 * @return array<string, array{name: string, state: string, reason: string|null}>
	 */
	private function looks( array $themes ): array {
		$looks = array();
		foreach ( $themes as $at => $key ) {
			$unchecked     = 2 === $at;
			$looks[ $key ] = array(
				'name'   => self::NAMES[ $key ],
				'state'  => $unchecked ? ProductThemes::UNAVAILABLE : ProductThemes::SOLD,
				'reason' => $unchecked ? ProductThemes::NOT_READY : null,
			);
		}
		return $looks;
	}

	/**
	 * The poster's layouts as a record holds them.
	 *
	 * @return array<string, array{name: string, state: string, reason: string|null}>
	 */
	private function layouts(): array {
		$sold = array();
		foreach ( self::LAYOUTS as $handle => $name ) {
			$sold[ $handle ] = array(
				'name'   => $name,
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		return $sold;
	}

	/**
	 * Builds the feeds, as the job does, and reads the shop's language's items.
	 *
	 * @return list<array<string, string>>
	 */
	private function built(): array {
		PageRequest::forget();
		PageFeeds::build_all();
		$file = PageFeeds::file( PageTable::SITE_LANG );
		$this->assertIsString( $file );
		$this->assertFileExists( $file );
		$xml = simplexml_load_string( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the feed's file.
		$this->assertInstanceOf( SimpleXMLElement::class, $xml );
		$items = array();
		foreach ( $xml->channel->item as $item ) {
			$fields = array();
			foreach ( $item->children( PageFeed::XML_NAMESPACE ) as $name => $value ) {
				$fields[ (string) $name ] = (string) $value;
			}
			$items[] = $fields;
		}
		// Other tests' products stay out: only the poster's items are read.
		return array_values( array_filter( $items, fn ( array $item ): bool => str_starts_with( $item['item_group_id'], $this->poster->get_id() . '-' ) ) );
	}

	/**
	 * An item of the feed by its id.
	 *
	 * @param list<array<string, string>> $items The items.
	 * @param string                      $id    Its id.
	 * @return array<string, string>
	 */
	private function item( array $items, string $id ): array {
		foreach ( $items as $item ) {
			if ( $item['id'] === $id ) {
				return $item;
			}
		}
		$this->fail( 'no item ' . $id );
	}

	/**
	 * The variant of an open page's structured data with an item's id.
	 *
	 * @param PageRow $page The page.
	 * @param string  $id   The item's id.
	 * @return array<string, mixed>
	 */
	private function variant( PageRow $page, string $id ): array {
		$product = wc_get_product( get_queried_object_id() );
		$this->assertInstanceOf( WC_Product::class, $product );
		foreach ( PageStructuredData::of( $product, $page ) as $group ) {
			foreach ( $group['hasVariant'] as $variant ) {
				if ( str_ends_with( (string) ( $variant['@id'] ?? '' ), '#item-' . $id ) ) {
					return $variant;
				}
			}
		}
		$this->fail( 'the page does not describe ' . $id );
	}

	/**
	 * The feeds' files being written, as a build leaves them.
	 *
	 * @return list<string>
	 */
	private function writing(): array {
		$files = glob( dirname( (string) PageFeeds::file( PageTable::SITE_LANG ) ) . '/*.writing' );
		return false === $files ? array() : $files;
	}

	/**
	 * Whether a build waits to start within some seconds.
	 *
	 * @param int $seconds Seconds from now.
	 */
	private function queued_within( int $seconds ): bool {
		$next = as_next_scheduled_action( PageFeeds::ACTION, array(), PageFeeds::GROUP );
		return WaitingJob::exists( PageFeeds::ACTION, array(), PageFeeds::GROUP ) && is_int( $next ) && $next <= time() + $seconds;
	}
}
