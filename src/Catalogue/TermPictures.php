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
use WP_REST_Request;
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
 *
 * WooCommerce's route drops what a field's writer answers, so the picture
 * is downloaded before the route runs (`rest_request_before_callbacks`): a
 * picture that cannot be had refuses the whole request, and the field's
 * writer only records the attachment. A copy this class downloaded goes
 * from the library once no value names it any more.
 */
final class TermPictures {

	/** The route's field. */
	public const FIELD = 'pixonaut_picture';

	/** The term meta holding the picture's attachment id. */
	private const META = 'pixonaut_picture_id';

	/** Marks an attachment this class downloaded, so it may delete it. */
	private const OWNED_META = '_pixonaut_term_picture';

	/** What WooCommerce's attribute terms route names its objects. */
	private const OBJECT_TYPE = 'product_attribute_term';

	/** A route that writes an attribute's values. */
	private const ROUTE = '#^/wc/v\d+/products/attributes/\d+/terms(?:/\d+)?$#';

	/** The size the picture is drawn from: a tile is at most 120 px wide. */
	private const SIZE = 'medium';

	/** How long a picture's download may take, in seconds. */
	private const DOWNLOAD_TIMEOUT_SECONDS = 30;

	/** The largest picture downloaded, in bytes (10 MB): far past any motif. */
	private const MAX_BYTES = 10 * 1024 * 1024;

	private const BAD_REQUEST = 400;

	private const FORBIDDEN = 403;

	/**
	 * The attachment downloaded for each request being served, by request.
	 *
	 * @var array<int, int>
	 */
	private static array $downloaded = array();

