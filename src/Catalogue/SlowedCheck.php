<?php
/**
 * What a save keeps when Pixonaut did not check it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Generated\ErrorCode;
use WC_Product;

/**
 * A check Pixonaut did not make, because the store sent too many requests
 * or the request failed or timed out, says nothing about the sizes it
 * would have checked. A save Pixonaut refused for too many requests that
 * entered nothing new, such as the variations screen saving every
 * variation's panel with a price, keeps the configuration stored and its
 * verdict, so a product that sold still sells. A save that changed only
 * the print sizes of personalised sides keeps
 * selling the sizes last checked, and holds the menu entered as pending
 * beside them; the re-check its save queues checks that menu, which is
 * sold once Pixonaut accepts it. Either way the re-check runs once
 * Pixonaut takes checks again.
 *
 * A size last checked is kept only while that check still vouches for
 * it: the product sold, and the side is on the same blank, placement and
 * template version, with no newer version of the template published
 * since. Any other save that changed what is printed has nothing checked
 * to sell, and is stored as refused until that re-check.
 */
final class SlowedCheck {

	/**
	 * What a stored side holds that a check found rather than the store
	 * manager entered, by `Side::to_array()` key: left out when comparing
	 * what was entered. The menu entered is compared in their place.
	 */
	private const SIDE_FOUND = array( 'label', 'placement', 'template', 'printSizes', 'pendingSizes', 'startSize', 'standingDesignId', 'standingRows', 'misfitSizes', 'rowSizes', 'lowResolution' );

	/**
	 * What a stored configuration holds that a check found, by
	 * `ProductConfig::to_array()` key.
	 */
	private const CONFIG_FOUND = array( 'blank', 'sides', 'validity' );

	/**
	 * What a side keeps of the stored one while it sells the sizes last
	 * checked, by `Side::to_array()` key: those sizes and what their check
	 * found. The rest is as entered.
	 */
	private const SIDE_KEPT = array( 'template', 'printSizes', 'standingDesignId', 'standingRows', 'misfitSizes', 'rowSizes', 'lowResolution' );

	/**
	 * What a side may change while the sizes last checked are still sold,
	 * by `entered()` key: its menu and the size the designer starts on.
	 */
	private const SIZES_ENTERED = array( 'menu', 'start' );

	/**
	 * The configuration a save stores: when Pixonaut did not check the
	 * save, the one stored if it entered nothing new and Pixonaut refused
	 * it for too many requests, or the one entered
	 * still selling the sizes last checked if it changed only those, unless
	 * the one stored waits for a check itself; else the one checked.
	 *
	 * @param WC_Product    $product The product or variation saved.
	 * @param ProductConfig $checked The configuration its save checked.
	 */
	public static function kept( WC_Product $product, ProductConfig $checked ): ProductConfig {
		$stored = self::unanswered( $checked ) ? self::sold_before( $product ) : null;
		if ( null === $stored || in_array( $stored->invalid_reason, InvalidReason::ASK_AGAIN, true ) ) {
			return $checked;
		}
		if ( ProductConfig::is_stored_on( $product ) && self::entered( $stored ) === self::entered( $checked ) ) {
			// Nothing new entered: kept when Pixonaut held the store back; a failed save stays a failure, to be retried.
			return self::slowed( $checked ) ? $stored : $checked;
		}
		return self::selling_checked_sizes( $stored, $checked ) ?? $checked;
	}

	/**
	 * Whether Pixonaut did not check a configuration: it refused for too
	 * many requests, or the request failed or timed out, which passes by
	 * itself.
	 *
	 * @param ProductConfig $config The configuration.
	 */
	public static function unanswered( ProductConfig $config ): bool {
		return InvalidReason::passing( $config );
	}

	/**
	 * Whether a configuration was refused because Pixonaut was sent too many requests.
	 *
	 * @param ProductConfig $config The configuration.
	 */
	public static function slowed( ProductConfig $config ): bool {
		return InvalidReason::CHECK_FAILED === $config->invalid_reason && ErrorCode::RATE_LIMITED === $config->invalid_detail?->code;
	}

