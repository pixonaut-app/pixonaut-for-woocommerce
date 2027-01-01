<?php
/**
 * A theme's own screen: the value of the Theme attribute that names it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Catalogue\TermPictures;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Templates;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WP_Term;

/**
 * The screens that add and edit a value of the Theme attribute
 * (Products → Attributes → Theme → Configure terms) are the theme's screen:
 * its name, its "About the theme" text (the value's description), its
 * picture, and on the edit screen its key, which never changes, and every
 * product sold in it.
 */
final class ThemeScreen {

	/**
	 * The posted field holding the picture's attachment id.
	 */
	public const PICTURE_FIELD = 'pixonaut_theme_picture';

	public const NONCE_ACTION = 'pixonaut_wc_save_theme';

	public const NONCE_FIELD = 'pixonaut_wc_theme_nonce';

	public const SCRIPT_HANDLE = 'pixonaut-wc-admin-theme';

	/**
	 * Products the edit screen lists at most.
	 */
	public const PRODUCTS_SHOWN = 100;

	/**
	 * Arguments of `wp_update_term_data` read.
	 */
	private const TERM_DATA_ARGS = 3;

	/**
	 * The size the picture is previewed at.
	 */
	private const PREVIEW_SIZE = 'thumbnail';

	/**
	 * @param Templates $templates Renders the fields.
	 * @param string    $file      The plugin's main file, to find its assets.
	 */
	public function __construct(
		private readonly Templates $templates,
		private readonly string $file,
	) {
	}

	public function register(): void {
		add_action( ThemeAttribute::TAXONOMY . '_add_form_fields', array( $this, 'render_add' ) );
		add_action( ThemeAttribute::TAXONOMY . '_edit_form_fields', array( $this, 'render_edit' ) );
		add_action( 'created_' . ThemeAttribute::TAXONOMY, array( $this, 'save' ) );
		add_action( 'edited_' . ThemeAttribute::TAXONOMY, array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'wp_update_term_data', array( self::class, 'keep_key' ), 10, self::TERM_DATA_ARGS );
	}

	/**
	 * Keeps the slug of a theme the plugin made, however the term is
	 * edited (its screen, Quick Edit, the REST API): the slug is the theme's
	 * key, which products and the theme's addresses are found by.
	 *
	 * @param mixed $data     The term's fields about to be stored.
	 * @param mixed $term_id  The term.
	 * @param mixed $taxonomy Its taxonomy.
	 * @return mixed `$data`, with the slug it had.
	 */
	public static function keep_key( mixed $data, mixed $term_id, mixed $taxonomy ): mixed {
		if ( ! is_array( $data ) || ThemeAttribute::TAXONOMY !== $taxonomy || '' === get_term_meta( (int) $term_id, ThemeAttribute::WRITTEN_NAME_META, true ) ) {
			return $data;
		}
		$term = get_term( (int) $term_id, ThemeAttribute::TAXONOMY );
		if ( $term instanceof WP_Term ) {
			$data['slug'] = $term->slug;
		}
		return $data;
	}

	public function render_add(): void {
		$this->render( null );
	}

	/**
	 * @param mixed $term The theme being edited.
	 */
	public function render_edit( mixed $term ): void {
		if ( $term instanceof WP_Term ) {
			$this->render( $term );
		}
	}

	/**
	 * Stores the picture the screen posted.
	 *
	 * @param mixed $term_id The theme added or edited.
	 */
	public function save( mixed $term_id ): void {
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is what is checked.
		if ( false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'edit_term', (int) $term_id ) ) {
			return;
		}
		$picture = isset( $_POST[ self::PICTURE_FIELD ] ) && is_string( $_POST[ self::PICTURE_FIELD ] ) ? absint( wp_unslash( $_POST[ self::PICTURE_FIELD ] ) ) : 0;
		TermPictures::choose( (int) $term_id, $picture );
	}

	/**
	 * Loads the picture field's script and the media library on the theme's screens.
	 *
	 * @param string $hook_suffix The admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is, read only.
		$taxonomy = isset( $_GET['taxonomy'] ) && is_string( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		if ( ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) || ThemeAttribute::TAXONOMY !== $taxonomy ) {
			return;
		}
		$asset_file = dirname( $this->file ) . '/assets/build/admin-theme.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset   = require $asset_file;
		$version = is_string( $asset['version'] ?? null ) ? $asset['version'] : Plugin::VERSION;
		wp_enqueue_media();
		wp_enqueue_script( self::SCRIPT_HANDLE, plugins_url( 'assets/build/admin-theme.js', $this->file ), is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array(), $version, true );
	}

	/**
	 * @param WP_Term|null $term The theme being edited; null on the add form.
	 */
	private function render( ?WP_Term $term ): void {
		$picture  = null === $term ? null : TermPictures::field_of( $term->term_id );
		$products = array();
		foreach ( null === $term ? array() : ThemeAttribute::products_in( $term->term_id, self::PRODUCTS_SHOWN ) as $product_id ) {
			$products[] = array(
				'name' => get_the_title( $product_id ),
				'url'  => (string) get_edit_post_link( $product_id ),
			);
		}
		$this->templates->render(
			'admin/theme-screen.php',
			array(
				'editing'       => null !== $term,
				'key'           => null === $term ? '' : $term->slug,
				'field'         => self::PICTURE_FIELD,
				'picture_id'    => $picture['id'] ?? 0,
				'picture_src'   => null === $picture ? '' : (string) wp_get_attachment_image_url( $picture['id'], self::PREVIEW_SIZE ),
				'products'      => $products,
				'product_count' => null === $term ? 0 : (int) $term->count,
				'archive_url'   => null === $term ? '' : self::archive_url( $term ),
				'nonce_field'   => wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false, false ),
			)
		);
	}

	/**
	 * The theme's page in the shop, listing its products.
	 *
	 * @param WP_Term $term The theme.
	 */
	private static function archive_url( WP_Term $term ): string {
		$link = get_term_link( $term );
		return is_string( $link ) ? $link : '';
	}
}
