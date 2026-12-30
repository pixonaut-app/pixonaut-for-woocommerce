<?php
/**
 * Plugin Name: Spike: page as line data
 * Description: Throwaway. Carries a product page (theme key) as cart and order line data, to see which WooCommerce surfaces keep it.
 *
 * A page is (product, theme key). The page is chosen with `pixonaut_page=<theme key>`
 * on the product URL, on the classic add-to-cart form, or in a Store API add-item
 * request. Products with pages are those with the `_spike_pages` meta: a JSON object
 * of theme key => theme name.
 */

declare(strict_types=1);

const SPIKE_PAGE_PARAM = 'pixonaut_page';
const SPIKE_LINE_KEY   = 'pixonaut_page';
/** Hidden order item meta, as sold. */
const SPIKE_META_PAGE_KEY   = '_pixonaut_page_key';
const SPIKE_META_THEME_KEY  = '_pixonaut_theme_key';
const SPIKE_META_THEME_NAME = '_pixonaut_theme_name';
const SPIKE_META_BASE_NAME  = '_pixonaut_base_name';

/**
 * The pages a product (or a variation's parent) has: theme key => theme name.
 *
 * @return array<string, string>
 */
function spike_pages( int $product_id ): array {
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return array();
	}
	$parent = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$pages  = json_decode( (string) get_post_meta( $parent, '_spike_pages', true ), true );
	return is_array( $pages ) ? $pages : array();
}

/**
 * The line data for a requested page, or null.
 *
 * @return array{key: string, theme: string, theme_name: string}|null
 */
function spike_line_page( int $product_id, mixed $requested ): ?array {
	$pages = spike_pages( $product_id );
	if ( ! is_string( $requested ) || ! isset( $pages[ $requested ] ) ) {
		return null;
	}
	return array(
		'key'        => 'theme:' . $requested,
		'theme'      => $requested,
		'theme_name' => $pages[ $requested ],
	);
}

function spike_page_name( array $page, string $base ): string {
	return $page['theme_name'] . ' – ' . $base;
}

/** The base product name of a line's product (the parent's name for a variation). */
function spike_base_name( WC_Product $product ): string {
	$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
	return $parent ? $parent->get_name() : $product->get_name();
}

function spike_page_url( int $product_id, array $page ): string {
	$product = wc_get_product( $product_id );
	$parent  = $product && $product->get_parent_id() ? $product->get_parent_id() : $product_id;
	return add_query_arg( SPIKE_PAGE_PARAM, $page['theme'], get_permalink( $parent ) );
}

// --- Into the cart ---------------------------------------------------------

// Classic form (and any add-to-cart that runs WC_Cart::add_to_cart with the request in $_REQUEST).
add_filter(
	'woocommerce_add_cart_item_data',
	static function ( $data, $product_id, $variation_id ) {
		if ( isset( $data[ SPIKE_LINE_KEY ] ) ) {
			return $data;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = spike_line_page( (int) $product_id, isset( $_REQUEST[ SPIKE_PAGE_PARAM ] ) ? sanitize_key( wp_unslash( $_REQUEST[ SPIKE_PAGE_PARAM ] ) ) : null );
		if ( null !== $page ) {
			$data[ SPIKE_LINE_KEY ] = $page;
		}
		return $data;
	},
	10,
	3
);

// Store API add-item: the JSON body is not in $_REQUEST.
add_filter(
	'woocommerce_store_api_add_to_cart_data',
	static function ( $add, $request ) {
		$page = spike_line_page( (int) $add['id'], $request->get_param( SPIKE_PAGE_PARAM ) );
		if ( null !== $page ) {
			$add['cart_item_data'][ SPIKE_LINE_KEY ] = $page;
		}
		return $add;
	},
	10,
	2
);

// A product with pages cannot be bought without one.
add_filter(
	'woocommerce_add_to_cart_validation',
	static function ( $passed, $product_id ) {
		if ( ! $passed || array() === spike_pages( (int) $product_id ) ) {
			return $passed;
		}
		// Order again names the page in its cart item data, not the request.
		if ( did_action( 'woocommerce_order_again_cart_item_data' ) || doing_filter( 'woocommerce_order_again_cart_item_data' ) || isset( $GLOBALS['spike_order_again'] ) ) {
			return $passed;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested = isset( $_REQUEST[ SPIKE_PAGE_PARAM ] ) ? sanitize_key( wp_unslash( $_REQUEST[ SPIKE_PAGE_PARAM ] ) ) : ( $GLOBALS['spike_store_api_page'] ?? null );
		if ( null === spike_line_page( (int) $product_id, $requested ) ) {
			wc_add_notice( 'Spike: choose a page (theme) first.', 'error' );
			return false;
		}
		return $passed;
	},
	10,
	2
);
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( str_contains( $request->get_route(), '/wc/store' ) ) {
			$GLOBALS['spike_store_api_page'] = $request->get_param( SPIKE_PAGE_PARAM );
		}
		return $result;
	},
	10,
	3
);

/**
 * The page each cart line's product object stands for, so `get_title()` (which the
 * Store API prints as the line name) can name the page.
 *
 * @var WeakMap<WC_Product, array>|null
 */
$GLOBALS['spike_titled'] = new WeakMap();

function spike_tag_line( array $item ): array {
	if ( isset( $item[ SPIKE_LINE_KEY ], $item['data'] ) && $item['data'] instanceof WC_Product ) {
		$GLOBALS['spike_titled'][ $item['data'] ] = $item[ SPIKE_LINE_KEY ];
	}
	return $item;
}
add_filter( 'woocommerce_add_cart_item', 'spike_tag_line', 10, 1 );
add_filter(
	'woocommerce_get_cart_item_from_session',
	static function ( $item, $values ) {
		if ( isset( $values[ SPIKE_LINE_KEY ] ) ) {
			$item[ SPIKE_LINE_KEY ] = $values[ SPIKE_LINE_KEY ];
		}
		return spike_tag_line( $item );
	},
	10,
	2
);