	/** Registers the field on the attribute terms route, and the download before it. */
	public function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_field' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'download_first' ), 10, 3 );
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
	 * address, or `{}`. An empty or other address is refused, never read
	 * as `{}`.
	 *
	 * @param mixed $value The field's value.
	 * @return true|WP_Error
	 */
	public static function validate( $value ) {
		if ( ! is_array( $value ) ) {
			return self::refused();
		}
		if ( ! array_key_exists( 'src', $value ) ) {
			return true;
		}
		$src = $value['src'];
		return is_string( $src ) && in_array( wp_parse_url( $src, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ? true : self::refused();
	}

	/**
	 * Downloads the picture a request to an attribute terms route gives,
	 * before the route writes anything: a picture it cannot have, or a
	 * member who may not add to the media library, refuses the request.
	 *
	 * @param mixed $response What answers the request so far.
	 * @param mixed $handler  The route's handler.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	public static function download_first( $response, $handler, $request ) {
		unset( $handler );
		if ( null !== $response || ! $request instanceof WP_REST_Request || 'GET' === $request->get_method() || 1 !== preg_match( self::ROUTE, $request->get_route() ) ) {
			return $response;
		}
		$value = $request->get_param( self::FIELD );
		if ( ! is_array( $value ) || ! is_string( $value['src'] ?? null ) ) {
			return $response;
		}
		// A picture of the store's own library is used as it is.
		$id = attachment_url_to_postid( $value['src'] );
		if ( 0 !== $id ) {
			self::$downloaded[ spl_object_id( $request ) ] = $id;
			return $response;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'pixonaut_wc_term_picture_forbidden', __( 'Adding a picture to the media library is not allowed for this member.', 'pixonaut-for-woocommerce' ), array( 'status' => self::FORBIDDEN ) );
		}
		$id = self::download( $value['src'] );
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		self::$downloaded[ spl_object_id( $request ) ] = $id;
		return $response;
	}

	/**
	 * Sets or takes off a term's picture, as the route's field is written:
	 * the attachment downloaded for the request, or none for `{}`.
	 *
	 * @param mixed $value   The field: `{ src }`, or `{}`.
	 * @param mixed $term    The term the route changed.
	 * @param mixed $name    The field's name.
	 * @param mixed $request The request.
	 * @return true
	 */
	public static function update( $value, $term, $name = null, $request = null ): bool {
		unset( $name );
		if ( ! $term instanceof WP_Term || ! is_array( $value ) || true !== self::validate( $value ) ) {
			return true;
		}
		$before = self::attachment_of( $term->term_id );
		if ( ! array_key_exists( 'src', $value ) ) {
			delete_term_meta( $term->term_id, self::META );
		} else {
			$key = is_object( $request ) ? spl_object_id( $request ) : null;
			$id  = null === $key ? null : ( self::$downloaded[ $key ] ?? null );
			if ( null === $id ) {
				return true;
			}
			unset( self::$downloaded[ $key ] );
			update_term_meta( $term->term_id, self::META, $id );
		}
		if ( null !== $before && self::attachment_of( $term->term_id ) !== $before ) {
			self::forget( $before );
		}
		return true;
	}

	/**
	 * Sets a term's picture to an attachment of the media library, as a
	 * term's screen chooses it; 0, or an attachment that is not a picture,
	 * takes it off.
	 *
	 * @param int $term_id       The term.
	 * @param int $attachment_id The picture's attachment; 0 for none.
	 */
	public static function choose( int $term_id, int $attachment_id ): void {
		$before = self::attachment_of( $term_id );
		if ( $attachment_id > 0 && wp_attachment_is_image( $attachment_id ) ) {
			update_term_meta( $term_id, self::META, $attachment_id );
		} else {
			delete_term_meta( $term_id, self::META );
		}
		if ( null !== $before && self::attachment_of( $term_id ) !== $before ) {
			self::forget( $before );
		}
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

	private static function refused(): WP_Error {
		return new WP_Error( 'pixonaut_wc_term_picture_url', __( 'Give the picture\'s public address as pixonaut_picture.src, or {} to take it off.', 'pixonaut-for-woocommerce' ), array( 'status' => self::BAD_REQUEST ) );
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
	 * Deletes a picture this class downloaded once no value names it; a
	 * picture of the library it did not add stays.
	 *
	 * @param int $id The attachment.
	 */
	private static function forget( int $id ): void {
		if ( '' === get_post_meta( $id, self::OWNED_META, true ) ) {
			return;
		}
		$named = get_terms(
			array(
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on a picture's change, keyed by its own meta.
				'meta_query' => array(
					array(
						'key'   => self::META,
						'value' => $id,
					),
				),
			)
		);
		if ( is_array( $named ) && array() === $named ) {
			wp_delete_attachment( $id, true );
		}
	}

	/**
	 * Downloads a picture into the media library: its attachment's id. A
	 * response past the size limit, or one that is not a picture, is
	 * refused.
	 *
	 * @param string $src The picture's public address.
	 * @return int|WP_Error
	 */
	private static function download( string $src ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );

		// One byte past the limit tells a picture that is too large from one that just fits.
		$cap = static function ( array $args ): array {
			$args['limit_response_size'] = self::MAX_BYTES + 1;
			return $args;
		};
		add_filter( 'http_request_args', $cap );
		try {
			$file = download_url( $src, self::DOWNLOAD_TIMEOUT_SECONDS );
		} finally {
			remove_filter( 'http_request_args', $cap );
		}
		if ( is_wp_error( $file ) ) {
			return new WP_Error( 'pixonaut_wc_term_picture_download', __( 'The picture could not be downloaded.', 'pixonaut-for-woocommerce' ), array( 'status' => self::BAD_REQUEST ) );
		}
		$refusal = null;
		if ( (int) filesize( $file ) > self::MAX_BYTES ) {
			/* translators: %s: the largest picture the store downloads, e.g. "10 MB". */
			$refusal = sprintf( __( 'The picture is larger than %s.', 'pixonaut-for-woocommerce' ), size_format( self::MAX_BYTES ) );
		} else {
			$size      = wp_getimagesize( $file );
			$extension = is_array( $size ) ? wp_get_default_extension_for_mime_type( $size['mime'] ) : false;
			if ( ! is_string( $extension ) || '' === $extension ) {
				$refusal = __( 'The address does not answer with a picture.', 'pixonaut-for-woocommerce' );
			} elseif ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
				// A signed address often names no file: the picture is named for its type.
				$name = ( '' === $name ? 'picture' : $name ) . '.' . $extension;
			}
		}
		if ( null !== $refusal ) {
			wp_delete_file( $file );
			return new WP_Error( 'pixonaut_wc_term_picture_download', $refusal, array( 'status' => self::BAD_REQUEST ) );
		}
		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $file,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'pixonaut_wc_term_picture_file', $id->get_error_message(), array( 'status' => self::BAD_REQUEST ) );
		}
		update_post_meta( $id, self::OWNED_META, '1' );
		return $id;
	}
}
