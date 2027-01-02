<?php
/**
 * Draws and serves the pictures of products' pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Api\Pictures;
use Pixonaut\WooCommerce\Connection\ConnectionStore;
use Pixonaut\WooCommerce\OptionLock;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Storefront\RawRestAnswer;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET /pixonaut/v1/page-picture/<attachment>?edge&layout&theme&sig`: the
 * picture a product's page prints before it is kept (`PagePictureFiles`).
 * The first browser to load it has it drawn by Pixonaut
 * (`GET /t/{id}/mockup.png`, or `preview.png` for a picture of no blank) in
 * the look, with the store's key, keeps it and answers it; every later one
 * is answered the kept file. Its address never changes what it answers, so
 * it is cached for a year.
 *
 * The address is signed with the site's own salt over the attachment, the
 * look and the edge (`sig`), as a page printed it, so no one else can have
 * the store draw anything: an address it did not sign answers `404`, and
 * so does an attachment that records nothing it was drawn from. What the
 * picture is drawn from is read from the attachment, never the address.
 *
 * While another request draws the same picture, and for a minute after
 * Pixonaut failed to draw it, the address answers `302` to the
 * attachment's own image, not kept by a browser or cache, so the page
 * still shows a picture. One Pixonaut refused for the look (`404`: a side's
 * template has no such layout or theme, say) is logged, remembered, and
 * answered the same way from then on.
 */
final class PagePictureRoute {

	public const ROUTE = '/page-picture';

	public const HOLD_OPTION_PREFIX = Schema::PAGE_PICTURE_HOLD_OPTION_PREFIX;

	/**
	 * How long a request holds the right to draw a picture: a drawing that
	 * failed is tried again after it.
	 */
	public const HOLD_SECONDS = 60;

	/**
	 * A picture never changes: it is cached for a year.
	 */
	private const CACHE_CONTROL = 'public, max-age=31536000, immutable';

	/**
	 * The attachment's own image stands in for now.
	 */
	private const STAND_IN_CACHE_CONTROL = 'no-store';

	private const STATUS_FOUND = 302;

	private const STATUS_NOT_FOUND = 404;

	/**
	 * Pixonaut's answers to a picture it will never draw in this look: the
	 * version has no such layout, theme, showcase or value set (`404`), or
	 * the blank no longer has the photo or variant (`404`, `422`).
	 */
	private const REFUSED_STATUSES = array( 404, 422 );

	/**
	 * Media types by a kept file's extension.
	 */
	private const MEDIA_TYPES = array(
		'webp' => 'image/webp',
		'png'  => 'image/png',
	);

