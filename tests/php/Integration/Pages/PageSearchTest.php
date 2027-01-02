<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PageAlternates;
use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageStructuredData;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Storefront\CardSitemapProvider;
use Pixonaut\WooCommerce\Storefront\CardSitemaps;
use Pixonaut\WooCommerce\Storefront\CardStructuredData;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\Projection;
use ReflectionProperty;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Structured_Data;
use WP_Query;

/**
 * What search engines are told of a product's pages: each page's
 * structured data (a `ProductGroup` per layout, checked against a fixture
 * per kind of page), the sitemap of the pages they may list, and the
 * page's addresses in the shop's other languages.
 *
 * WPML and Polylang are not installed: their language API, which both
 * answer, is answered as they would.
 */
final class PageSearchTest extends PagesTestCase {

	/**
	 * Words in a text long enough for the gate.
	 */
	private const LONG = 130;

	/**
	 * A variation's attribute, and its values.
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

	/**
	 * The layouts of a product without themes, each a page.
	 */
	private const SIBLINGS = array(
		'storasyster' => 'Storasyster',
		'storebror'   => 'Storebror',
	);

	private const FIXTURES = __DIR__ . '/fixtures/';

	/**
	 * A post's language, by post id, as a multilingual plugin answers it.
	 *
	 * @var array<int, string>
	 */
	private array $languages = array();

	/**
	 * Each product's translations, by language, by the original's id.
	 *
	 * @var array<int, array<string, int>>
	 */
	private array $translations = array();

	private string $current_language = 'sv';

