<?php
/**
 * A persistent object cache another process left stale.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Support;

/**
 * The cache as a shop with Redis or Memcached has it: shared by every
 * process, so what one process cached stays after another wrote the
 * table. A test calls `share_the_cache()` in `set_up()` and
 * `stop_sharing_the_cache()` in `tear_down()`.
 */
trait StaleSharedCache {

	private ?bool $cache_was_shared = null;

	private function share_the_cache(): void {
		$this->cache_was_shared = wp_using_ext_object_cache( true );
	}

	private function stop_sharing_the_cache(): void {
		wp_using_ext_object_cache( (bool) $this->cache_was_shared );
	}

	/**
	 * A row another process inserted after this one read the option and
	 * cached it as missing (`notoptions`).
	 *
	 * @param string $option The option.
	 * @param mixed  $value  Its value.
	 */
	private static function written_elsewhere( string $option, mixed $value ): void {
		global $wpdb;
		delete_option( $option );
		self::assertFalse( get_option( $option ) );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $option,
				'option_value' => maybe_serialize( $value ),
				'autoload'     => 'off',
			)
		);
	}

	/**
	 * A value another process stored after this one cached the option's
	 * old one.
	 *
	 * @param string $option The option.
	 * @param mixed  $old    What the cache holds.
	 * @param mixed  $stored What the table holds.
	 */
	private static function changed_elsewhere( string $option, mixed $old, mixed $stored ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $option,
				'option_value' => maybe_serialize( $stored ),
				'autoload'     => 'off',
			)
		);
		wp_cache_set( $option, $old, 'options' );
	}

	/**
	 * The option as stored now, whatever the cache holds; null when there
	 * is no row.
	 *
	 * @param string $option The option.
	 */
	private static function stored( string $option ): mixed {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ), ARRAY_A );
		return is_array( $row ) ? maybe_unserialize( $row['option_value'] ) : null;
	}
}
