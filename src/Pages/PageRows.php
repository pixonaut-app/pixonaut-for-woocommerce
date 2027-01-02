<?php
/**
 * Keeps a product's pages in step with what it sells.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages here are log text, never printed as they are.

use Pixonaut\WooCommerce\Admin\TrashedProducts;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;

/**
 * A product's page axis is its templates' themes, or, for a product whose
 * templates have no themes, their layouts when there is more than one. A
 * product with neither has no pages and is an ordinary product at its own
 * slug. Every look of the axis has a page, sold or not, so its address
 * answers for it.
 *
 * `project()` makes the page of each look the first time it appears, with
 * a slug from its name then, which never changes again: a theme renamed
 * later keeps its address. It then writes each page's state, reason and
 * place from the product's record (`ProductThemes`); a look gone from the
 * product's templates leaves its page gone (410). It writes only what
 * changed, so it can run after every projection of the product. A write
 * the database refuses is reported (`PageWriteFailed`) once the others
 * are written, and `Themes\Projection` runs the product again later.
 *
 * A product in the trash keeps its pages as they are, so they come back
 * with it; one deleted leaves them gone.
 */
final class PageRows {

	public function register(): void {
		add_action( 'before_delete_post', array( $this, 'deleted' ) );
	}

	/**
	 * Leaves the pages of a product deleted gone.
	 *
	 * @param mixed $post_id The post.
	 */
	public function deleted( mixed $post_id ): void {
		if ( 'product' === get_post_type( (int) $post_id ) ) {
			PageTable::gone( (int) $post_id );
		}
	}

	/**
	 * The looks of a product's page axis, by page key, in the order its
	 * pages are listed: each with its name, state and why it is not sold.
	 *
	 * @param ProductThemes $record The product's record.
	 * @return array<string, array{name: string, state: string, reason: string|null}>
	 */
	public static function axis( ProductThemes $record ): array {
		$looks = array();
		if ( $record->has_themes() ) {
			foreach ( $record->themes as $key => $look ) {
				$looks[ PageKey::theme( (string) $key ) ] = $look;
			}
			return $looks;
		}
		if ( count( $record->layouts ) > 1 ) {
			foreach ( $record->layouts as $handle => $look ) {
				$looks[ PageKey::layout( (string) $handle ) ] = $look;
			}
		}
		return $looks;
	}

	/**
	 * Makes and updates a product's pages from its record.
	 *
	 * @param WC_Product         $product A product, not a variation.
	 * @param ProductThemes|null $record  Its record; read from it when not given.
	 * @return bool Whether anything changed.
	 * @throws PageWriteFailed When the database refused a page's write, after writing the others; the projection is run again.
	 */
	public static function project( WC_Product $product, ?ProductThemes $record = null ): bool {
		if ( TrashedProducts::in_trash( $product ) ) {
			return false;
		}
		$record  = $record ?? ProductThemes::of( $product );
		$axis    = self::axis( $record );
		$changed = false;
		$failed  = array();
		$seen    = array();
		$place   = 0;
		foreach ( $axis as $page_key => $look ) {
			$worked = array(
				'state'    => self::state( $look ),
				'reason'   => $look['reason'],
				'position' => $place++,
			);
			try {
				$page = PageTable::page( $product->get_id(), $page_key ) ?? self::make( $product, $page_key );
				if ( null === $page ) {
					continue;
				}
				$seen[ $page->id ] = true;
				$changed           = self::write( $page, $worked ) || $changed;
			} catch ( PageWriteFailed $e ) {
				$failed[] = $e->getMessage();
			}
		}
		foreach ( PageTable::pages_of( $product->get_id() ) as $page ) {
			if ( isset( $seen[ $page->id ] ) ) {
				continue;
			}
			try {
				$changed = self::write(
					$page,
					array(
						'state'    => PageRow::GONE,
						'reason'   => null,
						'position' => $page->position,
					)
				) || $changed;
			} catch ( PageWriteFailed $e ) {
				$failed[] = $e->getMessage();
			}
		}
		if ( array() !== $failed ) {
			throw new PageWriteFailed( implode( ' ', $failed ) );
		}
		return $changed;
	}

	/**
	 * A page's state from its look's.
	 *
	 * @param array{name: string, state: string, reason: string|null} $look The look, as the record has it.
	 */
	private static function state( array $look ): string {
		return match ( $look['state'] ) {
			ProductThemes::SOLD     => PageRow::SOLD,
			ProductThemes::EXCLUDED => PageRow::EXCLUDED,
			default                 => ProductThemes::RETIRED === $look['reason'] ? PageRow::RETIRED : PageRow::UNCHECKED,
		};
	}

	/**
	 * Makes a page, its slug from its name now.
	 *
	 * @param WC_Product $product  The product.
	 * @param string     $page_key The page's key.
	 * @throws PageWriteFailed When the database refused it.
	 */
	private static function make( WC_Product $product, string $page_key ): ?PageRow {
		$name = PageNames::name( $product, $page_key );
		$id   = PageTable::add_page( $product->get_id(), PageTable::SITE_LANG, $page_key, PageSlugs::generate( $name ) );
		if ( 0 === $id ) {
			// Its slug was taken in between, or the page made by another request.
			$id = PageTable::page( $product->get_id(), $page_key )->id ?? PageTable::add_page( $product->get_id(), PageTable::SITE_LANG, $page_key, PageSlugs::generate( $name ) );
		}
		return 0 === $id ? null : PageTable::page( $product->get_id(), $page_key );
	}

	/**
	 * Writes what was worked out for a page, when it changed.
	 *
	 * @param PageRow                                                  $page   The page.
	 * @param array{state: string, reason: string|null, position: int} $worked What it is now.
	 * @throws PageWriteFailed When the database refused the write.
	 */
	private static function write( PageRow $page, array $worked ): bool {
		$hash = md5( (string) wp_json_encode( $worked ) );
		if ( $hash === $page->source_hash ) {
			return false;
		}
		if ( ! PageTable::project( $page, $worked + array( 'source_hash' => $hash ) ) ) {
			throw new PageWriteFailed( sprintf( 'The page %1$s of product %2$d was not written: %3$s', (string) $page->page_key, $page->product_id, PageTable::last_error() ) );
		}
		return true;
	}
}
