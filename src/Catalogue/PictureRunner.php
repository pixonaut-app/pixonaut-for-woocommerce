<?php
/**
 * Runs the pictures' jobs at once, side by side.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use ActionScheduler;
use ActionScheduler_ActionClaim;
use ActionScheduler_Compatibility;
use ActionScheduler_FatalErrorMonitor;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Settings\Settings;
use RuntimeException;
use WP_Async_Request;

/**
 * Action Scheduler starts its own runner from admin pages at most once a
 * minute, and otherwise waits for WP-Cron, so a drawing the store manager
 * asked for could wait minutes to start. `start()` sends `RUNNERS` requests
 * back to the store, as Action Scheduler's async runner does, each of which
 * claims the pictures' jobs due now one at a time and runs them: a product's
 * and its variations' pictures are drawn side by side. A job no runner
 * reaches is run by Action Scheduler as before.
 *
 * At most as many as the store's "Pictures saved at once" setting run in
 * the store at once, however often it is started: each holds one of that
 * many slots while it runs. `wp pixonaut pictures drain` lends the store
 * more for as long as it runs (`lend()`); the setting holds again once it
 * ends, or soon after it stops without ending. A request that queued a drawing to start at
 * once starts them as it ends (`started()`), so a long queue is drained
 * side by side rather than by WP-Cron's one runner a minute.
 */
final class PictureRunner extends WP_Async_Request {


	/**
	 * Prefix of the option a runner holds while it runs, followed by its slot.
	 */
	public const SLOT_OPTION_PREFIX = Schema::PICTURE_RUNNER_OPTION_PREFIX;

	public const LENT_OPTION = Schema::PICTURE_RUNNERS_LENT_OPTION;

	/**
	 * The most runners a drain lends the store: each holds one of the web
	 * server's PHP workers while it runs.
	 */
	public const MAX_LENT_RUNNERS = 16;

	/** How many times a runner claims a job before it ends, leaving the rest to the next runner the queue starts. */
	private const CLAIM_TRIES = 3;

	/** The longest pause between two claims the database refused: a tenth of a second. */
	private const CLAIM_PAUSE_MICROSECONDS = 100000;

	/**
	 * How long a runner claims jobs; one it started runs to its end.
	 */
	public const RUN_SECONDS = 60;

	/**
	 * How long a slot is held before another runner may take it over: a
	 * runner claims jobs for `RUN_SECONDS`, and the last one it claimed may
	 * run for as long as a drawing holds its product's lock.
	 */
	public const STALE_SECONDS = self::RUN_SECONDS + ProductPictures::LOCK_SECONDS;

	/**
	 * The jobs a runner claims: a product's or variation's drawing, and the
	 * check that queues a variable product's variations.
	 */
	private const HOOKS = array( ProductPictures::ACTION, PictureQueue::VARIATIONS_ACTION );

	/**
	 * Context Action Scheduler records the runs under.
	 */
	private const CONTEXT = 'Pixonaut pictures';

	/**
	 * A runner claims no further job once it uses this share of PHP's memory
	 * limit, as Action Scheduler's own runner stops.
	 */
	private const MEMORY_SHARE = 0.9;

	/**
	 * @var \Closure|null `fn(): int` the memory in use, in bytes; `memory_get_usage()` when null.
	 */
	private readonly ?\Closure $memory;

	/**
	 * @var \Closure `fn(int $seconds): void` waits that long.
	 */
	private readonly \Closure $sleep;

	/**
	 * Its admin-ajax action is `pixonaut_wc_pictures`.
	 *
	 * @var string
	 */
	protected $prefix = 'pixonaut_wc';

	/**
	 * @var string
	 */
	protected $action = 'pictures';

