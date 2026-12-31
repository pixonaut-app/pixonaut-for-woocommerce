<?php
/**
 * Answers whose status alone says Pixonaut did not check the request.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api;

use Pixonaut\WooCommerce\Vendor\Nyholm\Psr7\Stream;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Generated\ErrorCode;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\RequestInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Wraps the SDK's client. A 429, 502, 503 or 504 says by its status alone
 * that Pixonaut did not check the request: it was sent too many, or a
 * gateway in front of it could not reach it. When the body is not one of
 * Pixonaut's own errors, such as a page our edge or Cloudflare answered,
 * the SDK would read it as `unexpected_response`, a refusal that makes a
 * product unsellable. Such a body is replaced with Pixonaut's own error for
 * the status, `rate_limited` or `transport_failed`, which every check reads
 * as not checked, and checks again; the status and headers (a
 * `Retry-After` among them) are kept. Every other answer passes on as it
 * came.
 */
final class NotCheckedAnswers implements BatchClient {

	private const TOO_MANY_REQUESTS = 429;

	/**
	 * A gateway's statuses for an upstream it could not reach, or that did
	 * not answer in time.
	 */
	private const GATEWAY_FAILURES = array( 502, 503, 504 );

	/**
	 * The bytes read of a body to tell whether it is Pixonaut's error; one
	 * of those is a short JSON object.
	 */
	private const BODY_READ_BYTES = 8192;

	/**
	 * @param BatchClient $http The client sending the requests.
	 */
	public function __construct( private readonly BatchClient $http ) {
	}

	/**
	 * @param RequestInterface $request The request.
	 */
	public function sendRequest( RequestInterface $request ): ResponseInterface {
		return self::read( $this->http->sendRequest( $request ) );
	}

	/**
	 * @param RequestInterface[] $requests Requests without a body.
	 * @phpstan-param list<RequestInterface> $requests
	 */
	public function send_all( array $requests ): array {
		return array_map(
			static fn ( $answer ) => $answer instanceof ResponseInterface ? self::read( $answer ) : $answer,
			$this->http->send_all( $requests )
		);
	}

	/**
	 * The answer, with Pixonaut's own error for its status in place of a
	 * foreign body.
	 *
	 * @param ResponseInterface $response The answer as it came.
	 */
	private static function read( ResponseInterface $response ): ResponseInterface {
		$status = $response->getStatusCode();
		if ( self::TOO_MANY_REQUESTS === $status ) {
			$code = ErrorCode::RATE_LIMITED;
		} elseif ( in_array( $status, self::GATEWAY_FAILURES, true ) ) {
			$code = ApiException::TRANSPORT_FAILED;
		} else {
			return $response;
		}
		$body = self::peek( $response );
		if ( null !== $body && self::is_pixonaut_error( $body ) ) {
			return $response;
		}
		$error = (string) wp_json_encode(
			array(
				'error'     => $code,
				'message'   => 'Pixonaut did not check the request: ' . $status . ' from a gateway.',
				'retryable' => true,
			)
		);
		return $response->withBody( Stream::create( $error ) )->withHeader( 'content-type', 'application/json' );
	}

	/**
	 * The start of a body, put back where it was; null when it cannot be
	 * read again, which is then replaced as a foreign one.
	 *
	 * @param ResponseInterface $response The answer.
	 */
	private static function peek( ResponseInterface $response ): ?string {
		$stream = $response->getBody();
		if ( ! $stream->isSeekable() || ! $stream->isReadable() ) {
			return null;
		}
		try {
			$position = $stream->tell();
			$stream->rewind();
			try {
				return $stream->read( self::BODY_READ_BYTES );
			} finally {
				$stream->seek( $position );
			}
		} catch ( RuntimeException $failure ) {
			return null;
		}
	}

	/**
	 * Whether a body is one of Pixonaut's errors: a JSON object with an
	 * `error` string.
	 *
	 * @param string $body Response body.
	 */
	private static function is_pixonaut_error( string $body ): bool {
		$decoded = json_decode( $body, true );
		return is_array( $decoded ) && ! array_is_list( $decoded ) && isset( $decoded['error'] ) && is_string( $decoded['error'] );
	}
}
