<?php
/**
 * The blank variants the conversion gave new ids.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use Pixonaut\WooCommerce\Schema;

/**
 * The rewrite moves a variant a product sells to its new id in the
 * product's meta, but a cart line or an order line not yet sent keeps the
 * ref it was sold as. Each move the rewrite writes is kept here, old ref
 * to new, so such a line is ordered and pictured as its variant's new id.
 * Moving back removes it.
 *
 * @phpstan-import-type Finding from IdRewrite
 */
final class MovedVariants {

	/**
	 * Keeps the variant moves of a report the rewrite wrote.
	 *
	 * @param array $findings The report's shop entries.
	 * @param bool  $back     Whether the rewrite moved them back.
	 * @phpstan-param list<Finding> $findings
	 */
	public static function record( array $findings, bool $back ): void {
		$moves = array();
		foreach ( $findings as $finding ) {
			if ( Place::VARIANT_REF === $finding['field'] && null !== $finding['to'] && $finding['to'] !== $finding['from'] ) {
				$moves[ $finding['from'] ][ $finding['to'] ] = true;
			}
		}
		$moved = self::all();
		foreach ( $moves as $from => $to ) {
			if ( $back ) {
				unset( $moved[ (string) $from ] );
			} elseif ( 1 === count( $to ) ) {
				$moved[ (string) $from ] = (string) array_key_first( $to );
			}
			// A ref moved to two new ids is left alone: a line sold as it cannot say which it is.
		}
		if ( array() === $moved ) {
			delete_option( Schema::MOVED_VARIANTS_OPTION );
			return;
		}
		update_option( Schema::MOVED_VARIANTS_OPTION, $moved, false );
	}

	/**
	 * The ref a variant has now: its new one when the conversion moved it,
	 * else the one given.
	 *
	 * @param string|null $ref A variant ref, as a line keeps it.
	 */
	public static function now( ?string $ref ): ?string {
		if ( null === $ref ) {
			return null;
		}
		$moved = self::all();
		// A variant moved again by a later conversion is followed to its last id; each ref is passed once, so a loop ends.
		$seen = array();
		while ( isset( $moved[ $ref ] ) && ! isset( $seen[ $ref ] ) ) {
			$seen[ $ref ] = true;
			$ref          = $moved[ $ref ];
		}
		return $ref;
	}

	/**
	 * @return array<string, string>
	 */
	private static function all(): array {
		$stored = get_option( Schema::MOVED_VARIANTS_OPTION, array() );
		$moved  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $from => $to ) {
			if ( is_string( $to ) && '' !== $to ) {
				$moved[ (string) $from ] = $to;
			}
		}
		return $moved;
	}
}
