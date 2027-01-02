<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Catalogue\SplitListing;
use Pixonaut\WooCommerce\Pages\CardSettings;
use Pixonaut\WooCommerce\Pages\ListingPlace;
use Pixonaut\WooCommerce\Pages\PageCards;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageSearch;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Storefront\SplitCardListings;
use Pixonaut\WooCommerce\Tests\Support\ShopListing;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Query;
use WP_Query;
use WP_Term;

/**
 * The shop lists a product with pages once per page its place admits: the
 * capped set on the shop page, a foreign category and a tag; every page
 * on its own category and that category's ancestors; a theme's pages on
 * the theme's archive, under a filter by theme and on a search naming it.
 */
final class PageListingsTest extends PagesTestCase {

	private int $own;

	private int $parent;

	private int $foreign;

	private int $tag;

	/**
	 * More themes than a product's cards in a listing are usually capped at.
	 */
	private const MANY_THEMES = 40;

	/**
	 * The frames (`pa_ram`) of `framed()`, by slug.
	 */
	private const FRAMES = array( 'traram', 'aluminium', 'ek', 'svart' );

	/**
	 * The frame attribute `framed()` made; 0 before it.
	 *
	 * @var int
	 */
	private int $frame_attribute = 0;

	public function set_up(): void {
		parent::set_up();
		$shop = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Butik',
				'post_status' => 'publish',
			)
		);
		update_option( 'woocommerce_shop_page_id', $shop );
		// The product type takes its archive from the shop page, under a theme that supports WooCommerce.
		add_theme_support( 'woocommerce' );
		$this->use_permalinks( '/%postname%/', 'produkt' );
		$this->parent  = $this->category( 'Tavlor' );
		$this->own     = $this->category( 'Födelsetavlor', $this->parent );
		$this->foreign = $this->category( 'Presenter' );
		$tag           = wp_insert_term( 'Barn', 'product_tag' );
		$this->assertIsArray( $tag );
		$this->tag = (int) $tag['term_id'];
		wp_set_object_terms( $this->product_id, array( $this->own, $this->foreign ), 'product_cat' );
		wp_set_object_terms( $this->product_id, array( $this->tag ), 'product_tag' );
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
				'skog'   => self::sold(),
			)
		);
		$this->themes( $this->product_id, array( 'arktis', 'hav', 'skog' ) );
		( new CardSettings( cap: 1 ) )->save_to( $this->product_id );
		PagePins::set( $this->product_id, array( 'theme:skog' ) );
		PageCards::rank( $this->product() );
	}

	public function tear_down(): void {
		delete_option( 'woocommerce_shop_page_id' );
		remove_theme_support( 'woocommerce' );
		ListingPlace::forget();
		PageSearch::forget();
		if ( 0 !== $this->frame_attribute ) {
			unregister_taxonomy( 'pa_ram' );
			unset( $GLOBALS['wc_product_attributes']['pa_ram'] );
			delete_transient( 'wc_attribute_taxonomies' );
		}
		parent::tear_down();
	}

	public function test_capped_places_list_the_capped_set(): void {
		$skog = array( 'Skogen – ' . self::PRODUCT_NAME => home_url( '/produkt/skogen-personlig-fodelsetavla/' ) );

		$this->assertSame( $skog, $this->listed( $this->link( $this->foreign, 'product_cat' ) ), 'a category not its own' );
		$this->assertSame( $skog, $this->listed( $this->link( $this->tag, 'product_tag' ) ), 'a tag' );
		$this->assertSame( $skog, $this->listed( (string) get_permalink( wc_get_page_id( 'shop' ) ) ), 'the shop page' );
	}

	public function test_its_own_category_and_its_ancestors_list_every_page(): void {
		$all = array( 'Skogen', 'Arktis', 'Havet' );

		$this->assertSame( $all, $this->themes_listed( $this->link( $this->own, 'product_cat' ) ), 'pins first, then by name' );
		$this->assertSame( $all, $this->themes_listed( $this->link( $this->parent, 'product_cat' ) ) );

		update_post_meta( $this->product_id, '_yoast_wpseo_primary_product_cat', (string) $this->foreign );
		ListingPlace::forget();
		$this->assertSame( $all, $this->themes_listed( $this->link( $this->foreign, 'product_cat' ) ), 'the primary category an SEO plugin keeps' );
		$this->assertSame( array( 'Skogen' ), $this->themes_listed( $this->link( $this->own, 'product_cat' ) ) );
	}

	public function test_a_themes_archive_and_filter_list_its_page_past_the_cap(): void {
		$hav = get_term_by( 'slug', 'hav', ThemeAttribute::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $hav );

		$this->assertSame( array( 'Havet' ), $this->themes_listed( add_query_arg( ThemeAttribute::TAXONOMY, 'hav', home_url( '/' ) ) ), '/tema/hav/' );
		$this->assertSame( array( 'Havet' ), $this->themes_listed( add_query_arg( 'filter_tema', 'hav', $this->link( $this->foreign, 'product_cat' ) ) ), 'a filter by theme, on a capped place' );
		$this->assertSame( array( 'Arktis', 'Havet' ), $this->themes_listed( add_query_arg( 'filter_tema', 'arktis,hav', $this->link( $this->foreign, 'product_cat' ) ) ) );
	}

	public function test_a_search_lists_the_pages_of_a_theme_it_names_and_else_the_capped_set(): void {
		$other = new WC_Product_Simple();
		$other->set_name( 'Havet i en mugg' );
		$other->set_status( 'publish' );
		$other->save();

		$found = $this->listed(
			add_query_arg(
				array(
					's'         => 'havet',
					'post_type' => 'product',
				),
				home_url( '/' )
			)
		);
		$this->assertSame( array( 'Havet – ' . self::PRODUCT_NAME, 'Havet i en mugg' ), array_keys( $found ), 'the theme\'s page first, then what its own text matches' );

		$this->assertSame(
			array( 'Skogen' ),
			$this->themes_listed(
				add_query_arg(
					array(
						's'         => 'födelsetavla',
						'post_type' => 'product',
					),
					home_url( '/' )
				)
			)
		);
	}

	public function test_a_search_naming_a_theme_keeps_a_protected_product_from_a_visitor(): void {
		wp_update_post(
			array(
				'ID'            => $this->product_id,
				'post_password' => 'hemligt',
			)
		);
		$search = add_query_arg(
			array(
				's'         => 'havet',
				'post_type' => 'product',
			),
			home_url( '/' )
		);

		$this->assertSame( array(), $this->listed( $search ), 'not to a visitor' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( 'Havet – ' . self::PRODUCT_NAME ), array_keys( $this->listed( $search ) ), 'as WordPress shows it to whoever is logged in' );
	}

	public function test_a_product_whose_pages_are_not_ranked_yet_is_listed_once_as_itself(): void {
		global $wpdb;
		// As the rows stand after the update adds the card columns, before the product is ranked.
		$wpdb->update( PageTable::table(), array( 'card_rank' => PageRow::UNRANKED ), array( 'product_id' => $this->product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the state an update leaves.
		PageTable::forget( $this->product_id );

		$cards = $this->loop( $this->link( $this->foreign, 'product_cat' ) );
		$this->assertSame( array( $this->product_id ), array_column( $cards, 'id' ) );
		$this->assertSame( self::PRODUCT_NAME, $cards[0]['title'] );
		$this->assertSame( 1, ListingPlace::of_vars( array(), array() )->count( $this->product_id ), 'counted once' );
	}

	public function test_a_product_with_pages_but_none_sold_is_not_listed(): void {
		$this->sell(
			array(
				'arktis' => array( 'excluded' ),
				'hav'    => array( 'excluded' ),
				'skog'   => array( 'excluded' ),
			)
		);

		$this->assertSame( array(), $this->listed( $this->link( $this->own, 'product_cat' ) ) );
	}

	public function test_a_collection_with_a_query_of_its_own_lists_its_collection_cards(): void {
		( new CardSettings( collection: 2 ) )->save_to( $this->product_id );
		PagePins::set( $this->product_id, array( 'theme:skog' ) );
		PageCards::rank( $this->product() );
		$query = new WP_Query(
			array(
				'post_type'                       => 'product',
				SplitCardListings::COLLECTION_VAR => true,
			)
		);

		$this->assertSame( array( $this->product_id, $this->product_id ), array_map( static fn ( mixed $post ): int => $post instanceof \WP_Post ? $post->ID : (int) $post, (array) $query->posts ) );
		$related = new WP_Query( array( 'post_type' => 'product' ) );
		$this->assertCount( 1, (array) $related->posts, 'any other query lists it once' );
	}

	public function test_the_cards_of_forty_themes_fit_under_the_bound(): void {
		list( $id ) = $this->framed( 'Fyrtio' );
		$product    = $this->product( $id );
		$themes     = array();
		for ( $n = 1; $n <= self::MANY_THEMES; $n++ ) {
			$themes[ 'tema' . $n ] = array(
				'name'   => 'Tema ' . $n,
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		$layouts = array(
			'med'  => array(
				'name'   => 'Med bild',
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			),
			'utan' => array(
				'name'   => 'Utan bild',
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			),
		);
		( new ProductThemes( sides: self::sides(), themes: $themes, layouts: $layouts, configs: array( $id => array_keys( $themes ) ) ) )->save_to( $product );
		PageRows::project( $product );

		$listed = ShopListing::ids( array( 'post_type' => 'product' ) );
		$this->assertCount( 1, array_keys( $listed, $id, true ), 'outside a listing of the shop\'s, once' );
		$own = $this->link( $this->own, 'product_cat' );
		// Filtered by frame, the other product, made in none, is left out.
		foreach ( array(
			$own                                          => 3 + self::MANY_THEMES,
			add_query_arg( 'filter_ram', 'traram', $own ) => self::MANY_THEMES,
		) as $url => $expected ) {
			$this->loop( $url );
			global $wp_query;
			$cards = (int) $wp_query->found_posts;
			$this->assertSame( $expected, $cards, 'a card per theme, not per theme, layout and frame: ' . $url );
			$this->assertLessThanOrEqual( SplitCards::MAX_CARDS, $cards, 'under the bound' );
		}
	}

	public function test_a_frame_filter_lists_each_page_once_opening_on_the_frame(): void {
		list( $poster_id, $frames ) = $this->framed( 'Tavla' );
		$poster                     = $this->product( $poster_id );
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			),
			$poster_id
		);
		$this->assertSame( array(), SplitCards::sold_by_card( $poster ), 'its cards are its pages' );

		$cards = $this->loop( add_query_arg( 'filter_ram', 'traram', $this->link( $this->own, 'product_cat' ) ) );
		$links = array();
		foreach ( $cards as $card ) {
			if ( $poster_id === $card['id'] ) {
				$links[ $card['title'] ] = $card['link'];
			}
		}
		$this->assertSame( array( 'Arktis – Tavla', 'Havet – Tavla' ), array_keys( $links ), 'one card per page, not per page and frame' );
		foreach ( $links as $link ) {
			$this->assertStringContainsString( 'traram', $link, 'opening on the chosen frame' );
		}

		$own = get_term( $this->own, 'product_cat' );
		$this->assertInstanceOf( WP_Term::class, $own );
		$query_vars = array( 'product_cat' => $own->slug );
		$counts     = apply_filters( 'woocommerce_pre_product_filter_data', null, 'attribute', $query_vars, array( 'taxonomy' => 'pa_ram' ) );
		$this->assertSame( 2, $counts[ $frames[0] ] ?? null, 'a count per page' );
	}

	/**
	 * A variable product in its own category, made in four frames (`pa_ram`,
	 * made with the test's first such product and removed after it), listed
	 * by frame only while filtered, as a split product would be.
	 *
	 * @param string $name Its name.
	 * @return array{0: int, 1: list<int>} Its id, and the frames' term ids.
	 */
	private function framed( string $name ): array {
		if ( 0 === $this->frame_attribute ) {
			$id = wc_create_attribute( array( 'name' => 'Ram' ) );
			$this->assertIsInt( $id );
			$this->frame_attribute = $id;
			register_taxonomy( 'pa_ram', array( 'product', 'product_variation' ) );
			$GLOBALS['wc_product_attributes']['pa_ram'] = current( wp_list_filter( wc_get_attribute_taxonomies(), array( 'attribute_id' => $id ) ) );
			foreach ( array( 'Träram', 'Aluminium', 'Ek', 'Svart' ) as $frame ) {
				$this->assertIsArray( wp_insert_term( $frame, 'pa_ram' ) );
			}
		}
		$frames = array();
		foreach ( self::FRAMES as $slug ) {
			$term = get_term_by( 'slug', $slug, 'pa_ram' );
			$this->assertInstanceOf( WP_Term::class, $term );
			$frames[] = $term->term_id;
		}
		$row = new WC_Product_Attribute();
		$row->set_id( $this->frame_attribute );
		$row->set_name( 'pa_ram' );
		$row->set_options( $frames );
		$row->set_variation( true );
		$poster = new WC_Product_Variable();
		$poster->set_name( $name );
		$poster->set_status( 'publish' );
		$poster->set_category_ids( array( $this->own ) );
		$poster->set_attributes( array( $row ) );
		$poster_id = $poster->save();
		foreach ( self::FRAMES as $slug ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $poster_id );
			$variation->set_attributes( array( 'pa_ram' => $slug ) );
			$variation->set_regular_price( '10' );
			$variation->save();
		}
		WC_Product_Variable::sync( $poster_id );
		$poster = $this->product( $poster_id );
		ProductConfig::stored_on( $poster )->with_split_listing( array( $this->frame_attribute => SplitListing::FILTERED ) )->save_to( $poster );
		return array( $poster_id, $frames );
	}

	/**
	 * A term's archive's address.
	 *
	 * @param int    $term_id  The term.
	 * @param string $taxonomy Its taxonomy.
	 */
	private function link( int $term_id, string $taxonomy ): string {
		$link = get_term_link( $term_id, $taxonomy );
		$this->assertIsString( $link );
		return $link;
	}

	/**
	 * A product category.
	 *
	 * @param string $name   Its name.
	 * @param int    $above  Its parent's id; 0 for none.
	 */
	private function category( string $name, int $above = 0 ): int {
		$term = wp_insert_term( $name, 'product_cat', array( 'parent' => max( 0, $above ) ) );
		$this->assertIsArray( $term );
		return (int) $term['term_id'];
	}

	/**
	 * Gives a product the Theme values of the themes it sells, as a projection does.
	 *
	 * @param int      $product_id The product.
	 * @param string[] $keys       Theme keys.
	 * @phpstan-param list<string> $keys
	 */
	private function themes( int $product_id, array $keys ): void {
		ThemeAttribute::ensure();
		$ids = array();
		foreach ( $keys as $key ) {
			$term = ThemeAttribute::term( $key, self::NAMES[ $key ] );
			$this->assertInstanceOf( WP_Term::class, $term );
			$ids[] = $term->term_id;
		}
		wp_set_object_terms( $product_id, $ids, ThemeAttribute::TAXONOMY );
	}

	/**
	 * What a listing shows: each card's title and link, in order.
	 *
	 * @param string $url The listing's address.
	 * @return array<string, string>
	 */
	private function listed( string $url ): array {
		$cards = array();
		foreach ( $this->loop( $url ) as $card ) {
			$cards[ $card['title'] ] = $card['link'];
		}
		return $cards;
	}

	/**
	 * The themes of the test product's cards a listing shows, in order.
	 *
	 * @param string $url The listing's address.
	 * @return list<string>
	 */
	private function themes_listed( string $url ): array {
		$themes = array();
		foreach ( $this->loop( $url ) as $card ) {
			if ( $card['id'] === $this->product_id ) {
				$themes[] = explode( ' – ', $card['title'] )[0];
			}
		}
		return $themes;
	}

	/**
	 * Runs a listing's loop.
	 *
	 * @param string $url The listing's address.
	 * @return list<array{id: int, title: string, link: string}>
	 */
	private function loop( string $url ): array {
		ListingPlace::forget();
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( is_string( $query ) ? $query : '', $args );
		$_GET = array_map( 'strval', array_filter( $args, 'is_string' ) );
		WC_Query::reset_chosen_attributes();
		$this->go_to( $url );
		global $wp_query;
		$this->assertSame( 'product_query', $wp_query->get( 'wc_query' ), 'a listing of the shop\'s: ' . $url );
		$cards = array();
		while ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			$cards[] = array(
				'id'    => (int) get_the_ID(),
				'title' => html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ),
				'link'  => (string) get_permalink(),
			);
		}
		$wp_query->rewind_posts();
		$_GET = array();
		// WooCommerce keeps the filters chosen for the rest of the request.
		WC_Query::reset_chosen_attributes();
		return $cards;
	}
}
