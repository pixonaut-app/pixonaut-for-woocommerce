<?php
/**
 * A lock kept as an option row.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce;

/**
 * A lock one request holds at a time: an option row holding the time it was
 * taken, read and written in the table itself (`OptionRows`), so a shared
 * object cache another process left stale never hides it.
 *
 * A lock older than its lifetime was left by a request that died, and the
 * next one takes it over; of two taking it over at once, one does. Giving it
 * up deletes it only while it still holds the time this request took it at,
 * so a lock taken over meanwhile stays with its new holder.
 */
final class OptionLock {

	/**
	 * Takes the lock.
	 *
	 * @param string $option       The lock's option.
	 * @param int    $ttl_seconds  How long a holder keeps it before it counts as left.
	 * @param int    $now          Unix time.
	 * @return string|null What it holds, for `release()`; null while another request holds it.
	 */
	public static function take( string $option, int $ttl_seconds, int $now ): ?string {
		$held = (string) $now;
		if ( OptionRows::add( $option, $held ) ) {
			return $held;
		}
		// As the row holds it: a value that is no time, whatever it is, is
		// taken over by the very text it holds.
		$held_since = OptionRows::raw( $option );
		if ( null === $held_since ) {
			// Given up meanwhile.
			return OptionRows::add( $option, $held ) ? $held : null;
		}
		if ( is_numeric( $held_since ) && $now - (int) $held_since < $ttl_seconds ) {
			return null;
		}
		return OptionRows::swap( $option, $held_since, $held ) ? $held : null;
	}

	/**
	 * Gives the lock up, unless another request took it over meanwhile.
	 *
	 * @param string $option The lock's option.
	 * @param string $held   What `take()` answered.
	 */
	public static function release( string $option, string $held ): void {
		OptionRows::delete_if( $option, $held );
	}
}
