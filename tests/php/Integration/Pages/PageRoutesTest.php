<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PageField;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Order_Item_Product;
use WC_Product_Simple;
use WP_Error;
use WP_Query;

/**
 * Each page of a product has an address of its own, made once from its
 * name, that WordPress reads as the product's page: it answers as the
 * page's state says, and the product's own address sends the shopper on
 * to a page.
 */
final class PageRoutesTest extends PagesTestCase {

	/**
	 * 767 bytes, the index limit of MySQL's older row formats, in utf8mb4's 4-byte characters.
	 */
	private const MAX_INDEX_CHARS = 191;

	public function test_each_theme_gets_a_page_whose_address_is_made_from_its_name(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->assertSame( 'arktis-personlig-fodelsetavla', $this->page( 'arktis' )->slug );
		$this->assertSame( 'havet-personlig-fodelsetavla', $this->page( 'hav' )->slug );
		$this->assertSame( array( 0, 1 ), array( $this->page( 'arktis' )->position, $this->page( 'hav' )->position ) );
		$this->assertSame( home_url( '/produkt/arktis-personlig-fodelsetavla/' ), get_permalink( $this->product_id ), 'the product links to its first page sold' );
	}

	public function test_a_page_address_renders_the_product_with_the_page_as_the_request_state(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->assertNull( $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ), 'a page sold answers 200' );
		$this->assertTrue( is_product() );
		$this->assertSame( $this->product_id, get_queried_object_id() );
		$this->assertSame( PageKey::theme( 'hav' ), PageRequest::current()?->page_key );
		$this->assertSame( home_url( '/produkt/havet-personlig-fodelsetavla/' ), get_permalink( $this->product_id ), 'inside the page, the product is the page' );
		$this->assertFalse( apply_filters( 'redirect_canonical', home_url( '/produkt/personlig-fodelsetavla/' ), home_url( '/produkt/havet-personlig-fodelsetavla/' ) ), 'WordPress does not send the page on to the product' );
		$this->assertStringStartsWith( 'Havet – Personlig födelsetavla', html_entity_decode( wp_get_document_title() ) );
		$this->assertStringContainsString( 'Havet – Personlig födelsetavla</h1>', html_entity_decode( $this->summary() ), 'headed by the page’s name' );
		$this->assertSame( self::PRODUCT_NAME, get_the_title( $this->product_id ), 'named as itself anywhere else' );
	}

	/**
	 * The classic product summary of the request's product.
	 */
	private function summary(): string {
		global $product, $post;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the product page's own post, as its loop sets it.
		$post    = get_post( $this->product_id );
		$product = $this->product();
		$this->assertInstanceOf( \WP_Post::class, $post );
		setup_postdata( $post );
		ob_start();
		do_action( 'woocommerce_single_product_summary' );
		return (string) ob_get_clean();
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function permalink_settings(): array {
		return array(
			'default'              => array( '/%postname%/', 'product', '/product/arktis-personlig-fodelsetavla/' ),
			'shop base'            => array( '/%postname%/', '/shop', '/shop/arktis-personlig-fodelsetavla/' ),
			'shop base, category'  => array( '/%postname%/', '/shop/%product_cat%', '/shop/posters/arktis-personlig-fodelsetavla/' ),
			'custom base'          => array( '/%postname%/', '/butik/produkt', '/butik/produkt/arktis-personlig-fodelsetavla/' ),
			'no pretty permalinks' => array( '', 'product', '/?product=arktis-personlig-fodelsetavla' ),
		);
	}

	/**
	 * @dataProvider permalink_settings
	 *
	 * @param string $structure    WordPress's permalink structure.
	 * @param string $product_base The shop's product base.
	 * @param string $path         The page's address expected.
	 */
	public function test_a_page_address_keeps_the_product_permalinks_parts( string $structure, string $product_base, string $path ): void {
		$this->use_permalinks( $structure, $product_base );
		$category = wp_insert_term( 'Posters', 'product_cat', array( 'slug' => 'posters' ) );
		$this->assertIsArray( $category );
		wp_set_object_terms( $this->product_id, array( (int) $category['term_id'] ), 'product_cat' );
		$this->sell( array( 'arktis' => self::sold() ) );

		$url = PageUrls::url( $this->product( $this->product_id ), PageKey::theme( 'arktis' ) );

		$this->assertSame( home_url( $path ), $url );
		$this->assertNull( $this->open( (string) $url ) );
		$this->assertSame( $this->product_id, get_queried_object_id() );
		$this->assertSame( PageKey::theme( 'arktis' ), PageRequest::current()?->page_key );
		if ( str_contains( $product_base, '%product_cat%' ) ) {
			// WooCommerce's canonical redirect compares it with the product's.
			$this->assertSame( 'posters', get_query_var( 'product_cat' ) );
		}
	}

	public function test_the_product_address_sends_the_shopper_on_to_its_default_page(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->assertSame(
			array(
				'status'   => 302,
				'location' => home_url( '/produkt/arktis-personlig-fodelsetavla/' ),
			),
			$this->open( PageUrls::bare( $this->product_id ) )
		);
		$this->assertSame(
			array(
				'status'   => 302,
				'location' => home_url( '/produkt/arktis-personlig-fodelsetavla/?storlek=50x70' ),
			),
			$this->open( add_query_arg( 'storlek', '50x70', PageUrls::bare( $this->product_id ) ) ),
			'with the options the link chooses'
		);
	}

	public function test_a_product_address_naming_a_page_in_its_query_moves_to_the_page(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		$page = array(
			'status'   => 301,
			'location' => home_url( '/produkt/havet-personlig-fodelsetavla/' ),
		);

		$this->assertSame( $page, $this->open( add_query_arg( PageCheck::FIELD, 'hav', PageUrls::bare( $this->product_id ) ) ) );
		$this->assertSame( $page, $this->open( add_query_arg( PageCheck::FIELD, PageKey::theme( 'hav' ), PageUrls::bare( $this->product_id ) ) ) );
		$this->assertSame( $page, $this->open( add_query_arg( 'attribute_pa_tema', 'hav', PageUrls::bare( $this->product_id ) ) ) );
	}

	public function test_a_page_not_checked_yet_answers_but_cannot_be_bought_and_is_left_out_of_search_engines(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => array( ProductThemes::UNAVAILABLE, ProductThemes::NOT_READY ),
			)
		);
		$this->assertSame( PageRow::UNCHECKED, $this->page( 'hav' )->state );

		$this->assertNull( $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ) );
		$this->assertFalse( $this->product()->is_purchasable() );
		$robots = apply_filters( 'wp_robots', array( 'max-image-preview' => 'large' ) );
		$this->assertTrue( $robots['noindex'] ?? false );
		$this->assertTrue( $robots['follow'] ?? false );
		$this->assertSame( 'noindex, follow', apply_filters( 'wpseo_robots', 'index, follow' ) );
		$this->assertStringContainsString( 'pixonaut-unavailable', $this->summary(), 'the page says it cannot be bought' );

		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ) );
		$this->assertTrue( $this->product()->is_purchasable(), 'the sold page can be bought' );
		$this->assertTrue( apply_filters( 'wp_robots', array() )['noindex'] ?? false, 'and is left out too until it has a text of its own (PageTextsTest)' );
	}

	/**
	 * @return array<string, array{0: array{0: string, 1?: string|null}}>
	 */
	public static function pages_moving_on(): array {
		return array(
			'retired'  => array( array( ProductThemes::UNAVAILABLE, ProductThemes::RETIRED ) ),
			'excluded' => array( array( ProductThemes::EXCLUDED ) ),
		);
	}

	/**
	 * @dataProvider pages_moving_on
	 *
	 * @param array{0: string, 1?: string|null} $state The page's theme's state and reason.
	 */
	public function test_a_retired_or_excluded_page_moves_to_the_default_page( array $state ): void {
		$this->sell(
			array(
				'arktis' => $state,
				'hav'    => self::sold(),
			)
		);

		$this->assertSame(
			array(
				'status'   => 301,
				'location' => home_url( '/produkt/havet-personlig-fodelsetavla/' ),
			),
			$this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) )
		);
	}

	public function test_while_no_page_shows_the_product_shows_itself_and_a_retired_page_goes_there_for_now(): void {
		$this->sell( array( 'arktis' => array( ProductThemes::UNAVAILABLE, ProductThemes::RETIRED ) ) );

		$this->assertSame(
			array(
				'status'   => 302,
				'location' => home_url( '/produkt/personlig-fodelsetavla/' ),
			),
			$this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) )
		);
		$this->assertNull( $this->open( home_url( '/produkt/personlig-fodelsetavla/' ) ) );
		$this->assertTrue( is_product() );
		$this->assertSame( home_url( '/produkt/personlig-fodelsetavla/' ), get_permalink( $this->product_id ) );
	}

	public function test_a_page_whose_theme_is_gone_answers_410(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		$this->sell( array( 'hav' => self::sold() ) );

		$this->assertSame( PageRow::GONE, $this->page( 'arktis' )->state );
		$this->assertSame(
			array(
				'status'   => 410,
				'location' => null,
			),
			$this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) )
		);
		$this->assertTrue( is_404(), 'the page itself is not shown' );
	}

	public function test_the_pages_of_a_deleted_product_answer_410(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		wp_delete_post( $this->product_id, true );

		$this->assertSame(
			array(
				'status'   => 410,
				'location' => null,
			),
			$this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) )
		);
	}

	public function test_a_page_of_a_product_not_public_answers_as_the_product_does(): void {
		$this->sell( array( 'arktis' => self::sold() ) );
		wp_update_post(
			array(
				'ID'          => $this->product_id,
				'post_status' => 'draft',
			)
		);

		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ) );
		$this->assertTrue( is_404(), 'a shopper does not see a draft' );
	}

	public function test_a_page_of_a_product_not_public_gives_no_address_away(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => array( ProductThemes::EXCLUDED ),
			)
		);
		$this->assertInstanceOf( PageRow::class, PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'polar-fodelsetavla' ) );
		wp_update_post(
			array(
				'ID'          => $this->product_id,
				'post_status' => 'draft',
			)
		);

		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ), 'an old address sends no shopper on to a draft’s page' );
		$this->assertTrue( is_404() );
		$this->assertNull( $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ), 'an excluded page sends no shopper on to a draft’s default page' );
		$this->assertTrue( is_404() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// A draft's address is WordPress's plain one.
		$this->assertSame( 301, $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) )['status'] ?? null, 'whoever may see the draft is sent on' );
	}

	public function test_a_product_in_the_trash_keeps_its_pages(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		wp_trash_post( $this->product_id );
		PageRows::project( $this->product() );

		$this->assertSame( PageRow::SOLD, $this->page( 'arktis' )->state );
	}

	public function test_a_renamed_theme_keeps_its_page_address(): void {
		$this->sell( array( 'arktis' => self::sold() ) );
		$product = $this->product();
		( new ProductThemes(
			sides: self::sides(),
			themes: array(
				'arktis' => array(
					'name'   => 'Polarnatt',
					'state'  => ProductThemes::SOLD,
					'reason' => null,
				),
			)
		) )->save_to( $product );
		PageRows::project( $product );

		$this->assertSame( 'arktis-personlig-fodelsetavla', $this->page( 'arktis' )->slug );
		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ) );
		$this->assertStringStartsWith( 'Polarnatt – Personlig födelsetavla', html_entity_decode( wp_get_document_title() ), 'the page is named by the theme’s name now' );
	}

	public function test_a_merchant_slug_change_leaves_the_old_address_moving_to_the_new(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		$moved = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'polar-fodelsetavla' );

		$this->assertInstanceOf( PageRow::class, $moved );
		$this->assertSame( 'polar-fodelsetavla', $moved->slug );
		$this->assertNull( $this->open( home_url( '/produkt/polar-fodelsetavla/' ) ) );
		$this->assertSame(
			array(
				'status'   => 301,
				'location' => home_url( '/produkt/polar-fodelsetavla/?storlek=30x40' ),
			),
			$this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/?storlek=30x40' ) )
		);

		$back = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'arktis-personlig-fodelsetavla' );
		$this->assertInstanceOf( PageRow::class, $back, 'a page takes back an address it had' );
		$this->assertSame(
			array(
				'status'   => 301,
				'location' => home_url( '/produkt/arktis-personlig-fodelsetavla/' ),
			),
			$this->open( home_url( '/produkt/polar-fodelsetavla/' ) )
		);
	}

	public function test_a_slug_change_that_fails_keeps_the_old_address_it_took_back(): void {
		$this->sell( array( 'arktis' => self::sold() ) );
		$moved = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'polar-fodelsetavla' );
		$this->assertInstanceOf( PageRow::class, $moved );
		$table  = PageTable::table();
		$broken = static fn ( string $query ): string => str_starts_with( $query, "UPDATE `{$table}`" ) ? 'UPDATE pixonaut_no_such_table SET slug = 1' : $query;
		add_filter( 'query', $broken );

		$back = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'arktis-personlig-fodelsetavla' );
		remove_filter( 'query', $broken );

		$this->assertInstanceOf( WP_Error::class, $back );
		$this->assertSame( 'polar-fodelsetavla', $this->page( 'arktis' )->slug );
		$old = PageTable::by_slug( 'arktis-personlig-fodelsetavla' );
		$this->assertSame( array( PageRow::OLD, $moved->id ), array( $old?->kind, $old?->target_id ), 'the old address still sends the shopper on to the page' );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refused_slugs(): array {
		return array(
			'empty'               => array( '', PageSlugs::EMPTY ),
			'a feed'              => array( 'feed', PageSlugs::RESERVED ),
			'embed'               => array( 'embed', PageSlugs::RESERVED ),
			'all digits'          => array( '2024', PageSlugs::RESERVED ),
			'a product has it'    => array( 'personlig-fodelsetavla', PageSlugs::TAKEN ),
			'another page has it' => array( 'havet-personlig-fodelsetavla', PageSlugs::TAKEN ),
		);
	}

	/**
	 * @dataProvider refused_slugs
	 *
	 * @param string $slug The slug asked for.
	 * @param string $code The refusal expected.
	 */
	public function test_a_slug_a_product_page_or_wordpress_uses_is_refused( string $slug, string $code ): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$refused = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), $slug );

		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( $code, $refused->get_error_code() );
		$this->assertSame( 'arktis-personlig-fodelsetavla', $this->page( 'arktis' )->slug );
	}

	public function test_a_later_product_whose_slug_a_page_has_gets_the_next_free_one(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		$later = new WC_Product_Simple();
		$later->set_name( 'Arktis personlig födelsetavla' );
		$later->set_status( 'publish' );
		$later->save();

		$this->assertSame( 'arktis-personlig-fodelsetavla-2', get_post_field( 'post_name', $later->get_id() ) );
		$this->assertNull( $this->open( home_url( '/produkt/arktis-personlig-fodelsetavla/' ) ) );
		$this->assertSame( $this->product_id, get_queried_object_id(), 'the page keeps its address' );
	}

	public function test_a_new_page_skips_a_slug_a_product_has_or_had(): void {
		$other = new WC_Product_Simple();
		$other->set_name( 'Havet personlig födelsetavla' );
		$other->set_status( 'publish' );
		$other->save();
		add_post_meta( $other->get_id(), '_wp_old_slug', 'arktis-personlig-fodelsetavla' );

		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->assertSame( 'arktis-personlig-fodelsetavla-2', $this->page( 'arktis' )->slug );
		$this->assertSame( 'havet-personlig-fodelsetavla-2', $this->page( 'hav' )->slug );
	}

	public function test_the_nightly_audit_reports_an_address_a_page_and_a_product_share(): void {
		global $wpdb;
		$this->sell( array( 'arktis' => self::sold() ) );
		$other = new WC_Product_Simple();
		$other->set_name( 'Annan' );
		$other->set_status( 'publish' );
		$other->save();
		// Written past WordPress, as an import might.
		$wpdb->update( $wpdb->posts, array( 'post_name' => 'arktis-personlig-fodelsetavla' ), array( 'ID' => $other->get_id() ) );
		$logger = new \Pixonaut\WooCommerce\Tests\Support\RecordingLogger();

		$found = ( new \Pixonaut\WooCommerce\Pages\PageAudit( $logger ) )->run();

		$this->assertSame(
			array(
				array(
					'slug'       => 'arktis-personlig-fodelsetavla',
					'lang'       => PageTable::SITE_LANG,
					'product_id' => $this->product_id,
					'post_id'    => $other->get_id(),
				),
			),
			$found
		);
		$this->assertCount( 1, $logger->entries );
	}

	public function test_related_products_cart_lines_and_order_items_link_to_pages(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		$product = $this->product();

		$this->assertSame( home_url( '/produkt/arktis-personlig-fodelsetavla/' ), $product->get_permalink(), 'related products and listings link to the default page' );
		$this->assertSame(
			home_url( '/produkt/havet-personlig-fodelsetavla/' ),
			apply_filters(
				'woocommerce_cart_item_permalink',
				$product->get_permalink(),
				array(
					'data'              => $product,
					PageCheck::CART_KEY => 'hav',
				),
				'line'
			)
		);
		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		$item->add_meta_data( PageCheck::SOLD_THEME_META, 'hav' );
		$this->assertSame( home_url( '/produkt/havet-personlig-fodelsetavla/' ), apply_filters( 'woocommerce_order_item_permalink', $product->get_permalink(), $item, wc_create_order() ), 'the order emails and the account link the page bought' );
	}

	public function test_a_page_form_names_its_page_so_the_add_to_cart_buys_it(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		$product = $this->product();
		$this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) );
		$GLOBALS['product'] = $product;

		ob_start();
		do_action( 'woocommerce_before_add_to_cart_button' );
		$form = (string) ob_get_clean();

		$this->assertStringContainsString( '<input type="hidden" name="pixonaut_page" value="hav" />', $form );
		// WooCommerce adds to the cart before the request's address is read as a page.
		PageRequest::forget();
		$_REQUEST[ PageCheck::FIELD ] = 'hav';
		wc_load_cart();
		WC()->cart->empty_cart();
		// As WooCommerce's form handler adds: validation, then the line.
		$this->assertTrue( apply_filters( 'woocommerce_add_to_cart_validation', true, $this->product_id, 1 ) );
		$key  = WC()->cart->add_to_cart( $this->product_id );
		$line = WC()->cart->get_cart_item( (string) $key );
		WC()->cart->empty_cart();
		$this->assertSame( 'hav', $line[ PageCheck::CART_KEY ] ?? null, 'the line buys the page its form was on, not the default page' );
		$this->assertSame( home_url( '/produkt/havet-personlig-fodelsetavla/' ), apply_filters( 'woocommerce_cart_item_permalink', $product->get_permalink(), $line, $key ) );
	}

	public function test_a_listing_reads_its_products_pages_in_one_query(): void {
		$ids = array( $this->product_id );
		foreach ( array( 'Personlig stjärnkarta', 'Personlig tavla' ) as $name ) {
			$product = new WC_Product_Simple();
			$product->set_name( $name );
			$product->set_status( 'publish' );
			$ids[] = $product->save();
		}
		$this->sell( array( 'arktis' => self::sold() ) );
		$this->sell( array( 'hav' => self::sold() ), $ids[1] );
		foreach ( $ids as $id ) {
			PageTable::forget( $id );
		}
		global $wpdb;

		$listed = new WP_Query(
			array(
				'post_type' => 'product',
				'post__in'  => $ids,
			)
		);
		$this->assertCount( count( $ids ), (array) $listed->posts );
		$before = $wpdb->num_queries;
		$pages  = array_map( static fn ( int $id ): ?string => PageTable::default_page( $id )?->slug, $ids );

		$this->assertSame( array( 'arktis-personlig-fodelsetavla', 'havet-personlig-stjarnkarta', null ), $pages );
		$this->assertSame( 0, $wpdb->num_queries - $before, 'each product’s pages, or that it has none, are known already' );
	}

	public function test_the_table_has_its_unique_keys_within_the_index_limit(): void {
		PageTable::create();

		$this->assertEqualsCanonicalizing( array( 'PRIMARY', 'lang_slug', 'product_page' ), PageTable::unique_keys() );
		$this->assertLessThanOrEqual( self::MAX_INDEX_CHARS, PageTable::MAX_LANG_LENGTH + PageTable::MAX_SLUG_LENGTH, 'a language and a slug fit one index of 767 utf8mb4 bytes' );
	}

	public function test_a_product_with_layouts_and_no_themes_has_a_page_per_layout(): void {
		$product = $this->product();
		( new ProductThemes(
			sides: self::sides(),
			layouts: array(
				'storasyster' => array(
					'name'   => 'Storasyster',
					'state'  => ProductThemes::SOLD,
					'reason' => null,
				),
				'storebror'   => array(
					'name'   => 'Storebror',
					'state'  => ProductThemes::SOLD,
					'reason' => null,
				),
			)
		) )->save_to( $product );
		PageRows::project( $product );

		$page = PageTable::page( $this->product_id, PageKey::layout( 'storebror' ) );
		$this->assertInstanceOf( PageRow::class, $page );
		$this->assertSame( 'storebror-personlig-fodelsetavla', $page->slug );
		$this->assertNull( $this->open( home_url( '/produkt/storebror-personlig-fodelsetavla/' ) ) );
		$this->assertSame( PageKey::layout( 'storebror' ), PageRequest::current()?->page_key );
		$this->assertNull( PageField::theme_of( $product ), 'a layout’s page names no theme in its form' );
	}

	public function test_a_product_without_themes_or_layouts_keeps_its_own_address(): void {
		PageRows::project( $this->product() );

		$this->assertSame( array(), PageTable::pages_of( $this->product_id ) );
		$this->assertSame( home_url( '/produkt/personlig-fodelsetavla/' ), get_permalink( $this->product_id ) );
		$this->assertNull( $this->open( home_url( '/produkt/personlig-fodelsetavla/' ) ) );
	}
}
