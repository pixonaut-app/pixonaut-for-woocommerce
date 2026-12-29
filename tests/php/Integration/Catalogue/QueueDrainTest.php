<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Catalogue\PictureRunner;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Catalogue\QueueDrain;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\TurningClock;
use WP_UnitTestCase;

/**
 * `wp pixonaut pictures drain` draws a long queue faster for a while, with
 * more runners side by side than the store's setting, until none is due,
 * and says what is left as it goes; the setting holds again once it ends.
 */
final class QueueDrainTest extends WP_UnitTestCase {

	/**
	 * A product id no product has: its job runs and draws nothing.
	 */
	private const NO_PRODUCT = 0;

	/**
	 * A template no product uses: its re-check page finds nothing.
	 */
	private const NO_TEMPLATE = 'no-template';

	private const RUNNERS = 8;

	private const OWNER = 'drain-one';

	private const OTHER_OWNER = 'drain-two';

	/**
	 * Seconds between the drain's reports.
	 */
	private const EVERY_SECONDS = 1;

	/**
	 * A memory limit the tests' process stays well below.
	 */
	private const MEMORY_LIMIT = '1G';

	private string $memory_limit = '';

	/**
	 * Pauses after which a drain is taken as never ending.
	 */
	private const MAX_PAUSES = 5;

	/** Claims refused in a row, fewer than the runner tries. */
	private const DEADLOCKED_CLAIMS = 2;

	private int $pauses = 0;

	/**
	 * @var list<string> Each runner's request URL.
	 */
	private array $sent = array();

	/**
	 * @var list<string> What the drain printed.
	 */
	private array $printed = array();

	public function set_up(): void {
		parent::set_up();
		$this->sent    = array();
		$this->printed = array();
		add_filter( 'pre_http_request', array( $this, 'catch_runner' ), 10, 3 );
		// This process runs jobs while it uses less than most of its memory limit.
		$this->memory_limit = (string) ini_get( 'memory_limit' );
		ini_set( 'memory_limit', self::MEMORY_LIMIT ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- a limit the drain measures against.
		// A drain claims jobs for a while, by the plugin's clock.
		TurningClock::hold();
		// Only this test's jobs: the upgrade queues checks of every product.
		foreach ( QueueDrain::HOOKS as $hook ) {
			as_unschedule_all_actions( $hook );
		}
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'catch_runner' ) );
		ini_set( 'memory_limit', $this->memory_limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- the limit the tests run under.
		PictureRunner::end_lend( self::OWNER );
		PictureRunner::end_lend( self::OTHER_OWNER );
		parent::tear_down();
	}

	public function test_a_drain_runs_every_catalogue_job_due_beside_its_runners_and_says_what_is_left(): void {
		as_enqueue_async_action( ProductPictures::ACTION, array( self::NO_PRODUCT ), ProductPictures::GROUP );
		as_enqueue_async_action(
			ProductRecheck::QUEUE_ACTION,
			array(
				'by'    => ProductRecheck::BY_TEMPLATE,
				'key'   => self::NO_TEMPLATE,
				'after' => 0,
			),
			ProductRecheck::GROUP
		);

		$this->assertTrue( $this->drain(), implode( "\n", $this->printed ) );

		$this->assertSame( array(), ActionSchedulerRunner::pending( ProductPictures::ACTION ) );
		$this->assertSame( array(), ActionSchedulerRunner::pending( ProductRecheck::QUEUE_ACTION ) );
		$this->assertCount( self::RUNNERS, $this->sent, 'a runner for each slot lent' );
		$this->assertStringStartsWith( 'Left: pictures 1, product checks 0, re-checks 1;', $this->printed[0] );
		$this->assertSame( 'The queue is empty.', $this->printed[ count( $this->printed ) - 1 ] );
		$this->assertSame( Settings::DEFAULT_PICTURE_RUNNERS, ( new PictureRunner() )->runners(), 'the store\'s pace once it ends' );
	}

