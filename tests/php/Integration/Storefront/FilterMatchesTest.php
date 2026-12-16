<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Storefront;

use Pixonaut\WooCommerce\Catalogue\FilterDataRefresh;
use Pixonaut\WooCommerce\Catalogue\FilterIndex;
use Pixonaut\WooCommerce\Catalogue\FilterOffers;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Catalogue\SplitListing;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Storefront\AttributeDependencies;
use Pixonaut\WooCommerce\Storefront\FilterMatches;
use Pixonaut\WooCommerce\Storefront\OpeningChoice;
use Pixonaut\WooCommerce\Storefront\QueryNames;
use Pixonaut\WooCommerce\Tests\Support\FreshRequest;
use Pixonaut\WooCommerce\Tests\Support\SplitPosters;
use Pixonaut\WooCommerce\Tests\Support\TurningClock;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Query;
use WP_UnitTestCase;

/**
 * A poster sold bare, framed in oak or black, or with a black hanger, in
 * two sizes; the frame colour applies only to the framed and the hanger
 * variations. A print beside it is sold bare in 30x40 at 199 and framed in
 * oak in 50x70 at 350.
 */
final class FilterMatchesTest extends WP_UnitTestCase {

	use SplitPosters;

	/**
	 * The attribute the poster is listed by.
	 */
	private const PICTURE = 'Inramning';

	private const SIZE = 'Storlek';

	private const COLOUR = 'Ramfärg';

	private const PRICE_LOW = '299';

	private const PRICE_HIGH = '391';

	/** Where WooCommerce keeps its product version. */
	private const PRODUCT_VERSION_TRANSIENT = 'product-transient-version';

	/**
	 * WooCommerce's reader of the Product Filters block's data, which it keeps internal.
	 */
	private const FILTER_DATA_PROVIDER = 'Automattic\\WooCommerce\\Internal\\ProductFilters\\FilterDataProvider';

	/**
	 * WooCommerce's clauses for the Product Filters block's filters, which it keeps internal.
	 */
	private const QUERY_CLAUSES = 'Automattic\\WooCommerce\\Internal\\ProductFilters\\QueryClauses';

	/**
	 * Hanger or bare, in oak.
	 */
	private const HANGER_OR_BARE_IN_OAK = array(
		'filter_inramning' => 'hangare,ingen',
		'filter_ramfarg'   => 'ek',
	);

	private WC_Product $poster;

	private WC_Product $skog;

	public function set_up(): void {
		parent::set_up();
		$this->attribute( self::PICTURE, array( 'Ingen', 'Ram', 'Hängare' ) );
		$this->attribute( self::SIZE, array( '30x40', '50x70' ) );
		$this->attribute( self::COLOUR, array( 'Ek', 'Svart' ) );
		$category = wp_insert_term( 'Tavlor', 'product_cat' );
		$this->assertIsArray( $category );
		$this->category = (int) $category['term_id'];
		delete_transient( 'pixonaut_wc_attribute_dependencies' );

		$this->poster = $this->product(
			'Safari',
			array(
				array( '30x40', 'ingen', '', '199' ),
				array( '50x70', 'ingen', '', '299' ),
				array( '30x40', 'ram', 'ek', '349' ),
				array( '30x40', 'ram', 'svart', '349' ),
				array( '50x70', 'ram', 'ek', '499' ),
				array( '50x70', 'hangare', 'svart', '450' ),
			)
		);
		$this->skog   = $this->product(
			'Skog',
			array(
				array( '30x40', 'ingen', '', '199' ),
				array( '50x70', 'ram', 'ek', '350' ),
			)
		);
	}

	public function tear_down(): void {
		FreshRequest::forget_filter_reads();
		$this->tear_down_posters();
		update_option( Settings::OPTION, array() );
		$_GET = array();
		$this->forget_chosen_filters();
		parent::tear_down();
	}

	public function test_a_bare_choice_with_a_frame_colour_lists_what_is_sold_bare(): void {
		$listed = $this->shop(
			array(
				'filter_inramning' => 'ingen',
				'filter_ramfarg'   => 'ek',
			)
		);

		$this->assertEqualsCanonicalizing( array( $this->poster->get_id(), $this->skog->get_id() ), $listed['ids'], 'the frame colour does not apply to what is sold bare' );
	}

	public function test_a_colour_without_a_framing_chosen_lists_only_what_comes_in_it(): void {
		$this->assertEqualsCanonicalizing( array( $this->poster->get_id(), $this->skog->get_id() ), $this->shop( array( 'filter_ramfarg' => 'ek' ) )['ids'], 'both are framed in oak; neither is bare in oak' );
		$this->assertSame(
			array(),
			$this->shop(
				array(
					'filter_ramfarg'   => 'ek',
					'filter_inramning' => 'hangare',
				)
			)['ids'],
			'the only hanger is black'
		);
	}

	public function test_hanger_and_bare_with_a_colour_list_every_bare_card_and_the_hangers_in_that_colour(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
		$sea = $this->sea();

		$listed = $this->shop( self::HANGER_OR_BARE_IN_OAK );

		$this->assertSame( 4, $listed['found'], 'each product\'s bare card and the sea\'s oak hanger; the safari\'s hanger is black' );
		$this->assertEqualsCanonicalizing(
			array(
				array(
					'attribute_pa_inramning' => 'ingen',
					'attribute_pa_storlek'   => '30x40',
				),
				array(
					'attribute_pa_inramning' => 'hangare',
					'attribute_pa_storlek'   => '50x70',
					'attribute_pa_ramfarg'   => 'ek',
				),
			),
			array_map( array( $this, 'chosen' ), $listed['card_links'][ $sea->get_id() ] ?? array() ),
			'the bare card opens bare, the hanger in oak'
		);
		$this->assertCount( 1, $listed['card_links'][ $this->poster->get_id() ] ?? array(), 'the safari\'s bare card' );
		$this->assertCount( 1, $listed['card_links'][ $this->skog->get_id() ] ?? array(), 'the forest\'s bare card' );
	}

	public function test_values_of_one_attribute_combine_with_or_and_attributes_with_and(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
		$bare_or_hanger_in_50x70 = array(
			'filter_inramning' => 'ingen,hangare',
			'filter_storlek'   => '50x70',
		);

		$this->assertSame( 2, $this->shop( $bare_or_hanger_in_50x70 )['found'], 'the safari\'s bare and hanger cards; the forest is bare only in 30x40' );
		$this->assertSame( 1, $this->shop( array_merge( $bare_or_hanger_in_50x70, array( 'max_price' => '400' ) ) )['found'], 'the hanger costs 450' );
		$this->assertSame(
			2,
			$this->shop(
				array(
					'filter_storlek' => '30x40,50x70',
					'max_price'      => '300',
				)
			)['found'],
			'each product\'s bare card, at 199 or 299'
		);
	}