add_filter(
	'woocommerce_product_title',
	static function ( $title, $product ) {
		$page = $GLOBALS['spike_titled'][ $product ] ?? null;
		return $page ? spike_page_name( $page, (string) $title ) : $title;
	},
	10,
	2
);

// Classic cart, classic mini-cart, classic checkout review table.
add_filter(
	'woocommerce_cart_item_name',
	static function ( $name, $item ) {
		if ( empty( $item[ SPIKE_LINE_KEY ] ) ) {
			return $name;
		}
		// The variation's own name: WooCommerce puts one or two attribute values in it and then leaves them out of the item data.
		$label = spike_page_name( $item[ SPIKE_LINE_KEY ], $item['data']->get_name() );
		// The classic templates pass a linked name on the cart, a plain one in the mini-cart and review.
		if ( str_contains( (string) $name, '<a ' ) ) {
			return sprintf( '<a href="%s">%s</a>', esc_url( spike_page_url( (int) $item['product_id'], $item[ SPIKE_LINE_KEY ] ) ), esc_html( $label ) );
		}
		return esc_html( $label );
	},
	20,
	2
);
add_filter(
	'woocommerce_cart_item_permalink',
	static function ( $url, $item ) {
		return empty( $item[ SPIKE_LINE_KEY ] ) ? $url : spike_page_url( (int) $item['product_id'], $item[ SPIKE_LINE_KEY ] );
	},
	10,
	2
);

// --- Into the order ----------------------------------------------------------

add_action(
	'woocommerce_checkout_create_order_line_item',
	static function ( $item, $key, $values ) {
		if ( empty( $values[ SPIKE_LINE_KEY ] ) ) {
			return;
		}
		$page = $values[ SPIKE_LINE_KEY ];
		$base = spike_base_name( $values['data'] );
		$item->set_name( spike_page_name( $page, $base ) );
		$item->update_meta_data( SPIKE_META_PAGE_KEY, $page['key'] );
		$item->update_meta_data( SPIKE_META_THEME_KEY, $page['theme'] );
		$item->update_meta_data( SPIKE_META_THEME_NAME, $page['theme_name'] );
		$item->update_meta_data( SPIKE_META_BASE_NAME, $base );
	},
	10,
	3
);

// "Tema: Havet" for the store: admin order screen (its own table, not the meta form) and emails.
add_action(
	'woocommerce_after_order_itemmeta',
	static function ( $item_id, $item ) {
		if ( $item instanceof WC_Order_Item_Product && $item->get_meta( SPIKE_META_THEME_NAME ) ) {
			printf( '<table class="display_meta spike-tema"><tr><th>Tema:</th><td>%s</td></tr></table>', esc_html( $item->get_meta( SPIKE_META_THEME_NAME ) ) );
		}
	},
	10,
	2
);
$GLOBALS['spike_in_email'] = false;
add_action( 'woocommerce_email_before_order_table', static function () { $GLOBALS['spike_in_email'] = true; }, 1 );
add_action( 'woocommerce_email_after_order_table', static function () { $GLOBALS['spike_in_email'] = false; }, 99 );
add_filter(
	'woocommerce_order_item_get_formatted_meta_data',
	static function ( $rows, $item ) {
		// Emails, and packing-slip plugins that print through wc_display_item_meta with this flag.
		if ( ! ( $GLOBALS['spike_in_email'] || apply_filters( 'spike_show_tema', false ) ) || ! $item->get_meta( SPIKE_META_THEME_NAME ) ) {
			return $rows;
		}
		$rows['spike_tema'] = (object) array(
			'key'           => 'spike_tema',
			'value'         => $item->get_meta( SPIKE_META_THEME_NAME ),
			'display_key'   => 'Tema',
			'display_value' => esc_html( $item->get_meta( SPIKE_META_THEME_NAME ) ),
		);
		return $rows;
	},
	10,
	2
);

// The order line links to its page (My Account, order received, emails link the product name).
add_filter(
	'woocommerce_order_item_permalink',
	static function ( $url, $item ) {
		$theme = $item->get_meta( SPIKE_META_THEME_KEY );
		$page  = $theme ? spike_line_page( (int) $item->get_product_id(), $theme ) : null;
		return $page ? spike_page_url( (int) $item->get_product_id(), $page ) : $url;
	},
	10,
	2
);

// --- Order again ---------------------------------------------------------------

add_filter(
	'woocommerce_order_again_cart_item_data',
	static function ( $data, $item ) {
		$theme = $item->get_meta( SPIKE_META_THEME_KEY );
		$page  = $theme ? spike_line_page( (int) $item->get_product_id(), $theme ) : null;
		if ( $page ) {
			$data[ SPIKE_LINE_KEY ]      = $page;
			$GLOBALS['spike_order_again'] = true;
		}
		return $data;
	},
	10,
	2
);

// --- Spike harness: keep every email as a file instead of sending it. -----------
add_filter(
	'pre_wp_mail',
	static function ( $short, $atts ) {
		$dir = wp_upload_dir()['basedir'] . '/spike-mail';
		wp_mkdir_p( $dir );
		$name = sprintf( '%s/%s-%s.html', $dir, gmdate( 'His' ) . substr( (string) microtime(), 2, 4 ), sanitize_title( $atts['subject'] ) );
		file_put_contents( $name, '<!-- to: ' . implode( ',', (array) $atts['to'] ) . ' subject: ' . esc_html( $atts['subject'] ) . " -->\n" . $atts['message'] );
		return true;
	},
	10,
	2
);
