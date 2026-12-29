<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use ActionScheduler;
use Pixonaut\WooCommerce\Catalogue\PictureQueue;
use Pixonaut\WooCommerce\Catalogue\PictureRunner;
use Pixonaut\WooCommerce\Catalogue\PictureSlowdown;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Tests\Support\ActionSchedulerRunner;
use Pixonaut\WooCommerce\Tests\Support\TurningClock;
use WP_UnitTestCase;

/**
 * Once Pixonaut refuses a drawing for too many requests, every drawing of
 * the store waits together for the time it named.
 */
final class PictureSlowdownTest extends WP_UnitTestCase {

	use PicturedProducts;

	/**
	 * Seconds Pixonaut asks the store to wait, in these tests.
	 */
	private const RETRY_AFTER = 42;

	/**
	 * Pixonaut's status for a request refused for too many requests.
	 */
	private const TOO_MANY_REQUESTS = 429;

	/**
	 * A memory limit the tests' process stays well below.
	 */
	private const MEMORY_LIMIT = '1G';

	/**
	 * @var list<string> Each runner's request URL.
	 */
	private array $sent = array();

	public function set_up(): void {
		parent::set_up();
		$this->set_up_pictures();
		TurningClock::hold();
		delete_option( PictureSlowdown::OPTION );
		as_unschedule_all_actions( PictureSlowdown::RESUME_ACTION );
		add_filter( 'pre_http_request', array( $this, 'catch_runner' ), 1, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'catch_runner' ), 1 );
		delete_option( PictureSlowdown::OPTION );
		$this->tear_down_pictures();
		parent::tear_down();
	}

	public function test_a_refusal_moves_every_drawing_waiting_to_the_end_of_the_wait_without_a_new_job_for_it(): void {
		$first  = $this->product( self::config() );
		$second = $this->product( self::config() );
		$jobs   = ActionSchedulerRunner::pending( ProductPictures::ACTION );
		$this->assertCount( 2, $jobs );
		$this->recorder->json( self::TOO_MANY_REQUESTS, array( 'error' => 'rate_limited' ), array( 'Retry-After' => (string) self::RETRY_AFTER ) );
		$until = time() + self::RETRY_AFTER;

		ActionScheduler::runner()->process_action( $jobs[0], 'tests' );

		$this->assertCount( 1, $this->recorder->requests, 'the second asks nothing' );
		$this->assertSame( $until, PictureSlowdown::until() );
		$waiting = ActionSchedulerRunner::pending( ProductPictures::ACTION );
		$this->assertCount( 2, $waiting );
		$this->assertContains( $jobs[1], $waiting, 'the job waiting is moved, not queued again' );
		foreach ( ActionSchedulerRunner::due_at( ProductPictures::ACTION ) as $due ) {
			$this->assertGreaterThanOrEqual( $until, $due );
		}
		foreach ( array( $first, $second ) as $product ) {
			$stored = ProductPictures::stored( $this->reload( $product ) );
			$this->assertNull( $stored['failed_at'], 'a wait is no failure' );
			$this->assertSame( 0, $stored['cut_offs'] );
		}
		$this->assertSame( array(), ActionSchedulerRunner::pending( ProductPictures::RETRY_ACTION ) );
	}

	public function test_a_drawing_queued_while_the_store_waits_is_due_once_the_wait_ends(): void {
		PictureSlowdown::note( self::RETRY_AFTER );
		$product = $this->product( self::config() );

		$this->assertCount( 0, $this->recorder->requests );
		$this->assertSame( array( time() + self::RETRY_AFTER ), ActionSchedulerRunner::due_at( ProductPictures::ACTION ) );

		delete_option( PictureSlowdown::OPTION );
		$this->drawn( $product );
	}

	public function test_a_drawing_that_starts_while_the_store_waits_asks_nothing_and_waits_too(): void {
		$product = $this->product( self::config() );
		PictureSlowdown::note( self::RETRY_AFTER );

		ActionSchedulerRunner::run_once( ProductPictures::ACTION );

		$this->assertCount( 0, $this->recorder->requests );
		$this->assertSame( array( time() + self::RETRY_AFTER ), ActionSchedulerRunner::due_at( ProductPictures::ACTION ) );
		$this->assertNull( ProductPictures::stored( $this->reload( $product ) )['failed_at'] );
	}

	public function test_a_longer_wait_noted_stands_and_a_shorter_one_leaves_it(): void {
		PictureSlowdown::note( self::RETRY_AFTER );
		PictureSlowdown::note( 1 );

		$this->assertSame( time() + self::RETRY_AFTER, PictureSlowdown::until() );
	}

	public function test_a_runner_waits_out_a_short_wait_and_draws_on(): void {
		$product = $this->product( self::config() );
		PictureSlowdown::note( 1 );
		$this->recorder->raw( 200, self::png(), 'image/png' );
		$slept = array();
		$limit = (string) ini_get( 'memory_limit' );
		ini_set( 'memory_limit', self::MEMORY_LIMIT ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- a limit the runner measures against.
		try {
			$ran = ( new PictureRunner(
				null,
				null,
				static function ( int $seconds ) use ( &$slept ): void {
					$slept[] = $seconds;
					// Action Scheduler reads the real clock: the job moved to the end of the wait is due once it passed.
					sleep( $seconds + 1 );
					delete_option( PictureSlowdown::OPTION );
				}
			) )->run_here( array( ProductPictures::ACTION ), PictureRunner::RUN_SECONDS );
		} finally {
			ini_set( 'memory_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- the limit the tests run under.
		}

		$this->assertSame( array( 1 ), $slept );
		$this->assertSame( 1, $ran );
		$this->assertCount( 1, $this->recorder->requests );
		$this->assertNotNull( ProductPictures::stored( $this->reload( $product ) )['basis'] );
	}

	public function test_the_runners_start_again_by_themselves_once_a_long_wait_ends(): void {
		PictureSlowdown::note( PictureRunner::RUN_SECONDS + self::RETRY_AFTER );

		$this->assertSame( array( PictureSlowdown::until() ), ActionSchedulerRunner::due_at( PictureSlowdown::RESUME_ACTION ), 'one job, at the end of the wait' );
		PictureSlowdown::note( PictureRunner::RUN_SECONDS + self::RETRY_AFTER + 1 );
		$this->assertCount( 1, ActionSchedulerRunner::pending( PictureSlowdown::RESUME_ACTION ), 'not queued twice' );

		delete_option( PictureSlowdown::OPTION );
		ActionSchedulerRunner::run_once( PictureSlowdown::RESUME_ACTION );

		$this->assertNotSame( array(), $this->sent );
	}

	public function test_another_process_noting_a_wait_holds_a_runner_that_read_none_before(): void {
		$this->assertNull( PictureSlowdown::until() );
		global $wpdb;
		$until = time() + self::RETRY_AFTER;
		// Another runner's process notes it: this request's option cache knows nothing of it.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", PictureSlowdown::OPTION, (string) $until ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- what another process writes.

		$this->assertSame( $until, PictureSlowdown::until() );
	}

	public function test_a_resume_that_starts_before_a_wait_noted_since_ends_waits_for_it(): void {
		PictureSlowdown::note( PictureRunner::RUN_SECONDS + self::RETRY_AFTER );
		$first = PictureSlowdown::until();
		// A longer wait noted by another runner, its own resume lost to a race.
		PictureSlowdown::note( PictureRunner::RUN_SECONDS + self::RETRY_AFTER * 2 );
		as_unschedule_all_actions( PictureSlowdown::RESUME_ACTION );
		as_schedule_single_action( (int) $first, PictureSlowdown::RESUME_ACTION, array(), ProductPictures::GROUP );

		ActionSchedulerRunner::run_once( PictureSlowdown::RESUME_ACTION );

		$this->assertSame( array(), $this->sent, 'no runner sent while it still waits' );
		$this->assertSame( array( PictureSlowdown::until() ), ActionSchedulerRunner::due_at( PictureSlowdown::RESUME_ACTION ), 'due again when the wait ends' );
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
}