	/**
	 * The shop's variable poster.
	 *
	 * @var WC_Product_Variable
	 */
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
		( new ReflectionProperty( WC_Structured_Data::class, '_data' ) )->setValue( WC()->structured_data, array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	public function tear_down(): void {
		PageTexts::forget();
		foreach ( array( 'wpml_default_language', 'wpml_current_language', 'wpml_post_language_details', 'wpml_active_languages', 'wpml_object_id' ) as $filter ) {
			remove_all_filters( $filter );
		}
		( new ReflectionProperty( WC_Structured_Data::class, '_data' ) )->setValue( WC()->structured_data, array() );
		parent::tear_down();
	}

	public function test_a_theme_page_is_one_group_per_layout_sold_with_the_other_listed_pages_by_address(): void {
		$this->poster_in( array( 'hav', 'arktis', 'skog' ), self::LAYOUTS );
		$this->approve( 'hav', 'hav' );
		$this->approve( 'arktis', 'arktis' );
		$this->poster->set_average_rating( 4.5 );
		$this->poster->set_review_count( 2 );
		$this->poster->save();

		$this->open_page( 'hav', $this->poster->get_id() );

		$this->assertSame( $this->fixture( 'theme-page.json' ), $this->described( $this->poster ) );
	}

	public function test_a_layout_page_is_a_group_of_its_layout_alone(): void {
		$product = new WC_Product_Simple();
		$product->set_name( 'Syskontröja' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '249' );
		$product->set_sku( 'TROJA' );
		$product->save();
		$looks = array();
		foreach ( self::SIBLINGS as $handle => $name ) {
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
		$this->assertNull( $this->open( (string) PageUrls::of_row( $page ) ) );

		$this->assertSame(
			$this->fixture(
				'layout-page.json',
				array(
					'{product}' => (string) $product->get_id(),
					'{page}'    => (string) PageUrls::of_row( $page ),
				)
			),
			$this->described( $product )
		);
	}

	public function test_the_plugin_alone_describes_a_pages_product_whichever_seo_plugin_is_active(): void {
		$this->poster_in( array( 'hav', 'arktis' ), array() );
		$this->open_page( 'hav', $this->poster->get_id() );
		( new CardStructuredData() )->take_over();

		$GLOBALS['product'] = $this->poster;
		ob_start();
		do_action( 'woocommerce_single_product_summary' );
		ob_end_clean();
		unset( $GLOBALS['product'] );
		$this->assertSame( array(), WC()->structured_data->get_data(), 'WooCommerce describes no product on it' );

		$yoast = array(
			array( '@type' => 'WebPage' ),
			array( '@type' => 'Product' ),
			array( '@type' => array( 'Product', 'ProductGroup' ) ),
		);
		$this->assertSame( array( array( '@type' => 'WebPage' ) ), apply_filters( 'wpseo_schema_graph', $yoast, null ), 'Yoast SEO keeps its page, not its product' );
		$rank_math = array(
			'WebPage'     => array( '@type' => 'WebPage' ),
			'richSnippet' => array( '@type' => 'Product' ),
		);
		$rank_math = apply_filters( 'rank_math/json_ld', $rank_math, null ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's filter.
		$this->assertSame( array( 'WebPage' => array( '@type' => 'WebPage' ) ), $rank_math, 'nor Rank Math' );

		ob_start();
		( new CardStructuredData() )->print_page();
		$printed = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $printed, '<script type="application/ld+json">' ), 'one group: the poster has no layouts' );
		$this->assertStringContainsString( '"@type":"ProductGroup"', $printed );

		$this->open( home_url( '/' ) );
		$this->assertSame( $yoast, apply_filters( 'wpseo_schema_graph', $yoast, null ), 'off a page, their graphs are theirs' );
	}

	public function test_the_sitemap_lists_each_page_search_engines_may_list_and_no_other_address(): void {
		$this->poster_in( array( 'hav', 'arktis', 'skog' ), array() );
		$this->approve( 'hav', 'hav' );
		$this->assertInstanceOf( PageRow::class, PageSlugs::rename( $this->poster->get_id(), PageKey::theme( 'hav' ), 'havet-poster' ) );
		$ordinary = new WC_Product_Simple();
		$ordinary->set_name( 'Mugg' );
		$ordinary->set_status( 'publish' );
		$ordinary->save();

		$listed = array_column( ( new CardSitemapProvider() )->get_url_list( 1 ), 'loc' );

		$this->assertSame( array( PageUrls::of_row( $this->page( 'hav', $this->poster->get_id() ) ) ), $listed, 'the listed page alone: not the bare address, the old slug, a page without text or one unchecked' );
		$this->assertSame( 1, ( new CardSitemapProvider() )->get_max_num_pages() );

		$args = ( new CardSitemaps() )->without_paged_products(
			array(
				'post_type' => 'product',
				'fields'    => 'ids',
			),
			'product'
		);
		$ids  = array();
		foreach ( ( new WP_Query( $args ) )->posts ?? array() as $post ) {
			$ids[] = is_int( $post ) ? $post : $post->ID;
		}
		$this->assertNotContains( $this->poster->get_id(), $ids, 'the product leaves WordPress\'s sitemap of products' );
		$this->assertContains( $ordinary->get_id(), $ids );
		foreach ( array( 'wpseo_sitemap_entry', 'rank_math/sitemap/entry' ) as $filter ) {
			$this->assertFalse( apply_filters( $filter, array( 'loc' => 'x' ), 'post', get_post( $this->poster->get_id() ) ), $filter . ' leaves it out' );
			$this->assertSame( array( 'loc' => 'x' ), apply_filters( $filter, array( 'loc' => 'x' ), 'post', get_post( $ordinary->get_id() ) ), $filter . ' keeps an ordinary product' );
		}
	}

	public function test_a_translated_product_has_its_pages_in_its_language_at_addresses_of_their_own(): void {
		$this->poster_in( array( 'hav', 'arktis' ), array() );
		$english = $this->translate( $this->poster, 'en', 'Personal birth poster' );

		$page = PageTable::page( $this->poster->get_id(), PageKey::theme( 'hav' ), 'en' );
		$this->assertInstanceOf( PageRow::class, $page, 'a page per language' );
		$this->assertSame( 'havet-personal-birth-poster', $page->slug, 'named in its language' );
		$this->assertSame( PageRow::SOLD, $page->state );

		$this->current_language = 'en';
		$this->assertNull( $this->open( (string) PageUrls::of_row( $page ) ) );
		$this->assertSame( $english->get_id(), get_queried_object_id(), 'the translation renders' );
		$this->assertSame( $page->id, PageRequest::of_post( $english->get_id() )?->id );
		$this->assertSame( PageUrls::of_row( $page ), get_permalink( $english->get_id() ), 'the translation links to its page' );

		$this->open( home_url( '/' ) );
		$default = PageTable::default_page( $this->poster->get_id(), 'en' );
		$this->assertInstanceOf( PageRow::class, $default );
		$this->assertSame( PageUrls::of_row( $default ), get_permalink( $english->get_id() ), 'and to its default page elsewhere' );

		$this->open( (string) PageUrls::of_row( $page ) );
		$this->assertContains( 'product-' . $this->poster->get_id(), PagePurge::tags(), 'a translated page is tagged as its original' );

		as_unschedule_all_actions( Projection::ACTION );
		$english->set_description( 'A poster of the sky on the night a child was born.' );
		$english->save();
		$queued = array(
			'product_id' => $this->poster->get_id(),
			'attempt'    => 1,
		);
		$this->assertTrue( WaitingJob::exists( Projection::ACTION, $queued, Projection::GROUP ), 'a translation saved projects its original' );
		as_unschedule_all_actions( Projection::ACTION );
		wp_trash_post( $english->get_id() );
		$this->assertTrue( WaitingJob::exists( Projection::ACTION, $queued, Projection::GROUP ), 'and one trashed' );
		wp_untrash_post( $english->get_id() );
		as_unschedule_all_actions( Projection::ACTION );

		$this->languages[ $english->get_id() ] = 'en';
		unset( $this->translations[ $this->poster->get_id() ]['en'] );
		$this->assertNull( PageUrls::listed( $page ), 'a page whose translation is gone is given to no search engine, even before its rows go' );
		PageRows::project( $this->product( $this->poster->get_id() ) );
		$this->assertSame( PageRow::GONE, PageTable::page( $this->poster->get_id(), PageKey::theme( 'hav' ), 'en' )?->state, 'a translation gone leaves its pages gone' );
	}

	public function test_a_listed_page_names_itself_in_each_language_it_is_listed_in(): void {
		$this->poster_in( array( 'hav', 'arktis' ), array() );
		$this->translate( $this->poster, 'en', 'Personal birth poster' );
		$this->approve( 'hav', 'hav' );
		$this->approve( 'hav', 'sea', 'en' );
		$this->approve( 'arktis', 'arktis' );
		$swedish = $this->page( 'hav', $this->poster->get_id() );
		$english = PageTable::page( $this->poster->get_id(), PageKey::theme( 'hav' ), 'en' );
		$this->assertTrue( $english?->indexable, 'its English text lets it in' );

		$this->open_page( 'hav', $this->poster->get_id() );
		$this->assertSame(
			array(
				'sv-SE'     => PageUrls::of_row( $swedish ),
				'en-GB'     => PageUrls::of_row( $english ),
				'x-default' => PageUrls::of_row( $swedish ),
			),
			PageAlternates::of_request()
		);
		$this->assertSame( array(), apply_filters( 'wpml_hreflangs', array( 'en' => 'https://example.org/en/produkt/personal-birth-poster/' ) ), 'WPML names none of its own' );
		$this->assertSame( array(), apply_filters( 'pll_rel_hreflang_attributes', array( 'en' => 'https://example.org/en/produkt/personal-birth-poster/' ) ), 'nor Polylang' );

		$sitemap = array_column( ( new CardSitemapProvider() )->get_url_list( 1 ), 'loc' );
		$this->assertContains( PageUrls::of_row( $english ), $sitemap, 'each language is in the sitemap' );
		$this->assertContains( PageUrls::of_row( $swedish ), $sitemap );
		$this->assertNotContains( PageUrls::of_row( $this->in_english( 'arktis' ) ), $sitemap, 'but not a language without its own text' );

		$this->open_page( 'arktis', $this->poster->get_id() );
		$this->assertSame( array(), PageAlternates::of_request(), 'a page listed in one language names no other' );
	}

	/**
	 * The poster, with a variation per size, selling these themes and layouts.
	 *
	 * @param string[]              $themes  Theme keys sold, the last not checked yet when there are three.
	 * @param array<string, string> $layouts Layout names by handle.
	 * @phpstan-param list<string> $themes
	 */
	private function poster_in( array $themes, array $layouts ): void {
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
			$variation->set_sku( 'POSTER-' . $size );
			$variation->save();
			$this->variations[ $size ] = $variation;
		}
		$looks = array();
		foreach ( $themes as $at => $key ) {
			$unchecked     = 2 === $at;
			$looks[ $key ] = array(
				'name'   => self::NAMES[ $key ],
				'state'  => $unchecked ? ProductThemes::UNAVAILABLE : ProductThemes::SOLD,
				'reason' => $unchecked ? ProductThemes::NOT_READY : null,
			);
		}
		$sold = array();
		foreach ( $layouts as $handle => $name ) {
			$sold[ $handle ] = array(
				'name'   => $name,
				'state'  => ProductThemes::SOLD,
				'reason' => null,
			);
		}
		$reloaded = wc_get_product( $product->get_id() );
		$this->assertInstanceOf( WC_Product_Variable::class, $reloaded );
		$this->poster = $reloaded;
		$ready        = array_keys( array_filter( $looks, static fn ( array $look ): bool => ProductThemes::SOLD === $look['state'] ) );
		( new ProductThemes( sides: self::sides(), themes: $looks, layouts: $sold, configs: array( $product->get_id() => $ready ) ) )->save_to( $this->poster );
		PageRows::project( $this->poster );
	}

