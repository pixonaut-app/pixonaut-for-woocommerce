<?php
/**
 * Plugin Name: Pixonaut for WooCommerce e2e support
 * Description: Test-only helpers for the e2e suite. Mapped into wp-env's tests environment only.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) || ! defined( 'PIXONAUT_WC_E2E' ) || ! PIXONAUT_WC_E2E ) {
	return;
}

/**
 * Cookie that picks the theme for one browser context, so the classic and the
 * block-theme projects can run against the same site at the same time.
 */
const PIXONAUT_E2E_THEME_COOKIE = 'pixonaut_e2e_theme';

/**
 * Option the webhook sink keeps the requests it received in.
 */
const PIXONAUT_E2E_WEBHOOK_SINK_OPTION = 'pixonaut_e2e_webhook_sink';

/**
 * Themes a test may pick with the cookie.
 */
const PIXONAUT_E2E_THEMES = array( 'storefront', 'twentytwentyfive', 'astra' );

/**
 * The theme named by the request's cookie, or null to keep the site's own.
 */
function pixonaut_e2e_requested_theme(): ?string {
	$theme = isset( $_COOKIE[ PIXONAUT_E2E_THEME_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ PIXONAUT_E2E_THEME_COOKIE ] ) ) : '';
	return in_array( $theme, PIXONAUT_E2E_THEMES, true ) ? $theme : null;
}

foreach ( array( 'pre_option_template', 'pre_option_stylesheet' ) as $pixonaut_e2e_hook ) {
	add_filter(
		$pixonaut_e2e_hook,
		static function ( $value ) {
			return pixonaut_e2e_requested_theme() ?? $value;
		}
	);
}

// A fresh store starts in coming-soon mode, which hides the shop from guests.
add_filter(
	'pre_option_woocommerce_coming_soon',
	static function () {
		return 'no';
	}
);

// A fresh install sends the first admin screen loaded within 30 seconds to
// the setup wizard instead, which a test starting right after wp-env would hit.
add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );

/*
 * The product screen's editor fits its height to its text on timers, up to
 * 2.5 seconds after the page has loaded, and moves everything below it: a tab
 * of the product data box clicked at that moment is under the pointer as the
 * button goes down and no longer as it comes up, so it does not open. The
 * editor keeps one height here.
 */
add_filter( 'wp_editor_expand', '__return_false' );

/**
 * A product marked so: the store's threshold for giving the add-to-cart
 * form every variation up front is below its count, so the form looks each
 * one up as it is chosen, as WooCommerce does above 30 variations.
 */
const PIXONAUT_E2E_LOOKUP_META = '_pixonaut_e2e_lookup';

add_filter(
	'woocommerce_ajax_variation_threshold',
	static function ( $threshold, $product ) {
		return $product instanceof WC_Product && '' !== $product->get_meta( PIXONAUT_E2E_LOOKUP_META ) ? 1 : $threshold;
	},
	10,
	2
);

/**
 * A product marked so, or a variation of one, has no picture drawing
 * queued: its cards and lists show its own images whatever the test saves,
 * as before its pictures are drawn. The request that queues a drawing to
 * start at once starts the pictures' runners as it ends, so a drawing
 * queued would be drawn before the test reads the page.
 */
const PIXONAUT_E2E_PICTURES_HELD_META = '_pixonaut_e2e_pictures_held';

add_filter(
	'pre_as_enqueue_async_action',
	'pixonaut_e2e_hold_picture',
	10,
	3
);
add_filter(
	'pre_as_schedule_single_action',
	static fn ( $pre, $timestamp, $hook, $args ) => pixonaut_e2e_hold_picture( $pre, $hook, $args ),
	10,
	4
);

/**
 * Queues nothing for a drawing of a product whose pictures are held
 * (`PIXONAUT_E2E_PICTURES_HELD_META`); leaves every other job be.
 *
 * @param mixed $pre  Null to queue the job; an id to return in its place.
 * @param mixed $hook The job's hook.
 * @param mixed $args The job's arguments: a drawing's product first.
 * @return mixed 0 for a held drawing, else `$pre`.
 */
function pixonaut_e2e_hold_picture( $pre, $hook, $args ) {
	// The plugin is not active yet while the site is set up, when WooCommerce queues its own jobs.
	if ( null !== $pre || ! is_array( $args ) || ! class_exists( \Pixonaut\WooCommerce\Catalogue\ProductPictures::class ) || \Pixonaut\WooCommerce\Catalogue\ProductPictures::ACTION !== $hook ) {
		return $pre;
	}
	$product_id = (int) ( $args[0] ?? 0 );
	foreach ( array_filter( array( $product_id, (int) wp_get_post_parent_id( $product_id ) ) ) as $id ) {
		if ( '' !== get_post_meta( $id, PIXONAUT_E2E_PICTURES_HELD_META, true ) ) {
			return 0;
		}
	}
	return $pre;
}

/**
 * Cookie that lets one browser context set the browser's and the studio's
 * Pixonaut addresses in the developer tools, as on a site without the
 * constants the tests site sets. WordPress keeps reaching the fake through
 * its own constant.
 */
const PIXONAUT_E2E_HOSTS_COOKIE = 'pixonaut_e2e_hosts';

add_action(
	'plugins_loaded',
	static function () {
		if ( ! isset( $_COOKIE[ PIXONAUT_E2E_HOSTS_COOKIE ] ) || 'unlocked' !== $_COOKIE[ PIXONAUT_E2E_HOSTS_COOKIE ] || ! class_exists( \Pixonaut\WooCommerce\Api\Hosts::class ) ) {
			return;
		}
		\Pixonaut\WooCommerce\Api\Hosts::read_constants_with(
			static function ( string $name ): string {
				return \Pixonaut\WooCommerce\Api\Hosts::SERVER_API_CONSTANT === $name && defined( $name ) ? (string) constant( $name ) : '';
			}
		);
	},
	0
);

/**
 * Cookie that gives one browser context pretty permalinks, for a test that
 * connects the store: connecting needs them, and admin screens work without
 * an .htaccess.
 */