	/**
	 * @param Pictures         $pictures    Draws the pictures.
	 * @param ConnectionStore  $connections Names the connection a picture is drawn for.
	 * @param PagePictureFiles $files       Keeps them.
	 * @param LoggerInterface  $logger      Logs a picture that could not be drawn or kept.
	 */
	public function __construct(
		private readonly Pictures $pictures,
		private readonly ConnectionStore $connections,
		private readonly PagePictureFiles $files,
		private readonly LoggerInterface $logger,
	) {
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10, 3 );
	}

	public function register_route(): void {
		register_rest_route(
			Plugin::REST_NAMESPACE,
			self::ROUTE . '/(?P<attachment>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				// A picture a product page shows every shopper; its signature is checked in `handle()`.
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'handle' ),
				'args'                => array(
					'edge'   => array(
						'type'     => 'integer',
						'enum'     => array( PagePictures::SMALL_EDGE, PagePictures::LARGE_EDGE ),
						'required' => true,
					),
					'layout' => array(
						'type'     => 'string',
						'required' => false,
					),
					'theme'  => array(
						'type'     => 'string',
						'required' => false,
					),
					'v'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'sig'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * The signed address of a picture.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	public static function url( PagePicture $picture, int $edge ): string {
		$query = array( 'edge' => $edge ) + $picture->look->query() + array(
			'v'   => $picture->drawn(),
			'sig' => self::signature( $picture->attachment, $picture->look, $edge, $picture->drawn() ),
		);
		return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), rest_url( Plugin::REST_NAMESPACE . self::ROUTE . '/' . $picture->attachment ) );
	}

	/**
	 * The signature of a picture's address, with the site's own salt.
	 *
	 * @param int      $attachment The picture the job drew.
	 * @param PageLook $look       The page's look.
	 * @param int      $edge       Its long edge in pixels.
	 * @param string   $drawn      What it is drawn from, as `PagePicture::drawn()`.
	 */
	public static function signature( int $attachment, PageLook $look, int $edge, string $drawn ): string {
		return wp_hash( (string) wp_json_encode( array( self::ROUTE, $attachment, $look->query(), $edge, $drawn ) ) );
	}

	/**
	 * Answers a picture: kept, drawn now, or the attachment's own image meanwhile.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$attachment = (int) $request['attachment'];
		$edge       = (int) $request['edge'];
		$look       = PageLook::named( self::text( $request['layout'] ), self::text( $request['theme'] ) );
		$drawn      = (string) $request['v'];
		if ( null === $look || ! hash_equals( self::signature( $attachment, $look, $edge, $drawn ), (string) $request['sig'] ) ) {
			return self::not_found();
		}
		$picture = PagePicture::of( $attachment, $look, $this->connections->load()->connection_id ?? '' );
		if ( null === $picture ) {
			return self::not_found();
		}
		if ( ! hash_equals( $picture->drawn(), $drawn ) ) {
			// An address printed before the picture was drawn again or the store reconnected: never drawn, so it cannot answer another picture.
			return self::stand_in( $picture, $edge );
		}
		$ready = $this->ready( $picture, $edge, $request );
		if ( null !== $ready ) {
			return $ready;
		}
		$option = self::HOLD_OPTION_PREFIX . $picture->name( $edge );
		$held   = OptionLock::take( $option, self::HOLD_SECONDS, time() );
		if ( null === $held ) {
			return self::stand_in( $picture, $edge );
		}
		// Another request may have drawn it, or been refused it, between the look above and the hold.
		$ready = $this->ready( $picture, $edge, $request );
		if ( null !== $ready ) {
			OptionLock::release( $option, $held );
			return $ready;
		}
		$kept = $this->draw( $picture, $edge );
		if ( null === $kept ) {
			// Held on, so the next drawing waits out `HOLD_SECONDS`.
			return self::stand_in( $picture, $edge );
		}
		OptionLock::release( $option, $held );
		return self::file( $kept, $request );
	}

	/**
	 * The answer for a picture kept or refused already; null for one still to draw.
	 *
	 * @param PagePicture     $picture The picture.
	 * @param int             $edge    Its long edge in pixels.
	 * @param WP_REST_Request $request The request.
	 */
	private function ready( PagePicture $picture, int $edge, WP_REST_Request $request ): ?WP_REST_Response {
		$kept = $this->files->kept( $picture, $edge );
		if ( null !== $kept ) {
			return self::file( $kept, $request );
		}
		return $this->files->refused( $picture, $edge ) ? self::stand_in( $picture, $edge ) : null;
	}

	/**
	 * Sends a picture's bytes as they are; the REST server would encode them as JSON.
	 *
	 * @param mixed $served  Whether the answer was sent already.
	 * @param mixed $result  The answer.
	 * @param mixed $request The request.
	 */
	public function serve( mixed $served, mixed $result, mixed $request ): mixed {
		return RawRestAnswer::serve( $served, $result, $request, '/' . Plugin::REST_NAMESPACE . self::ROUTE . '/', self::STAND_IN_CACHE_CONTROL );
	}

	/**
	 * Draws a picture and keeps it; null when Pixonaut did not draw it or
	 * it could not be written. One Pixonaut refused for the look is
	 * remembered.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	private function draw( PagePicture $picture, int $edge ): ?string {
		$context  = array(
			'attachment' => $picture->attachment,
			'source'     => $picture->source,
			'look'       => $picture->look->query(),
			'edge'       => $edge,
		);
		$template = (string) $picture->text( 'template' );
		try {
			$png = $picture->on_photo()
				? $this->pictures->mockup( $template, (string) $picture->text( 'blank' ), (string) $picture->text( 'placement' ), (string) $picture->text( 'view' ), $picture->text( 'variant' ), $edge, $picture->text( 'showcase' ), $picture->text( 'photo' ), $picture->text( 'value_set' ), $picture->print_size(), $picture->look )
				: $this->pictures->preview( $template, $edge, $picture->text( 'showcase' ), $picture->text( 'value_set' ), $picture->look );
		} catch ( ApiException $error ) {
			if ( in_array( $error->status, self::REFUSED_STATUSES, true ) ) {
				$this->files->refuse( $picture, $edge );
				$this->logger->error( 'Pixonaut refused to draw a product picture in the look of the page it is shown on; the page shows it in the template\'s own look.', $context + array( 'error' => $error->errorCode ) );
				return null;
			}
			$this->logger->warning( 'A product picture could not be drawn in the look of the page it is shown on.', $context + array( 'error' => $error->getMessage() ) );
			return null;
		}
		$kept = $this->files->keep( $picture, $edge, $png );
		if ( null === $kept ) {
			$this->logger->warning( 'A product picture drawn in the look of the page it is shown on could not be written to the uploads.', $context );
		}
		return $kept;
	}

	/**
	 * A kept picture's bytes, or `304` to a browser that has them.
	 *
	 * @param string          $file    The kept file.
	 * @param WP_REST_Request $request The request.
	 */
	private static function file( string $file, WP_REST_Request $request ): WP_REST_Response {
		$etag    = '"' . pathinfo( $file, PATHINFO_FILENAME ) . '"';
		$headers = array(
			'Content-Type'           => self::MEDIA_TYPES[ pathinfo( $file, PATHINFO_EXTENSION ) ] ?? 'application/octet-stream',
			'Cache-Control'          => self::CACHE_CONTROL,
			'ETag'                   => $etag,
			'X-Content-Type-Options' => 'nosniff',
		);
		if ( trim( (string) $request->get_header( 'if_none_match' ) ) === $etag ) {
			return new WP_REST_Response( null, RawRestAnswer::STATUS_NOT_MODIFIED, $headers );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the uploads this plugin wrote.
		$body                      = (string) file_get_contents( $file );
		$headers['Content-Length'] = (string) strlen( $body );
		return new WP_REST_Response( $body, RawRestAnswer::STATUS_OK, $headers );
	}

	/**
	 * Sends the browser to the attachment's own image, in the template's own look, for now.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	private static function stand_in( PagePicture $picture, int $edge ): WP_REST_Response {
		$image = wp_get_attachment_image_src( $picture->attachment, array( $edge, $edge ) );
		if ( ! is_array( $image ) ) {
			return self::not_found();
		}
		return new WP_REST_Response(
			null,
			self::STATUS_FOUND,
			array(
				'Location'      => $image[0],
				'Cache-Control' => self::STAND_IN_CACHE_CONTROL,
			)
		);
	}

	private static function not_found(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => 'pixonaut_page_picture_not_found',
				'message' => 'No such picture.',
				'data'    => array( 'status' => self::STATUS_NOT_FOUND ),
			),
			self::STATUS_NOT_FOUND,
			array( 'Cache-Control' => self::STAND_IN_CACHE_CONTROL )
		);
	}

	/**
	 * A text a request names; null for none.
	 *
	 * @param mixed $value The value.
	 */
	private static function text( mixed $value ): ?string {
		return is_string( $value ) && '' !== $value ? $value : null;
	}
}
