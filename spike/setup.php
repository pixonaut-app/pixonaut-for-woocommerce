<?php
// wp eval-file: one variable product with two sizes and two pages (themes).
$attr = new WC_Product_Attribute();
$attr->set_name( 'Storlek' );
$attr->set_options( array( '30x40', '50x70' ) );
$attr->set_visible( true );
$attr->set_variation( true );
$p = new WC_Product_Variable();
$p->set_name( 'Personlig födelsetavla' );
$p->set_status( 'publish' );
$p->set_sku( 'spike-tavla' );
$p->set_attributes( array( $attr ) );
$id = $p->save();
foreach ( array( '30x40' => '299', '50x70' => '449' ) as $size => $price ) {
	$v = new WC_Product_Variation();
	$v->set_parent_id( $id );
	$v->set_attributes( array( 'storlek' => $size ) );
	$v->set_regular_price( $price );
	$v->set_sku( 'spike-tavla-' . $size );
	$v->save();
}
WC_Product_Variable::sync( $id );
update_post_meta( $id, '_spike_pages', wp_json_encode( array( 'hav' => 'Havet', 'arktis' => 'Arktis' ) ) );
update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Check payments' ) );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash on delivery' ) );
echo $id, "\n";
foreach ( wc_get_product( $id )->get_children() as $c ) { echo $c, ' ', wc_get_product( $c )->get_attribute( 'storlek' ), "\n"; }
