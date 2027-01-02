<?php
/**
 * Pixonaut → Sold by theme: what the shop sold in each theme over a
 * period, and the addresses of the shopping feeds of the products' pages.
 *
 * Override by copying to yourtheme/woocommerce/pixonaut/admin/theme-sales.php.
 * The form's field names are what the plugin reads; keep them.
 *
 * @package Pixonaut\WooCommerce
 * @version 1.53.0
 *
 * @var string                                                                  $page     The screen's page argument.
 * @var string                                                                  $from     The period's first day, `Y-m-d`.
 * @var string                                                                  $to       Its last day, `Y-m-d`.
 * @var string                                                                  $from_arg The field naming the first day.
 * @var string                                                                  $to_arg   The field naming the last day.
 * @var list<array{name: string, orders: int, items: int, sales: string}>|null  $themes   Each theme's figures, the best selling first, sales as a price's HTML; null when they could not be read.
 * @var string                                                                  $total    The period's net sales in every theme, as a price's HTML.
 * @var int                                                                     $items    The items sold in every theme.
 * @var list<array{language: string, url: string, items: int, built: string}>   $feeds    The feeds built: their language's tag (empty for the shop's own), address, item count and when they were built.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap pixonaut-theme-sales">
	<h1><?php /* translators: Title of the admin screen listing what the shop sold in each theme, such as Havet. */ esc_html_e( 'Sold by theme', 'pixonaut-for-woocommerce' ); ?></h1>
	<p><?php /* translators: Introduction of the admin screen listing what the shop sold in each theme, such as Havet. */ esc_html_e( 'What paid orders sold in each theme, by the theme each item was bought in. Net sales are the items’ totals after discounts, without tax and shipping, less refunds.', 'pixonaut-for-woocommerce' ); ?></p>
	<form method="get" class="pixonaut-theme-sales__period">
		<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>" />
		<label for="pixonaut-theme-sales-from"><?php esc_html_x( 'From', 'first day of a report period', 'pixonaut-for-woocommerce' ); ?></label>
		<input type="date" id="pixonaut-theme-sales-from" name="<?php echo esc_attr( $from_arg ); ?>" value="<?php echo esc_attr( $from ); ?>" />
		<label for="pixonaut-theme-sales-to"><?php esc_html_x( 'To', 'last day of a report period', 'pixonaut-for-woocommerce' ); ?></label>
		<input type="date" id="pixonaut-theme-sales-to" name="<?php echo esc_attr( $to_arg ); ?>" value="<?php echo esc_attr( $to ); ?>" />
		<?php submit_button( _x( 'Show', 'button showing a report for the period chosen', 'pixonaut-for-woocommerce' ), 'secondary', '', false ); ?>
	</form>
	<?php if ( null === $themes ) : ?>
		<div class="notice notice-error inline"><p><?php /* translators: Error on the report of sales per theme when the database refused to read the orders. */ esc_html_e( 'The sales could not be read. Try again in a moment.', 'pixonaut-for-woocommerce' ); ?></p></div>
	<?php elseif ( array() === $themes ) : ?>
		<p><?php /* translators: On the report of sales per theme, when no paid order in the period chosen had an item bought in a theme. */ esc_html_e( 'Nothing was sold in a theme in this period.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php else : ?>
		<table class="widefat striped pixonaut-theme-sales__table">
			<thead>
				<tr>
					<th scope="col"><?php /* translators: Column heading in the report of sales per theme: the theme, such as Havet. */ esc_html_e( 'Theme', 'pixonaut-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php esc_html_x( 'Orders', 'report column: how many orders had an item in the theme', 'pixonaut-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php /* translators: Column heading in the report of sales per theme: how many items were sold in the theme. */ esc_html_e( 'Items sold', 'pixonaut-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php /* translators: Column heading in the report of sales per theme: what the items sold in the theme made, after discounts, without tax and shipping, less refunds. */ esc_html_e( 'Net sales', 'pixonaut-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $themes as $pixonaut_theme ) : ?>
					<tr>
						<td><?php echo esc_html( $pixonaut_theme['name'] ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $pixonaut_theme['orders'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $pixonaut_theme['items'] ) ); ?></td>
						<td class="num"><?php echo $pixonaut_theme['sales']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wc_price(). ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<tr>
					<th scope="row"><?php esc_html_x( 'Total', 'report row: every theme together', 'pixonaut-for-woocommerce' ); ?></th>
					<td class="num"></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $items ) ); ?></td>
					<td class="num"><?php echo $total; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wc_price(). ?></td>
				</tr>
			</tfoot>
		</table>
	<?php endif; ?>
	<h2><?php /* translators: Heading on the report of sales per theme, above the addresses of the shop's product feeds for Google Merchant Center. */ esc_html_e( 'Shopping feed', 'pixonaut-for-woocommerce' ); ?></h2>
	<p><?php /* translators: On the report of sales per theme, under the heading of the shop's product feeds for Google Merchant Center. */ esc_html_e( 'Every page of a product with themes, one item per variation in the page’s theme, for Google Merchant Center. Add the address there as a scheduled fetch. The feed is built again after every change, and once a day.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php if ( array() === $feeds ) : ?>
		<p><?php /* translators: On the report of sales per theme, in place of the addresses of the shop's product feeds before the first is built. */ esc_html_e( 'No feed is built yet. It is built in the background once a product has pages.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php else : ?>
		<ul class="pixonaut-theme-sales__feeds">
			<?php foreach ( $feeds as $pixonaut_feed ) : ?>
				<li>
					<?php if ( '' !== $pixonaut_feed['language'] ) : ?>
						<strong><?php echo esc_html( $pixonaut_feed['language'] ); ?></strong>
					<?php endif; ?>
					<code><?php echo esc_html( $pixonaut_feed['url'] ); ?></code>
					<?php
					/* translators: 1: how many items a product feed lists, 2: when it was built, a date and time. */
					echo esc_html( sprintf( _n( '%1$d item, built %2$s', '%1$d items, built %2$s', $pixonaut_feed['items'], 'pixonaut-for-woocommerce' ), $pixonaut_feed['items'], $pixonaut_feed['built'] ) );
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
