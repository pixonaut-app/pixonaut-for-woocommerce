<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit;

use Pixonaut\WooCommerce\Tests\Support\TurningClock;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The clock the PHP suites run on.
 */
final class TurningClockTest extends TestCase {

	private const PLUGIN_ROOT = __DIR__ . '/../../..';

	/**
	 * The one file that reads the real clock.
	 */
	private const CLOCK = 'TurningClock.php';

	public function test_the_second_turns_between_any_two_reads(): void {
		$this->assertGreaterThan( time(), time() );
	}

	public function test_the_plugin_and_its_sdk_read_this_clock(): void {
		$this->assertTrue( function_exists( 'Pixonaut\WooCommerce\Api\time' ) );
		$this->assertTrue( function_exists( 'Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Webhooks\time' ) );
	}

	public function test_a_held_clock_stands_still(): void {
		$now = TurningClock::hold();

		$this->assertSame( array( $now, $now ), array( time(), time() ) );
	}

	public function test_no_code_reads_past_it(): void {
		$past = array();
		foreach ( array( 'src', 'tests/php' ) as $directory ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::PLUGIN_ROOT . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS ) ) as $file ) {
				if ( self::CLOCK !== $file->getFilename() && 1 === preg_match( '/\\\\time\(\)/', (string) file_get_contents( $file->getPathname() ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
					$past[] = $file->getPathname();
				}
			}
		}

		$this->assertSame( array(), $past, 'Call time() without the backslash.' );
	}
}
