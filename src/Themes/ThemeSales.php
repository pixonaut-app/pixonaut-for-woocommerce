<?php
/**
 * What the shop sold in each theme.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WP_Term;

/**
 * WooCommerce's own reports see a line by its product or variation, never
 * the theme it was bought in, which is no attribute of either. Each order
 * item keeps the theme it was sold in (`PageCheck::SOLD_THEME_META`), and
 * this adds them up over a period: per theme, the orders it was in, the
 * items sold and the net sales (line totals after discounts, without tax
 * or shipping), less what was refunded of those lines in the period.
 *
 * Only paid orders count (`wc_get_is_paid_statuses()`), and orders
 * refunded since, by when they were made; a refund by when it was made. A
 * fully refunded order so counts as a sale in its own period and as a
 * refund in the refund's.
 */
final class ThemeSales {

	/**
	 * What WooCommerce puts before an order status where it stores it.
	 */
	private const STATUS_PREFIX = 'wc-';

	/**
	 * Order item meta holding, on a refund's line, the line it refunds.
	 */
	private const REFUNDED_ITEM_META = '_refunded_item_id';

	/**
	 * The status of an order refunded in full: it was paid, so still counts.
	 */
	private const REFUNDED_STATUS = 'refunded';

	/**
	 * Each theme's sales over a period, the best selling first.
	 *
	 * @param int $from The period's start, a Unix time.
	 * @param int $to   Its end, a Unix time, not included.
	 * @return list<array{key: string, name: string, orders: int, items: int, sales: float}>|null Null when the database refused the read.
	 */
	public static function between( int $from, int $to ): ?array {
		$statuses = array_values( array_unique( array_map( static fn ( string $status ): string => self::STATUS_PREFIX . $status, array( ...wc_get_is_paid_statuses(), self::REFUNDED_STATUS ) ) ) );
		$sold     = self::sold( $statuses, $from, $to );
		$refunded = null === $sold ? null : self::refunded( $statuses, $from, $to );
		if ( null === $sold || null === $refunded ) {
			return null;
		}
		$themes = array();
		foreach ( $sold as $row ) {
			$themes[ $row['key'] ] = $row;
		}
		foreach ( $refunded as $row ) {
			$themes[ $row['key'] ] ??= array(
				'key'    => $row['key'],
				'name'   => $row['name'],
				'orders' => 0,
				'items'  => 0,
				'sales'  => 0.0,
			);
			// A refund's line holds what it takes back as negative amounts.
			$themes[ $row['key'] ]['items'] += $row['items'];
			$themes[ $row['key'] ]['sales'] += $row['sales'];
		}
		foreach ( $themes as $key => $theme ) {
			$term                    = get_term_by( 'slug', (string) $key, ThemeAttribute::TAXONOMY );
			$themes[ $key ]['name']  = $term instanceof WP_Term ? $term->name : ( '' !== $theme['name'] ? $theme['name'] : (string) $key );
			$themes[ $key ]['sales'] = round( $theme['sales'], wc_get_price_decimals() );
		}
		$themes = array_values( $themes );
		usort( $themes, static fn ( array $a, array $b ): int => array( $b['sales'], $b['items'], $a['name'] ) <=> array( $a['sales'], $a['items'], $b['name'] ) );
		return $themes;
	}

