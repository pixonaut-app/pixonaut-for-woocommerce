<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Support;

use PHPUnit\Runner\BeforeTestHook;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The clock both PHP suites run on: the second turns between any two reads
 * of it. `time()` in the plugin, its SDK and the tests is one second later
 * each time it is asked, so a test that needs two reads to fall in the same
 * second fails every run, rather than on the rare one where they do not.
 *
 * WordPress, WooCommerce and Action Scheduler read the real clock, which
 * this one is ahead of by the reads a test has made. A test about a moment
 * stops it with `hold()`; the next test starts on the real time again.
 */
final class TurningClock implements BeforeTestHook {

	/**
	 * A PHP file's namespace, the plugin's, its SDK's or a test's.
	 */
	private const PLUGIN_NAMESPACE = '/^namespace (Pixonaut\\\\[\\w\\\\]+)/m';

	private static int $reads = 0;

	private static ?int $held = null;

	/**
	 * Puts every namespace under the directories on this clock. Runs before
	 * any of their code: PHP settles which `time()` a call means on its first.
	 *
	 * @param string ...$directories Where the code is.
	 */
	public static function install( string ...$directories ): void {
		$namespaces = array();
		foreach ( $directories as $directory ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, RecursiveDirectoryIterator::SKIP_DOTS ) ) as $file ) {
				if ( $file instanceof SplFileInfo && 'php' === $file->getExtension() && 1 === preg_match( self::PLUGIN_NAMESPACE, (string) file_get_contents( $file->getPathname() ), $found ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
					$namespaces[ $found[1] ] = true;
				}
			}
		}
		foreach ( array_keys( $namespaces ) as $name ) {
			eval( sprintf( 'namespace %s; function time(): int { return \\%s::now(); }', $name, self::class ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a function per namespace, named by the code itself, so a new namespace is never left out.
		}
	}

	/**
	 * Unix time, a second later than when last asked unless held.
	 */
	public static function now(): int {
		return self::$held ?? \time() + self::$reads++;
	}

	/**
	 * Stops the clock until the test ends.
	 *
	 * @param int|null $at The time it stands at, as Unix time; null for the time it is.
	 * @return int The time it stands at.
	 */
	public static function hold( ?int $at = null ): int {
		self::$held = $at ?? self::now();
		return self::$held;
	}

	public function executeBeforeTest( string $test ): void {
		self::$reads = 0;
		self::$held  = null;
	}
}
