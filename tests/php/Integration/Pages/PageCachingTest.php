<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Storefront\ProductPageCache;
use Pixonaut\WooCommerce\Tests\Support\FreshRequest;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WC_Product_Simple;
use WP_Term;

/**
 * A product's page response carries its tags for a full-page cache, and
 * a change to what its pages show purges them, by tag and by address.
 */
final class PageCachingTest extends PagesTestCase {

	/**
	 * The purges fired, each as its tags and addresses.
	 *
	 * @var list<array{tags: string[], urls: string[]}>
	 */
	private array $purges = array();

	public function set_up(): void {
		parent::set_up();
		PagePurge::forget();
		$this->purges = array();
		add_action( 'pixonaut_wc_storefront_purge', array( $this, 'record' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_action( 'pixonaut_wc_storefront_purge', array( $this, 'record' ), 10 );
		PagePurge::forget();
		parent::tear_down();
	}

	/**
	 * Records a purge fired.
	 *
	 * @param string[] $tags The tags.
	 * @param string[] $urls The addresses.
	 */
	public function record( array $tags, array $urls ): void {
		$this->purges[] = array(
			'tags' => $tags,
			'urls' => $urls,
		);
	}

	public function test_a_theme_page_response_is_tagged_with_its_product_and_its_theme(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) );

		$this->assertSame( array( 'product-' . $this->product_id, 'theme-hav' ), PagePurge::tags() );
		$this->assertSame( 'product-' . $this->product_id . ' theme-hav', apply_filters( 'wp_headers', array() )[ PagePurge::HEADER ] ?? null );
	}

