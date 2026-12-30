<?php
// wp eval-file --user=admin: what the WooCommerce REST API (v3) gives integrations for a spike order line.
$r = new WP_REST_Request( 'GET', '/wc/v3/orders/18' );
foreach ( rest_do_request( $r )->get_data()['line_items'] as $li ) {
	echo wp_json_encode( array( 'name' => $li['name'], 'variation_id' => $li['variation_id'], 'meta_data' => $li['meta_data'] ), JSON_UNESCAPED_UNICODE ), "\n";
}
echo "== packing slip with the Tema row turned on for documents\n";
add_action( 'wpo_wcpdf_before_html', static function () { add_filter( 'spike_show_tema', '__return_true' ); } );
add_action( 'wpo_wcpdf_after_html', static function () { remove_filter( 'spike_show_tema', '__return_true' ); } );
$doc  = wcpdf_get_document( 'packing-slip', wc_get_order( 18 ), true );
$text = html_entity_decode( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<style.*?</style>#s', '', $doc->get_html() ) ) ) );
$pos  = strpos( $text, 'Product' );
echo '  ', substr( $text, false === $pos ? 0 : $pos, 300 ), "\n";
