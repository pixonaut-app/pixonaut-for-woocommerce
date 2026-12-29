<?php
/**
 * The number per blank its pictures are drawn under.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use Pixonaut\WooCommerce\Schema;
use WC_Product;

/**
 * A blank's photos and print areas can change in Pixonaut under the same
 * ids. Moving the blank's number draws again the pictures of the products
 * using it, and only those: a product's pictures depend on the numbers of
 * the blanks they can be drawn on (`ProductPictures::basis()`), and a
 * picture drawn on a blank on that blank's number. A blank never moved is
 * at 0 and adds nothing to what a picture depends on, so pictures drawn
 * before a blank first moves stay current.
 *
 * Each blank's number is an option of its own, moved in one statement:
 * events about several blanks are handled by jobs running side by side,
 * and a move lost to another's write would leave that blank's pictures as
 * they were.
 *
 * A move also notes when it was made. A change Pixonaut made well before
 * the blank's last move is drawn already, by the pictures that move asked
 * for, so it moves nothing (`changed()`): a pull of many events after a
 * conversion, or the conversion's own events after `wp pixonaut blank-ids
 * redraw`, draws each picture once rather than once per event.
 */
final class BlankPictureGenerations {

	public const OPTION_PREFIX = Schema::BLANK_PICTURE_GENERATION_OPTION_PREFIX;

	public const MOVED_OPTION = Schema::BLANK_PICTURE_GENERATIONS_MOVED_OPTION;

	public const MS_PER_SECOND = 1000;

	/**
	 * How long before a blank's last move a change must have been made to
	 * be drawn already: a picture drawn after the move may read the blank's
	 * photos as kept for `CatalogueCache::TTL_SECONDS`, and the store's clock
	 * and Pixonaut's may differ by up to `CLOCK_SKEW_SECONDS`.
	 */
	public const COVERED_SECONDS = CatalogueCache::TTL_SECONDS + self::CLOCK_SKEW_SECONDS;

	/**
	 * How far the store's clock and Pixonaut's are allowed to differ.
	 */
	private const CLOCK_SKEW_SECONDS = 60;

	/**
	 * What follows the number's option name in the option holding when it last moved.
	 */
	private const MOVED_AT_SUFFIX = '_at';

	/**
	 * Moves a blank's number for a change Pixonaut made, unless the blank
	 * moved since: then the pictures that move asked for are drawn from the
	 * blank as changed.
	 *
	 * @param string $blank_id   The blank.
	 * @param int    $changed_at When Pixonaut changed it, in milliseconds since the Unix epoch.
	 * @return bool Whether it moved.
	 */
	public static function changed( string $blank_id, int $changed_at ): bool {
		$moved_at = self::moved_at( $blank_id );
		if ( null !== $moved_at && intdiv( $changed_at, self::MS_PER_SECOND ) + self::COVERED_SECONDS < $moved_at ) {
			return false;
		}
		self::move( $blank_id );
		return true;
	}

	/**
	 * Moves a blank's number.
	 *
	 * @param string $blank_id The blank.
	 */
	public static function move( string $blank_id ): void {
		global $wpdb;
		$option = self::option( $blank_id );
		// Taken before the number moves: a move noted late then never covers a change made after it.
		$moved_at = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one atomic increment; the option's cached copies are dropped below.
		$moved = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, '1', 'off' ) ON DUPLICATE KEY UPDATE option_value = option_value + 1",
				$option
			)
		);
		// phpcs:enable
		wp_cache_delete( $option, 'options' );
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ $option ] ) ) {
			unset( $missing[ $option ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
		add_option( self::MOVED_OPTION, '1', '', true );
		if ( false !== $moved ) {
			// Noted only once the number moved: a move that stopped before it covers no change.
			update_option( $option . self::MOVED_AT_SUFFIX, (string) $moved_at, false );
		}
	}

	/**
	 * A blank's number; 0 until it first moves.
	 *
	 * @param string $blank_id The blank.
	 */
	public static function of( string $blank_id ): int {
		return (int) get_option( self::option( $blank_id ), 0 );
	}

	/**
	 * The numbers that moved of the blanks a product's pictures can be
	 * drawn on, by blank id: a variation's own blank and its product's; a
	 * product's own and its variations', as its picture is one of a
	 * variation it sells. Empty while no blank ever moved.
	 *
	 * @param WC_Product $product A product or variation.
	 * @return array<string, int>
	 */
	public static function of_product( WC_Product $product ): array {
		if ( '1' !== get_option( self::MOVED_OPTION ) ) {
			return array();
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$blanks = array( $product->get_meta( ProductIndex::BLANK_META ), $parent instanceof WC_Product ? $parent->get_meta( ProductIndex::BLANK_META ) : '' );
		} else {
			$blanks = ProductIndex::blanks_of( $product->get_id() );
		}
		$numbers = array();
		foreach ( $blanks as $blank_id ) {
			$number = is_string( $blank_id ) && '' !== $blank_id ? self::of( $blank_id ) : 0;
			if ( 0 !== $number ) {
				$numbers[ $blank_id ] = $number;
			}
		}
		ksort( $numbers );
		return $numbers;
	}

	/**
	 * When the blank's number last moved, as Unix time; null when never
	 * since the store noted it.
	 *
	 * @param string $blank_id The blank.
	 */
	private static function moved_at( string $blank_id ): ?int {
		$option = self::option( $blank_id ) . self::MOVED_AT_SUFFIX;
		// Another job may have moved it since this request read it.
		wp_cache_delete( $option, 'options' );
		$moved_at = get_option( $option );
		return is_numeric( $moved_at ) ? (int) $moved_at : null;
	}

	/**
	 * @param string $blank_id A blank.
	 */
	private static function option( string $blank_id ): string {
		return self::OPTION_PREFIX . md5( $blank_id );
	}
}
