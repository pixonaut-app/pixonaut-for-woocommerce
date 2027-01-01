<?php
/**
 * Records a picture's job Action Scheduler marked failed.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use ActionScheduler;

/**
 * A drawing's job can stop before it is done: PHP's time limit or another
 * fatal error ends the request, an error is thrown, or the job runs so long
 * that Action Scheduler gives it up. Action Scheduler then marks it failed
 * and never runs it again, and the product's record does not say so. Each
 * such job of `ProductPictures::ACTION` is recorded on its product
 * (`ProductPictures::cut_off()`), which tries it again a bounded number of
 * times. A job given up while its drawing may still run is left to it.
 *
 * A job another runner started first is marked failed too, by the runner
 * that could not mark it in progress: it never ran here, and is no stopped
 * drawing. The runner holding it draws the product, and records its own
 * stop if it has one; when no drawing runs, the product is queued again at
 * once rather than left without a job.
 */
final class StoppedPictureJobs {

	/**
	 * Action Scheduler's actions telling a job failed, the job's id first:
	 * PHP stopped while it ran, it threw, or it ran past the failure period.
	 */
	private const FAILURE_ACTIONS = array( 'action_scheduler_unexpected_shutdown', 'action_scheduler_failed_execution', self::GIVEN_UP_ACTION );

	/**
	 * Action Scheduler's action telling it gave up a job that ran longer than
	 * its failure period, 300 seconds by default: shorter than a drawing may
	 * run, so the job may still be drawing.
	 */
	private const GIVEN_UP_ACTION = 'action_scheduler_failed_action';

	/**
	 * Action Scheduler's action telling a job threw, or could not be marked
	 * in progress.
	 */
	private const THREW_ACTION = 'action_scheduler_failed_execution';

	/**
	 * Runs before every other callback of a drawing's job, so it sees the
	 * job start even when one of them throws.
	 */
	private const BEFORE_EVERY_CALLBACK = PHP_INT_MIN;

	/**
	 * The job this request is running, from before Action Scheduler marks
	 * it in progress; null before the first.
	 *
	 * @var int|null
	 */
	private ?int $running = null;

	/**
	 * Whether the job running here got as far as its callbacks.
	 *
	 * @var bool
	 */
	private bool $ran = false;

	/**
	 * @param ProductPictures $pictures Records the stopped drawing.
	 */
	public function __construct( private readonly ProductPictures $pictures ) {
	}

	public function register(): void {
		foreach ( self::FAILURE_ACTIONS as $action ) {
			add_action( $action, array( $this, 'failed' ) );
		}
		add_action( 'action_scheduler_begin_execute', array( $this, 'begun' ) );
		add_action( ProductPictures::ACTION, array( $this, 'ran' ), self::BEFORE_EVERY_CALLBACK, 0 );
	}

	/**
	 * Notes the job this request is about to mark in progress and run.
	 *
	 * @param mixed $action_id The job.
	 */
	public function begun( mixed $action_id ): void {
		$this->running = (int) $action_id;
		$this->ran     = false;
	}

	/**
	 * Notes that the drawing's job was marked in progress and started.
	 */
	public function ran(): void {
		$this->ran = true;
	}

	/**
	 * Records the drawing on its product when the job is one of a picture.
	 *
	 * @param mixed $action_id The job Action Scheduler marked failed.
	 */
	public function failed( mixed $action_id ): void {
		$action = ActionScheduler::store()->fetch_action( (string) $action_id );
		if ( ProductPictures::ACTION !== $action->get_hook() ) {
			return;
		}
		$args       = $action->get_args();
		$product_id = (int) ( $args[0] ?? 0 );
		// A drawing still within its time records itself, or PHP's stopping it does.
		if ( self::GIVEN_UP_ACTION === current_action() && $this->pictures->drawing_now( $product_id ) ) {
			return;
		}
		if ( self::THREW_ACTION === current_action() && (int) $action_id === $this->running && ! $this->ran ) {
			$this->not_claimed( $product_id );
			return;
		}
		// The pictures the job stopped while saving, when it ran in this request; one given up ran in another, and its product's next drawing deletes them.
		UnfinishedPictures::delete_stopped();
		$product = PictureQueue::fresh( $product_id );
		if ( null !== $product ) {
			$this->pictures->cut_off( $product );
		}
	}

	/**
	 * A job this request could not mark in progress: another runner took it
	 * first, and its drawing of the product is left to it. When none runs,
	 * the product is queued again now.
	 *
	 * @param int $product_id The job's product or variation.
	 */
	private function not_claimed( int $product_id ): void {
		if ( ! $this->pictures->drawing_now( $product_id ) ) {
			PictureQueue::schedule( $product_id );
		}
	}
}
