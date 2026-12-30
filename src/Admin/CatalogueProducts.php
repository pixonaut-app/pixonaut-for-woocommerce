<?php
/**
 * The product screen's pick of a printshop's catalogue product.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Api\PrintshopCatalogue;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * A product printed by an integrated printshop, such as Gelato, is linked
 * by picking the printshop's own product rather than a blank: the search
 * route lists the printshop's catalogue as selectWoo reads it, and the pick
 * route answers the blank that product is in Pixonaut: Pixonaut imports it,
 * or answers the blank it was already imported as through that printshop
 * (`POST /v1/blanks/from-catalogue`, the product's own result). The panel then shows
 * that blank as if it had been picked, and the variations are matched to
 * its variants as for any blank.
 */
final class CatalogueProducts {

	public const SEARCH_ROUTE = '/admin/search/catalogue-products';

	public const PICK_ROUTE = '/admin/catalogue-products/blank';

	/**
	 * Pixonaut's longest search text.
	 */
	private const MAX_QUERY_LENGTH = 200;

	/**
	 * Pixonaut's longest catalogue product id.
	 */
	private const MAX_PRODUCT_ID_LENGTH = 200;

	/**
	 * Pixonaut's last page.
	 */
	private const MAX_PAGE = 100000;

	/**
	 * Answered when Pixonaut could not be asked.
	 */
	private const BAD_GATEWAY = 502;

	/**
	 * Answered when Pixonaut refused the import.
	 */
	private const UNPROCESSABLE = 422;

	/**
	 * A product's result in Pixonaut's answer: the import began.
	 */
	private const STARTED = 'started';

	/**
	 * A product's result: it was imported through the connection before.
	 */
	private const ALREADY_HERE = 'already_here';

	/**
	 * A product's result: the workspace has a blank of its name.
	 */
	private const NAME_TAKEN = 'name_taken';

	/**
	 * A product's result: Pixonaut refused it, with a code and a reason.
	 */
	private const REFUSED = 'refused';

	/**
	 * Pixonaut's refusal codes the merchant is told about in their own words.
	 */
	private const NO_PRINTABLE_PLACEMENT = 'no_printable_placement';

	private const TOO_MANY_VARIANTS = 'too_many_variants';

	private const TOO_MANY_AREAS = 'too_many_areas';

	private const PRINTSHOP_UNAVAILABLE = 'printshop_unavailable';

	private const PRINTSHOP_REFUSED = 'printshop_refused';

	/**
	 * A connection gone: a product's code, or the whole request's `404`.
	 */
	private const CONNECTION_NOT_FOUND = 'connection_not_found';

	/**
	 * The whole request's `409`: the connection holds no token Pixonaut can
	 * use, or it is a sandbox's, which reaches no printshop.
	 */
	private const NO_CREDENTIALS = 'no_credentials';

	private const SANDBOX_TENANT = 'sandbox_tenant';