	public function test_each_values_count_is_the_listing_with_that_value_chosen(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
		$this->sea();

		$this->assert_counts_follow_the_listing( self::HANGER_OR_BARE_IN_OAK );
	}

	public function test_a_poster_never_sold_in_the_colour_keeps_its_bare_card(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
		$fell   = $this->product(
			'Fjäll',
			array(
				array( '30x40', 'ingen', '', '199' ),
				array( '50x70', 'ram', 'svart', '350' ),
			),
			array( 'svart' )
		);
		$meadow = $this->product( 'Äng', array( array( '30x40', 'ingen', '', '199' ) ), null );

		foreach ( array( 'no', 'yes' ) as $lookup ) {
			update_option( 'woocommerce_attribute_lookup_enabled', $lookup );
			$listed = $this->shop( self::HANGER_OR_BARE_IN_OAK );
			$this->assertEqualsCanonicalizing( array( $this->poster->get_id(), $this->skog->get_id(), $fell->get_id(), $meadow->get_id() ), $listed['ids'], "lookup table {$lookup}: neither the fell nor the meadow holds oak; both are sold bare" );
			$this->assertSame( 4, $listed['found'], "lookup table {$lookup}: each bare card" );
			$this->assert_counts_follow_the_listing( self::HANGER_OR_BARE_IN_OAK );
		}
		delete_option( 'woocommerce_attribute_lookup_enabled' );
	}

	public function test_a_colour_every_variation_of_a_product_sets_is_not_waived_for_it(): void {
		$beach = $this->product(
			'Strand',
			array(
				array( '30x40', 'ingen', 'svart', '199' ),
				array( '30x40', 'ram', 'svart', '349' ),
			)
		);

		$listed = $this->shop(
			array(
				'filter_inramning' => 'ingen',
				'filter_ramfarg'   => 'ek',
			)
		);

		$this->assertNotContains( $beach->get_id(), $listed['ids'], 'the beach is bare in black, not in oak' );
		$this->assertEqualsCanonicalizing( array( $this->poster->get_id(), $this->skog->get_id() ), $listed['ids'] );
	}