	/**
	 * The lines of paid orders made in the period, by the theme they were sold in.
	 *
	 * @param string[] $statuses The paid statuses and refunded, as stored.
	 * @phpstan-param list<string> $statuses
	 * @param int      $from     The period's start.
	 * @param int      $to       Its end, not included.
	 * @return list<array{key: string, name: string, orders: int, items: int, sales: float}>|null
	 */
	private static function sold( array $statuses, int $from, int $to ): ?array {
		global $wpdb;
		$orders = self::orders( 'shop_order', $statuses );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table names and a placeholder per status; a report the store manager asks for.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT theme.meta_value AS theme_key, MAX( name.meta_value ) AS theme_name, COUNT( DISTINCT item.order_id ) AS orders, SUM( qty.meta_value ) AS items, SUM( total.meta_value ) AS sales
				FROM {$wpdb->prefix}woocommerce_order_items item
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta theme ON theme.order_item_id = item.order_item_id AND theme.meta_key = %s
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta name ON name.order_item_id = item.order_item_id AND name.meta_key = %s
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta qty ON qty.order_item_id = item.order_item_id AND qty.meta_key = '_qty'
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta total ON total.order_item_id = item.order_item_id AND total.meta_key = '_line_total'
				INNER JOIN ( {$orders} ) paid ON paid.id = item.order_id
				WHERE item.order_item_type = 'line_item' AND theme.meta_value <> ''
				GROUP BY theme.meta_value",
				PageCheck::SOLD_THEME_META,
				PageCheck::SOLD_THEME_NAME_META,
				...array_merge( $statuses, array( gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ) )
			)
		);
		// phpcs:enable
		return self::rows( $found );
	}

	/**
	 * The lines of refunds made in the period of paid orders, by the theme
	 * the line they refund was sold in.
	 *
	 * @param string[] $statuses The paid statuses and refunded, as stored.
	 * @phpstan-param list<string> $statuses
	 * @param int      $from     The period's start.
	 * @param int      $to       Its end, not included.
	 * @return list<array{key: string, name: string, orders: int, items: int, sales: float}>|null
	 */
	private static function refunded( array $statuses, int $from, int $to ): ?array {
		global $wpdb;
		$refunds = self::orders( 'shop_order_refund', $statuses );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT theme.meta_value AS theme_key, MAX( name.meta_value ) AS theme_name, 0 AS orders, SUM( qty.meta_value ) AS items, SUM( total.meta_value ) AS sales
				FROM {$wpdb->prefix}woocommerce_order_items item
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta refunded ON refunded.order_item_id = item.order_item_id AND refunded.meta_key = %s
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta theme ON theme.order_item_id = refunded.meta_value AND theme.meta_key = %s
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta name ON name.order_item_id = refunded.meta_value AND name.meta_key = %s
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta qty ON qty.order_item_id = item.order_item_id AND qty.meta_key = '_qty'
				LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta total ON total.order_item_id = item.order_item_id AND total.meta_key = '_line_total'
				INNER JOIN ( {$refunds} ) paid ON paid.id = item.order_id
				WHERE item.order_item_type = 'line_item' AND theme.meta_value <> ''
				GROUP BY theme.meta_value",
				self::REFUNDED_ITEM_META,
				PageCheck::SOLD_THEME_META,
				PageCheck::SOLD_THEME_NAME_META,
				...array_merge( $statuses, array( gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ) )
			)
		);
		// phpcs:enable
		return self::rows( $found );
	}

	/**
	 * A query of the ids of orders of a type made in a period: a refund
	 * by its parent order's status, an order by its own. Its placeholders
	 * are each status, then the period's start and end, in GMT.
	 *
	 * @param string   $type     `shop_order` or `shop_order_refund`.
	 * @param string[] $statuses The paid statuses and refunded, as stored.
	 * @phpstan-param list<string> $statuses
	 */
	private static function orders( string $type, array $statuses ): string {
		global $wpdb;
		$in      = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$refunds = 'shop_order_refund' === $type;
		if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$table = "{$wpdb->prefix}wc_orders";
			return $refunds
				? "SELECT refund.id FROM {$table} refund INNER JOIN {$table} parent ON parent.id = refund.parent_order_id WHERE refund.type = 'shop_order_refund' AND parent.status IN ({$in}) AND refund.date_created_gmt >= %s AND refund.date_created_gmt < %s"
				: "SELECT id FROM {$table} WHERE type = 'shop_order' AND status IN ({$in}) AND date_created_gmt >= %s AND date_created_gmt < %s";
		}
		return $refunds
			? "SELECT refund.ID AS id FROM {$wpdb->posts} refund INNER JOIN {$wpdb->posts} parent ON parent.ID = refund.post_parent WHERE refund.post_type = 'shop_order_refund' AND parent.post_status IN ({$in}) AND refund.post_date_gmt >= %s AND refund.post_date_gmt < %s"
			: "SELECT ID AS id FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status IN ({$in}) AND post_date_gmt >= %s AND post_date_gmt < %s";
	}

	/**
	 * A query's rows; null when the database refused it.
	 *
	 * @param mixed $found What the query found.
	 * @return list<array{key: string, name: string, orders: int, items: int, sales: float}>|null
	 */
	private static function rows( mixed $found ): ?array {
		global $wpdb;
		if ( ! is_array( $found ) || '' !== $wpdb->last_error ) {
			return null;
		}
		$rows = array();
		foreach ( $found as $row ) {
			$rows[] = array(
				'key'    => (string) ( $row->theme_key ?? '' ),
				'name'   => (string) ( $row->theme_name ?? '' ),
				'orders' => (int) ( $row->orders ?? 0 ),
				'items'  => (int) ( $row->items ?? 0 ),
				'sales'  => (float) ( $row->sales ?? 0 ),
			);
		}
		return $rows;
	}
}
