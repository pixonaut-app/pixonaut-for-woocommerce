<?php
// wp eval-file --user=admin: Analytics reports, packing slip, order export for the spike orders.
foreach ( array( 14, 18, 19 ) as $id ) {
	\Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler::import( $id );
}
foreach ( array( '/wc-analytics/reports/orders' => array( 'extended_info' => 1 ), '/wc-analytics/reports/products' => array( 'extended_info' => 1 ), '/wc-analytics/reports/variations' => array( 'extended_info' => 1 ) ) as $route => $params ) {
	$r = new WP_REST_Request( 'GET', $route );
	$r->set_query_params( $params + array( 'after' => '2026-01-01T00:00:00', 'before' => '2027-12-31T00:00:00' ) );
	$data = rest_do_request( $r )->get_data();
	echo "== $route\n";
	foreach ( (array) $data as $row ) {
		$row = (array) $row;
		if ( isset( $row['extended_info']['products'] ) ) {
			echo '  order ', $row['order_id'], ': ', wp_json_encode( $row['extended_info']['products'], JSON_UNESCAPED_UNICODE ), "\n";
		} else {
			echo '  ', $row['product_id'] ?? '', ' ', $row['variation_id'] ?? '', ' ', $row['extended_info']['name'] ?? '', ' items_sold=', $row['items_sold'] ?? '', "\n";
		}
	}
}
echo "== packing slip (order 18)\n";
$doc  = wcpdf_get_document( 'packing-slip', wc_get_order( 18 ), true );
$html = $doc->get_html();
$text = html_entity_decode( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<style.*?</style>#s', '', $html ) ) ) );
$pos  = strpos( $text, 'Product' );
echo '  ', substr( $text, false === $pos ? 0 : $pos, 400 ), "\n";
echo "== invoice (order 18)\n";
$doc  = wcpdf_get_document( 'invoice', wc_get_order( 18 ), true );
$text = html_entity_decode( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<style.*?</style>#s', '', $doc->get_html() ) ) ) );
$pos  = strpos( $text, 'Product' );
echo '  ', substr( $text, false === $pos ? 0 : $pos, 400 ), "\n";
