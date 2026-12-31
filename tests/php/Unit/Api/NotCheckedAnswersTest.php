<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit\Api;

use Pixonaut\WooCommerce\Api\BatchClient;
use Pixonaut\WooCommerce\Api\NotCheckedAnswers;
use Pixonaut\WooCommerce\Catalogue\PixonautRefusal;
use Pixonaut\WooCommerce\Tests\Unit\TestCase;
use Pixonaut\WooCommerce\Vendor\Nyholm\Psr7\Request;
use Pixonaut\WooCommerce\Vendor\Nyholm\Psr7\Response;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Http\ErrorMapper;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Http\Operation;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\RequestInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\ResponseInterface;

/**
 * An answer that says by its status alone that Pixonaut did not check the
 * request (too many requests, or a gateway that could not reach it) is
 * read as such, whatever page our edge or Cloudflare put in its body: the
 * product is not checked, rather than refused.
 */
final class NotCheckedAnswersTest extends TestCase {

	private const HTML = '<!DOCTYPE html><html><body>Too many requests</body></html>';

	private const RETRY_AFTER = '30';

	public function test_a_foreign_429_is_too_many_requests_and_keeps_its_wait(): void {
		$headers = array(
			'content-type' => 'text/html',
			'retry-after'  => self::RETRY_AFTER,
		);
		$answer  = self::through( new Response( 429, $headers, self::HTML ) );
		$error   = self::mapped( $answer );
		$this->assertSame( 429, $error->status );
		$this->assertSame( 'rate_limited', $error->errorCode );
		$this->assertSame( (int) self::RETRY_AFTER, $error->retryAfter );
		$this->assertTrue( PixonautRefusal::passes( $error->errorCode ) );
	}

	/**
	 * @return list<array{int}>
	 */
	public static function gateway_statuses(): array {
		return array( array( 502 ), array( 503 ), array( 504 ) );
	}

	/**
	 * @dataProvider gateway_statuses
	 *
	 * @param int $status A gateway's status.
	 */
	public function test_a_foreign_gateway_failure_is_pixonaut_unreachable( int $status ): void {
		$error = self::mapped( self::through( new Response( $status, array( 'content-type' => 'text/html' ), self::HTML ) ) );
		$this->assertSame( $status, $error->status );
		$this->assertSame( ApiException::TRANSPORT_FAILED, $error->errorCode );
		$this->assertTrue( PixonautRefusal::passes( $error->errorCode ) );
	}

	public function test_pixonauts_own_error_and_other_statuses_pass_on_as_they_came(): void {
		$own = new Response( 503, array( 'content-type' => 'application/json' ), '{"error":"print_box_unavailable","retryable":true}' );
		$this->assertSame( 'print_box_unavailable', self::mapped( self::through( $own ) )->errorCode );
		$other = new Response( 500, array( 'content-type' => 'text/html' ), self::HTML );
		$this->assertSame( self::HTML, (string) self::through( $other )->getBody() );
		$this->assertSame( ApiException::UNEXPECTED_RESPONSE, self::mapped( self::through( $other ) )->errorCode );
	}

	public function test_a_batch_is_read_the_same_way(): void {
		$client  = new NotCheckedAnswers( self::answering( new Response( 429, array(), self::HTML ) ) );
		$answers = $client->send_all( array( new Request( 'GET', 'https://api.example/v1/blanks/b' ) ) );
		$this->assertInstanceOf( ResponseInterface::class, $answers[0] );
		$this->assertSame( 'rate_limited', self::mapped( $answers[0] )->errorCode );
	}

	private static function through( ResponseInterface $response ): ResponseInterface {
		return ( new NotCheckedAnswers( self::answering( $response ) ) )->sendRequest( new Request( 'GET', 'https://api.example/v1/blanks/b' ) );
	}

	private static function mapped( ResponseInterface $response ): ApiException {
		$headers = array();
		foreach ( array_keys( $response->getHeaders() ) as $name ) {
			$headers[ strtolower( (string) $name ) ] = $response->getHeaderLine( (string) $name );
		}
		return ErrorMapper::fromResponse( new Operation( 'blanks.get', 'GET', '/v1/blanks/{id}' ), $response->getStatusCode(), $headers, (string) $response->getBody(), time() );
	}

	private static function answering( ResponseInterface $response ): BatchClient {
		return new class( $response ) implements BatchClient {

			public function __construct( private readonly ResponseInterface $response ) {
			}

			public function sendRequest( RequestInterface $request ): ResponseInterface {
				return $this->response;
			}

			public function send_all( array $requests ): array {
				return array_map( fn (): ResponseInterface => $this->response, $requests );
			}
		};
	}
}
