<?php
/**
 * The migration lock under a shared cache.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Migrations;

use Pixonaut\WooCommerce\Migrations\MigrationRunner;
use Pixonaut\WooCommerce\Tests\Support\MigrationLog;
use Pixonaut\WooCommerce\Tests\Support\RecordingMigration;
use Pixonaut\WooCommerce\Tests\Support\StaleSharedCache;
use WP_UnitTestCase;

/**
 * Two requests never migrate at once, whatever a shared cache holds.
 */
final class MigrationLockTest extends WP_UnitTestCase {
	use StaleSharedCache;

	public function set_up(): void {
		parent::set_up();
		// The plugin's own migrations ran when it loaded.
		delete_option( MigrationRunner::VERSION_OPTION );
	}

	public function test_does_nothing_while_another_request_holds_the_lock_the_cache_missed(): void {
		$this->share_the_cache();
		try {
			self::written_elsewhere( MigrationRunner::LOCK_OPTION, (string) time() );
			$log    = new MigrationLog();
			$runner = new MigrationRunner( array( new RecordingMigration( 1, $log ) ) );

			$this->assertSame( 0, $runner->run() );
			$this->assertSame( array(), $log->versions );
		} finally {
			$this->stop_sharing_the_cache();
		}
	}
}
