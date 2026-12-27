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
		$moved = self::all();
		foreach ( $findings as $finding ) {
			if ( Place::VARIANT_REF !== $finding['field'] || null === $finding['to'] || $finding['to'] === $finding['from'] ) {
				continue;
			}
			if ( $back ) {
				unset( $moved[ $finding['from'] ] );
			} else {
				$moved[ $finding['from'] ] = $finding['to'];
			}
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
		return self::all()[ $ref ] ?? $ref;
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
