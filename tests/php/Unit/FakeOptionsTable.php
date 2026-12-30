<?php
/**
 * The options table as `OptionRows` queries it, for unit tests.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit;

use LogicException;

/**
 * Stands in for `$wpdb` under `OptionRows`: each statement it prepares acts
 * on the same in-memory options `FakeOptions` answers `get_option()` from.
 */
final class FakeOptionsTable {

	/**
	 * The table's name, as `$wpdb->options` gives it.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';

	/**
	 * @param array<string, mixed> $rows    The options, by name.
	 * @param list<string>         $failing Option names whose writes fail.
	 */
	public function __construct( // phpcs:ignore Squiz.Commenting.FunctionComment.IncorrectTypeHint -- $failing is a list, which PHP cannot declare.
		private array &$rows,
		private array &$failing,
	) {
	}

	/**
	 * Keeps the statement and its values apart, for `query()` and `get_row()` to read.
	 *
	 * @param string $query  The statement.
	 * @param mixed  ...$args Its values.
	 * @return array{0: string, 1: list<mixed>}
	 */
	public function prepare( string $query, mixed ...$args ): array {
		return array( $query, array_values( $args ) );
	}

	/**
	 * @param array{0: string, 1: list<mixed>} $prepared What `prepare()` gave.
	 * @return int|false The rows changed; false when the write fails.
	 * @throws LogicException For a statement OptionRows does not make.
	 */
	public function query( array $prepared ): int|false {
		[ $query, $args ] = $prepared;
		$name             = str_starts_with( $query, 'UPDATE' ) ? (string) $args[1] : (string) $args[0];
		if ( in_array( $name, $this->failing, true ) ) {
			return false;
		}
		$exists = array_key_exists( $name, $this->rows );
		if ( str_starts_with( $query, 'INSERT IGNORE' ) ) {
			return $exists ? 0 : $this->set( $name, $args[1] );
		}
		if ( str_starts_with( $query, 'UPDATE' ) ) {
			return $exists && self::same( $this->rows[ $name ], (string) $args[2] ) ? $this->set( $name, $args[0] ) : 0;
		}
		if ( str_contains( $query, 'option_value + 1' ) ) {
			return $this->set( $name, ( $exists ? (int) $this->rows[ $name ] : 0 ) + 1 );
		}
		if ( str_starts_with( $query, 'INSERT INTO' ) ) {
			return $this->set( $name, $args[1] );
		}
		if ( str_starts_with( $query, 'DELETE' ) ) {
			$matches = $exists && ( ! str_contains( $query, 'AND option_value' ) || self::same( $this->rows[ $name ], (string) $args[1] ) );
			if ( $matches ) {
				unset( $this->rows[ $name ] );
			}
			return $matches ? 1 : 0;
		}
		throw new LogicException( 'No fake for: ' . $query );
	}

	/**
	 * @param array{0: string, 1: list<mixed>} $prepared What `prepare()` gave.
	 * @return array{option_value: mixed}|null The row; null when there is none.
	 */
	public function get_row( array $prepared ): ?array {
		$name = (string) $prepared[1][0];
		return array_key_exists( $name, $this->rows ) ? array( 'option_value' => $this->rows[ $name ] ) : null;
	}

	private function set( string $name, mixed $value ): int {
		$this->rows[ $name ] = $value;
		return 1;
	}

	private static function same( mixed $stored, string $expected ): bool {
		return is_scalar( $stored ) && (string) $stored === $expected;
	}
}