	public function test_another_integration_s_tags_stay_in_the_header(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		$this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) );

		$headers = apply_filters( 'wp_headers', array( PagePurge::HEADER => 'site-1 product-' . $this->product_id ) );

		$this->assertSame( 'site-1 product-' . $this->product_id . ' theme-hav', $headers[ PagePurge::HEADER ] );
	}

	public function test_a_product_without_pages_is_tagged_with_itself_and_other_responses_are_not_tagged(): void {
		$this->open( (string) get_permalink( $this->product_id ) );
		$this->assertSame( array( 'product-' . $this->product_id ), PagePurge::tags() );

		$this->open( home_url( '/' ) );
		$this->assertSame( array(), PagePurge::tags() );
		$this->assertArrayNotHasKey( PagePurge::HEADER, apply_filters( 'wp_headers', array() ) );
	}

	public function test_a_product_purge_lists_every_address_the_table_has_of_it(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
				'skog'   => array( ProductThemes::UNAVAILABLE, ProductThemes::NOT_READY ),
			)
		);
		PageSlugs::rename( $this->product_id, $this->page( 'hav' )->page_key ?? '', 'havet' );
		PagePurge::forget();

		PagePurge::product( $this->product_id );
		PagePurge::flush();

		$this->assertCount( 1, $this->purges );
		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[0]['tags'] );
		$this->assertEqualsCanonicalizing(
			array(
				home_url( '/produkt/personlig-fodelsetavla/' ),
				home_url( '/produkt/arktis-personlig-fodelsetavla/' ),
				home_url( '/produkt/havet/' ),
				home_url( '/produkt/havet-personlig-fodelsetavla/' ),
				home_url( '/produkt/skogen-personlig-fodelsetavla/' ),
			),
			$this->purges[0]['urls'],
			'its own address, each page in every state, and the old address'
		);
	}

	public function test_a_product_with_no_pages_purges_nothing(): void {
		PagePurge::product( $this->product_id );
		PagePurge::flush();

		$this->assertSame( array(), $this->purges );
	}

	public function test_a_projection_purges_the_product(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		$plugin = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );

		$plugin->theme_projection()->project( $this->product() );
		PagePurge::flush();

		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[0]['tags'] ?? null );
		$this->assertContains( home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->purges[0]['urls'] );
	}

	public function test_a_theme_edit_purges_its_tag_and_its_pages_in_every_product(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		$other = new WC_Product_Simple();
		$other->set_name( 'Personlig karta' );
		$other->set_status( 'publish' );
		$other_id = $other->save();
		$this->sell( array( 'hav' => self::sold() ), $other_id );
		$term = $this->theme_term( 'hav', 'Havet' );
		PagePurge::forget();

		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'description' => 'Om havet' ) );
		PagePurge::flush();

		$this->assertSame( array( 'theme-hav' ), $this->purges[0]['tags'] ?? null );
		$this->assertEqualsCanonicalizing(
			array(
				home_url( '/produkt/havet-personlig-fodelsetavla/' ),
				home_url( '/produkt/havet-personlig-karta/' ),
			),
			$this->purges[0]['urls']
		);
	}

	public function test_a_theme_s_slug_changed_purges_its_old_key_too(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		$term = $this->theme_term( 'hav', 'Havet' );
		PagePurge::forget();

		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'slug' => 'ocean' ) );
		PagePurge::flush();

		$this->assertContains( 'theme-hav', $this->purges[0]['tags'] ?? array() );
		$this->assertContains( home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->purges[0]['urls'] );
	}

	public function test_a_product_saved_purges_it_before_any_projection(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		PagePurge::forget();

		$product = $this->product();
		$product->set_regular_price( '249' );
		$product->save();
		PagePurge::flush();

		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[0]['tags'] ?? null );
		$this->assertContains( home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->purges[0]['urls'] );
	}

	public function test_a_product_whose_address_changes_purges_its_old_addresses(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		PagePurge::forget();

		wp_update_post(
			array(
				'ID'        => $this->product_id,
				'post_name' => 'fodelsetavla',
			)
		);
		PagePurge::flush();

		$this->assertContains( home_url( '/produkt/personlig-fodelsetavla/' ), $this->purges[0]['urls'] ?? array(), 'the address it had' );
	}

	public function test_a_theme_deleted_purges_its_tag(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		$term = $this->theme_term( 'hav', 'Havet' );
		PagePurge::forget();

		wp_delete_term( $term->term_id, ThemeAttribute::TAXONOMY );
		PagePurge::flush();

		$this->assertSame( array( 'theme-hav' ), $this->purges[0]['tags'] ?? null );
		$this->assertSame( array( home_url( '/produkt/havet-personlig-fodelsetavla/' ) ), $this->purges[0]['urls'] );
	}

	public function test_a_page_address_changed_purges_the_product_with_its_old_address(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		PagePurge::forget();

		PageSlugs::rename( $this->product_id, $this->page( 'hav' )->page_key ?? '', 'havet' );
		PagePurge::flush();

		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[0]['tags'] ?? null );
		$this->assertContains( home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->purges[0]['urls'], 'the old address, which moves now' );
		$this->assertContains( home_url( '/produkt/havet/' ), $this->purges[0]['urls'] );
	}

	public function test_a_product_trashed_or_deleted_purges_the_addresses_it_had(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		PagePurge::forget();

		wp_trash_post( $this->product_id );
		PagePurge::flush();
		wp_delete_post( $this->product_id, true );
		PagePurge::flush();

		$this->assertCount( 2, $this->purges );
		$this->assertContains( home_url( '/produkt/havet-personlig-fodelsetavla/' ), $this->purges[0]['urls'], 'read before the trash changes its address' );
		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[1]['tags'] );
	}

	public function test_a_page_purge_lists_the_page(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		PagePurge::page( $this->page( 'hav' ) );
		PagePurge::flush();

		$this->assertSame( array( 'product-' . $this->product_id ), $this->purges[0]['tags'] ?? null );
		$this->assertSame( array( PageUrls::address( $this->page( 'hav' ) ) ), $this->purges[0]['urls'] );
	}

	public function test_purges_queued_in_a_request_fire_once_together(): void {
		$this->sell( array( 'hav' => self::sold() ) );
		PagePurge::forget();

		PagePurge::product( $this->product_id );
		PagePurge::product( $this->product_id );
		PagePurge::theme( 'hav' );
		PagePurge::flush();
		PagePurge::flush();

		$this->assertCount( 1, $this->purges );
		$this->assertSame( array( 'product-' . $this->product_id, 'theme-hav' ), $this->purges[0]['tags'] );
		$this->assertSame( array_unique( $this->purges[0]['urls'] ), $this->purges[0]['urls'] );
	}

	public function test_a_kept_product_page_read_is_the_page_s_own(): void {
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);

		$this->assertSame( 'hav', $this->kept_read( '/produkt/havet-personlig-fodelsetavla/', 'hav' ) );
		$this->assertSame( 'arktis', $this->kept_read( '/produkt/arktis-personlig-fodelsetavla/', 'arktis' ), 'another page reads its own' );
		$this->assertSame( 'hav', $this->kept_read( '/produkt/havet-personlig-fodelsetavla/', 'built again' ), 'kept per page' );
	}

	/**
	 * What a kept read of the product answers on a page, in a request of its own.
	 *
	 * @param string $path  The page's path.
	 * @param string $built What the read builds when nothing is kept.
	 */
	private function kept_read( string $path, string $built ): string {
		$this->open( home_url( $path ) );
		FreshRequest::forget_page_reads();
		return ProductPageCache::remember( $this->product(), 'test', '', static fn (): string => $built );
	}

	/**
	 * A theme's term, as a projection writes it.
	 *
	 * @param string $key  The theme key.
	 * @param string $name Its name.
	 */
	private function theme_term( string $key, string $name ): WP_Term {
		ThemeAttribute::ensure();
		$term = ThemeAttribute::term( $key, $name );
		$this->assertInstanceOf( WP_Term::class, $term );
		return $term;
	}
}
