<?php
/**
 * Whether two stored shapes hold the same values.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

/**
 * Compares two `to_array()` results by value. `!==` compares objects by
 * identity, and a shape holds objects where a map must stay a JSON object
 * (a form's offered values), made anew on every call, so two reads of one
 * configuration never compared identical. A map's keys are compared in any
 * order, as a JSON object's are; a list's order counts.
 */
final class StoredShape {

	/**
	 * Marks an object, so it never equals an array holding its fields.
	 */
	private const OBJECT = "\0object";

	/**
	 * Whether `$a` and `$b` hold the same values.
	 *
	 * @param array<mixed> $a One shape.
	 * @param array<mixed> $b Another.
	 */
	public static function same( array $a, array $b ): bool {
		return self::canonical( $a ) === self::canonical( $b );
	}

	/**
	 * `$value` with objects as marked arrays and every map's keys sorted.
	 *
	 * @param mixed $value A shape or one of its values.
	 */
	private static function canonical( mixed $value ): mixed {
		if ( is_object( $value ) ) {
			return array( self::OBJECT => self::canonical( get_object_vars( $value ) ) );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array_map( array( self::class, 'canonical' ), $value );
		if ( ! array_is_list( $out ) ) {
			ksort( $out, SORT_STRING );
		}
		return $out;
	}
}
