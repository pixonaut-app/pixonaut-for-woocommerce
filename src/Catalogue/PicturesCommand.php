<?php
/**
 * `wp pixonaut pictures`: the catalogue's picture queue from the command line.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the reasons here are plain text WP-CLI prints on a terminal, never HTML.

use Closure;
use Pixonaut\WooCommerce\Settings\Settings;

/**
 * Draws a long queue of pictures faster for a while, as after the blank
 * conversion (`QueueDrain`). The store's own pace, its "Pictures saved at
 * once", holds again once it ends.
 *
 * ## EXAMPLES
 *
 *     wp pixonaut pictures drain
 *     wp pixonaut pictures drain --runners=8 --every=30
 */
final class PicturesCommand {

	/**
	 * Seconds between the reports of what is left, unless asked otherwise.
	 */
	public const DEFAULT_EVERY_SECONDS = 60;

	/**
	 * @param Closure $drain `fn(): ?QueueDrain` the drain; null before Action Scheduler is loaded.
	 * @param Closure $fail  `fn(string): void` prints why it stopped and ends the command with an error; it does not return.
	 */
	public function __construct(
		private readonly Closure $drain,
		private readonly Closure $fail,
	) {
	}

	/**
	 * Runs the re-checks and picture drawings due, with more of the store's runners side by side than its setting, until none is due, saying what is left as it goes.
	 *
	 * Each runner holds one of the web server's PHP workers while it runs, and this command runs jobs beside them. Jobs due later, such as a retry an hour on, are left for the store's own runner and named.
	 *
	 * ## OPTIONS
	 *
	 * [--runners=<runners>]
	 * : How many of the store's runners run side by side, from 1 to 16.
	 * ---
	 * default: 4
	 * ---
	 *
	 * [--every=<seconds>]
	 * : Seconds between the reports of what is left.
	 * ---
	 * default: 60
	 * ---
	 *
	 * @param array                          $args       Unused.
	 * @phpstan-param list<string> $args
	 * @param array<string, string|int|bool> $assoc_args `runners`, `every`.
	 */
	public function drain( array $args, array $assoc_args = array() ): void {
		unset( $args );
		$runners = self::number( $assoc_args, 'runners', Settings::MAX_PICTURE_RUNNERS );
		$every   = self::number( $assoc_args, 'every', self::DEFAULT_EVERY_SECONDS );
		if ( null === $runners || $runners < 1 || $runners > PictureRunner::MAX_LENT_RUNNERS ) {
			( $this->fail )( sprintf( '--runners takes a whole number from 1 to %d.', PictureRunner::MAX_LENT_RUNNERS ) );
			return;
		}
		if ( null === $every || $every < 1 ) {
			( $this->fail )( '--every takes a whole number of seconds, 1 or more.' );
			return;
		}
		$drain = ( $this->drain )();
		if ( ! $drain instanceof QueueDrain ) {
			( $this->fail )( 'Action Scheduler is not loaded: is WooCommerce active?' );
			return;
		}
		$drain->drain( $runners, $every );
	}

	/**
	 * A whole number option, or its default when not given. WP-CLI fills an
	 * option left out with the docblock's default, which it reads as YAML:
	 * a number, then.
	 *
	 * @param array<string, string|int|bool> $assoc_args The options.
	 * @param string                         $name       The option.
	 * @param int                            $fallback   Its default.
	 * @return int|null Null when it is not a whole number.
	 */
	private static function number( array $assoc_args, string $name, int $fallback ): ?int {
		if ( ! isset( $assoc_args[ $name ] ) ) {
			return $fallback;
		}
		$value = $assoc_args[ $name ];
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : null;
	}
}
