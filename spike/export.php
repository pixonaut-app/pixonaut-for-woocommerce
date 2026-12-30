<?php
// wp eval-file --user=admin: Advanced Order Export (lite) CSV with its default "Export now" fields, orders 14 and 18.
$settings             = WC_Order_Export_Manage::get( 'now' );
$settings['format']   = 'CSV';
$settings['statuses'] = array();
$file = WC_Order_Export_Engine::build_file_full( $settings, '', 0, array( 14, 18 ) );
echo file_get_contents( $file );
