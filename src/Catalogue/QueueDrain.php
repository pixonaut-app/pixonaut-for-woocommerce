<?php
/**
 * Draws a long queue of pictures faster for a while.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use ActionScheduler;
use ActionScheduler_Store;
use Closure;

/**
 * `wp pixonaut pictures drain`: after a change that redraws many products,
 * such as the blank conversion, runs the catalogue's jobs (re-checks, the
 * checks of which pictures are due, and the drawings) with more runners side
 * by side than the store's "Pictures saved at once", until none is due, and
 * says what is left as it goes. The runners are the store's own
 * (`PictureRunner`), lent for as long as the drain runs (`PictureRunner::lend()`),
 * and this process runs jobs beside them: a store that cannot reach its own
 * address still drains, one job at a time. Once it ends the setting holds
 * again; stopped without ending, the lend lapses within `LEND_SECONDS`.
 *
 * Action Scheduler hands each job to one runner, so none is drawn twice.
 * A job due later (a retry an hour on) is left for the store's own runner
 * and named; one due within `WAIT_SECONDS`, such as an event's re-checks
 * settling (`ProductRecheck::SETTLE_SECONDS`), is waited for.
 */
final class QueueDrain {

	/**
	 * The jobs it runs: re-checks and their pages, the checks of which
	 * pictures are due (pages of products and a product's variations), and
	 * the drawings.
	 */
	public const HOOKS = array( ProductRecheck::QUEUE_ACTION, ProductRecheck::ACTION, PictureQueue::QUEUE_ACTION, PictureQueue::VARIATIONS_ACTION, ProductPictures::ACTION );

	/**
	 * How long a lend lasts unless the drain renews it: a runner's run and
	 * then some, so the lend never lapses while the drain runs.
	 */
	public const LEND_SECONDS = 2 * PictureRunner::RUN_SECONDS;

	/**
	 * How long it waits for the first job due later: an event's re-checks
	 * settling and a next page of variations, not a retry an hour on.
	 */
	public const WAIT_SECONDS = 5 * MINUTE_IN_SECONDS;

	/**
	 * @param PictureRunner $runner Starts the store's runners.
	 * @param Closure       $out    `fn(string): void` prints a line.
	 * @param Closure|null  $sleep  `fn(int $seconds): void`; `sleep()` when null.
	 */
	public function __construct(
		private readonly PictureRunner $runner,
		private readonly Closure $out,
		private readonly ?Closure $sleep = null,
	) {
	}

	/**
	 * Runs the jobs until none is due, saying what is left every `$every`
	 * seconds.
	 *
	 * @param int $runners How many of the store's runners run side by side, beside this process.
	 * @param int $every   Seconds between the reports of what is left.
	 * @return bool True when the queue is empty; false when jobs are left for later.
	 */
	public function drain( int $runners, int $every ): bool {
		$every   = max( 1, $every );
		$printed = null;
		$owner   = wp_generate_uuid4();
		$started = as_get_datetime_object();
		// Since when nothing finished, and how many had finished then.
		$idle = null;
		try {
			while ( true ) {
				if ( null === $printed || time() - $printed >= $every ) {
					( $this->out )( self::report() );
					$printed = time();
				}
				PictureRunner::lend( $owner, $runners, time() + self::LEND_SECONDS );
				$this->runner->start();
				$ran  = $this->runner->run_here( self::HOOKS, $every );
				$left = self::left();
				if ( 0 === $left['now'] ) {
					if ( null === $left['next'] ) {
						( $this->out )( 'The queue is empty.' );
						return true;
					}
					$wait = $left['next'] - time();
					if ( $wait > self::WAIT_SECONDS ) {
						( $this->out )( sprintf( 'Left for later: %d, the first due at %s UTC.', $left['later'], gmdate( 'Y-m-d H:i:s', $left['next'] ) ) );
						return false;
					}
					$this->pause( max( 1, min( $every, $wait ) ) );
				} elseif ( 0 === $ran ) {
					// The runners hold every job due: their turn, unless none has finished for longer than a runner runs.
					$finished = self::finished_since( $started );
					if ( null === $idle || $finished > $idle[1] ) {
						$idle = array( time(), $finished );
					} elseif ( time() - $idle[0] > PictureRunner::STALE_SECONDS ) {
						( $this->out )( sprintf( 'Left: %d due or running, none finished for %d minutes. Neither the runners nor this process take them: check that the store reaches its own address, and PHP\'s memory limit for WP-CLI.', $left['now'], intdiv( time() - $idle[0], MINUTE_IN_SECONDS ) ) );
						return false;
					}
					$this->pause( $every );
					continue;
				}
				$idle = null;
			}
		} finally {
			PictureRunner::end_lend( $owner );
		}
	}