const PIXONAUT_E2E_PERMALINKS_COOKIE = 'pixonaut_e2e_permalinks';

/**
 * The structure the cookie selects.
 */
const PIXONAUT_E2E_PRETTY_PERMALINKS = '/%postname%/';

// wp-env's tests site has no .htaccess, so pretty permalinks would 404 on
// the storefront: plain ones unless the request asks otherwise.
add_filter(
	'pre_option_permalink_structure',
	static function () {
		$pretty = isset( $_COOKIE[ PIXONAUT_E2E_PERMALINKS_COOKIE ] ) && 'pretty' === $_COOKIE[ PIXONAUT_E2E_PERMALINKS_COOKIE ];
		return $pretty ? PIXONAUT_E2E_PRETTY_PERMALINKS : '';
	}
);

/**
 * Cookie that sets the store's `attribute_options` setting for one browser
 * context, so a test of the swatches changes no other test's store.
 */
const PIXONAUT_E2E_ATTRIBUTE_OPTIONS_COOKIE = 'pixonaut_e2e_attribute_options';

/**
 * The stored settings with the cookie's `attribute_options`, when it names one.
 *
 * @param mixed $settings The stored settings.
 * @return mixed
 */
function pixonaut_e2e_attribute_options( $settings ) {
	if ( ! isset( $_COOKIE[ PIXONAUT_E2E_ATTRIBUTE_OPTIONS_COOKIE ] ) ) {
		return $settings;
	}
	$value = sanitize_key( wp_unslash( $_COOKIE[ PIXONAUT_E2E_ATTRIBUTE_OPTIONS_COOKIE ] ) );
	return array( \Pixonaut\WooCommerce\Settings\Settings::ATTRIBUTE_OPTIONS => $value ) + ( is_array( $settings ) ? $settings : array() );
}
// The plugin loads after the mu-plugins, so its `Schema::SETTINGS_OPTION` is not yet there to name the option by.
add_filter( 'option_pixonaut_wc_settings', 'pixonaut_e2e_attribute_options' );
add_filter( 'default_option_pixonaut_wc_settings', 'pixonaut_e2e_attribute_options' );

/**
 * Cookie that turns the store's `swatch_names` setting off for one browser
 * context (`off`), so a test of swatches without names changes no other
 * test's store.
 */
const PIXONAUT_E2E_SWATCH_NAMES_COOKIE = 'pixonaut_e2e_swatch_names';

/**
 * The stored settings with `swatch_names` off, when the cookie says so.
 *
 * @param mixed $settings The stored settings.
 * @return mixed
 */
function pixonaut_e2e_swatch_names( $settings ) {
	if ( ! isset( $_COOKIE[ PIXONAUT_E2E_SWATCH_NAMES_COOKIE ] ) || 'off' !== sanitize_key( wp_unslash( $_COOKIE[ PIXONAUT_E2E_SWATCH_NAMES_COOKIE ] ) ) ) {
		return $settings;
	}
	return array( \Pixonaut\WooCommerce\Settings\Settings::SWATCH_NAMES => false ) + ( is_array( $settings ) ? $settings : array() );
}
add_filter( 'option_pixonaut_wc_settings', 'pixonaut_e2e_swatch_names' );
add_filter( 'default_option_pixonaut_wc_settings', 'pixonaut_e2e_swatch_names' );

/**
 * Cookie that sets the store's product-form settings for one browser context
 * (`as_groups=yes`, `place=last`, `numbers=off`, as a query string), so a spec
 * never changes them for another running at once.
 */
const PIXONAUT_E2E_PRODUCT_FORM_COOKIE = 'pixonaut_e2e_product_form';

/**
 * The stored settings with the cookie's product-form settings, when it names any.
 *
 * @param mixed $settings The stored settings.
 * @return mixed
 */
function pixonaut_e2e_product_form( $settings ) {
	if ( ! isset( $_COOKIE[ PIXONAUT_E2E_PRODUCT_FORM_COOKIE ] ) ) {
		return $settings;
	}
	parse_str( sanitize_text_field( wp_unslash( $_COOKIE[ PIXONAUT_E2E_PRODUCT_FORM_COOKIE ] ) ), $form );
	return array_merge(
		is_array( $settings ) ? $settings : array(),
		array(
			'options_as_groups'      => 'yes' === ( $form['as_groups'] ?? '' ) ? 'yes' : 'no',
			'option_groups_position' => 'last' === ( $form['place'] ?? '' ) ? 'last' : 'first',
			'group_numbers'          => 'off' === ( $form['numbers'] ?? '' ) ? 'no' : 'yes',
		)
	);
}
add_filter( 'option_pixonaut_wc_settings', 'pixonaut_e2e_product_form' );
add_filter( 'default_option_pixonaut_wc_settings', 'pixonaut_e2e_product_form' );

/**
 * Cookie that sets how many products a page of the shop lists for one
 * browser context, so a test pages a short listing.
 */
const PIXONAUT_E2E_PER_PAGE_COOKIE = 'pixonaut_e2e_per_page';

add_filter(
	'loop_shop_per_page',
	static function ( $per_page ) {
		$cookie = isset( $_COOKIE[ PIXONAUT_E2E_PER_PAGE_COOKIE ] ) ? absint( $_COOKIE[ PIXONAUT_E2E_PER_PAGE_COOKIE ] ) : 0;
		return $cookie > 0 ? $cookie : $per_page;
	}
);

/**
 * Query argument naming attribute ids whose Product Filters block a listing
 * renders at its foot, with counts and a checkbox per value, so a test reads
 * the counts the block would show beside any theme's listing, and ticks
 * them.
 */
const PIXONAUT_E2E_FILTER_COUNTS_ARG = 'pixonaut_e2e_counts';

