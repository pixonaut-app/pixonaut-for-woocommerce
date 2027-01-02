<?php
/**
 * Frees the slugs of a product's pages while it is in the trash.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Admin\Notices;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WP_Post;

/**
 * WordPress frees a product's slug while it is in the trash
 * (`<slug>__trashed`), so another product may take it, and gives it back
 * on restore when it is still free. A product's pages do the same: going
 * to the trash, each of its rows, pages and old addresses, is given a
 * slug of the table's own (`PageTable::TRASHED_PREFIX` and the row's id),
 * and the slug it had is kept in the product's meta. Restored, each row
 * takes its slug back when no product or other page has taken it
 * meanwhile. A page whose slug was taken gets the next free one, and an
 * old address taken is dropped; the merchant is told which, in a notice
 * on the product and in the log.
 *
 * It follows the status rather than `wp_trash_post()`, so a product put
 * in the trash or taken out by a plain status update is covered too.
 */
final class TrashedPages {

	private const TRASH = 'trash';

	/**
	 * Arguments of `transition_post_status`.
	 */
	private const TRANSITION_ARGS = 3;

	/**
	 * @param Notices         $notices Tells the merchant of the slugs a restored product lost.
	 * @param LoggerInterface $logger  Logs them too.
	 */
	public function __construct(
		private readonly Notices $notices,
		private readonly LoggerInterface $logger,
	) {
	}

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'transition' ), 10, self::TRANSITION_ARGS );
		add_action( 'before_delete_post', array( $this, 'deleting' ) );
	}

	/**
	 * The key of the notice naming the slugs a restored product lost.
	 *
	 * @param int $product_id The product.
	 */
	public static function notice_key( int $product_id ): string {
		return 'product_' . $product_id . '_page_slugs';
	}

	/**
	 * Frees a product's slugs as it goes to the trash, and takes them back
	 * as it comes out.
	 *
	 * @param mixed $new_status The status now.
	 * @param mixed $old_status The status before.
	 * @param mixed $post       The post.
	 */
	public function transition( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		if ( self::TRASH === $new_status ) {
			$this->notices->remove( self::notice_key( $post->ID ) );
			self::release( $post->ID );
			return;
		}
		if ( self::TRASH === $old_status ) {
			$this->restore( $post );
		}
	}

	/**
	 * Gives each row of a product a slug of the table's own, keeping the
	 * one it had in the product's meta. A row released already keeps what
	 * was kept for it.
	 *
	 * @param int $product_id The product.
	 */
	public static function release( int $product_id ): void {
		$kept = self::kept( $product_id );
		foreach ( PageTable::rows_of( $product_id ) as $row ) {
			if ( str_starts_with( $row->slug, PageTable::TRASHED_PREFIX ) ) {
				continue;
			}
			if ( PageTable::reslug( $row, self::held_slug( $row ) ) ) {
				$kept[ $row->id ] = $row->slug;
			}
		}
		if ( array() !== $kept ) {
			update_post_meta( $product_id, Schema::PRODUCT_TRASHED_PAGE_SLUGS_META, $kept );
		}
	}

	/**
	 * Gives each row of a product restored its slug back, or, when taken,
	 * a page the next free one and an old address none, and tells the
	 * merchant which it lost.
	 *
	 * @param WP_Post $product The product restored.
	 * @return list<array{slug: string, now: string|null}> The slugs lost, each with the one its page has now; null for an old address dropped.
	 */
	public function restore( WP_Post $product ): array {
		$lost = self::take_back( $product->ID, true );
		if ( array() !== $lost ) {
			$this->tell( $product, $lost );
		}
		return $lost;
	}

	/**
	 * Gives each row of a product deleted from the trash its slug back,
	 * so its pages answer 410 there as those of a product deleted at once
	 * do. A row whose slug was taken meanwhile is dropped: its address is
	 * another product's now.
	 *
	 * @param mixed $post_id The post.
	 */
	public function deleting( mixed $post_id ): void {
		if ( 'product' === get_post_type( (int) $post_id ) ) {
			self::take_back( (int) $post_id, false );
		}
	}

	/**
	 * Gives each row of a product its slug back when no product or other
	 * page took it meanwhile. One taken is dropped, or, for a page when
	 * pages are kept, given the next free slug.
	 *
	 * @param int  $product_id The product.
	 * @param bool $keep_pages Whether a page whose slug was taken is kept, at another.
	 * @return list<array{slug: string, now: string|null}> The slugs lost, each with the one its page has now; null for a row dropped.
	 */
	private static function take_back( int $product_id, bool $keep_pages ): array {
		$kept = self::kept( $product_id );
		if ( array() === $kept ) {
			return array();
		}
		$lost = array();
		// Pages first, so an old address never takes back a slug before its page is placed.
		$rows = PageTable::rows_of( $product_id );
		usort( $rows, static fn ( PageRow $a, PageRow $b ): int => (int) $b->is_page() <=> (int) $a->is_page() );
		foreach ( $rows as $row ) {
			$slug = $kept[ $row->id ] ?? null;
			if ( null === $slug || self::held_slug( $row ) !== $row->slug ) {
				continue;
			}
			if ( null === PageSlugs::refusal( $slug, $row->lang ) && PageTable::reslug( $row, $slug ) ) {
				continue;
			}
			$now = $keep_pages && $row->is_page() ? PageSlugs::generate( $slug, $row->lang ) : null;
			if ( null === $now ) {
				PageTable::delete( $row );
			} elseif ( ! PageTable::reslug( $row, $now ) ) {
				// Taken in between, or the lock not had: the page stays aside, and the audit reports it.
				continue;
			}
			$lost[] = array(
				'slug' => $slug,
				'now'  => $now,
			);
		}
		delete_post_meta( $product_id, Schema::PRODUCT_TRASHED_PAGE_SLUGS_META );
		PagePurge::product( $product_id );
		return $lost;
	}

	/**
	 * The slug the table holds a row of a product in the trash at.
	 *
	 * @param PageRow $row The row.
	 */
	private static function held_slug( PageRow $row ): string {
		return PageTable::TRASHED_PREFIX . $row->id;
	}

	/**
	 * The slugs kept for a product's rows, by row id.
	 *
	 * @param int $product_id The product.
	 * @return array<int, string>
	 */
	private static function kept( int $product_id ): array {
		$kept = get_post_meta( $product_id, Schema::PRODUCT_TRASHED_PAGE_SLUGS_META, true );
		$own  = array();
		foreach ( is_array( $kept ) ? $kept : array() as $id => $slug ) {
			if ( is_string( $slug ) && '' !== $slug ) {
				$own[ (int) $id ] = $slug;
			}
		}
		return $own;
	}

	/**
	 * Tells the merchant the slugs a restored product lost.
	 *
	 * @param WP_Post                                     $product The product.
	 * @param list<array{slug: string, now: string|null}> $lost    The slugs lost.
	 */
	private function tell( WP_Post $product, array $lost ): void {
		$lines = array();
		foreach ( $lost as $one ) {
			$lines[] = null === $one['now']
				/* translators: %s: an old address of a page, such as "havet-personlig-fodelsetavla". */
				? sprintf( __( '“%s” no longer leads to its page.', 'pixonaut-for-woocommerce' ), esc_html( $one['slug'] ) )
				/* translators: 1: the address a page had, such as "havet-personlig-fodelsetavla"; 2: the one it has now, such as "havet-personlig-fodelsetavla-2". */
				: sprintf( __( '“%1$s” is now “%2$s”.', 'pixonaut-for-woocommerce' ), esc_html( $one['slug'] ), esc_html( (string) $one['now'] ) );
		}
		$message = sprintf(
			/* translators: 1: the product's name, linked to its edit screen; 2: the addresses it lost, one sentence each. */
			__( '%1$s came back from the trash, but other products took some of its pages’ addresses meanwhile. %2$s', 'pixonaut-for-woocommerce' ),
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $product->ID, 'raw' ) ), esc_html( get_the_title( $product ) ) ),
			implode( ' ', $lines )
		);
		$this->notices->add( self::notice_key( $product->ID ), $message );
		$this->logger->warning(
			sprintf( 'Product %1$d came back from the trash without the page addresses other products took meanwhile: %2$s.', $product->ID, implode( ', ', array_column( $lost, 'slug' ) ) ),
			array(
				'product_id' => $product->ID,
				'lost'       => $lost,
			)
		);
	}
}
