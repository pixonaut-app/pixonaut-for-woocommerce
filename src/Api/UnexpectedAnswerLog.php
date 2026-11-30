<?php
/**
 * Logs what identifies an answer that did not come from Pixonaut.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api;

use Closure;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\RequestInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\ResponseInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\StreamInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Wraps the SDK's client. A failed answer that is not one of Pixonaut's own
 * errors, such as a page from Cloudflare in front of it, becomes
 * `unexpected_response`, and the SDK keeps only the start of its body. So
 * this logs what lets the failure be found on the far side: Cloudflare's Ray
 * ID from the `cf-ray` header and from the body, the request's method and
 * path, how long it took, and the `server`, `cf-cache-status`, `content-type`
 * and `X-Request-Id` headers.
 *
 * It logs no query, no body and no other header, and a logged header only
 * when its value has the shape that header has, so neither a key nor
 * customer data a proxy echoes. Every answer passes on as it came, its body
 * where it was: one that cannot be read again is not read.
 */
final class UnexpectedAnswerLog implements BatchClient {

	/**
	 * The statuses the SDK takes as a success; it maps every other one to an error.
	 */
	private const SUCCESS_MIN = 200;

	private const SUCCESS_MAX = 299;

	/**
	 * How much of a body is read for its Ray ID and whether it is a Pixonaut
	 * error. Cloudflare's error pages are under 10 KB, Pixonaut's errors far
	 * smaller.
	 */
	private const BODY_READ_BYTES = 65536;

	/**
	 * Cloudflare's error pages end with "Cloudflare Ray ID: <strong>…</strong>";
	 * the ID is 16 hexadecimal digits.
	 */
	private const BODY_RAY_ID = '/Ray ID:?\s*(?:<[^>]*>\s*)*([0-9a-f]{16})\b/i';

	/**
	 * Each header logged, under its context key, with the shape its value
	 * must have to be logged.
	 */
	private const HEADERS = array(
		// The Ray ID and the data centre's airport code, e.g. `8e9f0a1b2c3d4e5f-ARN`.
		'cf_ray'          => array( 'cf-ray', '/^[0-9a-f]{16}(?:-[A-Z]{3})?$/Di' ),
		// A product name and version, e.g. `cloudflare` or `nginx/1.27.0`.
		'server'          => array( 'server', '/^[A-Za-z][A-Za-z0-9._\/-]{0,63}$/D' ),
		// One word, e.g. `DYNAMIC`.
		'cf_cache_status' => array( 'cf-cache-status', '/^[A-Za-z_-]{1,32}$/D' ),
		// A media type with an optional charset, e.g. `text/html; charset=UTF-8`.
		'content_type'    => array( 'content-type', '/^[a-z0-9.+-]{1,32}\/[a-z0-9.+-]{1,64}(?:;\s*charset=[A-Za-z0-9_-]{1,32})?$/Di' ),
		// Pixonaut's request id: letters, digits, `_` and `-`.
		'request_id'      => array( RequestLog::REQUEST_ID_HEADER, '/^[A-Za-z0-9_-]{1,128}$/D' ),
	);

	/**
	 * Logged in place of a header value of another shape than expected.
	 */
	public const NOT_LOGGED = '[not logged]';

	private const MILLISECONDS_PER_SECOND = 1000;

	private readonly Closure $clock;

	/**
	 * @param BatchClient     $http   The client that sends.
	 * @param LoggerInterface $logger Where an unexpected answer is logged.
	 * @param Closure|null    $clock  `fn(): float` seconds; `microtime( true )` when null.
	 */
	public function __construct( private readonly BatchClient $http, private readonly LoggerInterface $logger, ?Closure $clock = null ) {
		$this->clock = $clock ?? static fn (): float => microtime( true );
	}

	/**
	 * @param RequestInterface $request The request.
	 */
	public function sendRequest( RequestInterface $request ): ResponseInterface {
		$started  = ( $this->clock )();
		$response = $this->http->sendRequest( $request );
		$this->check( $request, $response, $started );
		return $response;
	}