	/**
	 * Approves a text of its own for a page, long enough for the gate.
	 *
	 * @param string      $theme The page's theme.
	 * @param string      $seed  What its words start with, none another text's.
	 * @param string|null $lang  Its language; the shop's when not given.
	 */
	private function approve( string $theme, string $seed, ?string $lang = null ): void {
		$body = '<p>' . implode( ' ', array_map( static fn ( int $at ): string => $seed . $at, range( 1, self::LONG ) ) ) . '</p>';
		if ( null === $lang ) {
			$draft = PageTexts::write_draft( $this->poster->get_id(), PageKey::theme( $theme ), array( 'body' => $body ) );
			$this->assertInstanceOf( PageText::class, $draft );
			$this->assertInstanceOf( PageText::class, PageTexts::approve( $draft ) );
		} else {
			$id = wp_insert_post(
				array(
					'post_type'    => PageTexts::POST_TYPE,
					'post_status'  => 'publish',
					'post_content' => $body,
					'meta_input'   => array(
						Schema::PAGE_TEXT_PRODUCT_META => $this->poster->get_id(),
						Schema::PAGE_TEXT_KEY_META     => PageKey::theme( $theme ),
					),
				)
			);

			$this->languages[ $id ] = $lang;
		}
		PageTexts::forget();
		PageRows::project( $this->product( $this->poster->get_id() ) );
	}