add_action(
	'wp_footer',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a test's listing, which changes nothing.
		$ids = isset( $_GET[ PIXONAUT_E2E_FILTER_COUNTS_ARG ] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET[ PIXONAUT_E2E_FILTER_COUNTS_ARG ] ) ) ) ) ) : array();
		if ( array() === $ids || ! is_product_taxonomy() ) {
			return;
		}
		$filters = '';
		foreach ( $ids as $id ) {
			$filters .= '<!-- wp:woocommerce/product-filter-attribute ' . wp_json_encode(
				array(
					'attributeId' => $id,
					'showCounts'  => true,
					'queryType'   => 'or',
					'hideEmpty'   => true,
				)
			) . ' --><div class="wp-block-woocommerce-product-filter-attribute"><!-- wp:woocommerce/product-filter-checkbox-list /--></div><!-- /wp:woocommerce/product-filter-attribute -->';
		}
		echo '<div data-pixonaut-e2e-counts>' . do_blocks( '<!-- wp:woocommerce/product-filters --><div class="wp-block-woocommerce-product-filters">' . $filters . '</div><!-- /wp:woocommerce/product-filters -->' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's own block markup.
	}
);

/**
 * Cookie that swaps the block theme's single product blocks for the secondary
 * pair, Add to Cart with Options and Product Gallery, for one browser context.
 */
const PIXONAUT_E2E_BLOCKS_COOKIE = 'pixonaut_e2e_blocks';

/**
 * The primary pair's blocks, and what the secondary pair puts in their place.
 */
const PIXONAUT_E2E_SECONDARY_BLOCKS = array(
	'woocommerce/add-to-cart-form'      => 'woocommerce/add-to-cart-with-options',
	'woocommerce/product-image-gallery' => 'woocommerce/product-gallery',
);

/**
 * Drops every cached catalogue answer, mockups included: they were read from
 * an earlier test's fake, whose state and links this test's fake may not have.
 */
/**
 * Picks the blank variant a product or variation personalised on a blank
 * sells, as the store manager would on the product screen: `$ref`, or its
 * blank's first variant on sale.
 *
 * @param WC_Product  $product A product or variation.
 * @param string|null $ref     A variant ref; null for the first one on sale.
 */
function pixonaut_e2e_pick_variant( WC_Product $product, ?string $ref ): void {
	$blank_id = \Pixonaut\WooCommerce\Catalogue\ProductConfig::config_for( $product )->blank_id;
	if ( null === $blank_id ) {
		return;
	}
	// The plugin booted long before a REST request, so its file is not needed: this returns the running instance.
	$variants = \Pixonaut\WooCommerce\Plugin::boot( '' )->product_variants();
	$on_sale  = array_values( array_filter( $variants->variants( $blank_id ), static fn ( $variant ): bool => null === $variant->retired ) );
	$variants->pick( $product, $ref ?? ( $on_sale[0]->ref ?? null ) );
	$variants->note( $product );
}

/**
 * Gives a product a featured image and a gallery: `$count` plain pictures
 * in turn, each a colour of its own, the first featured.
 *
 * @param int $product_id The product.
 * @param int $count      How many pictures.
 */
function pixonaut_e2e_add_images( int $product_id, int $count ): void {
	// Read again: the product was saved, synced and configured since it was made.
	$product = wc_get_product( $product_id );
	if ( ! $product instanceof WC_Product || $count < 1 ) {
		return;
	}
	$colours = array( array( 46, 125, 50 ), array( 21, 101, 192 ), array( 198, 40, 40 ), array( 249, 168, 37 ) );
	$side    = 600;
	$ids     = array();
	for ( $index = 0; $index < $count; $index++ ) {
		$image  = imagecreatetruecolor( $side, $side );
		$colour = $colours[ $index % count( $colours ) ];
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, $colour[0], $colour[1], $colour[2] ) );
		ob_start();
		imagepng( $image );
		$upload = wp_upload_bits( 'pixonaut-e2e-picture-' . $product->get_id() . '-' . $index . '.png', null, (string) ob_get_clean() );
		if ( false !== $upload['error'] ) {
			continue;
		}
		$id = wp_insert_attachment(
			array(
				'post_title'     => $product->get_name() . ' ' . ( $index + 1 ),
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$product->get_id()
		);
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		$ids[] = $id;
	}
	if ( array() === $ids ) {
		return;
	}
	$product->set_image_id( array_shift( $ids ) );
	$product->set_gallery_image_ids( $ids );
	$product->save();
}

function pixonaut_e2e_forget_catalogue(): void {
	global $wpdb;
	$prefix = \Pixonaut\WooCommerce\Schema::CATALOGUE_CACHE_PREFIX;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test support; transients have no prefix delete.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . $prefix ) . '%', $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%' ) );
	wp_cache_flush();
}

/**
 * The block template with the secondary pair in place of the primary one.
 *
 * @param WP_Block_Template $template A block template.
 */
function pixonaut_e2e_secondary_blocks( WP_Block_Template $template ): WP_Block_Template {
	$secondary = isset( $_COOKIE[ PIXONAUT_E2E_BLOCKS_COOKIE ] ) && 'secondary' === $_COOKIE[ PIXONAUT_E2E_BLOCKS_COOKIE ];
	if ( $secondary ) {
		foreach ( PIXONAUT_E2E_SECONDARY_BLOCKS as $primary => $replacement ) {
			$template->content = (string) preg_replace( '#wp:' . preg_quote( $primary, '#' ) . '\b(\s*\{[^}]*\})?#', 'wp:' . $replacement, $template->content );
		}
	}
	return $template;
}

/**
 * GitHub's API, which the plugin's update checker asks for releases.
 */
const PIXONAUT_E2E_GITHUB_API_HOST = 'api.github.com';