	/**
	 * @param \Closure|null $memory   `fn(): int` the memory in use, in bytes; `memory_get_usage()` when null.
	 * @param Settings|null $settings Says how many run at once; `Settings::DEFAULT_PICTURE_RUNNERS` when null.
	 * @param \Closure|null $sleep    `fn(int $seconds): void` waits out Pixonaut's wait; `sleep()` when null.
	 */
	public function __construct( ?\Closure $memory = null, private readonly ?Settings $settings = null, ?\Closure $sleep = null ) {
		parent::__construct();
		$this->memory = $memory;
		$this->sleep  = $sleep ?? static function ( int $seconds ): void {
			sleep( $seconds );
		};
	}

	/**
	 * Sends a runner for each free slot. Each request returns at once; the
	 * runners run on.
	 */
	public function start(): void {
		$runners = $this->runners();
		for ( $slot = 0; $slot < $runners; ++$slot ) {
			if ( null === self::holder( $slot ) ) {
				$this->dispatch();
			}
		}
	}

	/**
	 * Runs the pictures' jobs due now, one at a time, until none is left,
	 * `RUN_SECONDS` passed or memory runs short. Does nothing while every
	 * slot is held.
	 *
	 * @return int How many jobs it ran.
	 */
	public function run(): int {
		$slot = $this->take();
		if ( null === $slot ) {
			return 0;
		}
		$left_work = false;
		try {
			[ $ran, $left_work ] = $this->claim_and_run( self::HOOKS, self::RUN_SECONDS );
			return $ran;
		} finally {
			self::release( $slot[0], $slot[1] );
			if ( $left_work ) {
				// Stopped by its time or memory with jobs still due: the queue goes on side by side.
				$this->start();
			}
		}
	}

	/**
	 * Runs the jobs of the hooks due now in this process, one at a time, as
	 * a runner does but holding no slot, until none is left, `$seconds`
	 * passed or memory runs short.
	 *
	 * @param string[] $hooks   The jobs' hooks.
	 * @param int      $seconds How long it claims jobs; one it started runs to its end.
	 * @phpstan-param list<string> $hooks
	 * @return int How many jobs it ran.
	 */
	public function run_here( array $hooks, int $seconds ): int {
		return $this->claim_and_run( $hooks, $seconds )[0];
	}

	/**
	 * Lends the store more runners than its setting until a time: a drain
	 * renews its lend while it runs, so one stopped without ending it
	 * lapses on its own. Each drain's lend is an option of its own, so
	 * drains side by side never write over one another's; the store runs
	 * as many as the largest lend standing.
	 *
	 * @param string $owner   The drain lending them.
	 * @param int    $runners How many run at once, up to `MAX_LENT_RUNNERS`.
	 * @param int    $until   Unix time the lend lapses at.
	 */
	public static function lend( string $owner, int $runners, int $until ): void {
		update_option( self::lend_option( $owner ), array( max( 1, min( self::MAX_LENT_RUNNERS, $runners ) ), $until ), false );
	}

	/**
	 * Ends a drain's lend; another drain's stands.
	 *
	 * @param string $owner The drain that lent them.
	 */
	public static function end_lend( string $owner ): void {
		delete_option( self::lend_option( $owner ) );
	}

	/**
	 * The runners lent to the store now: the largest lend standing; 0 when none is.
	 */
	private static function lent(): int {
		global $wpdb;
		$prefix = self::LENT_OPTION . '_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- each runner reads the lends standing now, which other processes write.
		$stored = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		$lent   = 0;
		foreach ( $stored as $value ) {
			$lend = maybe_unserialize( $value );
			if ( is_array( $lend ) && isset( $lend[0], $lend[1] ) && (int) $lend[1] >= time() ) {
				$lent = max( $lent, (int) $lend[0] );
			}
		}
		return $lent;
	}

	/**
	 * The option a drain's lend is kept in.
	 *
	 * @param string $owner The drain.
	 */
	private static function lend_option( string $owner ): string {
		return self::LENT_OPTION . '_' . sanitize_key( $owner );
	}