	/**
	 * Translates a product into a language, as WPML or Polylang would: a
	 * post of its own, which WPML's language API names as its translation.
	 *
	 * @param WC_Product $product The product.
	 * @param string     $lang    The language.
	 * @param string     $name    Its name there.
	 */
	private function translate( WC_Product $product, string $lang, string $name ): WC_Product {
		$this->speak_languages();
		$translated = new WC_Product_Simple();
		$translated->set_name( $name );
		$translated->set_status( 'publish' );
		$translated->set_regular_price( '199' );
		$translated->save();
		$this->languages[ $translated->get_id() ]          = $lang;
		$this->translations[ $product->get_id() ][ $lang ] = $translated->get_id();
		PageRows::project( $this->product( $product->get_id() ) );
		return $translated;
	}

	/**
	 * Answers WPML's language API as WPML or Polylang would: Swedish is the
	 * shop's language, English its other one.
	 */
	private function speak_languages(): void {
		if ( has_filter( 'wpml_default_language' ) ) {
			return;
		}
		add_filter( 'wpml_default_language', static fn (): string => 'sv' );
		add_filter( 'wpml_current_language', fn (): string => $this->current_language );
		add_filter(
			'wpml_active_languages',
			static fn (): array => array(
				'sv' => array(
					'code' => 'sv',
					'tag'  => 'sv-SE',
				),
				'en' => array(
					'code' => 'en',
					'tag'  => 'en-GB',
				),
			)
		);
		add_filter(
			'wpml_post_language_details',
			fn ( mixed $details, mixed $post_id ): array => array( 'language_code' => $this->languages[ (int) $post_id ] ?? 'sv' ),
			10,
			2
		);
		add_filter(
			'wpml_object_id',
			function ( mixed $id, mixed $type, mixed $original, mixed $lang ): ?int {
				$id = (int) $id;
				if ( 'sv' === $lang ) {
					foreach ( $this->translations as $source => $translated ) {
						if ( in_array( $id, $translated, true ) ) {
							return $source;
						}
					}
					return $id;
				}
				return $this->translations[ $id ][ (string) $lang ] ?? ( $original ? $id : null );
			},
			10,
			4
		);
	}

