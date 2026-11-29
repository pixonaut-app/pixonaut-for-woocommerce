<?php
/**
 * The picture a value of a global attribute is shown with.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

use WC_Product_Variable;
use WP_Error;
use WP_Term;

/**
 * A value of a global attribute (a calendar's motif) may carry a picture,
 * which the product form draws it with: WooCommerce gives an attribute's
 * values none of their own. The picture is an attachment of the media
 * library, kept in the term's meta, and the attribute terms route reads and
 * sets it as its `pixonaut_picture` field, `{ id, src }`, so the shop tools
 * set it as they change the value: given `{ src }`, a public address, the
 * store downloads a copy, and `{}` takes the picture off. Not null: the
 * route passes a field on only when the request holds a value for it.
 * WooCommerce's route drops what a field's writer answers, so an address
 * that is none is refused by the field's own validation, before any write,
 * and a picture that cannot be downloaded leaves the value without one.
 */
final class TermPictures {

	/** The route's field, and the term meta holding the attachment's id. */
	public const FIELD = 'pixonaut_picture';

	private const META = 'pixonaut_picture_id';

	/** What WooCommerce's attribute terms route names its objects. */
	private const OBJECT_TYPE = 'product_attribute_term';

	/** The size the picture is drawn from: a tile is at most 120 px wide. */
	private const SIZE = 'medium';

	/** How long a picture's download may take, in seconds. */
	private const DOWNLOAD_TIMEOUT_SECONDS = 30;

	private const BAD_REQUEST = 400;

	/** Registers the field on the attribute terms route. */
	public function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_field' ) );
	}

	/** The route's `pixonaut_picture` field. */
	public static function register_field(): void {
		register_rest_field(
			self::OBJECT_TYPE,
			self::FIELD,
			array(
				'get_callback'    => static fn( array $term ): ?array => self::field_of( (int) ( $term['id'] ?? 0 ) ),
				'update_callback' => array( self::class, 'update' ),
				'schema'          => array(
					'description' => __( 'The picture the product form shows this value with: `{ src }`, a public address the store keeps a copy of; `{}` takes it off.', 'pixonaut-for-woocommerce' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'arg_options' => array( 'validate_callback' => array( self::class, 'validate' ) ),
					'properties'  => array(
						'id'  => array(
							'type'     => 'integer',
							'readonly' => true,
						),
						'src' => array(
							'type'   => 'string',
							'format' => 'uri',
						),
					),
				),
			)
		);
	}

	/**
	 * The field's value for a term: its picture's attachment and address,
	 * null for none.
	 *
	 * @param int $term_id The term.
	 * @return array{id: int, src: string}|null
	 */
	public static function field_of( int $term_id ): ?array {
		$id  = self::attachment_of( $term_id );
		$src = null === $id ? null : wp_get_attachment_image_url( $id, self::SIZE );
		return null === $id || ! is_string( $src ) ? null : array(
			'id'  => $id,
			'src' => $src,
		);
	}

	/**
	 * The address of a term's picture, as a swatch draws it; null for none.
	 *
	 * @param int $term_id The term.
	 */
	public static function url_of( int $term_id ): ?string {
		return self::field_of( $term_id )['src'] ?? null;
	}

	/**
	 * Whether the field's value is one it takes: `{ src }` with a public
	 * address, or `{}`.
	 *
	 * @param mixed $value The field's value.
	 * @return true|WP_Error
	 */
	public static function validate( $value ) {
		$src = self::src_of( $value );
		if ( ! is_array( $value ) || ( null !== $src && ! in_array( wp_parse_url( $src, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) ) {
			return new WP_Error( 'pixonaut_wc_term_picture_url', __( 'Give the picture\'s public address as pixonaut_picture.src, or {} to take it off.', 'pixonaut-for-woocommerce' ), array( 'status' => self::BAD_REQUEST ) );
		}
		return true;
	}

	/**
	 * The address a field's value gives; null for none.
	 *
	 * @param mixed $value The field's value.
	 */
	private static function src_of( $value ): ?string {
		$src = is_array( $value ) ? ( $value['src'] ?? null ) : null;
		return is_string( $src ) && '' !== $src ? $src : null;
	}

	/**
	 * Sets or takes off a term's picture, as the route's field is written.
	 *
	 * @param mixed $value The field: `{ src }`, or `{}`.
	 * @param mixed $term  The term the route changed.
	 * @return true|WP_Error
	 */
	public static function update( $value, $term ) {
		if ( ! $term instanceof WP_Term || true !== self::validate( $value ) ) {
			return true;
		}
		$src = self::src_of( $value );
		if ( null === $src ) {
			delete_term_meta( $term->term_id, self::META );
			return true;
		}
		// A picture of the store's own library is used as it is.
		$id = attachment_url_to_postid( $src );
		if ( 0 === $id ) {
			$id = self::download( $src );
		}
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		update_term_meta( $term->term_id, self::META, $id );
		return true;
	}

	/**
	 * The looks of a variable product's global attributes whose values have
	 * pictures, by the field each is posted as: each such value's picture,
	 * by its slug. An attribute none of whose values has one is left out.
	 *
	 * @param WC_Product_Variable $product The product.
	 * @return array<string, array<string, array{kind: 'image', url: string}>>
	 */
	public static function looks_of( WC_Product_Variable $product ): array {
		$looks = array();
		foreach ( $product->get_variation_attributes() as $name => $values ) {
			$name = (string) $name;
			if ( ! taxonomy_exists( $name ) || ! is_array( $values ) ) {
				continue;
			}
			$pictures = array();
			foreach ( $values as $slug ) {
				$term = get_term_by( 'slug', (string) $slug, $name );
				$url  = $term instanceof WP_Term ? self::url_of( $term->term_id ) : null;
				if ( null !== $url ) {
					$pictures[ (string) $slug ] = array(
						'kind' => 'image',
						'url'  => $url,
					);
				}
			}
			if ( array() !== $pictures ) {
				$looks[ wc_variation_attribute_name( $name ) ] = $pictures;
			}
		}
		return $looks;
	}

	/**
	 * The attachment a term's meta names, when it is still one.
	 *
	 * @param int $term_id The term.
	 */
	private static function attachment_of( int $term_id ): ?int {
		$id = (int) get_term_meta( $term_id, self::META, true );
		return $id > 0 && 'attachment' === get_post_type( $id ) ? $id : null;
	}

	/**
	 * Downloads a picture into the media library: its attachment's id.
	 *
	 * @param string $src The picture's public address.
	 * @return int|WP_Error
	 */
	private static function download( string $src ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file = download_url( $src, self::DOWNLOAD_TIMEOUT_SECONDS );
		if ( is_wp_error( $file ) ) {
			return new WP_Error( 'pixonaut_wc_term_picture_download', __( 'The picture could not be downloaded.', 'pixonaut-for-woocommerce' ), array( 'status' => self::BAD_REQUEST ) );
		}
		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
		$id   = media_handle_sideload(
			array(
				'name'     => '' === $name ? 'picture' : $name,
				'tmp_name' => $file,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'pixonaut_wc_term_picture_file', $id->get_error_message(), array( 'status' => self::BAD_REQUEST ) );
		}
		return $id;
	}
}
