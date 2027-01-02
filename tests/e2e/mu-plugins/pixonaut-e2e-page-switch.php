<?php
/**
 * Plugin Name: Pixonaut e2e page switch
 * Description: Lets the e2e suite project a product's pages on demand, and take part in the page switch as a theme would.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'PIXONAUT_WC_E2E' ) || ! PIXONAUT_WC_E2E ) {
	return;
}

/**
 * Cookie that has the active theme declare the page switch and mark the
 * parts of its product page that differ between pages, for one browser
 * context. Without it, no theme declares it.
 */
const PIXONAUT_E2E_PAGE_PARTS_COOKIE = 'pixonaut_e2e_page_parts';

/**
 * Whether the request's browser context asked for the page switch.
 */
function pixonaut_e2e_page_parts(): bool {
	return isset( $_COOKIE[ PIXONAUT_E2E_PAGE_PARTS_COOKIE ] ) && '1' === $_COOKIE[ PIXONAUT_E2E_PAGE_PARTS_COOKIE ];
}

add_action(
	'after_setup_theme',
	static function () {
		if ( ! pixonaut_e2e_page_parts() ) {
			return;
		}
		add_theme_support( \Pixonaut\WooCommerce\Pages\PageSwitch::THEME_SUPPORT, array( 'version' => \Pixonaut\WooCommerce\Pages\PageSwitch::VERSION ) );
		// The classic product summary's heading and short description, each in a part.
		add_action(
			'woocommerce_single_product_summary',
			static function () {
				remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', 5 );
				remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
			},
			0
		);
		add_action(
			'woocommerce_single_product_summary',
			static function () {
				echo '<div data-pixonaut-page-part="title">';
				woocommerce_template_single_title();
				echo '</div>';
			},
			5
		);
		add_action(
			'woocommerce_single_product_summary',
			static function () {
				echo '<div data-pixonaut-page-part="summary">';
				woocommerce_template_single_excerpt();
				echo '</div>';
			},
			20
		);
	}
);

add_action(
	'rest_api_init',
	static function () {
		// Works out a product's themes and pages now, as the projection job
		// would, with the layouts `excludedLayouts` names not sold: the page
		// addresses, by page key.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/products/(?P<id>\d+)/pages',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					$product = wc_get_product( (int) $request['id'] );
					if ( ! $product instanceof WC_Product ) {
						return new WP_REST_Response( array( 'error' => 'no such product' ), 404 );
					}
					$excluded = $request->get_param( 'excludedLayouts' );
					if ( is_array( $excluded ) ) {
						$record = \Pixonaut\WooCommerce\Themes\ProductThemes::of( $product );
						$record->with_exclusions( $record->excluded_themes, array_values( array_filter( $excluded, 'is_string' ) ) )->save_to( $product );
					}
					\Pixonaut\WooCommerce\Plugin::instance()->theme_projection()->project( $product );
					$pages = array();
					foreach ( \Pixonaut\WooCommerce\Pages\PageTable::pages_of( $product->get_id() ) as $row ) {
						if ( null !== $row->page_key ) {
							$pages[ $row->page_key ] = \Pixonaut\WooCommerce\Pages\PageUrls::of_row( $row );
						}
					}
					return new WP_REST_Response( array( 'pages' => (object) $pages ), 200 );
				},
			)
		);
		// The page and layout each line of the browser's cart was bought in.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/cart/pages',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					wc_load_cart();
					$lines = array();
					foreach ( WC()->cart->get_cart() as $line ) {
						$lines[] = array(
							'page'   => $line[ \Pixonaut\WooCommerce\Themes\PageCheck::CART_KEY ] ?? null,
							'layout' => $line[ \Pixonaut\WooCommerce\Themes\PageCheck::CART_LAYOUT_KEY ] ?? null,
						);
					}
					return new WP_REST_Response( $lines, 200 );
				},
			)
		);
	}
);
