<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Migrations\ReleaseTrashedPageSlugs;
use Pixonaut\WooCommerce\Pages\PageAudit;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\TrashedPages;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Tests\Support\RecordingLogger;
use WC_Product_Simple;

/**
 * A product in the trash holds none of its pages' slugs: another product
 * may take them meanwhile, and the product takes back, when restored,
 * those still free.
 */
final class TrashedPagesTest extends PagesTestCase {

	private const HAVET = 'havet-personlig-fodelsetavla';

	private const ARKTIS = 'arktis-personlig-fodelsetavla';

	public function set_up(): void {
		parent::set_up();
		// A product comes back as it was before, as the shop's tools restore it.
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
	}

	public function test_a_product_restored_gets_back_the_slug_a_trashed_products_page_took_meanwhile(): void {
		$old = $this->simple( 'Havet personlig födelsetavla' );
		$this->assertSame( self::HAVET, get_post_field( 'post_name', $old ) );
		wp_trash_post( $old );
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			)
		);
		$this->assertSame( self::HAVET, $this->page( 'hav' )->slug, 'the page takes the slug the trashed product freed' );

		wp_trash_post( $this->product_id );
		wp_untrash_post( $old );

		$this->assertSame( self::HAVET, get_post_field( 'post_name', $old ), 'the product restored keeps its slug' );
		$this->assertSame( 'publish', get_post_status( $old ) );
	}

	public function test_a_product_restored_takes_back_its_free_slugs_and_is_told_which_it_lost(): void {
		$this->sell(
			array(
				'hav'    => self::sold(),
				'arktis' => self::sold(),
			)
		);
		wp_trash_post( $this->product_id );
		$other = $this->simple( 'Havet personlig födelsetavla' );
		$this->assertSame( self::HAVET, get_post_field( 'post_name', $other ), 'another product takes a slug the trashed product’s page had' );

		wp_untrash_post( $this->product_id );

		$this->assertSame( self::ARKTIS, $this->page( 'arktis' )->slug, 'a free slug comes back' );
		$this->assertSame( self::HAVET . '-2', $this->page( 'hav' )->slug, 'a page whose slug was taken gets the next free one' );
		$this->assertSame( $other, get_post_field( 'ID', get_page_by_path( self::HAVET, OBJECT, 'product' ) ) );
		$notice = $this->notice();
		$this->assertStringContainsString( '“' . self::HAVET . '” is now “' . self::HAVET . '-2”', $notice );
		$this->assertStringNotContainsString( self::ARKTIS, $notice );
		$this->assertSame( '', get_post_meta( $this->product_id, Schema::PRODUCT_TRASHED_PAGE_SLUGS_META, true ) );
	}

	public function test_another_products_page_may_take_a_slug_while_its_page_is_in_the_trash(): void {
		$this->sell( array( 'arktis' => self::sold() ) );
		wp_trash_post( $this->product_id );
		$this->assertStringStartsWith( PageTable::TRASHED_PREFIX, $this->page( 'arktis' )->slug );

		$other = $this->simple( 'Personlig födelsetavla' );
		$this->sell( array( 'arktis' => self::sold() ), $other );
		$this->assertSame( self::ARKTIS, $this->page( 'arktis', $other )->slug );

		wp_untrash_post( $this->product_id );

		$this->assertSame( self::ARKTIS . '-2', $this->page( 'arktis' )->slug );
		$this->assertSame( self::ARKTIS, $this->page( 'arktis', $other )->slug );
	}

	public function test_an_old_address_taken_meanwhile_is_dropped_and_reported(): void {
		$this->sell( array( 'arktis' => self::sold() ) );
		$this->assertInstanceOf( PageRow::class, PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), 'polar-fodelsetavla' ) );
		wp_trash_post( $this->product_id );
		$other = $this->simple( 'Arktis personlig födelsetavla' );
		$this->assertSame( self::ARKTIS, get_post_field( 'post_name', $other ), 'the old address is free while its product is in the trash' );

		wp_untrash_post( $this->product_id );

		$this->assertSame( 'polar-fodelsetavla', $this->page( 'arktis' )->slug );
		$this->assertNull( PageTable::by_slug( self::ARKTIS ) );
		$this->assertStringContainsString( '“' . self::ARKTIS . '” no longer leads to its page', $this->notice() );
	}

	public function test_a_product_restored_with_every_slug_free_is_told_nothing(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		wp_trash_post( $this->product_id );
		wp_untrash_post( $this->product_id );

		$this->assertSame( self::ARKTIS, $this->page( 'arktis' )->slug );
		$this->assertArrayNotHasKey( TrashedPages::notice_key( $this->product_id ), (array) get_option( Schema::NOTICES_OPTION, array() ) );
	}

	public function test_the_pages_of_a_product_deleted_from_the_trash_answer_410(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		wp_trash_post( $this->product_id );
		wp_delete_post( $this->product_id, true );

		$this->assertSame(
			array(
				'status'   => 410,
				'location' => null,
			),
			$this->open( home_url( '/produkt/' . self::ARKTIS . '/' ) )
		);
	}

	public function test_the_migration_frees_the_slugs_of_products_already_in_the_trash(): void {
		global $wpdb;
		$this->sell( array( 'arktis' => self::sold() ) );
		wp_trash_post( $this->product_id );
		// As the product was trashed before its slugs were freed.
		$wpdb->update( PageTable::table(), array( 'slug' => self::ARKTIS ), array( 'id' => $this->page( 'arktis' )->id ) );
		PageTable::forget( $this->product_id );
		delete_post_meta( $this->product_id, Schema::PRODUCT_TRASHED_PAGE_SLUGS_META );

		( new ReleaseTrashedPageSlugs() )->up();
		$other = $this->simple( 'Arktis personlig födelsetavla' );
		wp_untrash_post( $this->product_id );

		$this->assertSame( self::ARKTIS, get_post_field( 'post_name', $other ) );
		$this->assertSame( self::ARKTIS . '-2', $this->page( 'arktis' )->slug );
	}

	public function test_the_nightly_audit_reports_a_slug_held_for_a_trashed_or_deleted_product(): void {
		global $wpdb;
		$this->sell( array( 'arktis' => self::sold() ) );
		wp_trash_post( $this->product_id );
		// Put back past WordPress, as a database restore might.
		$wpdb->update( PageTable::table(), array( 'slug' => self::ARKTIS ), array( 'id' => $this->page( 'arktis' )->id ) );
		PageTable::forget( $this->product_id );
		$deleted = $this->simple( 'Skogen' );
		$this->sell( array( 'hav' => self::sold() ), $deleted );
		$havet = $this->page( 'hav', $deleted )->slug;
		wp_delete_post( $deleted, true );
		$later  = $this->simple( 'Havet Skogen' );
		$logger = new RecordingLogger();

		$found = ( new PageAudit( $logger ) )->held();

		$this->assertSame(
			array(
				array(
					'slug'       => self::ARKTIS,
					'lang'       => PageTable::SITE_LANG,
					'product_id' => $this->product_id,
					'post_id'    => 0,
				),
				array(
					'slug'       => $havet,
					'lang'       => PageTable::SITE_LANG,
					'product_id' => $deleted,
					'post_id'    => $later,
				),
			),
			$found
		);
		$this->assertSame( $havet . '-2', get_post_field( 'post_name', $later ) );
		$this->assertCount( 2, $logger->entries );
	}

	public function test_a_slug_held_aside_is_refused_to_a_merchant(): void {
		$this->sell( array( 'arktis' => self::sold() ) );

		$refused = PageSlugs::rename( $this->product_id, PageKey::theme( 'arktis' ), PageTable::TRASHED_PREFIX . '1' );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( PageSlugs::RESERVED, $refused->get_error_code() );
	}

	/**
	 * A published simple product of a name.
	 *
	 * @param string $name Its name.
	 * @return int Its id.
	 */
	private function simple( string $name ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '199' );
		return $product->save();
	}

	/**
	 * The notice naming the slugs the test's product lost.
	 */
	private function notice(): string {
		$notices = (array) get_option( Schema::NOTICES_OPTION, array() );
		$this->assertArrayHasKey( TrashedPages::notice_key( $this->product_id ), $notices );
		return (string) $notices[ TrashedPages::notice_key( $this->product_id ) ]['message'];
	}
}
