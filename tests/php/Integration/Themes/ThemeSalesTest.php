<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Themes;

use Pixonaut\WooCommerce\Admin\ThemeSalesPage;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Templates;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use Pixonaut\WooCommerce\Themes\ThemeSales;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * "Sold by theme" adds up the order items of paid orders by the theme
 * each was sold in, over a period, less what was refunded of them.
 */
final class ThemeSalesTest extends WP_UnitTestCase {

	private const DAY = 86400;

	private WC_Product_Simple $product;

	private int $now;

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		$this->product = new WC_Product_Simple();
		$this->product->set_name( 'Personlig födelsetavla' );
		$this->product->set_regular_price( '100' );
		$this->product->save();
		$this->now = time();
	}

	public function test_paid_orders_are_added_up_by_theme_in_the_period_less_refunds(): void {
		$first = $this->order( array( array( 'hav', 'Havet', 2 ), array( 'arktis', 'Arktis', 1 ) ), 'processing', $this->now - self::DAY );
		$this->order( array( array( 'hav', 'Havet', 1 ) ), 'completed', $this->now - 2 * self::DAY );
		$this->order( array( array( 'hav', 'Havet', 5 ) ), 'pending', $this->now - self::DAY );
		$this->order( array( array( 'hav', 'Havet', 7 ) ), 'completed', $this->now - 40 * self::DAY );
		$this->order( array( array( '', '', 3 ) ), 'completed', $this->now - self::DAY );
		$arktis = null;
		foreach ( $first->get_items() as $item ) {
			$arktis = 'arktis' === $item->get_meta( PageCheck::SOLD_THEME_META ) ? $item : $arktis;
		}
		$this->assertInstanceOf( WC_Order_Item_Product::class, $arktis );
		wc_create_refund(
			array(
				'order_id'   => $first->get_id(),
				'amount'     => '100',
				'line_items' => array(
					$arktis->get_id() => array(
						'qty'          => 1,
						'refund_total' => 100,
					),
				),
			)
		);

		$sales = ThemeSales::between( $this->now - 30 * self::DAY, $this->now + self::DAY );

		$this->assertSame(
			array(
				array(
					'key'    => 'hav',
					'name'   => 'Havet',
					'orders' => 2,
					'items'  => 3,
					'sales'  => 300.0,
				),
				array(
					'key'    => 'arktis',
					'name'   => 'Arktis',
					'orders' => 1,
					'items'  => 0,
					'sales'  => 0.0,
				),
			),
			$sales,
			'an unpaid order, an order before the period and a line of no theme count nothing; a refund takes its line back'
		);
	}

	public function test_a_fully_refunded_order_counts_as_sold_then_refunded(): void {
		$order = $this->order( array( array( 'hav', 'Havet', 2 ) ), 'completed', $this->now - 10 * self::DAY );
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$this->assertInstanceOf( WC_Order_Item_Product::class, $item );
			$lines[ $item->get_id() ] = array(
				'qty'          => $item->get_quantity(),
				'refund_total' => $item->get_total(),
			);
		}
		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => $order->get_total(),
				'line_items' => $lines,
			)
		);
		$refunded = wc_get_order( $order->get_id() );
		$this->assertInstanceOf( WC_Order::class, $refunded );
		$this->assertSame( 'refunded', $refunded->get_status(), 'a refund of every line refunds the order' );

		$this->assertSame(
			array(
				array(
					'key'    => 'hav',
					'name'   => 'Havet',
					'orders' => 1,
					'items'  => 2,
					'sales'  => 200.0,
				),
			),
			ThemeSales::between( $this->now - 20 * self::DAY, $this->now - 5 * self::DAY ),
			'the sale stays in its own period'
		);
		$this->assertSame(
			array(
				array(
					'key'    => 'hav',
					'name'   => 'Havet',
					'orders' => 0,
					'items'  => -2,
					'sales'  => -200.0,
				),
			),
			ThemeSales::between( $this->now - self::DAY, $this->now + self::DAY ),
			'the refund takes it back in the refund\'s period'
		);
	}

	public function test_a_theme_is_named_as_its_value_is_now(): void {
		ThemeAttribute::ensure();
		$term = ThemeAttribute::term( 'hav', 'Havet' );
		$this->assertNotNull( $term );
		wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'name' => 'Havsblå' ) );
		$this->order( array( array( 'hav', 'Havet', 1 ), array( 'natt', 'Natten', 1 ) ), 'completed', $this->now );

		$sales = ThemeSales::between( $this->now - self::DAY, $this->now + self::DAY );

		$this->assertSame( array( 'Havsblå', 'Natten' ), array_column( (array) $sales, 'name' ), 'a theme no longer in the shop by the name it was sold as' );
	}

	public function test_the_screen_shows_the_figures_of_the_period_asked_for(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->order( array( array( 'hav', 'Havet', 2 ) ), 'completed', $this->now );
		$_GET[ ThemeSalesPage::FROM_ARG ] = wp_date( 'Y-m-d', $this->now - self::DAY );
		$_GET[ ThemeSalesPage::TO_ARG ]   = wp_date( 'Y-m-d', $this->now + self::DAY );

		ob_start();
		( new ThemeSalesPage( Templates::for_plugin( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' ) ) )->render();
		$html = (string) ob_get_clean();
		unset( $_GET[ ThemeSalesPage::FROM_ARG ], $_GET[ ThemeSalesPage::TO_ARG ] );

		$this->assertStringContainsString( '<td>Havet</td>', $html );
		$this->assertStringContainsString( wc_price( 200 ), $html );

		$_GET[ ThemeSalesPage::FROM_ARG ] = 'yesterday';
		$_GET[ ThemeSalesPage::TO_ARG ]   = '2026-02-30';
		$period                           = ThemeSalesPage::period();
		unset( $_GET[ ThemeSalesPage::FROM_ARG ], $_GET[ ThemeSalesPage::TO_ARG ] );
		$this->assertSame( (string) wp_date( 'Y-m-d' ), $period[1], 'a day that is no date is today' );
		$this->assertSame( ThemeSalesPage::DEFAULT_DAYS - 1, (int) ( ( strtotime( $period[1] ) - strtotime( $period[0] ) ) / self::DAY ) );
	}

	/**
	 * An order of lines of the product, each sold in a theme at 100.
	 *
	 * @param list<array{0: string, 1: string, 2: int}> $lines  Theme key (empty for none), its name and the quantity of each line.
	 * @param string                                    $status The order's status.
	 * @param int                                       $made   When it was made.
	 */
	private function order( array $lines, string $status, int $made ): WC_Order {
		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );
		foreach ( $lines as $line ) {
			$item = new WC_Order_Item_Product();
			$item->set_product( $this->product );
			$item->set_quantity( $line[2] );
			$item->set_subtotal( (string) ( 100 * $line[2] ) );
			$item->set_total( (string) ( 100 * $line[2] ) );
			if ( '' !== $line[0] ) {
				$item->add_meta_data( PageCheck::SOLD_THEME_META, $line[0], true );
				$item->add_meta_data( PageCheck::SOLD_THEME_NAME_META, $line[1], true );
			}
			$order->add_item( $item );
		}
		$order->set_date_created( $made );
		$order->calculate_totals( false );
		$order->set_status( $status );
		$order->save();
		return $order;
	}
}