	/**
	 * The requests go out together, so each answer is logged with how long
	 * the whole batch took.
	 *
	 * @param RequestInterface[] $requests Requests without a body.
	 * @phpstan-param list<RequestInterface> $requests
	 */
	public function send_all( array $requests ): array {
		$started = ( $this->clock )();
		$answers = $this->http->send_all( $requests );
		$ended   = null;
		foreach ( $answers as $index => $answer ) {
			if ( $answer instanceof ResponseInterface && isset( $requests[ $index ] ) ) {
				$ended ??= ( $this->clock )();
				$this->check( $requests[ $index ], $answer, $started, $ended );
			}
		}
		return $answers;
	}

	/**
	 * @param RequestInterface  $request  The request.
	 * @param ResponseInterface $response Its answer.
	 * @param float             $started  When it was sent.
	 * @param float|null        $ended    When the answer was in; now when null.
	 */
	private function check( RequestInterface $request, ResponseInterface $response, float $started, ?float $ended = null ): void {
		$status = $response->getStatusCode();
		if ( $status >= self::SUCCESS_MIN && $status <= self::SUCCESS_MAX ) {
			return;
		}
		$body = self::peek( $response->getBody() );
		if ( null !== $body && self::is_pixonaut_error( $body ) ) {
			return;
		}
		$ended ??= ( $this->clock )();
		$context = array(
			'method'          => $request->getMethod(),
			'path'            => RequestLog::redact( $request->getUri()->getPath() ),
			'status'          => $status,
			'duration_ms'     => (int) round( ( $ended - $started ) * self::MILLISECONDS_PER_SECOND ),
			'cf_ray'          => '',
			'body_ray_id'     => null !== $body && 1 === preg_match( self::BODY_RAY_ID, $body, $match ) ? strtolower( $match[1] ) : '',
			'server'          => '',
			'cf_cache_status' => '',
			'content_type'    => '',
			'request_id'      => '',
		);
		foreach ( self::HEADERS as $key => [ $name, $shape ] ) {
			$context[ $key ] = self::header( $response, $name, $shape );
		}

		$ray = '' !== $context['body_ray_id'] ? $context['body_ray_id'] : $context['cf_ray'];
		$this->logger->error(
			sprintf(
				'Pixonaut %s %s answered %d (%s) after %d ms, not with a Pixonaut error. Ray ID %s, server %s.',
				$context['method'],
				$context['path'],
				$status,
				'' === $context['content_type'] ? 'no content type' : $context['content_type'],
				$context['duration_ms'],
				'' === $ray ? 'none' : $ray,
				'' === $context['server'] ? 'not named' : $context['server']
			),
			$context
		);
	}

	/**
	 * The start of a body, read without moving it: null when it cannot be
	 * put back where it was, or fails to read, which the SDK then meets as
	 * it would have.
	 *
	 * @param StreamInterface $stream The body.
	 */
	private static function peek( StreamInterface $stream ): ?string {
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
	 * Whether a body is one of Pixonaut's errors: a JSON object with an `error`
	 * string, which the SDK maps and logs itself.
	 *
	 * @param string $body Response body.
	 */
	private static function is_pixonaut_error( string $body ): bool {
		$decoded = json_decode( $body, true );
		return is_array( $decoded ) && ! array_is_list( $decoded ) && isset( $decoded['error'] ) && is_string( $decoded['error'] );
	}

	/**
	 * A response header's value when it has the expected shape; empty when
	 * absent, `NOT_LOGGED` otherwise.
	 *
	 * @param ResponseInterface $response The answer.
	 * @param string            $name     Header name.
	 * @param string            $shape    Pattern its value must match.
	 */
	private static function header( ResponseInterface $response, string $name, string $shape ): string {
		$value = $response->getHeaderLine( $name );
		if ( '' === $value ) {
			return '';
		}
		return 1 === preg_match( $shape, $value ) ? $value : self::NOT_LOGGED;
	}
}
