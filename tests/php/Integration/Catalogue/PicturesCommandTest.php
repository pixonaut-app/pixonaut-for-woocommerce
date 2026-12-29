<?php
/**
 * Tests for reading `wp pixonaut pictures drain`'s options.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\PicturesCommand;
use WP_UnitTestCase;

/**
 * WP-CLI fills an option left out with its docblock default, parsed as
 * YAML: a number then comes as an int, one typed as a string.
 */
final class PicturesCommandTest extends WP_UnitTestCase {

	/**
	 * Why the drain stopped once its options were read: Action Scheduler
	 * is not loaded in unit tests.
	 */
	private const NOT_LOADED = 'Action Scheduler is not loaded: is WooCommerce active?';

	/**
	 * @return array<string, array{0: array<string, string|int|bool>, 1: string}>
	 */
	public static function options(): array {
		return array(
			'the defaults, as WP-CLI fills them' => array(
				array(
					'runners' => 4,
					'every'   => PicturesCommand::DEFAULT_EVERY_SECONDS,
				),
				self::NOT_LOADED,
			),
			'typed'                              => array(
				array(
					'runners' => '8',
					'every'   => '30',
				),
				self::NOT_LOADED,
			),
			'none'                               => array( array(), self::NOT_LOADED ),
			'too many runners'                   => array( array( 'runners' => '17' ), '--runners takes a whole number from 1 to 16.' ),
			'a flag without a number'            => array( array( 'every' => true ), '--every takes a whole number of seconds, 1 or more.' ),
		);
	}

	/**
	 * @dataProvider options
	 * @param array<string, string|int|bool> $assoc_args The options.
	 * @param string                         $reason     Why it stops.
	 */
	public function test_options_are_read_as_wp_cli_passes_them( array $assoc_args, string $reason ): void {
		$failed  = array();
		$command = new PicturesCommand(
			static fn () => null,
			static function ( string $why ) use ( &$failed ): void {
				$failed[] = $why;
			}
		);

		$command->drain( array(), $assoc_args );

		$this->assertSame( array( $reason ), $failed );
	}
}