	private function in_english( string $theme ): PageRow {
		$page = PageTable::page( $this->poster->get_id(), PageKey::theme( $theme ), 'en' );
		$this->assertInstanceOf( PageRow::class, $page );
		return $page;
	}

	private function open_page( string $theme, int $product_id ): void {
		PageTexts::forget();
		$this->assertNull( $this->open( (string) PageUrls::of_row( $this->page( $theme, $product_id ) ) ) );
	}

	/**
	 * The structured data of the request's page, as JSON would have it.
	 *
	 * @param WC_Product $product The product the page renders.
	 * @return mixed
	 */
	private function described( WC_Product $product ): mixed {
		$page = PageRequest::shown();
		$this->assertInstanceOf( PageRow::class, $page );
		return json_decode( (string) wp_json_encode( PageStructuredData::of( $product, $page ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), true );
	}

	/**
	 * A fixture, with the test's ids and addresses in it.
	 *
	 * @param string                $name   The fixture's file.
	 * @param array<string, string> $values What to put in place of its placeholders.
	 * @return mixed
	 */
	private function fixture( string $name, array $values = array() ): mixed {
		if ( isset( $this->poster ) ) {
			$values += array(
				'{product}' => (string) $this->poster->get_id(),
				'{small}'   => (string) $this->variations['30x40']->get_id(),
				'{large}'   => (string) $this->variations['50x70']->get_id(),
				'{hav}'     => (string) PageUrls::of_row( $this->page( 'hav', $this->poster->get_id() ) ),
				'{arktis}'  => (string) PageUrls::of_row( $this->page( 'arktis', $this->poster->get_id() ) ),
			);
		}
		$values += array( '{currency}' => get_woocommerce_currency() );
		$json    = (string) file_get_contents( self::FIXTURES . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a fixture of the tests.
		$decoded = json_decode( $json, true );
		$this->assertIsArray( $decoded, $name );
		return self::filled( $decoded, $values );
	}

	/**
	 * A fixture's values with their placeholders filled in.
	 *
	 * @param mixed                 $value  A value of the fixture.
	 * @param array<string, string> $values By placeholder.
	 * @return mixed
	 */
	private static function filled( mixed $value, array $values ): mixed {
		if ( is_array( $value ) ) {
			return array_map( static fn ( mixed $item ): mixed => self::filled( $item, $values ), $value );
		}
		return is_string( $value ) ? strtr( $value, $values ) : $value;
	}
}