	/**
	 * Claims and runs the jobs due, one at a time.
	 *
	 * @param string[] $hooks   The jobs' hooks.
	 * @param int      $seconds How long it claims jobs.
	 * @phpstan-param list<string> $hooks
	 * @return array{int, bool} How many it ran, and whether it stopped for its time or memory before the jobs due ran out.
	 */
	private function claim_and_run( array $hooks, int $seconds ): array {
		ActionScheduler_Compatibility::raise_time_limit( $seconds + ProductPictures::LOCK_SECONDS );
		$store    = ActionScheduler::store();
		$deadline = time() + $seconds;
		$ran      = 0;
		while ( time() < $deadline && ! $this->memory_short() ) {
			$until = PictureSlowdown::until();
			if ( null !== $until ) {
				if ( $until > $deadline ) {
					// Longer than it runs: `PictureSlowdown::RESUME_ACTION` sends the runners again once it ends.
					return array( $ran, false );
				}
				( $this->sleep )( max( 1, $until - time() ) );
				continue;
			}
			$claim = $this->stake_claim( $hooks );
			if ( null === $claim ) {
				// The database refused every try: no runner is started after it, so a lasting fault starts none over and over.
				return array( $ran, false );
			}
			$ids = $claim->get_actions();
			// Marks the claimed job failed when PHP dies while it runs, as Action Scheduler's runner does.
			$monitor = new ActionScheduler_FatalErrorMonitor( $store );
			$monitor->attach( $claim );
			try {
				foreach ( $ids as $id ) {
					ActionScheduler::runner()->process_action( $id, self::CONTEXT );
					++$ran;
				}
			} finally {
				$monitor->detach();
				$store->release_claim( $claim );
			}
			if ( array() === $ids ) {
				return array( $ran, false );
			}
			if ( wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
		return array( $ran, true );
	}

	/**
	 * Claims one job due, trying again when the database refuses the claim:
	 * MySQL ends one of two claims made side by side as a deadlock.
	 *
	 * @param string[] $hooks The jobs' hooks.
	 * @phpstan-param list<string> $hooks
	 * @return ActionScheduler_ActionClaim|null Null when every try was refused.
	 */
	private function stake_claim( array $hooks ): ?ActionScheduler_ActionClaim {
		for ( $tried = 1; ; ++$tried ) {
			try {
				// By hook alone: a store that never held a job of the group refuses to claim by it.
				return ActionScheduler::store()->stake_claim( 1, null, $hooks );
			} catch ( RuntimeException $refused ) {
				if ( $tried >= self::CLAIM_TRIES ) {
					return null;
				}
				// Apart, so the runners that met do not meet again.
				usleep( wp_rand( 1, self::CLAIM_PAUSE_MICROSECONDS ) );
			}
		}
	}

	/**
	 * Starts the runners once a request that queued a drawing to start at
	 * once ends (`PictureQueue::queued_now()`). A WP-CLI run of Action
	 * Scheduler draws what it queued itself.
	 */
	public function started(): void {
		if ( PictureQueue::queued_now() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->start();
		}
	}

	/**
	 * Action Scheduler's own runners, by WP-Cron, WP-CLI or its async
	 * request, start no batch while as many claims as it allows are held,
	 * and each of these runners holds one while it runs a job: the runners
	 * running now are added to what it allows, so drawing pictures side by
	 * side never holds back the store's other jobs, its orders and webhooks
	 * among them, and with none running it allows what it did.
	 *
	 * @param mixed $batches The batches Action Scheduler allows at once.
	 */
	public function concurrent_batches( mixed $batches ): int {
		$running = 0;
		// A slot past the setting's most is held only while runners are lent.
		$slots = max( Settings::MAX_PICTURE_RUNNERS, self::lent() );
		for ( $slot = 0; $slot < $slots; ++$slot ) {
			if ( null !== self::holder( $slot ) ) {
				++$running;
			}
		}
		return max( 0, (int) $batches ) + $running;
	}

	/**
	 * How many runners run in the store at once: its setting, or the
	 * runners a drain lends it while it runs, when more.
	 */
	public function runners(): int {
		$runners = null === $this->settings ? Settings::DEFAULT_PICTURE_RUNNERS : (int) $this->settings->get( Settings::PICTURE_RUNNERS );
		return max( 1, min( Settings::MAX_PICTURE_RUNNERS, $runners ), self::lent() );
	}

	/**
	 * Whether the runner uses `MEMORY_SHARE` of PHP's memory limit already;
	 * never when there is no limit.
	 */
	private function memory_short(): bool {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return false;
		}
		$used = null === $this->memory ? memory_get_usage( true ) : ( $this->memory )();
		return $used >= $limit * self::MEMORY_SHARE;
	}

	/**
	 * Takes a free slot. `add_option()` inserts or fails atomically, so two
	 * runners never hold one; a slot held longer than a runner runs is taken
	 * over.
	 *
	 * @return array{int, string}|null The slot and the value it holds, for `release()`; null when every slot is held.
	 */
	private function take(): ?array {
		$now     = (string) time();
		$runners = $this->runners();
		for ( $slot = 0; $slot < $runners; ++$slot ) {
			$held = self::take_slot( $slot, $now );
			if ( null !== $held ) {
				return $held;
			}
		}
		return null;
	}

	/**
	 * Takes the slot, when it is free or held too long.
	 *
	 * @param int    $slot The slot.
	 * @param string $now  The time, as Unix time.
	 *
	 * @return array{int, string}|null The slot and the value it holds; null when another runner holds it.
	 */
	private static function take_slot( int $slot, string $now ): ?array {
		$option = self::SLOT_OPTION_PREFIX . $slot;
		if ( self::add( $option, $now ) ) {
			return array( $slot, $now );
		}
		if ( null !== self::holder( $slot ) ) {
			return null;
		}
		delete_option( $option );
		return self::add( $option, $now ) ? array( $slot, $now ) : null;
	}

	/**
	 * Adds the slot's option, which fails when it is there already.
	 *
	 * @phpstan-impure
	 *
	 * @param string $option The slot's option.
	 * @param string $now    The time, as Unix time.
	 */
	private static function add( string $option, string $now ): bool {
		return add_option( $option, $now, '', false );
	}

	/**
	 * When the slot's runner started, or null when the slot is free or its
	 * runner started longer ago than a runner runs.
	 *
	 * @param int $slot The slot.
	 */
	private static function holder( int $slot ): ?int {
		$option = self::SLOT_OPTION_PREFIX . $slot;
		wp_cache_delete( $option, 'options' );
		$held_since = get_option( $option );
		if ( ! is_numeric( $held_since ) || time() - (int) $held_since >= self::STALE_SECONDS ) {
			return null;
		}
		return (int) $held_since;
	}

	/**
	 * Gives up the slot, unless another runner took it over meanwhile.
	 *
	 * @param int    $slot The slot.
	 * @param string $held The slot's value when this runner took it.
	 */
	private static function release( int $slot, string $held ): void {
		$option = self::SLOT_OPTION_PREFIX . $slot;
		wp_cache_delete( $option, 'options' );
		if ( get_option( $option ) === $held ) {
			delete_option( $option );
		}
	}

	/**
	 * The runner's query: its action, and a nonce for whoever its request
	 * arrives as. It carries the sender's cookies (`WP_Async_Request`), so it
	 * arrives as the sender when they are signed in by their login cookie;
	 * otherwise, as a REST call with an application password or WP-CLI, it
	 * arrives as a visitor, whose nonce it then carries, or its runner would
	 * be refused.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_query_args() {
		$user = get_current_user_id();
		if ( $user > 0 && wp_validate_auth_cookie( '', 'logged_in' ) === $user ) {
			return parent::get_query_args();
		}
		wp_set_current_user( 0 );
		try {
			return parent::get_query_args();
		} finally {
			wp_set_current_user( $user );
		}
	}

	protected function handle(): void {
		$this->run();
	}
}