	/**
	 * @param PrintshopCatalogue $catalogue The printshops' catalogues.
	 */
	public function __construct( private readonly PrintshopCatalogue $catalogue ) {
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$id = array(
			'type'      => 'string',
			'required'  => true,
			'minLength' => 1,
		);
		register_rest_route(
			Plugin::REST_NAMESPACE,
			self::SEARCH_ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'can_link' ),
				'args'                => array(
					'connection' => $id,
					'q'          => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => self::MAX_QUERY_LENGTH,
					),
					'page'       => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
						'maximum' => self::MAX_PAGE,
					),
				),
			)
		);
		register_rest_route(
			Plugin::REST_NAMESPACE,
			self::PICK_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pick' ),
				'permission_callback' => array( $this, 'can_link' ),
				'args'                => array(
					'connection' => $id,
					'product'    => $id + array( 'maxLength' => self::MAX_PRODUCT_ID_LENGTH ),
					'name'       => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => self::MAX_QUERY_LENGTH,
					),
				),
			)
		);
	}

	/**
	 * Whoever may edit products may search and link: the import makes a
	 * blank in the workspace the store is connected to.
	 */
	public function can_link(): bool {
		return current_user_can( CatalogueSearch::CAPABILITY );
	}

	/**
	 * A page of the printshop's products whose name holds `q`, each with its
	 * picture, how many variants it is sold in, whether Pixonaut already
	 * has it, and the blank it is (`blank`, empty when it was not imported).
	 * Asked anew each time, so a product imported a moment ago says so.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$found = $this->catalogue->products( (string) $request->get_param( 'connection' ), (string) $request->get_param( 'q' ), absint( $request->get_param( 'page' ) ) );
		} catch ( ApiException $e ) {
			return new WP_Error(
				'pixonaut_wc_search_failed',
				ApiException::NOT_CONNECTED === $e->errorCode
					? __( 'Connect the store to Pixonaut to search its catalogue.', 'pixonaut-for-woocommerce' )
					: __( 'Pixonaut could not be searched. Try again in a moment.', 'pixonaut-for-woocommerce' ),
				array( 'status' => self::BAD_GATEWAY )
			);
		}
		$results = array();
		foreach ( $found['rows'] as $product ) {
			$results[] = array(
				'id'        => $product['id'],
				'text'      => $product['name'],
				'thumbnail' => $product['image'],
				'note'      => self::note( $product['variants'], null !== $product['blank'] ),
				'blank'     => $product['blank'] ?? '',
			);
		}
		return new WP_REST_Response(
			array(
				'results'    => $results,
				'pagination' => array( 'more' => $found['more'] ),
			)
		);
	}

	/**
	 * The blank a product is in Pixonaut: Pixonaut imports it, or answers
	 * the blank it was imported as. The product's own result is shown: an
	 * import refused because the name is taken (a blank whose import failed,
	 * or one made by hand) or for another reason says why.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error `{id, text, importing}`: the blank, its name, and whether Pixonaut is still filling it in.
	 */
	public function pick( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$connection = sanitize_text_field( (string) $request->get_param( 'connection' ) );
		$product    = sanitize_text_field( (string) $request->get_param( 'product' ) );
		$name       = sanitize_text_field( (string) $request->get_param( 'name' ) );
		try {
			$results = $this->catalogue->import( $connection, array( $product ) );
		} catch ( ApiException $e ) {
			if ( in_array( $e->errorCode, array( self::CONNECTION_NOT_FOUND, self::NO_CREDENTIALS, self::SANDBOX_TENANT ), true ) ) {
				return self::refused( $e->errorCode, null );
			}
			return self::import_failed( $e );
		}
		// One product asked, one result: its own, even under an id Pixonaut wrote another way.
		$result = $results[ $product ] ?? ( 1 === count( $results ) ? reset( $results ) : null );
		if ( ! is_array( $result ) ) {
			return self::import_failed( null );
		}
		switch ( $result['state'] ) {
			case self::STARTED:
				return null === $result['blank'] ? self::import_failed( null ) : self::picked( $result['blank'], $name, true );
			case self::ALREADY_HERE:
				return null === $result['blank'] ? self::import_failed( null ) : $this->imported_before( $result['blank'], $name );
			case self::NAME_TAKEN:
				return new WP_Error(
					'pixonaut_wc_import_refused',
					/* translators: %s: the name of a printshop's product, such as "Classic poster". Shown under the Printed on field of the product edit page. */
					sprintf( __( 'Pixonaut already has a blank called %s. Choose it under Your blanks in Pixonaut, or rename it in Pixonaut and pick this product again.', 'pixonaut-for-woocommerce' ), $name ),
					array( 'status' => self::UNPROCESSABLE )
				);
			case self::REFUSED:
				return self::refused( $result['code'] ?? '', $result['reason'] );
		}
		return self::import_failed( null );
	}

	/**
	 * The blank a product was imported as before, under its own name in
	 * Pixonaut, which may have been changed since; under the product's name
	 * when Pixonaut cannot be read now.
	 *
	 * @param string $blank_id The blank.
	 * @param string $name     The product's name.
	 */
	private function imported_before( string $blank_id, string $name ): WP_REST_Response {
		try {
			$blank = $this->catalogue->blank( $blank_id );
		} catch ( ApiException $e ) {
			return self::picked( $blank_id, $name, false );
		}
		return self::picked( $blank_id, $blank['name'] ?? $name, LinkedBlank::IMPORTING === $blank['status'] );
	}

	/**
	 * Why Pixonaut refused to import the product, by its code; its own
	 * reason for a code the plugin does not know.
	 *
	 * @param string      $code   Pixonaut's code.
	 * @param string|null $reason Pixonaut's reason, in English.
	 */
	private static function refused( string $code, ?string $reason ): WP_Error {
		$messages = array(
			self::NO_PRINTABLE_PLACEMENT => __( 'Pixonaut cannot print on this product: it has no print position.', 'pixonaut-for-woocommerce' ),
			self::TOO_MANY_VARIANTS      => __( 'Pixonaut cannot import this product: it is sold in more variants than a blank can hold.', 'pixonaut-for-woocommerce' ),
			self::TOO_MANY_AREAS         => __( 'Pixonaut cannot import this product: it has more print areas than a blank can hold.', 'pixonaut-for-woocommerce' ),
			self::PRINTSHOP_UNAVAILABLE  => __( 'The printshop did not answer Pixonaut. Try again in a moment.', 'pixonaut-for-woocommerce' ),
			self::PRINTSHOP_REFUSED      => __( 'The printshop refused to give Pixonaut this product.', 'pixonaut-for-woocommerce' ),
			/* translators: "Choose from" is the label of the field above Printed on that picks the printshop; keep its translation. Shown under the Printed on field of the product edit page. */
			self::CONNECTION_NOT_FOUND   => __( 'This printshop is no longer connected to Pixonaut. Choose another under Choose from.', 'pixonaut-for-woocommerce' ),
			self::NO_CREDENTIALS         => __( 'Pixonaut can no longer reach this printshop. Connect the printshop again in Pixonaut, then pick this product again.', 'pixonaut-for-woocommerce' ),
			self::SANDBOX_TENANT         => __( 'A sandbox workspace in Pixonaut reaches no printshop, so this product cannot be imported.', 'pixonaut-for-woocommerce' ),
		);
		$message  = $messages[ $code ] ?? (
			null === $reason || '' === trim( $reason )
				? __( 'Pixonaut could not import this product. Try again in a moment.', 'pixonaut-for-woocommerce' )
				/* translators: %s: Pixonaut's reason, in English, such as "The product has no variant left.". Shown under the Printed on field of the product edit page. */
				: sprintf( __( 'Pixonaut could not import this product: %s', 'pixonaut-for-woocommerce' ), $reason )
		);
		return new WP_Error( 'pixonaut_wc_import_refused', $message, array( 'status' => self::UNPROCESSABLE ) );
	}

	/**
	 * What the pick route answers when Pixonaut could not be asked, or did
	 * not say which blank the product is.
	 *
	 * @param ApiException|null $error Why; null for an answer without the blank.
	 */
	private static function import_failed( ?ApiException $error ): WP_Error {
		return new WP_Error(
			'pixonaut_wc_import_failed',
			ApiException::NOT_CONNECTED === $error?->errorCode
				? __( 'Connect the store to Pixonaut to search its catalogue.', 'pixonaut-for-woocommerce' )
				: __( 'Pixonaut could not import this product. Try again in a moment.', 'pixonaut-for-woocommerce' ),
			array( 'status' => self::BAD_GATEWAY )
		);
	}

	/**
	 * The pick route's answer.
	 *
	 * @param string $blank_id  The blank.
	 * @param string $name      Its name.
	 * @param bool   $importing Whether Pixonaut is still filling it in.
	 */
	private static function picked( string $blank_id, string $name, bool $importing ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'id'        => $blank_id,
				'text'      => $name,
				'importing' => $importing,
			)
		);
	}

	/**
	 * What the picker shows under a product's name: how many variants it
	 * is sold in, and whether Pixonaut already has it.
	 *
	 * @param int|null $variants How many variants, when the printshop says.
	 * @param bool     $imported Whether it was imported.
	 */
	private static function note( ?int $variants, bool $imported ): string {
		$count = null === $variants
			/* translators: Under a printshop's product in the catalogue picker of the product edit page: the printshop did not say how many variants it is sold in. */
			? __( 'Variants not stated', 'pixonaut-for-woocommerce' )
			/* translators: %d: how many variants, such as sizes, a printshop's product is sold in. Under the product in the catalogue picker of the product edit page. */
			: sprintf( _n( '%d variant', '%d variants', $variants, 'pixonaut-for-woocommerce' ), $variants );
		return $imported
			/* translators: %s: how many variants the product is sold in, such as "30 variants". Under a printshop's product in the catalogue picker of the product edit page: Pixonaut already has it as a blank. */
			? sprintf( __( '%s · Imported', 'pixonaut-for-woocommerce' ), $count )
			: $count;
	}
}