	/**
	 * The configuration the product or variation was sold under before the
	 * save: its own, or for a variation without one, its product's as the
	 * variation inherits it. Null when there is none.
	 *
	 * @param WC_Product $product The product or variation saved.
	 */
	private static function sold_before( WC_Product $product ): ?ProductConfig {
		if ( ProductConfig::is_stored_on( $product ) ) {
			return ProductConfig::stored_on( $product );
		}
		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : null;
		return $parent instanceof WC_Product && ProductConfig::is_stored_on( $parent ) ? ProductConfig::inherited_by( $parent, $product ) : null;
	}

	/**
	 * The configuration entered, each side selling the sizes last checked
	 * with the menu entered pending beside them, and the stored verdict;
	 * null when the save changed more than sizes, or the check of those
	 * sizes no longer vouches for them.
	 *
	 * @param ProductConfig $stored  What the product was sold under.
	 * @param ProductConfig $checked What the save entered, unchecked.
	 */
	private static function selling_checked_sizes( ProductConfig $stored, ProductConfig $checked ): ?ProductConfig {
		if ( ! $stored->valid || ! $stored->personalise || ! $checked->personalise || $stored->blank_id !== $checked->blank_id || count( $stored->sides ) !== count( $checked->sides ) ) {
			return null;
		}
		$sides = array();
		foreach ( $checked->sides as $i => $side ) {
			$before = $stored->sides[ $i ];
			if ( $before->is_standing() || ! self::still_vouched( $before ) || self::beyond_sizes( $before ) !== self::beyond_sizes( $side ) ) {
				return null;
			}
			$data = array_merge( $side->to_array(), array_intersect_key( $before->to_array(), array_flip( self::SIDE_KEPT ) ) );
			unset( $data['pendingSizes'] );
			// The menu entered waits for its check, unless it is the one sold.
			$sold = self::side_entered( $before )['menu'];
			if ( self::side_entered( $side )['menu'] !== $sold ) {
				$data['pendingSizes'] = array_map( static fn ( ?PrintSize $size ): array => null === $size ? array( 'placementDefault' => true ) : $size->stored(), $side->menu() );
			}
			$kept = Side::from_array( $data );
			if ( null === $kept ) {
				return null;
			}
			$sides[] = $kept;
		}
		return $checked->with_sides( $sides )->with_validity( true );
	}

	/**
	 * Whether a side's sizes were checked against the template version it
	 * would be printed with: a side following its template that learnt of
	 * a newer version since was checked against an older one.
	 *
	 * @param Side $side The side as stored.
	 */
	private static function still_vouched( Side $side ): bool {
		return $side->pinned || null === $side->latest_version || $side->latest_version === $side->template_version;
	}

	/**
	 * What a side's store manager entered besides its sizes.
	 *
	 * @param Side $side The side.
	 * @return array<string, mixed>
	 */
	private static function beyond_sizes( Side $side ): array {
		return array_diff_key( self::side_entered( $side ), array_flip( self::SIZES_ENTERED ) );
	}

	/**
	 * What the store manager entered of a configuration.
	 *
	 * @param ProductConfig $config The configuration.
	 * @return array<string, mixed>
	 */
	private static function entered( ProductConfig $config ): array {
		$entered          = array_diff_key( $config->to_array(), array_flip( self::CONFIG_FOUND ) );
		$entered['blank'] = $config->blank_id;
		$entered['sides'] = array_map( array( self::class, 'side_entered' ), $config->sides );
		return $entered;
	}

	/**
	 * What the store manager entered of a side.
	 *
	 * @param Side $side The side.
	 * @return array<string, mixed>
	 */
	private static function side_entered( Side $side ): array {
		return array_diff_key( $side->to_array(), array_flip( self::SIDE_FOUND ) ) + array(
			'label'     => $side->typed_label(),
			'placement' => $side->placement_id,
			'template'  => array( $side->template_base_id, $side->template_version, $side->pinned ),
			'menu'      => array_map( static fn ( ?PrintSize $size ): ?array => $size?->stored(), $side->menu() ),
			'start'     => $side->start_size,
		);
	}
}
