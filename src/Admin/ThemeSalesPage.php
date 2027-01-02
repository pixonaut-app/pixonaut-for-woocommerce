<?php
/**
 * Pixonaut → Sold by theme: the shop's sales per theme, and its shopping feeds.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use DateTimeImmutable;
use Exception;
use Pixonaut\WooCommerce\Pages\PageFeeds;
use Pixonaut\WooCommerce\Pages\PageLanguages;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Settings\SettingsPage;
use Pixonaut\WooCommerce\Templates;
use Pixonaut\WooCommerce\Themes\ThemeSales;

/**
 * A screen under the plugin's menu listing, for a period the store
 * manager picks (the last thirty days at first), each theme's orders,
 * items sold and net sales (`ThemeSales`), with the addresses of the
 * shopping feeds of the products' pages (`PageFeeds`) to register in
 * Google Merchant Center. Opening it queues a feed's first build.
 */
final class ThemeSalesPage {

	public const PAGE = 'pixonaut-theme-sales';

	/**
	 * Who may open it: whoever sees WooCommerce's reports.
	 */
	public const CAPABILITY = 'view_woocommerce_reports';

	/**
	 * The query arguments naming the period's first and last day, `Y-m-d`.
	 */
	public const FROM_ARG = 'from';

	public const TO_ARG = 'to';

	/**
	 * How many days the period has at first, today included.
	 */
	public const DEFAULT_DAYS = 30;

	private const DATE_FORMAT = 'Y-m-d';

	/**
	 * After `SettingsPage::add_menu()` adds the plugin's menu.
	 */
	private const MENU_PRIORITY = 20;

	/**
	 * @param Templates $templates Renders the screen.
	 */
	public function __construct( private readonly Templates $templates ) {
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), self::MENU_PRIORITY );
	}

	public function add_menu(): void {
		add_submenu_page(
			SettingsPage::PAGE,
			/* translators: Title of the admin screen listing what the shop sold in each theme, such as Havet. */
			__( 'Sold by theme', 'pixonaut-for-woocommerce' ),
			/* translators: Item in the admin menu under Pixonaut, opening the report of what the shop sold in each theme. */
			__( 'Sold by theme', 'pixonaut-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		list( $from, $to ) = self::period();
		$zone              = wp_timezone();
		$start             = new DateTimeImmutable( $from . ' 00:00:00', $zone );
		$end               = ( new DateTimeImmutable( $to . ' 00:00:00', $zone ) )->modify( '+1 day' );
		$themes            = ThemeSales::between( $start->getTimestamp(), $end->getTimestamp() );
		$feeds             = PageFeeds::built();
		if ( array() === $feeds && array() !== PageTable::products_with_pages() ) {
			PageFeeds::queue( 0 );
		}
		$listed = array();
		foreach ( $feeds as $lang => $feed ) {
			$listed[] = array(
				'language' => PageTable::SITE_LANG === $lang ? '' : PageLanguages::tag( $lang ),
				'url'      => $feed['url'],
				'items'    => $feed['items'],
				'built'    => (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $feed['built'] ),
			);
		}
		$this->templates->render(
			'admin/theme-sales.php',
			array(
				'page'     => self::PAGE,
				'from'     => $from,
				'to'       => $to,
				'from_arg' => self::FROM_ARG,
				'to_arg'   => self::TO_ARG,
				'themes'   => null === $themes ? null : array_map(
					static fn ( array $theme ): array => array(
						'name'   => $theme['name'],
						'orders' => $theme['orders'],
						'items'  => $theme['items'],
						'sales'  => wc_price( $theme['sales'] ),
					),
					$themes
				),
				'total'    => null === $themes ? '' : wc_price( array_sum( array_column( $themes, 'sales' ) ) ),
				'items'    => null === $themes ? 0 : (int) array_sum( array_column( $themes, 'items' ) ),
				'feeds'    => $listed,
			)
		);
	}

	/**
	 * The period asked for, its first and last day, `Y-m-d` in the site's
	 * time zone: the last `DEFAULT_DAYS` days, today included, unless the
	 * screen names others; the two in order.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function period(): array {
		$today = (string) wp_date( self::DATE_FORMAT );
		$to    = self::day( self::TO_ARG ) ?? $today;
		$from  = self::day( self::FROM_ARG ) ?? ( new DateTimeImmutable( $to, wp_timezone() ) )->modify( '-' . ( self::DEFAULT_DAYS - 1 ) . ' days' )->format( self::DATE_FORMAT );
		return $from <= $to ? array( $from, $to ) : array( $to, $from );
	}

	/**
	 * A day the screen's address names; null for none, or one that is no date.
	 *
	 * @param string $arg The query argument.
	 */
	private static function day( string $arg ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a report's period, read only.
		$value = isset( $_GET[ $arg ] ) && is_string( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( $_GET[ $arg ] ) ) : '';
		try {
			$date = '' === $value ? false : DateTimeImmutable::createFromFormat( '!' . self::DATE_FORMAT, $value, wp_timezone() );
		} catch ( Exception ) {
			$date = false;
		}
		return false !== $date && $date->format( self::DATE_FORMAT ) === $value ? $value : null;
	}
}
