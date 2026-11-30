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
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;

/**
 * Wraps the SDK's client. A failed answer that is not one of Pixonaut's own
 * errors, such as a page from Cloudflare in front of it, becomes
 * `unexpected_response`, and the SDK keeps only the start of its body. So
 * this logs what lets the failure be found on the far side: Cloudflare's Ray
 * ID from the `cf-ray` header and from the body, the request's method and
 * path, how long it took, and the `server`, `cf-cache-status` and
 * `content-type` headers. It logs no query, no body and no other header, so
 * neither a key nor customer data. Every answer passes on unchanged.
 */
final class UnexpectedAnswerLog implements BatchClient {

	/**
	 * Lowest status of an answer that is not a success.
	 */
	private const FAILURE_STATUS_MIN = 400;

	/**
	 * Cloudflare's error pages end with "Cloudflare Ray ID: <strong>…</strong>";
	 * the ID is 16 hexadecimal digits.
	 */
	private const BODY_RAY_ID = '/Ray ID:?\s*(?:<[^>]*>\s*)*([0-9a-f]{16})\b/i';

	/**
	 * Longest header value kept; the ones logged are short.
	 */
	private const HEADER_MAX_CHARS = 200;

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
		if ( $status < self::FAILURE_STATUS_MIN ) {
			return;
		}
		$body = (string) $response->getBody();
		$response->getBody()->rewind();
		if ( self::is_pixonaut_error( $body ) ) {
			return;
		}
		$ended ??= ( $this->clock )();
		$context = array(
			'method'          => $request->getMethod(),
			'path'            => RequestLog::redact( $request->getUri()->getPath() ),
			'status'          => $status,
			'duration_ms'     => (int) round( ( $ended - $started ) * self::MILLISECONDS_PER_SECOND ),
			'cf_ray'          => self::header( $response, 'cf-ray' ),
			'body_ray_id'     => 1 === preg_match( self::BODY_RAY_ID, $body, $match ) ? strtolower( $match[1] ) : '',
			'server'          => self::header( $response, 'server' ),
			'cf_cache_status' => self::header( $response, 'cf-cache-status' ),
			'content_type'    => self::header( $response, 'content-type' ),
			'request_id'      => self::header( $response, RequestLog::REQUEST_ID_HEADER ),
		);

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
	 * A response header's value, fit for one log line; empty when absent.
	 *
	 * @param ResponseInterface $response The answer.
	 * @param string            $name     Header name.
	 */
	private static function header( ResponseInterface $response, string $name ): string {
		$value = (string) preg_replace( '/[[:cntrl:]]+/', ' ', $response->getHeaderLine( $name ) );
		return RequestLog::redact( mb_substr( $value, 0, self::HEADER_MAX_CHARS ) );
	}
}