	/**
	 * What is left, by kind: drawings, checks of which pictures are due,
	 * re-checks; and the pictures drawn in the last hour.
	 */
	private static function report(): string {
		$pictures = PictureQueue::counts( time() );
		$rechecks = self::count( array( ProductRecheck::ACTION, ProductRecheck::QUEUE_ACTION ), array( ActionScheduler_Store::STATUS_PENDING, ActionScheduler_Store::STATUS_RUNNING ) );
		return sprintf( 'Left: pictures %d, product checks %d, re-checks %d; pictures drawn in the last hour %d.', $pictures['queued'], $pictures['checking'], $rechecks, $pictures['finished_recently'] );
	}

	/**
	 * The jobs due now or running, and those due later, with when the first of those is.
	 *
	 * @return array{now: int, running: int, later: int, next: int|null}
	 */
	private static function left(): array {
		// Action Scheduler compares `date` only when it is a DateTime, on its own clock.
		$now     = as_get_datetime_object();
		$running = self::count( self::HOOKS, ActionScheduler_Store::STATUS_RUNNING );
		$due     = self::count(
			self::HOOKS,
			ActionScheduler_Store::STATUS_PENDING,
			array(
				'date'         => $now,
				'date_compare' => '<=',
			)
		);
		$later   = self::count(
			self::HOOKS,
			ActionScheduler_Store::STATUS_PENDING,
			array(
				'date'         => $now,
				'date_compare' => '>',
			)
		);
		$next    = null;
		if ( $later > 0 ) {
			$store = ActionScheduler::store();
			foreach ( self::HOOKS as $hook ) {
				$first = $store->query_actions(
					array(
						'hook'     => $hook,
						'status'   => ActionScheduler_Store::STATUS_PENDING,
						'orderby'  => 'date',
						'order'    => 'ASC',
						'per_page' => 1,
					)
				);
				if ( array() !== $first ) {
					$at   = $store->get_date( (string) $first[0] )->getTimestamp();
					$next = null === $next ? $at : min( $next, $at );
				}
			}
		}
		return array(
			'now'     => $running + $due,
			'running' => $running,
			'later'   => $later,
			'next'    => $next,
		);
	}

	/**
	 * How many jobs of the hooks finished, done or failed, since a time.
	 *
	 * @param \DateTime $since When, on Action Scheduler's clock.
	 */
	private static function finished_since( \DateTime $since ): int {
		return self::count(
			self::HOOKS,
			array( ActionScheduler_Store::STATUS_COMPLETE, ActionScheduler_Store::STATUS_FAILED ),
			array(
				'modified'         => $since,
				'modified_compare' => '>=',
			)
		);
	}

	/**
	 * How many jobs of the hooks there are.
	 *
	 * @param string[]             $hooks  The jobs' hooks.
	 * @param string|string[]      $status Their status, or statuses.
	 * @param array<string, mixed> $query  More of the query.
	 * @phpstan-param list<string> $hooks
	 */
	private static function count( array $hooks, string|array $status, array $query = array() ): int {
		$store = ActionScheduler::store();
		$count = 0;
		foreach ( $hooks as $hook ) {
			// One hook a query: Action Scheduler matches a hook by equality.
			$count += (int) $store->query_actions(
				array(
					'hook'   => $hook,
					'status' => $status,
				) + $query,
				'count'
			);
		}
		return $count;
	}

	/**
	 * @param int $seconds How long.
	 */
	private function pause( int $seconds ): void {
		if ( null === $this->sleep ) {
			sleep( $seconds );
			return;
		}
		( $this->sleep )( $seconds );
	}
}