	public function test_a_card_listed_by_the_colour_alone_keeps_the_bare_card(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::COLOUR ], SplitListing::ON );
		$bare_or_framed_in_oak = array(
			'filter_inramning' => 'ingen,ram',
			'filter_ramfarg'   => 'ek',
		);

		$this->assertSame( 4, $this->shop( $bare_or_framed_in_oak )['found'], 'each product\'s bare card, holding no colour, and its oak card' );
		$this->assertSame( 2, $this->shop( self::HANGER_OR_BARE_IN_OAK )['found'], 'each bare card; the oak cards are framed' );
		$this->assert_counts_follow_the_listing( $bare_or_framed_in_oak );
	}

	public function test_a_size_and_a_price_list_only_products_with_that_size_in_the_range(): void {
		$listed = $this->shop(
			array(
				'filter_storlek' => '30x40',
				'min_price'      => self::PRICE_LOW,
				'max_price'      => self::PRICE_HIGH,
			)
		);

		$this->assertSame( array( $this->poster->get_id() ), $listed['ids'], 'the print\'s 30x40 is 199, its 350 is 50x70' );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 1,
				$this->term( '50x70' ) => 2,
			),
			$this->counts(
				'pa_storlek',
				array(
					'min_price' => self::PRICE_LOW,
					'max_price' => self::PRICE_HIGH,
				)
			),
			'the price counts with the values: 50x70 bare at 299, and the print framed at 350'
		);
	}

	public function test_each_card_counts_and_the_counts_follow_the_filters(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );

		$unfiltered = $this->counts( 'pa_storlek', array() );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 3,
				$this->term( '50x70' ) => 4,
			),
			$unfiltered,
			'the poster\'s bare and framed cards in 30x40, all three in 50x70, and the print once in each'
		);

		$oak = $this->counts( 'pa_storlek', array( 'filter_ramfarg' => 'ek' ) );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 1,
				$this->term( '50x70' ) => 2,
			),
			$oak,
			'oak takes away the bare and the hanger cards'
		);
		$this->assertSame( 2, $this->shop( array( 'filter_ramfarg' => 'ek' ) )['found'], 'the poster\'s framed card and the print\'s' );
		$this->assertSame(
			1,
			$this->shop(
				array(
					'filter_ramfarg' => 'ek',
					'filter_storlek' => '30x40',
				)
			)['found']
		);
		$this->assertSame(
			2,
			$this->shop(
				array(
					'filter_ramfarg' => 'ek',
					'filter_storlek' => '50x70',
				)
			)['found']
		);

		$framing = $this->counts( 'pa_inramning', array( 'filter_ramfarg' => 'ek' ) );
		$this->assertSame( 2, $framing[ $this->term( 'ingen' ) ] ?? null, 'bare chosen beside oak keeps the bare cards: the colour does not apply to them' );
		$this->assertArrayNotHasKey( $this->term( 'hangare' ), $framing, 'the hanger is only black' );
		$this->assertSame( 2, $framing[ $this->term( 'ram' ) ] ?? null );
		$this->assertSame(
			2,
			$this->shop(
				array(
					'filter_ramfarg'   => 'ek',
					'filter_inramning' => 'ram',
				)
			)['found']
		);

		$colour = $this->counts( 'pa_ramfarg', array( 'filter_inramning' => 'hangare' ) );
		$this->assertSame( array( $this->term( 'svart' ) => 1 ), $colour );
	}

	public function test_the_counts_list_the_products_woocommerce_read_for_its_price_filter_first(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
		$this->go_to_listing( array() );
		global $wp_query;
		// The filter blocks' query, as they read it: published products, paged by nothing of its own.
		$query_vars = array_merge( $wp_query->query_vars, array( 'post_status' => 'publish' ) );
		unset( $query_vars['nopaging'] );
		// The price filter's read runs the same query with no results, and WordPress keeps that answer for it.
		$this->read_filtered_price( $query_vars );

		$counts = apply_filters( 'woocommerce_pre_product_filter_data', null, 'attribute', $query_vars, array( 'taxonomy' => 'pa_storlek' ) );
		$this->assertIsArray( $counts );
		ksort( $counts );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 3,
				$this->term( '50x70' ) => 4,
			),
			$counts
		);
	}

	public function test_an_attribute_listed_while_filtered_counts_its_cards_only_while_chosen(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::FILTERED );

		$this->assertSame(
			array(
				$this->term( '30x40' ) => 2,
				$this->term( '50x70' ) => 2,
			),
			$this->counts( 'pa_storlek', array() ),
			'each product once while no framing is chosen'
		);
		$this->assertSame( 2, $this->shop( array() )['found'] );
		$this->assertSame(
			array(
				$this->term( 'ingen' )   => 2,
				$this->term( 'ram' )     => 2,
				$this->term( 'hangare' ) => 1,
			),
			$this->counts( 'pa_inramning', array() ),
			'a framing chosen shows each product\'s card of it'
		);
		$this->assertSame( 2, $this->shop( array( 'filter_inramning' => 'ram' ) )['found'] );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 1,
				$this->term( '50x70' ) => 2,
			),
			$this->counts( 'pa_storlek', array( 'filter_inramning' => 'ram' ) )
		);
	}

	public function test_several_values_of_an_attribute_listed_while_filtered_list_and_count_each_design_once(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::FILTERED );
		$every_framing = array( 'filter_inramning' => 'ingen,ram,hangare' );

		$listed = $this->shop( $every_framing );
		$links  = array_merge( ...array_values( $listed['card_links'] ) );
		$this->assertSame( 2, $listed['found'], 'each poster once: its framings chosen are one design' );
		$this->assertCount( $listed['found'], array_unique( $links ), 'each card once, though the product holds every chosen value' );
		// The attribute orders its values by name: Hängare, Ingen, Ram; the forest sells no hanger.
		$first = array(
			$this->poster->get_id() => 'hangare',
			$this->skog->get_id()   => 'ingen',
		);
		foreach ( $listed['card_links'] as $product_id => $product_links ) {
			wp_parse_str( (string) wp_parse_url( $product_links[0], PHP_URL_QUERY ), $chosen );
			$this->assertSame( $first[ $product_id ] ?? null, $chosen['inramning'] ?? null, "{$product_links[0]} opens on the first framing chosen it sells, in the attribute's order" );
		}
		$this->assert_counts_follow_the_listing( $every_framing );
		$this->assert_counts_follow_the_listing( $every_framing + array( 'filter_storlek' => '50x70' ) );
	}

	public function test_the_counts_keep_the_blocks_other_filters_and_their_query_types(): void {
		$sold_out = new WC_Product_Simple();
		$sold_out->set_name( 'Slutsåld' );
		$sold_out->set_status( 'publish' );
		$sold_out->set_category_ids( array( $this->category ) );
		$sold_out->set_attributes( array( $this->plain_attribute( self::SIZE, '30x40' ) ) );
		$sold_out->set_regular_price( '100' );
		$sold_out->set_stock_status( 'outofstock' );
		$sold_out->save();

		$this->assertSame( 3, $this->counts( 'pa_storlek', array() )[ $this->term( '30x40' ) ] ?? null, 'both posters and the sold-out one' );
		$this->assertSame( 2, $this->counts( 'pa_storlek', array( 'filter_stock_status' => 'instock' ) )[ $this->term( '30x40' ) ] ?? null, 'the stock filter stays on' );

		$all = array(
			'filter_inramning'     => 'ram',
			'query_type_inramning' => 'and',
		);
		$this->assertSame(
			array(
				$this->term( 'ingen' )   => 2,
				$this->term( 'ram' )     => 2,
				$this->term( 'hangare' ) => 1,
			),
			$this->counts( 'pa_inramning', $all, false ),
			'with "and", a product counts for a value only while it holds every chosen one too: the print has no hanger'
		);
	}

	public function test_a_grouped_product_matches_a_price_any_of_its_children_has(): void {
		$cheap = $this->child( '100' );
		$dear  = $this->child( '500' );
		$group = new WC_Product_Grouped();
		$group->set_name( 'Paket' );
		$group->set_status( 'publish' );
		$group->set_category_ids( array( $this->category ) );
		$group->set_attributes( array( $this->plain_attribute( self::SIZE, '30x40' ) ) );
		$group->set_children( array( $cheap->get_id(), $dear->get_id() ) );
		$group->save();

		$range = array(
			'min_price' => '450',
			'max_price' => '600',
		);
		$this->assertContains( $group->get_id(), $this->shop( $range )['ids'] );
		$this->assertSame( 1, $this->counts( 'pa_storlek', $range )[ $this->term( '30x40' ) ] ?? null, 'the group\'s 500 child; no 30x40 variation costs that much' );
	}

	public function test_a_card_opens_on_the_size_and_a_price_the_filters_chose(): void {
		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);

		$link = $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '';

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ingen',
			),
			$this->chosen( $link ),
			'the cheapest 30x40 in range; the default 50x70 costs 299 bare, but is not the size chosen'
		);
		$this->assertSame( '199', $this->opened_price( $link ), 'the page opens on that variation' );
	}

	public function test_of_several_matching_variations_the_defaults_choose(): void {
		$this->set_defaults(
			array(
				'pa_inramning' => 'ram',
				'pa_ramfarg'   => 'svart',
			)
		);

		$link = $this->shop(
			array(
				'filter_storlek' => '30x40',
				'max_price'      => self::PRICE_HIGH,
			)
		)['links'][ $this->poster->get_id() ] ?? '';

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'svart',
			),
			$this->chosen( $link ),
			'framed in black, as the defaults, over the cheaper bare one'
		);
		$this->assertSame( '349', $this->opened_price( $link ) );
	}

	public function test_a_frame_and_colour_filter_opens_on_a_framed_oak_variation(): void {
		$filters = array(
			'filter_inramning' => 'ram',
			'filter_ramfarg'   => 'ek',
		);

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'ek',
			),
			$this->chosen( $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '' ),
			'the cheaper size without a default'
		);

		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );
		$link = $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '';
		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '50x70',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'ek',
			),
			$this->chosen( $link ),
			'the default size'
		);
		$this->assertSame( '499', $this->opened_price( $link ) );
	}

	public function test_each_card_opens_on_its_own_matching_variation(): void {
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );

		$links = $this->shop(
			array(
				'filter_storlek' => '30x40',
				'max_price'      => self::PRICE_HIGH,
			)
		)['card_links'];

		$this->assertSame(
			array(
				array(
					'attribute_pa_inramning' => 'ingen',
					'attribute_pa_storlek'   => '30x40',
				),
				array(
					'attribute_pa_inramning' => 'ram',
					'attribute_pa_storlek'   => '30x40',
					'attribute_pa_ramfarg'   => 'ek',
				),
			),
			array_map( array( $this, 'chosen' ), $links[ $this->poster->get_id() ] ?? array() ),
			'the bare card and the framed one, the card\'s value first; the hanger is 50x70 only'
		);
	}

	public function test_a_variation_is_chosen_only_when_its_link_opens_on_one_matching_the_filters(): void {
		$sea = $this->product(
			'Hav',
			array(
				array( '', 'ingen', '', '499' ),
				array( '30x40', 'ingen', '', '199' ),
				array( '30x40', 'ram', 'ek', '349' ),
			)
		);

		$link = $this->shop(
			array(
				'filter_storlek' => '30x40',
				'max_price'      => self::PRICE_HIGH,
			)
		)['links'][ $sea->get_id() ] ?? '';

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'ek',
			),
			$this->chosen( $link ),
			'bare in 30x40 opens on the bare one in any size, at 499'
		);
		$this->assertSame( '349', $this->opened_price( $link, $sea ) );
	}

	public function test_a_value_a_filter_overrides_does_not_count_as_agreeing_with_the_defaults(): void {
		$sea = $this->product(
			'Hav',
			array(
				array( '', 'ingen', '', '199' ),
				array( '30x40', 'ram', 'ek', '349' ),
			)
		);
		$sea->set_default_attributes(
			array(
				'pa_storlek'   => '50x70',
				'pa_inramning' => 'ram',
			)
		);
		$sea->save();

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'ek',
			),
			$this->chosen( $this->shop( array( 'filter_storlek' => '30x40' ) )['links'][ $sea->get_id() ] ?? '' ),
			'the bare one in any size opens in 30x40, not the default 50x70: the frame agrees with a default'
		);
	}

	public function test_without_a_filter_a_card_links_to_the_product_itself(): void {
		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );

		$this->assertSame( (string) get_permalink( $this->poster->get_id() ), $this->shop( array() )['links'][ $this->poster->get_id() ] ?? '' );
	}

	public function test_the_theme_reads_which_attribute_a_dependent_one_applies_under(): void {
		$this->assertSame(
			array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ) ),
			apply_filters( AttributeDependencies::FILTER, array() )
		);
		$this->assertSame(
			array(
				'pa_other'   => array( 'pa_size' => array( 'l' ) ),
				'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ),
			),
			apply_filters( AttributeDependencies::FILTER, array( 'pa_other' => array( 'pa_size' => array( 'l' ) ) ) ),
			'added to what another callback answered'
		);
	}

	public function test_the_dependencies_read_the_values_kept_of_each_product(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		FreshRequest::forget_filter_reads();
		delete_transient( 'pixonaut_wc_attribute_dependencies' );
		global $wpdb;
		// Every hanger written past WooCommerce, which changes nothing a kept read's stamp sees.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the test's own variations.
		$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_value = 'ram' WHERE meta_key = 'attribute_pa_inramning' AND meta_value = 'hangare'" );
		wp_cache_flush_runtime();
		$kept = count( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . Schema::FILTER_INDEX_PREFIX ) . '%' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- what is kept, as stored.

		$this->assertSame(
			array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ) ),
			apply_filters( AttributeDependencies::FILTER, array() ),
			'as kept: the hangers were changed past WooCommerce'
		);
		FilterIndex::keep();
		$this->assertCount( $kept, (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . Schema::FILTER_INDEX_PREFIX ) . '%' ) ), 'nothing more kept by reading every product' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- what is kept, as stored.
	}

	public function test_the_dependencies_are_served_as_kept_after_a_change_and_follow_it_once_the_job_has_run(): void {
		$this->settle();
		$under = array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ) );
		$this->assertSame( $under, AttributeDependencies::store() );
		FreshRequest::forget_filter_reads();
		update_option( Schema::FILTER_DATA_DUE_OPTION, array(), false );
		foreach ( $this->poster->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation instanceof WC_Product_Variation && 'hangare' === ( $variation->get_attributes()['pa_inramning'] ?? null ) ) {
				$variation->delete( true );
			}
		}
		$this->assertArrayHasKey( 'store', $this->due()['dependencies'], 'noted with the change' );
		// WooCommerce moves its product version once the request that changed a product ends.
		self::move_product_version();
		FreshRequest::forget_filter_reads();
		as_unschedule_all_actions( FilterDataRefresh::HOOK );

		$this->assertSame( $under, apply_filters( AttributeDependencies::FILTER, array() ), 'as kept: no shopper waits for every product to be read' );
		$hanger_in_oak = array(
			'pa_ramfarg'   => array( $this->term( 'ek' ) ),
			'pa_inramning' => array( $this->term( 'hangare' ) ),
		);
		$this->assertSame( array(), FilterMatches::exempt( $hanger_in_oak ), 'the filters read the same: the frame colour still applies to a hanger' );
		$this->assertNotFalse( as_next_scheduled_action( FilterDataRefresh::HOOK ), 'the job is queued' );

		$this->run_refresh();
		$this->assertSame( array(), $this->due()['dependencies'] );
		$this->assertSame( array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram' ) ) ), apply_filters( AttributeDependencies::FILTER, array() ), 'the hanger is gone' );
		$this->assertSame( array( 'pa_ramfarg' => array( $this->term( 'hangare' ) ) ), FilterMatches::exempt( $hanger_in_oak ), 'nor does the frame colour apply to one now' );
	}

	public function test_dependencies_found_out_of_date_are_noted_for_the_job(): void {
		AttributeDependencies::store();
		FreshRequest::forget_filter_reads();
		update_option( Schema::FILTER_DATA_DUE_OPTION, array(), false );
		// As after a change WooCommerce sees, a sale's stock among them, that the plugin does not.
		self::move_product_version();

		$this->assertSame( array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ) ), AttributeDependencies::store() );
		$this->assertArrayHasKey( 'store', $this->due()['dependencies'] );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
	}

	public function test_a_save_notes_the_dependencies_anew_after_the_request_found_them_out_of_date(): void {
		AttributeDependencies::store();
		FreshRequest::forget_filter_reads();
		self::move_product_version();
		AttributeDependencies::store();
		$found = $this->due()['dependencies']['store'] ?? null;
		$this->assertNotNull( $found );

		FilterIndex::forget( $this->poster->get_id() );

		$this->assertNotSame( $found, $this->due()['dependencies']['store'] ?? null, 'a job that read the note before the save leaves it' );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
	}

	public function test_counts_worked_out_from_out_of_date_dependencies_wait_for_the_job(): void {
		$this->settle();
		AttributeDependencies::store();
		FreshRequest::forget_filter_reads();
		self::move_product_version();
		update_option( Schema::FILTER_DATA_DUE_OPTION, array(), false );

		$this->counts( 'pa_ramfarg', array( 'filter_inramning' => 'hangare' ) );

		$this->assertNotSame( array(), $this->due()['counts'], 'kept out of date and noted' );
		$this->run_refresh();
		$this->assertSame( array(), $this->due()['dependencies'] );
		$this->assertSame( array(), $this->due()['counts'] );
		$this->assertFalse( AttributeDependencies::stale() );
	}

	public function test_a_listing_takes_what_was_kept_of_a_product_until_woocommerce_saves_a_change(): void {
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'] );
		FilterIndex::keep();
		$this->assertIsArray( get_transient( Schema::FILTER_INDEX_PREFIX . $this->poster->get_id() ), 'kept for the next request' );

		$sizes = $this->variations_in( $this->poster, '30x40' );
		$this->price_unseen( array_slice( $sizes, 1 ), '999' );
		FreshRequest::forget_filter_reads();
		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'read as kept: nothing WooCommerce saved changed' );

		$saved = wc_get_product( $sizes[0] );
		$this->assertInstanceOf( WC_Product_Variation::class, $saved );
		$saved->set_regular_price( '999' );
		$saved->save();
		FreshRequest::forget_filter_reads();
		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'listed as kept until the job reads it again' );
		$this->assertArrayHasKey( $this->poster->get_id(), $this->due()['products'], 'the save noted it for the job' );

		$this->run_refresh();
		$this->assertNotContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'read again by the job: no 30x40 within the range' );
	}

	public function test_a_listing_after_a_change_reads_no_product_and_keeps_nothing_anew(): void {
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->shop( $filters );
		FilterIndex::keep();
		$poster = Schema::FILTER_INDEX_PREFIX . $this->poster->get_id();
		$skog   = Schema::FILTER_INDEX_PREFIX . $this->skog->get_id();
		global $wpdb;
		// Both products' last change moved past WooCommerce, as a save would, and nothing else.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the test's own posts.
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_modified_gmt = '2021-01-01 00:00:00' WHERE post_type = 'product'" );
		$kept = array( get_transient( $poster ), get_transient( $skog ) );
		$this->price_unseen( $this->variations_in( $this->poster, '30x40' ), '999' );
		FreshRequest::forget_filter_reads();

		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'listed as kept: neither product is read while the page waits' );
		FilterIndex::keep();
		$this->assertSame( $kept, array( get_transient( $poster ), get_transient( $skog ) ), 'what was taken as it was is not kept under the new stamp' );
		$this->assertSame( array( $this->poster->get_id(), $this->skog->get_id() ), array_keys( $this->due()['products'] ) );

		$this->run_refresh();
		$this->assertNotContains( $this->poster->get_id(), $this->shop( $filters )['ids'] );
		$this->assertSame( array(), $this->due()['products'], 'nothing left for the job' );
	}

	public function test_a_reader_needing_a_product_as_it_is_reads_it_after_a_listing_took_it_as_kept(): void {
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->shop( $filters );
		FilterIndex::keep();
		$sizes = $this->variations_in( $this->poster, '30x40' );
		$this->price_unseen( $sizes, '999' );
		FilterIndex::forget( $this->poster->get_id() );
		FreshRequest::forget_filter_reads();
		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'the listing took it as kept' );

		FilterIndex::look_up( array( $this->poster->get_id() ) );
		$product = wc_get_product( $this->poster->get_id() );
		$this->assertInstanceOf( WC_Product::class, $product );
		$prices = array_column( FilterOffers::of( $product ), 'min', 'id' );

		$this->assertEqualsWithDelta( 999.0, $prices[ $sizes[0] ] ?? null, 0.001, 'read as it is now, in the same request as the listing' );
	}

	public function test_a_product_saved_while_the_job_reads_it_is_read_again_on_its_next_run(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		FilterIndex::forget( $this->poster->get_id() );
		$poster = $this->poster->get_id();
		$saved  = false;
		// The job reads each product through WooCommerce, which asks for its class first.
		$during = static function ( mixed $product_class ) use ( $poster, &$saved ): mixed {
			if ( ! $saved ) {
				$saved = true;
				FilterIndex::forget( $poster );
			}
			return $product_class;
		};
		add_filter( 'woocommerce_product_class', $during );
		$this->run_refresh();
		remove_filter( 'woocommerce_product_class', $during );

		$this->assertTrue( $saved );
		$this->assertArrayHasKey( $poster, $this->due()['products'], 'saved after the job read it' );
		$this->run_refresh();
		$this->assertSame( array(), $this->due()['products'] );
	}

	public function test_a_failed_query_leaves_the_notes_and_what_was_kept(): void {
		$this->settle();
		$this->counts( 'pa_storlek', array() );
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		$transient = Schema::FILTER_INDEX_PREFIX . $this->poster->get_id();
		$kept      = get_transient( $transient );
		FilterIndex::forget( $this->poster->get_id() );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the kept counts, as stored.
		$counts = substr( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . Schema::FILTER_COUNTS_PREFIX ) . '%' ) ), strlen( '_transient_' ) );
		FilterDataRefresh::counts( $counts, true );
		$failing = static function ( mixed $product_class ): mixed {
			global $EZSQL_ERROR;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a failed query, as wpdb records it.
			$EZSQL_ERROR[] = array(
				'query'     => 'SELECT 1',
				'error_str' => 'Lost connection',
			);
			return $product_class;
		};
		global $EZSQL_ERROR;
		$errors = $EZSQL_ERROR;
		add_filter( 'woocommerce_product_class', $failing );
		$this->run_refresh();
		remove_filter( 'woocommerce_product_class', $failing );
		$EZSQL_ERROR = $errors; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores what the test added.

		$this->assertArrayHasKey( $this->poster->get_id(), $this->due()['products'], 'read again on the next run' );
		$this->assertArrayHasKey( $counts, $this->due()['counts'] );
		$this->assertArrayHasKey( 'store', $this->due()['dependencies'] );
		$this->assertSame( array( 'stamp' => '' ) + (array) $kept, get_transient( $transient ), 'kept as it was, out of date' );
	}

	public function test_a_note_left_without_a_job_is_queued_by_the_next_request_noting_it(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		FilterIndex::forget( $this->poster->get_id() );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
		FreshRequest::forget_filter_reads();

		$this->shop( array( 'filter_storlek' => '30x40' ) );

		$this->assertNotFalse( as_next_scheduled_action( FilterDataRefresh::HOOK ) );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
	}

	public function test_counts_first_worked_out_from_reads_out_of_date_are_worked_out_again(): void {
		$filters = array( 'max_price' => self::PRICE_HIGH );
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the test's own posts, changed as a save would.
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_modified_gmt = '2021-01-01 00:00:00' WHERE post_type = 'product'" );
		$this->price_unseen( $this->variations_in( $this->poster, '30x40' ), '999' );
		FreshRequest::forget_filter_reads();

		$before = $this->counts( 'pa_storlek', $filters );
		$this->assertSame( 2, $before[ $this->term( '30x40' ) ] ?? null, 'the poster\'s 30x40 as kept' );
		$this->assertCount( 1, $this->due()['counts'], 'never counted before, from reads out of date: noted' );

		$this->run_refresh();
		$this->assertSame( 1, $this->counts( 'pa_storlek', $filters )[ $this->term( '30x40' ) ] ?? null, 'only the print in 30x40 within the range' );
	}

	public function test_a_read_kept_for_a_day_is_read_again_by_the_job_and_kept_a_week(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		$transient = Schema::FILTER_INDEX_PREFIX . $this->poster->get_id();
		$kept      = get_transient( $transient );
		$this->assertIsArray( $kept );
		$day_ago = time() - DAY_IN_SECONDS - 1;
		set_transient( $transient, array( 'kept_at' => $day_ago ) + $kept, WEEK_IN_SECONDS );
		FreshRequest::forget_filter_reads();

		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		$this->assertSame( $day_ago, get_transient( $transient )['kept_at'] ?? null, 'taken as kept; the job reads it again' );
		$this->assertArrayHasKey( $this->poster->get_id(), $this->due()['products'] );

		$this->run_refresh();
		$this->assertGreaterThan( $day_ago, get_transient( $transient )['kept_at'] ?? 0 );
		$this->assertGreaterThan( time() + 6 * DAY_IN_SECONDS, (int) get_option( '_transient_timeout_' . $transient ), 'kept a week' );
	}

	public function test_the_job_waits_for_a_product_changed_moments_ago_and_runs_ahead_of_the_picture_jobs(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();
		$this->sell( $this->poster, '30x40', 'hangare', 'ek', '450' );
		$this->hold_at_last_change( $this->poster );
		$this->assertArrayHasKey( $this->poster->get_id(), $this->due()['products'] );
		$actions = as_get_scheduled_actions(
			array(
				'hook'   => FilterDataRefresh::HOOK,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			)
		);
		$this->assertCount( 1, $actions, 'one job however many notes' );
		$this->assertSame( FilterDataRefresh::PRIORITY, reset( $actions )->get_priority() );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );

		FreshRequest::forget_filter_reads();
		FilterDataRefresh::run();
		$this->assertArrayHasKey( $this->poster->get_id(), $this->due()['products'], 'changed within two seconds: left for the next run' );
		$this->assertNotFalse( as_next_scheduled_action( FilterDataRefresh::HOOK ), 'which it queues' );
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
	}

	public function test_counts_are_served_as_kept_after_a_change_and_follow_it_once_the_job_has_run(): void {
		$this->settle();
		$before = $this->counts( 'pa_storlek', array() );
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 2,
				$this->term( '50x70' ) => 2,
			),
			$before
		);
		FilterIndex::keep();
		$gone = wc_get_product( $this->variations_in( $this->skog, '50x70' )[0] );
		$this->assertInstanceOf( WC_Product_Variation::class, $gone );
		$gone->delete( true );
		self::move_product_version();
		FreshRequest::forget_filter_reads();

		$this->assertSame( $before, $this->counts( 'pa_storlek', array() ), 'served as kept while the job works them out again' );
		$this->assertCount( 1, $this->due()['counts'] );

		$this->run_refresh();
		$this->assertSame(
			array(
				$this->term( '30x40' ) => 2,
				$this->term( '50x70' ) => 1,
			),
			$this->counts( 'pa_storlek', array() ),
			'the print is no longer sold in 50x70'
		);
		$this->assertSame( array(), $this->due()['counts'] );
	}

	public function test_counts_an_hour_old_are_served_and_worked_out_again(): void {
		$this->counts( 'pa_storlek', array() );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the kept counts, as stored.
		$name      = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . Schema::FILTER_COUNTS_PREFIX ) . '%' ) );
		$transient = substr( $name, strlen( '_transient_' ) );
		$kept      = get_transient( $transient );
		$this->assertIsArray( $kept );
		set_transient( $transient, array( 'at' => time() - HOUR_IN_SECONDS ) + $kept, DAY_IN_SECONDS );
		FreshRequest::forget_filter_reads();

		$this->counts( 'pa_storlek', array() );
		$this->assertSame( array( $transient ), array_keys( $this->due()['counts'] ) );

		$this->run_refresh();
		$this->assertGreaterThanOrEqual( time() - MINUTE_IN_SECONDS, get_transient( $transient )['at'] ?? 0 );
	}

	public function test_a_product_changed_moments_ago_is_not_kept(): void {
		$this->hold_at_last_change( $this->poster );
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		FilterIndex::keep();

		$this->assertFalse( get_transient( Schema::FILTER_INDEX_PREFIX . $this->poster->get_id() ), 'a change within the same second would not change its stamp' );
	}

	public function test_renaming_an_attributes_value_drops_what_was_kept(): void {
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->shop( $filters );
		FilterIndex::keep();
		$this->price_unseen( $this->variations_in( $this->poster, '30x40' ), '999' );

		wp_update_term( $this->term( '50x70' ), 'pa_storlek', array( 'name' => '50 x 70' ) );
		FreshRequest::forget_filter_reads();

		$this->assertContains( $this->poster->get_id(), $this->shop( $filters )['ids'], 'listed as kept, and noted for the job' );
		$this->run_refresh();
		$this->assertNotContains( $this->poster->get_id(), $this->shop( $filters )['ids'] );
	}

	public function test_a_filter_on_whether_a_variation_is_offered_is_read_on_each_request(): void {
		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->shop( $filters );
		FilterIndex::keep();
		$hide = $this->hiding( $this->variations_in( $this->poster, '30x40' )[0] );
		add_filter( 'woocommerce_variation_is_visible', $hide, 10, 2 );
		FreshRequest::forget_filter_reads();

		$link = $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '';
		remove_filter( 'woocommerce_variation_is_visible', $hide, 10 );

		$this->assertSame(
			array(
				'attribute_pa_storlek'   => '30x40',
				'attribute_pa_inramning' => 'ram',
				'attribute_pa_ramfarg'   => 'ek',
			),
			$this->chosen( $link ),
			'the bare 30x40 is not offered now, though it was when its offers were kept'
		);
	}

	public function test_offers_read_under_a_filter_since_removed_are_not_kept(): void {
		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$hide = $this->hiding( $this->variations_in( $this->poster, '30x40' )[0] );
		add_filter( 'woocommerce_variation_is_visible', $hide, 10, 2 );
		$this->shop( $filters );
		remove_filter( 'woocommerce_variation_is_visible', $hide, 10 );
		FilterIndex::keep();
		FreshRequest::forget_filter_reads();

		$this->assertSame( 'ingen', $this->chosen( $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '' )['attribute_pa_inramning'] ?? '', 'the bare 30x40 is offered again' );
	}

	public function test_a_filter_added_after_a_product_was_looked_up_still_counts(): void {
		$this->set_defaults( array( 'pa_storlek' => '50x70' ) );
		$filters = array(
			'filter_storlek' => '30x40',
			'max_price'      => self::PRICE_HIGH,
		);
		$this->settle();
		$this->shop( $filters );
		FilterIndex::keep();
		FreshRequest::forget_filter_reads();
		FilterIndex::look_up( array( $this->poster->get_id() ) );
		$hide = $this->hiding( $this->variations_in( $this->poster, '30x40' )[0] );
		add_filter( 'woocommerce_variation_is_visible', $hide, 10, 2 );

		$link = $this->shop( $filters )['links'][ $this->poster->get_id() ] ?? '';
		remove_filter( 'woocommerce_variation_is_visible', $hide, 10 );

		$this->assertSame( 'ram', $this->chosen( $link )['attribute_pa_inramning'] ?? '' );
	}

	public function test_nothing_is_kept_from_a_request_that_switched_sites_or_had_a_database_error(): void {
		$this->settle();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		do_action( 'switch_blog', 1, 1, 'switch' );
		FilterIndex::keep();
		$this->assertFalse( get_transient( Schema::FILTER_INDEX_PREFIX . $this->poster->get_id() ), 'another site\'s products share its ids' );

		FreshRequest::forget_filter_reads();
		$this->shop( array( 'filter_storlek' => '30x40' ) );
		global $EZSQL_ERROR;
		$errors = $EZSQL_ERROR;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a failed query, as wpdb records it.
		$EZSQL_ERROR[] = array(
			'query'     => 'SELECT 1',
			'error_str' => 'Lost connection',
		);
		FilterIndex::keep();
		$EZSQL_ERROR = $errors; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores what the test added.
		$this->assertFalse( get_transient( Schema::FILTER_INDEX_PREFIX . $this->poster->get_id() ), 'a failed read may have found no variations' );
	}

	/**
	 * A third product sold bare, and with a hanger in oak or black.
	 */
	private function sea(): WC_Product {
		return $this->product(
			'Hav',
			array(
				array( '30x40', 'ingen', '', '199' ),
				array( '50x70', 'hangare', 'ek', '450' ),
				array( '50x70', 'hangare', 'svart', '450' ),
			)
		);
	}

	/**
	 * The products and counts noted for the job.
	 *
	 * @return array{products: array<int|string, true>, dependencies: array<int|string, true>, counts: array<int|string, true>}
	 */
	private function due(): array {
		wp_cache_delete( Schema::FILTER_DATA_DUE_OPTION, 'options' );
		$due = get_option( Schema::FILTER_DATA_DUE_OPTION, array() );
		return array(
			'products'     => is_array( $due ) && is_array( $due['products'] ?? null ) ? $due['products'] : array(),
			'dependencies' => is_array( $due ) && is_array( $due['dependencies'] ?? null ) ? $due['dependencies'] : array(),
			'counts'       => is_array( $due ) && is_array( $due['counts'] ?? null ) ? $due['counts'] : array(),
		);
	}

	/**
	 * Reads the price filter's data the way the Product Filters block does.
	 *
	 * @param array<string, mixed> $query_vars The listing's query.
	 */
	private function read_filtered_price( array $query_vars ): void {
		$container = wc_get_container();
		/** @var class-string<object> $provider_class */
		$provider_class = self::FILTER_DATA_PROVIDER;
		/** @var class-string<object> $clauses_class */
		$clauses_class = self::QUERY_CLAUSES;
		$provider      = $container->get( $provider_class );
		$this->assertTrue( method_exists( $provider, 'with' ), 'WooCommerce reads the filters\' data' );
		$reader = $provider->with( $container->get( $clauses_class ) );
		$this->assertIsObject( $reader );
		$this->assertTrue( method_exists( $reader, 'get_filtered_price' ) );
		$reader->get_filtered_price( $query_vars );
	}

	/**
	 * Runs the job as its own request, once the changes have settled, and
	 * starts the next request after it.
	 */
	private function run_refresh(): void {
		$this->settle();
		FreshRequest::forget_filter_reads();
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
		FilterDataRefresh::run();
		as_unschedule_all_actions( FilterDataRefresh::HOOK );
		FreshRequest::forget_filter_reads();
	}

	/**
	 * A visibility filter hiding one variation.
	 *
	 * @param int $hidden The variation.
	 * @return \Closure(mixed, mixed): mixed
	 */
	private function hiding( int $hidden ): \Closure {
		return static fn ( mixed $visible, mixed $variation_id ): mixed => $hidden === $variation_id ? false : $visible;
	}

	/**
	 * Dates every product and variation's last change well back, as a
	 * catalogue left alone since.
	 */
	private function settle(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the test's own posts, dated back.
		$wpdb->query( "UPDATE {$wpdb->posts} SET post_modified = '2020-01-01 00:00:00', post_modified_gmt = '2020-01-01 00:00:00' WHERE post_type IN ( 'product', 'product_variation' )" );
	}

	/**
	 * Stops the clock when a product or a variation of it last changed, so
	 * the change stays moments ago however long the test takes.
	 *
	 * @param WC_Product $product The product.
	 */
	private function hold_at_last_change( WC_Product $product ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the test's own posts, as stored.
		$changed = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX( post_modified_gmt ) FROM {$wpdb->posts} WHERE ID = %d OR post_parent = %d", $product->get_id(), $product->get_id() ) );
		TurningClock::hold( (int) strtotime( $changed . ' UTC' ) );
	}

	/**
	 * Writes variations' prices past WooCommerce, which changes nothing a
	 * kept read's stamp sees.
	 *
	 * @param int[]  $variation_ids Variations.
	 * @param string $price         Their new price.
	 * @phpstan-param list<int> $variation_ids
	 */
	private function price_unseen( array $variation_ids, string $price ): void {
		foreach ( $variation_ids as $id ) {
			foreach ( array( '_price', '_regular_price' ) as $key ) {
				update_post_meta( $id, $key, $price );
			}
			clean_post_cache( $id );
		}
	}

	/**
	 * A product's variations of one size, in its order of variations.
	 *
	 * @param WC_Product $product A product.
	 * @param string     $size    The size's slug.
	 * @return list<int>
	 */
	private function variations_in( WC_Product $product, string $size ): array {
		$ids = array();
		foreach ( $product->get_children() as $id ) {
			if ( get_post_meta( $id, 'attribute_pa_storlek', true ) === $size ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * Each value's count of the three attributes is the listing's card
	 * count with that value added to the filters.
	 *
	 * @param array<string, string> $filters Query parameters.
	 */
	private function assert_counts_follow_the_listing( array $filters ): void {
		foreach ( array( 'inramning', 'ramfarg', 'storlek' ) as $attribute ) {
			$counts = $this->counts( 'pa_' . $attribute, $filters );
			$terms  = get_terms(
				array(
					'taxonomy'   => 'pa_' . $attribute,
					'hide_empty' => false,
				)
			);
			$this->assertIsArray( $terms );
			foreach ( $terms as $term ) {
				$this->assertInstanceOf( \WP_Term::class, $term );
				$with            = $filters;
				$filter          = 'filter_' . $attribute;
				$with[ $filter ] = isset( $with[ $filter ] ) ? $with[ $filter ] . ',' . $term->slug : $term->slug;
				$this->assertSame( $this->shop( $with )['found'], $counts[ $term->term_id ] ?? 0, "{$attribute} {$term->slug}" );
			}
		}
	}

	/**
	 * A variable product in the category with the three attributes.
	 *
	 * @param string                                                  $name       Its name.
	 * @param list<array{0: string, 1: string, 2: string, 3: string}> $variations Size, framing, colour and price of each.
	 * @param list<string>|false|null                                 $colours    The colours it lists, by slug; every colour when false, no colour attribute when null.
	 */
	private function product( string $name, array $variations, array|false|null $colours = false ): WC_Product {
		$product = new WC_Product_Variable();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_category_ids( array( $this->category ) );
		$attributes = array( $this->product_attribute( self::SIZE ), $this->product_attribute( self::PICTURE ) );
		if ( null !== $colours ) {
			$colour = $this->product_attribute( self::COLOUR );
			if ( false !== $colours ) {
				$colour->set_options( array_map( array( $this, 'term' ), $colours ) );
			}
			$attributes[] = $colour;
		}
		$product->set_attributes( $attributes );
		$product->save();
		foreach ( $variations as list( $size, $framing, $colour, $price ) ) {
			$this->sell( $product, $size, $framing, $colour, $price );
		}
		WC_Product_Variable::sync( $product->get_id() );
		$fresh = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product::class, $fresh );
		return $fresh;
	}

	private function sell( WC_Product $product, string $size, string $framing, string $colour, string $price ): void {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->set_attributes(
			array(
				'pa_storlek'   => $size,
				'pa_inramning' => $framing,
				'pa_ramfarg'   => $colour,
			)
		);
		$variation->set_regular_price( $price );
		$variation->save();
	}

	/**
	 * A product attribute holding one value, not used for variations.
	 *
	 * @param string $name  The attribute's name.
	 * @param string $value The value's slug.
	 */
	private function plain_attribute( string $name, string $value ): WC_Product_Attribute {
		$attribute = $this->product_attribute( $name );
		$attribute->set_options( array( $this->term( $value ) ) );
		$attribute->set_variation( false );
		return $attribute;
	}

	/**
	 * A simple product outside the category, for a group.
	 *
	 * @param string $price Its price.
	 */
	private function child( string $price ): WC_Product {
		$child = new WC_Product_Simple();
		$child->set_name( 'Del ' . $price );
		$child->set_status( 'publish' );
		$child->set_regular_price( $price );
		$child->save();
		return $child;
	}

	/**
	 * The shop's main query on the category page and its loop.
	 *
	 * @param array<string, string> $args Query parameters.
	 * @return array{ids: list<int>, found: int, links: array<int, string>, card_links: array<int, list<string>>} The links by product id: the first card's, and every card's.
	 */
	private function shop( array $args ): array {
		$this->go_to_listing( $args );
		global $wp_query;
		$ids   = array();
		$links = array();
		while ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			$id             = (int) get_the_ID();
			$ids[]          = $id;
			$links[ $id ][] = (string) get_permalink();
		}
		wp_reset_postdata();
		return array(
			'ids'        => array_values( array_unique( $ids ) ),
			'found'      => (int) $wp_query->found_posts,
			'links'      => array_map( static fn ( array $each ): string => $each[0], $links ),
			'card_links' => $links,
		);
	}

	/**
	 * The poster's stored default attributes.
	 *
	 * @param array<string, string> $defaults Slugs by taxonomy.
	 */
	private function set_defaults( array $defaults ): void {
		$this->poster->set_default_attributes( $defaults );
		$this->poster->save();
	}

	/**
	 * The values a link chooses, by `attribute_*` field, in its order: a
	 * global attribute goes by its short name in it.
	 *
	 * @param string $link A card's link.
	 * @return array<string, string>
	 */
	private function chosen( string $link ): array {
		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $query );
		$fields = array();
		foreach ( QueryNames::names() as $slug => $name ) {
			$fields[ $name ] = 'attribute_pa_' . $slug;
		}
		$chosen = array();
		foreach ( $query as $name => $value ) {
			$field = $fields[ $name ] ?? $name;
			if ( is_string( $field ) && str_starts_with( $field, 'attribute_' ) && is_string( $value ) ) {
				$chosen[ $field ] = $value;
			}
		}
		return $chosen;
	}

	/**
	 * The price of the variation a product's page opens on at a link.
	 *
	 * @param string          $link    A card's link to the product.
	 * @param WC_Product|null $product The product; the poster when null.
	 */
	private function opened_price( string $link, ?WC_Product $product = null ): string {
		$product ??= $this->poster;
		$this->forget_chosen_filters();
		$_GET = array();
		foreach ( $this->chosen( $link ) as $field => $value ) {
			$_REQUEST[ $field ] = $value;
		}
		$this->go_to( $link );
		$variations = array();
		foreach ( $product->get_children() as $id ) {
			$variations[ $id ] = wc_get_product( $id );
		}
		$opened = OpeningChoice::variation_among( $product, array_filter( $variations ) );
		foreach ( array_keys( $this->chosen( $link ) ) as $field ) {
			unset( $_REQUEST[ $field ] );
		}
		$variation = wc_get_product( $opened );
		$this->assertInstanceOf( WC_Product_Variation::class, $variation, 'the page opens on a variation' );
		return (string) $variation->get_price();
	}

	/**
	 * The Product Filters block's counts for an attribute, as its checkbox
	 * list asks for them: the listing's query without the attribute's own
	 * filter, its values combining with `or`.
	 *
	 * @param string                $taxonomy The counted attribute.
	 * @param array<string, string> $args     Query parameters.
	 * @param bool                  $any      Whether its values combine with `or`, so the block drops its own filter.
	 * @return array<int, int> Counts by term id.
	 */
	private function counts( string $taxonomy, array $args, bool $any = true ): array {
		$this->go_to_listing( $args );
		global $wp_query;
		$query_vars = array_merge( $wp_query->query_vars, $args );
		if ( $any ) {
			unset( $query_vars[ 'filter_' . substr( $taxonomy, strlen( 'pa_' ) ) ] );
		}
		// As WooCommerce's FilterData asks before counting itself.
		$counts = apply_filters( 'woocommerce_pre_product_filter_data', null, 'attribute', $query_vars, array( 'taxonomy' => $taxonomy ) );
		$this->assertIsArray( $counts );
		ksort( $counts );
		return $counts;
	}

	/**
	 * @param array<string, string> $args Query parameters.
	 */
	private function go_to_listing( array $args ): void {
		$this->forget_chosen_filters();
		$_GET = $args;
		$page = get_term_link( $this->category, 'product_cat' );
		$this->assertIsString( $page );
		$this->go_to( add_query_arg( $args, $page ) );
	}

	/**
	 * WooCommerce reads the chosen filters once a request.
	 */
	private function forget_chosen_filters(): void {
		( new \ReflectionProperty( WC_Query::class, 'chosen_attributes' ) )->setValue( null, null );
	}

	/**
	 * Moves WooCommerce's product version, as the end of a request that
	 * changed a product does. WooCommerce before 11.2 counts it in whole
	 * seconds, so a change in the second a read was kept would leave it as
	 * it was.
	 */
	private static function move_product_version(): void {
		$before = (string) \WC_Cache_Helper::get_transient_version( 'product' );
		if ( (string) \WC_Cache_Helper::get_transient_version( 'product', true ) === $before ) {
			set_transient( self::PRODUCT_VERSION_TRANSIENT, (string) ( (int) $before + 1 ) );
		}
	}
}