	public function test_a_claim_another_runner_deadlocked_is_tried_again(): void {
		as_enqueue_async_action( ProductPictures::ACTION, array( self::NO_PRODUCT ), ProductPictures::GROUP );
		$refused = 0;
		// MySQL picks a claim as a deadlock's victim when runners claim side by side.
		$deadlock = static function ( string $query ) use ( &$refused ): string {
			if ( $refused < self::DEADLOCKED_CLAIMS && str_contains( $query, 'SET claim_id=' ) ) {
				++$refused;
				return 'SELECT * FROM no_such_table';
			}
			return $query;
		};
		add_filter( 'query', $deadlock );
		$errors = $GLOBALS['wpdb']->suppress_errors( true );
		try {
			$this->assertTrue( $this->drain(), implode( "\n", $this->printed ) );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( $errors );
			remove_filter( 'query', $deadlock );
		}

		$this->assertSame( self::DEADLOCKED_CLAIMS, $refused );
		$this->assertSame( array(), ActionSchedulerRunner::pending( ProductPictures::ACTION ) );
	}

	public function test_a_drain_leaves_a_job_due_much_later_and_says_when(): void {
		$later = time() + HOUR_IN_SECONDS;
		as_schedule_single_action( $later, ProductPictures::ACTION, array( self::NO_PRODUCT ), ProductPictures::GROUP );

		$this->assertFalse( $this->drain(), implode( "\n", $this->printed ) );

		$this->assertCount( 1, ActionSchedulerRunner::pending( ProductPictures::ACTION ) );
		$this->assertSame( sprintf( 'Left for later: 1, the first due at %s UTC.', gmdate( 'Y-m-d H:i:s', $later ) ), $this->printed[ count( $this->printed ) - 1 ] );
	}

	public function test_runners_lent_take_more_slots_than_the_setting_until_the_lend_ends_or_lapses(): void {
		PictureRunner::lend( self::OWNER, self::RUNNERS, time() + MINUTE_IN_SECONDS );
		$this->assertSame( self::RUNNERS, ( new PictureRunner() )->runners() );

		PictureRunner::lend( self::OWNER, PictureRunner::MAX_LENT_RUNNERS + 1, time() + MINUTE_IN_SECONDS );
		$this->assertSame( PictureRunner::MAX_LENT_RUNNERS, ( new PictureRunner() )->runners() );

		PictureRunner::lend( self::OWNER, self::RUNNERS, time() - MINUTE_IN_SECONDS );
		$this->assertSame( Settings::DEFAULT_PICTURE_RUNNERS, ( new PictureRunner() )->runners(), 'a lend whose drain stopped lapses' );

		PictureRunner::lend( self::OWNER, self::RUNNERS, time() + MINUTE_IN_SECONDS );
		PictureRunner::end_lend( self::OWNER );
		$this->assertSame( Settings::DEFAULT_PICTURE_RUNNERS, ( new PictureRunner() )->runners() );
	}

	public function test_a_drain_ending_leaves_another_drains_lend_standing(): void {
		PictureRunner::lend( self::OWNER, self::RUNNERS, time() + MINUTE_IN_SECONDS );
		PictureRunner::lend( self::OTHER_OWNER, Settings::MAX_PICTURE_RUNNERS + 1, time() + MINUTE_IN_SECONDS );

		PictureRunner::end_lend( self::OWNER );

		$this->assertSame( Settings::MAX_PICTURE_RUNNERS + 1, ( new PictureRunner() )->runners() );
	}

	/**
	 * Answers a runner's request without sending it.
	 *
	 * @param mixed                $pre  The response so far.
	 * @param array<string, mixed> $args The request's arguments.
	 * @param string               $url  Where it goes.
	 * @return mixed
	 */
	public function catch_runner( $pre, $args, $url ) {
		unset( $args );
		if ( ! str_contains( $url, 'admin-ajax.php' ) ) {
			return $pre;
		}
		$this->sent[] = $url;
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	private function drain(): bool {
		$drain = new QueueDrain(
			new PictureRunner(),
			function ( string $line ): void {
				$this->printed[] = $line;
			},
			function ( int $seconds ): void {
				unset( $seconds );
				if ( ++$this->pauses > self::MAX_PAUSES ) {
					$this->fail( "The drain does not end:\n" . implode( "\n", $this->printed ) );
				}
			}
		);
		return $drain->drain( self::RUNNERS, self::EVERY_SECONDS );
	}
}