// The update checker runs without a token, so the tests site would ask the
// real GitHub for releases on every Plugins screen. It gets an empty list.
add_filter(
	'pre_http_request',
	static function ( $response, array $args, string $url ) {
		if ( false !== $response || PIXONAUT_E2E_GITHUB_API_HOST !== wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $response;
		}
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => '[]',
			'response' => array(
				'code'    => WP_Http::OK,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

add_filter(
	'get_block_templates',
	static function ( array $templates ): array {
		return array_map( 'pixonaut_e2e_secondary_blocks', $templates );
	}
);
add_filter(
	'get_block_template',
	static function ( $template ) {
		return $template instanceof WP_Block_Template ? pixonaut_e2e_secondary_blocks( $template ) : $template;
	}
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'pixonaut-e2e/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$active = class_exists( \Pixonaut\WooCommerce\Plugin::class );
					return new WP_REST_Response(
						array(
							'active'      => $active,
							'version'     => $active ? \Pixonaut\WooCommerce\Plugin::VERSION : null,
							'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : null,
						)
					);
				},
			)
		);

		// Runs the jobs drawing the pictures product page previews show until
		// the designer has drawn, which a page queues where it cannot finish
		// its response early (Apache's mod_php, as here). DELETE forgets every
		// picture drawn, which the projects sharing this site would otherwise
		// find drawn by another.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/stage-posters',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					global $wpdb;
					$files = glob( (string) \Pixonaut\WooCommerce\Storefront\StagePosters::directory() . '/*' );
					foreach ( false === $files ? array() : $files as $file ) {
						wp_delete_file( $file );
					}
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( \Pixonaut\WooCommerce\Storefront\StagePosters::HOLD_OPTION_PREFIX ) . '%' ) );
					wp_cache_flush();
					as_unschedule_all_actions( \Pixonaut\WooCommerce\Storefront\StagePosters::ACTION );
					return new WP_REST_Response( null, 204 );
				},
			)
		);
		register_rest_route(
			'pixonaut-e2e/v1',
			'/stage-posters',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$ran = 0;
					foreach ( as_get_scheduled_actions(
						array(
							'hook'     => \Pixonaut\WooCommerce\Storefront\StagePosters::ACTION,
							'status'   => ActionScheduler_Store::STATUS_PENDING,
							'per_page' => -1,
						),
						'ids'
					) as $action_id ) {
						ActionScheduler::runner()->process_action( (int) $action_id, 'e2e' );
						++$ran;
					}
					return new WP_REST_Response( array( 'ran' => $ran ) );
				},
			)
		);

		// Sends one GET from WordPress to the fake Pixonaut's server base, so a
		// test proves the site reaches its own fake.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/fake-request',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'path' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^/',
					),
					'key'  => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( ! defined( 'PIXONAUT_WC_SERVER_API_BASE' ) ) {
						return new WP_Error( 'pixonaut_e2e_no_fake', 'PIXONAUT_WC_SERVER_API_BASE is not set: start the site with pnpm env:start.', array( 'status' => 500 ) );
					}
					$response = wp_remote_get(
						(string) constant( 'PIXONAUT_WC_SERVER_API_BASE' ) . (string) $request['path'],
						array(
							'headers' => array( 'Authorization' => 'Bearer ' . (string) $request['key'] ),
						)
					);
					if ( is_wp_error( $response ) ) {
						return new WP_Error( 'pixonaut_e2e_fake_unreachable', $response->get_error_message(), array( 'status' => 502 ) );
					}
					return new WP_REST_Response(
						array(
							'status' => wp_remote_retrieve_response_code( $response ),
							'body'   => json_decode( wp_remote_retrieve_body( $response ), true ),
						)
					);
				},
			)
		);

		// A webhook endpoint the fake Pixonaut delivers to over the Docker
		// network: keeps each request's raw body and signature headers, so a
		// test reads back exactly what arrived.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/webhook-sink',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => static function ( WP_REST_Request $request ) {
						$received   = get_option( PIXONAUT_E2E_WEBHOOK_SINK_OPTION, array() );
						$received[] = array(
							'body'      => $request->get_body(),
							'timestamp' => $request->get_header( 'x-pixonaut-timestamp' ),
							'signature' => $request->get_header( 'x-pixonaut-signature' ),
						);
						update_option( PIXONAUT_E2E_WEBHOOK_SINK_OPTION, $received, false );
						return new WP_REST_Response( null, 204 );
					},
				),
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => static function () {
						return new WP_REST_Response( get_option( PIXONAUT_E2E_WEBHOOK_SINK_OPTION, array() ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => '__return_true',
					'callback'            => static function () {
						delete_option( PIXONAUT_E2E_WEBHOOK_SINK_OPTION );
						return new WP_REST_Response( null, 204 );
					},
				),
			)
		);

		register_rest_route(
			'pixonaut-e2e/v1',
			'/connection',
			array(
				// Forgets the store's connection, so a test starts disconnected
				// whatever the last one left.
				array(
					'methods'             => 'DELETE',
					'permission_callback' => '__return_true',
					'callback'            => static function () {
						delete_option( \Pixonaut\WooCommerce\Schema::CONNECTION_OPTION );
						delete_option( \Pixonaut\WooCommerce\Schema::NOTICES_OPTION );
						delete_metadata( 'user', 0, \Pixonaut\WooCommerce\Schema::CONNECT_ATTEMPT_META, '', true );
						pixonaut_e2e_forget_catalogue();
						return new WP_REST_Response( null, 204 );
					},
				),
				// Stores a connection as `POST /v1/connect/token` would have
				// answered it, for a test about the storefront rather than
				// about connecting.
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => static function ( WP_REST_Request $request ) {
						pixonaut_e2e_forget_catalogue();
						// No slug unless the test names one: the store is one connected before Pixonaut answered one.
						$answer = $request->get_json_params() + array( 'tenantSlug' => '' );
						$store  = new \Pixonaut\WooCommerce\Connection\ConnectionStore( \Pixonaut\WooCommerce\Connection\Cipher::for_site() );
						$store->save( \Pixonaut\WooCommerce\Connection\StoredConnection::from_exchange( \Pixonaut\WooCommerce\Api\Answers\ConnectedStoreExchange::from_answer( $answer ), wp_generate_uuid4(), untrailingslashit( home_url() ), time() ) );
						return new WP_REST_Response( null, 204 );
					},
				),
			)
		);

		// A customer account a test signs in with.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/customers',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$username = 'customer-' . wp_generate_password( 8, false );
					$password = wp_generate_password( 16, false );
					$user_id  = wp_insert_user(
						array(
							'user_login' => $username,
							'user_pass'  => $password,
							'user_email' => $username . '@example.com',
							'role'       => 'customer',
						)
					);
					if ( is_wp_error( $user_id ) ) {
						return $user_id;
					}
					return new WP_REST_Response(
						array(
							'username' => $username,
							'password' => $password,
						),
						201
					);
				},
			)
		);

		register_rest_route(
			'pixonaut-e2e/v1',
			'/products',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'name'              => array(
						'type'    => 'string',
						'default' => 'E2E product',
					),
					'regular_price'     => array(
						'type'    => 'string',
						'default' => '19.00',
					),
					// The short description the product page prints under its title; none by default.
					'short_description' => array(
						'type'    => 'string',
						'default' => '',
					),
					// A stored Pixonaut configuration document, for a personalised product.
					'pixonaut'          => array(
						'type' => 'object',
					),
					// Values of a `size` attribute, for a variable product with a variation per value.
					'variations'        => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					// Values of a second variation attribute, `finish`, after `size`; each variation sells any finish.
					'finishes'          => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					// A stored configuration by `size` value, for a variation that overrides its product's.
					'overrides'         => array(
						'type' => 'object',
					),
					// The `size` value the add-to-cart form opens on; none by default.
					'default'           => array(
						'type' => 'string',
					),
					// A regular price by `size` value, for a variation priced other than `regular_price`.
					'prices'            => array(
						'type' => 'object',
					),
					// What each `finishes` value adds to its size's price, for a variation per size and finish rather than one selling any finish.
					'finish_prices'     => array(
						'type' => 'object',
					),
					// The blank variant the product, or each variation, sells; by default its blank's first one on sale.
					'variant'           => array(
						'type' => 'string',
					),
					// A blank variant ref by `size` value, for a variation that sells another than `variant`.
					'variants'          => array(
						'type' => 'object',
					),
					// How many pictures the product shows without its designer: a featured image, then its gallery.
					'images'            => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'callback'            => static function ( WP_REST_Request $request ) {
					$sizes   = is_array( $request['variations'] ) ? array_map( 'strval', $request['variations'] ) : array();
					$product = array() === $sizes ? new WC_Product_Simple() : new WC_Product_Variable();
					$product->set_name( (string) $request['name'] );
					$product->set_short_description( (string) $request['short_description'] );
					$product->set_status( 'publish' );
					if ( array() === $sizes ) {
						$product->set_regular_price( (string) $request['regular_price'] );
					} else {
						$attribute = new WC_Product_Attribute();
						$attribute->set_name( 'size' );
						$attribute->set_options( $sizes );
						$attribute->set_visible( true );
						$attribute->set_variation( true );
						$attributes = array( $attribute );
						if ( is_array( $request['finishes'] ) ) {
							$finish = new WC_Product_Attribute();
							$finish->set_name( 'finish' );
							$finish->set_options( array_map( 'strval', $request['finishes'] ) );
							$finish->set_visible( true );
							$finish->set_variation( true );
							$attributes[] = $finish;
						}
						$product->set_attributes( $attributes );
						if ( is_string( $request['default'] ) ) {
							$product->set_default_attributes( array( 'size' => $request['default'] ) );
						}
					}
					$product->save();
					$overrides     = is_array( $request['overrides'] ) ? $request['overrides'] : array();
					$prices        = is_array( $request['prices'] ) ? $request['prices'] : array();
					$variation_ids = array();
					$all_ids       = array();
					$finish_prices = is_array( $request['finish_prices'] ) ? $request['finish_prices'] : array();
					foreach ( $sizes as $size ) {
						foreach ( array() === $finish_prices ? array( '' => 0 ) : $finish_prices as $finish => $added ) {
							$variation = new WC_Product_Variation();
							$variation->set_parent_id( $product->get_id() );
							$variation->set_attributes(
								'' === $finish ? array( 'size' => $size ) : array(
									'size'   => $size,
									'finish' => (string) $finish,
								)
							);
							$variation->set_regular_price( (string) ( (float) ( $prices[ $size ] ?? $request['regular_price'] ) + (float) $added ) );
							$variation->save();
							if ( is_array( $overrides[ $size ] ?? null ) ) {
								\Pixonaut\WooCommerce\Catalogue\ProductConfig::from_json( (string) wp_json_encode( $overrides[ $size ] ) )->with_override( true )->save_to( $variation );
							}
							$all_ids[]              = array( $size, $variation->get_id() );
							$variation_ids[ $size ] = $variation->get_id();
						}
					}
					if ( array() !== $sizes ) {
						WC_Product_Variable::sync( $product->get_id() );
					}
					if ( is_array( $request['pixonaut'] ) ) {
						\Pixonaut\WooCommerce\Catalogue\ProductConfig::from_json( (string) wp_json_encode( $request['pixonaut'] ) )->save_to( $product );
					}
					$variant = is_string( $request['variant'] ) ? $request['variant'] : null;
					if ( array() === $sizes ) {
						pixonaut_e2e_pick_variant( $product, $variant );
					}
					$by_size = is_array( $request['variants'] ) ? $request['variants'] : array();
					foreach ( $all_ids as [ $size, $variation_id ] ) {
						$variation = wc_get_product( $variation_id );
						if ( $variation instanceof WC_Product ) {
							pixonaut_e2e_pick_variant( $variation, is_string( $by_size[ $size ] ?? null ) ? $by_size[ $size ] : $variant );
						}
					}
					pixonaut_e2e_add_images( $product->get_id(), (int) $request['images'] );

					return new WP_REST_Response(
						array(
							'id'         => $product->get_id(),
							'permalink'  => $product->get_permalink(),
							'variations' => (object) $variation_ids,
						),
						201
					);
				},
			)
		);

		// A variable poster listed once per picture: global attributes `Bild`
		// (Med bild, Utan bild) and `Storlek` (30x40, 50x70) under slugs of
		// the test's own, the poster sold with a photo in both sizes (19.00
		// and 29.00) and without one in 30x40 only (15.00), with a featured
		// image and one more in its gallery, a plain vase beside it, both in a
		// category of their own. DELETE removes them.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/split-products',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'args'                => array(
						// A short unique suffix for the attributes' and the category's slugs.
						'key'      => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z0-9]{1,16}$',
						),
						// A stored Pixonaut configuration document for the poster.
						'pixonaut' => array(
							'type' => 'object',
						),
						// `filtered`: the sizes list a card per value only while a filter chooses one.
						'sizes'    => array(
							'type' => 'string',
							'enum' => array( 'filtered' ),
						),
						// `held`: the poster's pictures are never drawn (`PIXONAUT_E2E_PICTURES_HELD_META`).
						'pictures' => array(
							'type' => 'string',
							'enum' => array( 'held' ),
						),
					),
					'callback'            => static function ( WP_REST_Request $request ) {
						$key        = (string) $request['key'];
						$taxonomies = array();
						$attributes = array();
						foreach ( array(
							'bild'    => array( 'Med bild', 'Utan bild' ),
							'storlek' => array( '30x40', '50x70' ),
						) as $name => $values ) {
							$slug = $name . $key;
							$id   = wc_create_attribute(
								array(
									'name' => ucfirst( $name ),
									'slug' => $slug,
								)
							);
							if ( is_wp_error( $id ) ) {
								return $id;
							}
							$taxonomy = wc_attribute_taxonomy_name( $slug );
							// The attribute's taxonomy is registered on the next request's `init`; this one needs it now.
							register_taxonomy( $taxonomy, array( 'product', 'product_variation' ) );
							$terms = array();
							foreach ( $values as $value ) {
								$term = wp_insert_term( $value, $taxonomy );
								if ( is_wp_error( $term ) ) {
									return $term;
								}
								$terms[ sanitize_title( $value ) ] = (int) $term['term_id'];
							}
							$attribute = new WC_Product_Attribute();
							$attribute->set_id( $id );
							$attribute->set_name( $taxonomy );
							$attribute->set_options( array_values( $terms ) );
							$attribute->set_visible( true );
							$attribute->set_variation( true );
							$attributes[]        = $attribute;
							$taxonomies[ $name ] = array(
								'id'       => $id,
								'taxonomy' => $taxonomy,
							);
						}
						$category = wp_insert_term( 'Split ' . $key, 'product_cat' );
						if ( is_wp_error( $category ) ) {
							return $category;
						}
						$category_id = (int) $category['term_id'];

						$poster = new WC_Product_Variable();
						$poster->set_name( 'Split poster ' . $key );
						$poster->set_status( 'publish' );
						$poster->set_category_ids( array( $category_id ) );
						$poster->set_attributes( $attributes );
						$poster->save();
						if ( 'held' === $request['pictures'] ) {
							update_post_meta( $poster->get_id(), PIXONAUT_E2E_PICTURES_HELD_META, '1' );
						}
						foreach ( array( array( 'med-bild', '30x40', '19.00' ), array( 'med-bild', '50x70', '29.00' ), array( 'utan-bild', '30x40', '15.00' ) ) as list( $picture, $size, $price ) ) {
							$variation = new WC_Product_Variation();
							$variation->set_parent_id( $poster->get_id() );
							$variation->set_attributes(
								array(
									$taxonomies['bild']['taxonomy']    => $picture,
									$taxonomies['storlek']['taxonomy'] => $size,
								)
							);
							$variation->set_regular_price( $price );
							$variation->save();
						}
						WC_Product_Variable::sync( $poster->get_id() );
						if ( is_array( $request['pixonaut'] ) ) {
							\Pixonaut\WooCommerce\Catalogue\ProductConfig::from_json( (string) wp_json_encode( $request['pixonaut'] ) )->save_to( $poster );
						}
						$poster = wc_get_product( $poster->get_id() );
						foreach ( $poster instanceof WC_Product ? $poster->get_children() : array() as $variation_id ) {
							$variation = wc_get_product( $variation_id );
							if ( $variation instanceof WC_Product ) {
								pixonaut_e2e_pick_variant( $variation, null );
							}
						}
						\Pixonaut\WooCommerce\Catalogue\SplitListing::set_attribute_mode( $taxonomies['bild']['id'], \Pixonaut\WooCommerce\Catalogue\SplitListing::ON );
						// A size listed a card per value only while a filter chooses one, when the test asks.
						if ( 'filtered' === $request['sizes'] ) {
							\Pixonaut\WooCommerce\Catalogue\SplitListing::set_attribute_mode( $taxonomies['storlek']['id'], \Pixonaut\WooCommerce\Catalogue\SplitListing::FILTERED );
						}
						pixonaut_e2e_add_images( $poster instanceof WC_Product ? $poster->get_id() : 0, 2 );
						$poster = $poster instanceof WC_Product ? wc_get_product( $poster->get_id() ) : $poster;

						$vase = new WC_Product_Simple();
						$vase->set_name( 'Split vase ' . $key );
						$vase->set_status( 'publish' );
						$vase->set_regular_price( '9.00' );
						$vase->set_category_ids( array( $category_id ) );
						$vase->save();

						return new WP_REST_Response(
							array(
								'poster'     => array(
									'id'        => $poster instanceof WC_Product ? $poster->get_id() : 0,
									'permalink' => $poster instanceof WC_Product ? $poster->get_permalink() : '',
								),
								'vase'       => array(
									'id'        => $vase->get_id(),
									'permalink' => $vase->get_permalink(),
								),
								// The poster's featured image, then its gallery's.
								'images'     => $poster instanceof WC_Product ? array_merge( array( (int) $poster->get_image_id() ), array_map( 'intval', $poster->get_gallery_image_ids() ) ) : array(),
								'category'   => get_term_link( $category_id, 'product_cat' ),
								'taxonomies' => $taxonomies,
							),
							201
						);
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => '__return_true',
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z0-9]{1,16}$',
						),
					),
					'callback'            => static function ( WP_REST_Request $request ) {
						$key      = (string) $request['key'];
						$category = get_term_by( 'slug', 'split-' . $key, 'product_cat' );
						if ( $category instanceof WP_Term ) {
							$products = wc_get_products(
								array(
									'category' => array( $category->slug ),
									'limit'    => -1,
									'status'   => 'any',
								)
							);
							foreach ( is_array( $products ) ? $products : array() as $product ) {
								if ( $product instanceof WC_Product ) {
									foreach ( array_merge( array( (int) $product->get_image_id() ), $product->get_gallery_image_ids() ) as $image_id ) {
										if ( (int) $image_id > 0 ) {
											wp_delete_attachment( (int) $image_id, true );
										}
									}
									$product->delete( true );
								}
							}
							wp_delete_term( $category->term_id, 'product_cat' );
						}
						foreach ( array( 'bild', 'storlek' ) as $name ) {
							$id = wc_attribute_taxonomy_id_by_name( $name . $key );
							if ( $id > 0 ) {
								wc_delete_attribute( $id );
							}
						}
						return new WP_REST_Response( null, 204 );
					},
				),
			)
		);

		// A variable poster whose options depend on each other: global
		// attributes `Inramning` (Ingen, Hängare, Ram, Canvas), `Hängarfärg`
		// (Ek, Svart), `Ramfärg` (Svart, Vit) and `Canvasdjup` (2 cm, 4 cm)
		// under slugs of the test's own, sold bare (10.00), with a hanger in
		// each colour (15.00), framed in each colour (20.00) and on canvas in
		// each depth (30.00), each variation setting only the option of its
		// own extra, in a category of its own. `split` names the attributes
		// the poster is listed by; `pixonaut` is its stored configuration,
		// every variation then personalised, and `overrides` and `variants`
		// give a variation, by its key (`ram-svart`), a configuration and a
		// blank variant of its own. DELETE removes them.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/dependent-poster',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'args'                => array(
						// A short unique suffix for the attributes' and the category's slugs.
						'key'          => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z0-9]{1,16}$',
						),
						'split'        => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => array( 'inramning', 'hangarfarg', 'ramfarg', 'canvasdjup' ),
							),
						),
						// A stored Pixonaut configuration document for the poster.
						'pixonaut'     => array(
							'type' => 'object',
						),
						// A stored configuration by variation key (`ram-svart`), for a variation that overrides the poster's.
						'overrides'    => array(
							'type' => 'object',
						),
						// A blank variant ref by variation key, for a variation that sells another than its blank's first.
						'variants'     => array(
							'type' => 'object',
						),
						// `filtered`: the sizes list a card per value only while a filter chooses one.
						'sizes'        => array(
							'type' => 'string',
							'enum' => array( 'filtered' ),
						),
						// `one-by-one`: the store's threshold has the form look each variation up as it is chosen, as WooCommerce does for a product with more than 30.
						'lookup'       => array(
							'type' => 'string',
							'enum' => array( 'one-by-one' ),
						),
						// A description by variation key (`ram-svart`).
						'descriptions' => array(
							'type' => 'object',
						),
						// Whether the store shows delivery times, the poster's costs and times read from the fake; DELETE stops showing them.
						'times'        => array(
							'type' => 'boolean',
						),
					),
					'callback'            => static function ( WP_REST_Request $request ) {
						$key        = (string) $request['key'];
						$taxonomies = array();
						$attributes = array();
						foreach ( array(
							'inramning'  => array( 'Inramning', array( 'Ingen', 'Hängare', 'Ram', 'Canvas' ) ),
							'hangarfarg' => array( 'Hängarfärg', array( 'Ek', 'Svart' ) ),
							'ramfarg'    => array( 'Ramfärg', array( 'Svart', 'Vit' ) ),
							'canvasdjup' => array( 'Canvasdjup', array( '2 cm', '4 cm' ) ),
						) as $name => list( $label, $values ) ) {
							$slug = $name . $key;
							$id   = wc_create_attribute(
								array(
									'name' => $label,
									'slug' => $slug,
								)
							);
							if ( is_wp_error( $id ) ) {
								return $id;
							}
							$taxonomy = wc_attribute_taxonomy_name( $slug );
							// The attribute's taxonomy is registered on the next request's `init`; this one needs it now.
							register_taxonomy( $taxonomy, array( 'product', 'product_variation' ) );
							$terms = array();
							foreach ( $values as $value ) {
								$term = wp_insert_term( $value, $taxonomy );
								if ( is_wp_error( $term ) ) {
									return $term;
								}
								$terms[] = (int) $term['term_id'];
							}
							$attribute = new WC_Product_Attribute();
							$attribute->set_id( $id );
							$attribute->set_name( $taxonomy );
							$attribute->set_options( $terms );
							$attribute->set_visible( true );
							$attribute->set_variation( true );
							$attributes[]        = $attribute;
							$taxonomies[ $name ] = array(
								'id'       => $id,
								'taxonomy' => $taxonomy,
							);
						}
						$category = wp_insert_term( 'Dependent ' . $key, 'product_cat' );
						if ( is_wp_error( $category ) ) {
							return $category;
						}

						$poster = new WC_Product_Variable();
						$poster->set_name( 'Dependent poster ' . $key );
						$poster->set_status( 'publish' );
						$poster->set_category_ids( array( (int) $category['term_id'] ) );
						$poster->set_attributes( $attributes );
						if ( 'one-by-one' === $request['lookup'] ) {
							$poster->update_meta_data( PIXONAUT_E2E_LOOKUP_META, 'one-by-one' );
						}
						$poster->save();
						$variations = array();
						foreach ( array(
							array( 'ingen', null, null, '10.00' ),
							array( 'hangare', 'hangarfarg', 'ek', '15.00' ),
							array( 'hangare', 'hangarfarg', 'svart', '15.00' ),
							array( 'ram', 'ramfarg', 'svart', '20.00' ),
							array( 'ram', 'ramfarg', 'vit', '20.00' ),
							array( 'canvas', 'canvasdjup', '2-cm', '30.00' ),
							array( 'canvas', 'canvasdjup', '4-cm', '30.00' ),
						) as list( $framing, $option, $value, $price ) ) {
							$set = array( wc_attribute_taxonomy_name( 'inramning' . $key ) => $framing );
							if ( null !== $option ) {
								$set[ wc_attribute_taxonomy_name( $option . $key ) ] = $value;
							}
							$variation = new WC_Product_Variation();
							$variation->set_parent_id( $poster->get_id() );
							$variation->set_attributes( $set );
							$variation->set_regular_price( $price );
							$variation_key = null === $value ? $framing : $framing . '-' . $value;
							$descriptions  = is_array( $request['descriptions'] ) ? $request['descriptions'] : array();
							if ( is_string( $descriptions[ $variation_key ] ?? null ) ) {
								$variation->set_description( $descriptions[ $variation_key ] );
							}
							$variation->save();
							$variations[ $variation_key ] = $variation->get_id();
						}
						WC_Product_Variable::sync( $poster->get_id() );
						$split = array();
						foreach ( is_array( $request['split'] ) ? $request['split'] : array() as $name ) {
							$split[ wc_attribute_taxonomy_id_by_name( $name . $key ) ] = \Pixonaut\WooCommerce\Catalogue\SplitListing::ON;
						}
						$poster = wc_get_product( $poster->get_id() );
						if ( array() !== $split && $poster instanceof WC_Product ) {
							\Pixonaut\WooCommerce\Catalogue\ProductConfig::stored_on( $poster )->with_split_listing( $split )->save_to( $poster );
						}
						if ( is_array( $request['pixonaut'] ) && $poster instanceof WC_Product ) {
							\Pixonaut\WooCommerce\Catalogue\ProductConfig::from_json( (string) wp_json_encode( $request['pixonaut'] ) )->save_to( $poster );
							$overrides = is_array( $request['overrides'] ) ? $request['overrides'] : array();
							$refs      = is_array( $request['variants'] ) ? $request['variants'] : array();
							foreach ( $variations as $variation_key => $variation_id ) {
								$variation = wc_get_product( $variation_id );
								if ( ! $variation instanceof WC_Product ) {
									continue;
								}
								if ( is_array( $overrides[ $variation_key ] ?? null ) ) {
									\Pixonaut\WooCommerce\Catalogue\ProductConfig::from_json( (string) wp_json_encode( $overrides[ $variation_key ] ) )->with_override( true )->save_to( $variation );
									$variation = wc_get_product( $variation_id );
								}
								if ( $variation instanceof WC_Product ) {
									pixonaut_e2e_pick_variant( $variation, is_string( $refs[ $variation_key ] ?? null ) ? $refs[ $variation_key ] : null );
								}
							}
						}

						if ( true === $request['times'] && $poster instanceof WC_Product ) {
							$plugin = \Pixonaut\WooCommerce\Plugin::instance();
							$plugin->settings()->set( \Pixonaut\WooCommerce\Settings\Settings::DELIVERY_TIME_SHOW, true );
							$plugin->product_pricing()->read_costs( $poster );
						}

						// The shop's filters serve the attribute dependencies kept
						// before this poster until the filter data job reads them
						// again; read them now, so its listings follow its own.
						\Pixonaut\WooCommerce\Storefront\AttributeDependencies::rebuild();

						return new WP_REST_Response(
							array(
								'id'         => $poster instanceof WC_Product ? $poster->get_id() : 0,
								'permalink'  => $poster instanceof WC_Product ? $poster->get_permalink() : '',
								'category'   => get_term_link( (int) $category['term_id'], 'product_cat' ),
								'taxonomies' => $taxonomies,
								'variations' => $variations,
							),
							201
						);
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => '__return_true',
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'required' => true,
							'pattern'  => '^[a-z0-9]{1,16}$',
						),
					),
					'callback'            => static function ( WP_REST_Request $request ) {
						$key      = (string) $request['key'];
						$category = get_term_by( 'slug', 'dependent-' . $key, 'product_cat' );
						if ( $category instanceof WP_Term ) {
							$products = wc_get_products(
								array(
									'category' => array( $category->slug ),
									'limit'    => -1,
									'status'   => 'any',
								)
							);
							foreach ( is_array( $products ) ? $products : array() as $product ) {
								if ( $product instanceof WC_Product ) {
									$product->delete( true );
								}
							}
							wp_delete_term( $category->term_id, 'product_cat' );
						}
						foreach ( array( 'inramning', 'hangarfarg', 'ramfarg', 'canvasdjup' ) as $name ) {
							$id = wc_attribute_taxonomy_id_by_name( $name . $key );
							if ( $id > 0 ) {
								wc_delete_attribute( $id );
							}
						}
						$settings = \Pixonaut\WooCommerce\Plugin::instance()->settings();
						if ( true === $settings->get( \Pixonaut\WooCommerce\Settings\Settings::DELIVERY_TIME_SHOW ) ) {
							$settings->set( \Pixonaut\WooCommerce\Settings\Settings::DELIVERY_TIME_SHOW, false );
						}
						return new WP_REST_Response( null, 204 );
					},
				),
			)
		);

		// Forgets the Pixonaut configuration of every product and variation,
		// so the products earlier tests linked drop out of what a catalogue
		// change re-checks: the tests site keeps them from run to run.
		register_rest_route(
			'pixonaut-e2e/v1',
			'/product-configurations',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					$keys = array(
						\Pixonaut\WooCommerce\Schema::PRODUCT_CONFIG_META,
						\Pixonaut\WooCommerce\Schema::PRODUCT_TEMPLATE_INDEX_META,
						\Pixonaut\WooCommerce\Schema::PRODUCT_BLANK_INDEX_META,
						\Pixonaut\WooCommerce\Schema::PRODUCT_VARIANT_META,
					);
					foreach ( $keys as $key ) {
						delete_post_meta_by_key( $key );
					}
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);
