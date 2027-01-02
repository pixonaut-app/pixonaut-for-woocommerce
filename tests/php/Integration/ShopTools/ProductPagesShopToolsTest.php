<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\ShopTools;

use Pixonaut\WooCommerce\Connection\Connection;
use Pixonaut\WooCommerce\Connection\StoreAccess;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Tests\Integration\Pages\PagesTestCase;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The shop tools that read and change the themes a product sells and its
 * pages, called on the shop tool route as Pixonaut calls them, with the
 * store's credential and no user: a draft written there stays a draft until
 * it is approved, and the bulk tools answer per page.
 */
final class ProductPagesShopToolsTest extends PagesTestCase {

	private const ROUTE = '/pixonaut/v1/shop-tools/';

	private const SECRET = 'a-store-credential';

	private const OK = 200;

	private const UNPROCESSABLE = 422;

	private const SITE = 'site_fixture';

	/**
	 * When the fixture's connection was made, as Unix time.
	 */
	private const CONNECTED_AT = 1790000000;

	/**
	 * Words in a page's own text long enough for search engines.
	 */
	private const LONG = 130;

	private Plugin $plugin;

	public function set_up(): void {
		parent::set_up();
		$this->plugin = Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		PageTexts::forget();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		$this->plugin->connection_store()->save(
			StoredConnection::from_array(
				array(
					'site'                  => self::SITE,
					'home_url'              => Connection::site_url(),
					'connected_at'          => self::CONNECTED_AT,
					'tenant_id'             => 'tenant',
					'tenant_name'           => 'Acme',
					'environment'           => 'live',
					'connection_id'         => 'sc_1',
					'integration_key_id'    => 'key-id',
					'integration_key'       => 'ik_live_0123456789abcdef01234567',
					'integration_key_label' => 'Shop',
					'publishable_key_id'    => 'pub-id',
					'publishable_key'       => 'pk_live_89abcdef0123456789abcdef',
					'allowed_origins'       => array( 'http://example.org' ),
					'webhook_id'            => 'hook',
					'webhook_url'           => 'http://example.org/hook',
					'webhook_secret'        => 'whsec_0123456789abcdef0123456789abcdef',
				)
			)
		);
		update_option(
			StoreAccess::OPTION,
			array(
				'site'       => self::SITE,
				'hash'       => hash( 'sha256', self::SECRET ),
				'cut'        => false,
				'changed_at' => 0,
			),
			false
		);
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
			)
		);
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		PageTexts::forget();
		$this->plugin->connection_store()->clear();
		delete_option( StoreAccess::OPTION );
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	public function test_pixonaut_reads_the_themes_a_product_sells_and_excludes_one(): void {
		$read = $this->succeed( 'get-product-themes', array( 'product_id' => $this->product_id ) );
		$this->assertSame( array( 'arktis', 'hav' ), array_column( $read['themes'], 'key' ) );

		$this->succeed(
			'set-product-themes',
			array(
				'product_id'       => $this->product_id,
				'excluded_themes'  => array( 'hav' ),
				'excluded_layouts' => array( 'grid' ),
			)
		);

		$record = ProductThemes::of( $this->product() );
		$this->assertSame( array( 'hav' ), $record->excluded_themes );
		$this->assertSame( array( 'grid' ), $record->excluded_layouts );
	}

	public function test_pixonaut_reads_a_products_pages_and_changes_their_settings_per_page(): void {
		$read = $this->succeed( 'get-product-pages', array( 'product_id' => $this->product_id ) );
		$this->assertSame( array( PageKey::theme( 'arktis' ), PageKey::theme( 'hav' ) ), array_column( $read['pages'], 'key' ) );

		$changed = $this->succeed(
			'set-page-settings',
			array(
				'product_id' => $this->product_id,
				'pins'       => array( PageKey::theme( 'hav' ) ),
				'pages'      => array(
					array(
						'key'   => PageKey::theme( 'hav' ),
						'slug'  => 'havet-tavla',
						'index' => PageText::INDEX_NEVER,
					),
					array(
						'key'   => PageKey::theme( 'skog' ),
						'index' => PageText::INDEX_NEVER,
					),
				),
			)
		);

		$this->assertSame( array( PageKey::theme( 'hav' ) ), PagePins::of( $this->product_id ) );
		$this->assertSame( 'havet-tavla', $this->page( 'hav' )->slug );
		$this->assertSame( array( PageKey::theme( 'skog' ) ), array_column( $changed['errors'], 'key' ), 'the page the product lacks, alone' );
		$this->assertSame( 'none', $this->text_state( 'hav' ), 'a setting writes no text' );
		$this->assertSame( PageText::INDEX_NEVER, array_column( $this->succeed( 'get-product-pages', array( 'product_id' => $this->product_id ) )['pages'], 'settings', 'key' )[ PageKey::theme( 'hav' ) ]['index'] );

		$approved = $this->succeed(
			'approve-page-texts',
			array(
				'product_id' => $this->product_id,
				'page_keys'  => array( PageKey::theme( 'hav' ) ),
			)
		);
		$this->assertFalse( $approved['results'][0]['approved'], 'nothing to approve on a page holding only its settings' );
		$texts = $this->succeed( 'get-page-texts', array( 'product_id' => $this->product_id ) );
		$this->assertNull( array_column( $texts['texts'], 'draft', 'key' )[ PageKey::theme( 'hav' ) ] ?? null );
	}

	public function test_a_draft_pixonaut_writes_stays_a_draft_until_pixonaut_approves_it(): void {
		$drafted = $this->succeed(
			'set-page-texts',
			array(
				'product_id' => $this->product_id,
				'texts'      => array(
					array(
						'key'  => PageKey::theme( 'hav' ),
						'body' => self::words( 'hav' ),
					),
					array(
						'key'  => PageKey::theme( 'skog' ),
						'body' => self::words( 'skog' ),
					),
				),
			)
		);

		$this->assertSame( array( PageKey::theme( 'hav' ), PageKey::theme( 'skog' ) ), array_column( $drafted['results'], 'key' ) );
		$this->assertIsInt( $drafted['results'][0]['draft_id'] );
		$this->assertNull( $drafted['results'][1]['draft_id'] );
		$this->assertNotNull( $drafted['results'][1]['error'] );
		PageTexts::forget();
		$this->assertNull( PageTexts::of( $this->product_id, PageKey::theme( 'hav' ) )['approved'], 'nothing shows yet' );
		$this->assertSame( 'draft', $this->text_state( 'hav' ) );

		$approved = $this->succeed(
			'approve-page-texts',
			array(
				'product_id' => $this->product_id,
				'page_keys'  => array( PageKey::theme( 'hav' ), PageKey::theme( 'arktis' ) ),
			)
		);

		$this->assertSame(
			array(
				PageKey::theme( 'hav' )    => true,
				PageKey::theme( 'arktis' ) => false,
			),
			array_column( $approved['results'], 'approved', 'key' ),
			'the page with no draft waiting, alone, refused'
		);
		$this->assertIsArray( $approved['results'][0]['index'] );
		$this->assertSame( 'approved', $this->text_state( 'hav' ) );
	}

	public function test_pixonaut_queues_products_pages_to_be_worked_out_again(): void {
		$queued = $this->succeed( 'rebuild-product-pages', array( 'product_ids' => array( $this->product_id ) ) );

		$this->assertSame( array( $this->product_id ), $queued['queued'] );
	}

	public function test_a_page_tool_given_a_product_it_lacks_changes_nothing(): void {
		$answer = $this->call( 'set-page-texts', array( 'product_id' => PHP_INT_MAX ) + array( 'texts' => array( array( 'key' => PageKey::theme( 'hav' ) ) ) ) );

		$this->assertSame( self::UNPROCESSABLE, $answer->get_status(), (string) wp_json_encode( $answer->get_data() ) );
		$this->assertSame( 'invalid_input', $answer->get_data()['code'] );
	}

	/**
	 * What `get-product-pages` says of a page's text.
	 *
	 * @param string $theme The page's theme.
	 */
	private function text_state( string $theme ): string {
		$pages = $this->succeed( 'get-product-pages', array( 'product_id' => $this->product_id ) )['pages'];
		return array_column( $pages, 'text', 'key' )[ PageKey::theme( $theme ) ];
	}

	/**
	 * A text of distinct words, long enough for search engines.
	 *
	 * @param string $stem What each word starts with.
	 */
	private static function words( string $stem ): string {
		return '<p>' . implode( ' ', array_map( static fn ( int $at ): string => $stem . $at, range( 1, self::LONG ) ) ) . '</p>';
	}

	/**
	 * Calls a shop tool as Pixonaut does.
	 *
	 * @param string       $tool  The tool.
	 * @param array<mixed> $input Its input.
	 */
	private function call( string $tool, array $input ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', self::ROUTE . $tool );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Authorization', 'Bearer ' . self::SECRET );
		$request->set_body( (string) wp_json_encode( (object) $input ) );
		return rest_do_request( $request );
	}

	/**
	 * @param string       $tool  The tool.
	 * @param array<mixed> $input Its input.
	 * @return array<string, mixed> What it answered.
	 */
	private function succeed( string $tool, array $input ): array {
		$answer = $this->call( $tool, $input );
		$this->assertSame( self::OK, $answer->get_status(), $tool . ': ' . (string) wp_json_encode( $answer->get_data() ) );
		$data = $answer->get_data();
		$this->assertIsArray( $data );
		$this->assertIsArray( $data['result'] );
		return $data['result'];
	}
}
