<?php
/**
 * How long Pixonaut asked the store to hold its picture drawings.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use ActionScheduler_Store;
use DateTimeImmutable;
use Pixonaut\WooCommerce\Api\SlowedUntil;
use Pixonaut\WooCommerce\Schema;

/**
 * Once Pixonaut refuses a drawing for too many requests, every drawing of
 * the store waits together for the time it named: the drawings waiting are
 * moved to it in one update of Action Scheduler's table, so none is queued
 * again for it; one queued meanwhile is queued for that time; a runner
 * waits out a wait shorter than it runs, and `RESUME_ACTION`, at the end
 * of the wait, sends the runners again. A wait is no failure: no drawing
 * is given up for it.
 */
final class PictureSlowdown {

	public const OPTION = Schema::PICTURES_SLOWED_UNTIL_OPTION;

	/**
	 * The job that sends the runners again once a wait ends.
	 */
	public const RESUME_ACTION = 'pixonaut_wc_catalogue_pictures_resume';

	/**
	 * When drawings may ask Pixonaut again, as Unix time; null when they may now.
	 */
	public static function until(): ?int {
		return SlowedUntil::of( self::OPTION );
	}

	/**
	 * Holds every drawing back after Pixonaut refused one for too many
	 * requests, for as long as it asked, or `ProductPictures::SLOWED_DOWN_SECONDS`
	 * when it did not say. A longer wait already noted stands.
	 *
	 * @param int|null $retry_after Seconds Pixonaut asked the store to wait; null when it did not say.
	 * @return int When drawings may ask again, as Unix time.
	 */
	public static function note( ?int $retry_after ): int {
		SlowedUntil::note( self::OPTION, time() + max( 1, $retry_after ?? ProductPictures::SLOWED_DOWN_SECONDS ) );
		$until = self::until() ?? time();
		self::postpone( $until );
		self::resume_at( $until );
		return $until;
	}

	/**
	 * Sends the runners again once the wait is over; while a wait noted
	 * since this job was queued still holds, queues it again for that
	 * wait's end. Two refusals noted at once can leave this job at the
	 * earlier one's time.
	 *
	 * @param \Closure $start `fn(): void` sends the runners.
	 */
	public static function resumed( \Closure $start ): void {
		$until = self::until();
		if ( null !== $until ) {
			self::resume_at( $until );
			return;
		}
		$start();
	}

	/**
	 * Moves the drawings waiting to start before a time to that time.
	 *
	 * @param int $until The time, as Unix time.
	 */
	private static function postpone( int $until ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Action Scheduler has no call moving a job's time; one update of its own table, only jobs no runner has claimed.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			// Jobs kept as posts, by an Action Scheduler older than its own tables: each waits when it starts.
			return;
		}
		$gmt   = gmdate( 'Y-m-d H:i:s', $until );
		$local = ( new DateTimeImmutable( '@' . $until ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET scheduled_date_gmt = %s, scheduled_date_local = %s WHERE hook = %s AND status = %s AND claim_id = 0 AND scheduled_date_gmt < %s",
				$gmt,
				$local,
				ProductPictures::ACTION,
				ActionScheduler_Store::STATUS_PENDING,
				$gmt
			)
		);
		// phpcs:enable
	}

	/**
	 * Queues the job that sends the runners again at a time, in place of
	 * an earlier one.
	 *
	 * @param int $until The time, as Unix time.
	 */
	private static function resume_at( int $until ): void {
		$next = as_next_scheduled_action( self::RESUME_ACTION, array(), ProductPictures::GROUP );
		if ( is_int( $next ) && $next >= $until ) {
			return;
		}
		as_unschedule_all_actions( self::RESUME_ACTION, array(), ProductPictures::GROUP );
		as_schedule_single_action( $until, self::RESUME_ACTION, array(), ProductPictures::GROUP, false, ProductPictures::PRIORITY );
	}
}
