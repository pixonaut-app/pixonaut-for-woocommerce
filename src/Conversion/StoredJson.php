<?php
/**
 * A JSON document stored in a meta row, read so that it can be written back
 * exactly as it was.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use stdClass;

/**
 * A document decoded with its objects kept as objects, so `{}` and `[]`
 * stay apart, and with the encoding flags that give its stored text back
 * byte for byte. A document no flags give back (spaces, a number written
 * another way) can be read but not written: writing it would change more
 * than the id.
 */
final class StoredJson {

	/**
	 * The flags the plugin and WordPress encode documents with, tried in
	 * turn: `wp_json_encode()`'s default first.
	 */
	private const FLAG_SETS = array( 0, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

	/**
	 * @param mixed    $value The decoded document.
	 * @param int|null $flags The flags that encode it as it is stored; null when none do.
	 */
	private function __construct(
		public mixed $value,
		private readonly ?int $flags,
	) {
	}

	/**
	 * The document in a stored text; null when the text is not JSON.
	 *
	 * @param string $text The meta value.
	 */
	public static function read( string $text ): ?self {
		$value = json_decode( $text );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return null;
		}
		foreach ( self::FLAG_SETS as $flags ) {
			if ( wp_json_encode( $value, $flags ) === $text ) {
				return new self( $value, $flags );
			}
		}
		return new self( $value, null );
	}

	/**
	 * Whether the document can be written back with nothing but its
	 * changes changed.
	 */
	public function writable(): bool {
		return null !== $this->flags;
	}

	/**
	 * The document as text, encoded as it was stored.
	 */
	public function text(): string {
		return (string) wp_json_encode( $this->value, $this->flags ?? 0 );
	}

	/**
	 * The value at a path of object properties and list positions; null
	 * when the document has nothing there.
	 *
	 * @param list<string|int> $path The path.
	 */
	public function get( array $path ): mixed {
		$at = $this->value;
		foreach ( $path as $step ) {
			if ( is_int( $step ) && is_array( $at ) && array_key_exists( $step, $at ) ) {
				$at = $at[ $step ];
			} elseif ( is_string( $step ) && $at instanceof stdClass && property_exists( $at, $step ) ) {
				$at = $at->{$step};
			} else {
				return null;
			}
		}
		return $at;
	}

	/**
	 * Sets the value at a path that holds one (`get()` gives it).
	 *
	 * @param list<string|int> $path  The path.
	 * @param string|string[]  $value The new value: an id, or a list of them.
	 */
	public function set( array $path, string|array $value ): void {
		$this->value = self::set_in( $this->value, $path, $value );
	}

	/**
	 * @param mixed            $at    Where the path starts.
	 * @param list<string|int> $path  The path.
	 * @param string|string[]  $value The new value.
	 */
	private static function set_in( mixed $at, array $path, string|array $value ): mixed {
		if ( array() === $path ) {
			return $value;
		}
		$step = array_shift( $path );
		if ( is_int( $step ) && is_array( $at ) && array_key_exists( $step, $at ) ) {
			$at[ $step ] = self::set_in( $at[ $step ], $path, $value );
		} elseif ( is_string( $step ) && $at instanceof stdClass && property_exists( $at, $step ) ) {
			// Objects are shared, not copied: setting the property sets it in the document.
			$at->{$step} = self::set_in( $at->{$step}, $path, $value );
		}
		return $at;
	}
}
