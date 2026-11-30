<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Unit\Api;

use Pixonaut\WooCommerce\Api\BatchClient;
use Pixonaut\WooCommerce\Api\NetworkFailure;
use Pixonaut\WooCommerce\Api\UnexpectedAnswerLog;
use Pixonaut\WooCommerce\Tests\Support\RecordingLogger;
use Pixonaut\WooCommerce\Tests\Support\ScriptedClient;
use Pixonaut\WooCommerce\Tests\Unit\FakeOptions;
use Pixonaut\WooCommerce\Tests\Unit\TestCase;
use Pixonaut\WooCommerce\Vendor\Nyholm\Psr7\Request;
use Pixonaut\WooCommerce\Vendor\Nyholm\Psr7\Response;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\RequestInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\ResponseInterface;
use Pixonaut\WooCommerce\Vendor\Psr\Http\Message\StreamInterface;

final class UnexpectedAnswerLogTest extends TestCase {

	use FakeOptions;

	private const RAY_ID = '8e9f0a1b2c3d4e5f';

	private const CF_RAY = self::RAY_ID . '-ARN';

	/**
	 * Cloudflare's 520 page puts the Ray ID near its end, past what the SDK keeps of a body.
	 */
	private const PADDING_BYTES = 4000;

	private const STARTED_AT = 1000.0;

	private const TOOK_SECONDS = 1.25;

	private const TOOK_MS = 1250;

	/**
	 * The SDK sends a request once; the caller sends it again.
	 */
	private const SENDS = 2;

	protected function setUp(): void {
		parent::setUp();
		$this->fake_options();
	}

	private static function cloudflare_520(): ResponseInterface {
		$body = '<!DOCTYPE html><html><head><title>pixonaut.com | 520: Web server is returning an unknown error</title></head><body>'
			. str_repeat( ' ', self::PADDING_BYTES )
			. '<span class="my-3">Cloudflare Ray ID: <strong class="font-semibold">' . self::RAY_ID . '</strong></span></body></html>';
		return new Response(
			520,
			array(
				'content-type'    => 'text/html; charset=UTF-8',
				'server'          => 'cloudflare',
				'cf-ray'          => self::CF_RAY,
				'cf-cache-status' => 'DYNAMIC',
				'set-cookie'      => '__cf_bm=secret; path=/',
			),
			$body
		);
	}

	/**
	 * A client answering every request with the given responses in turn.
	 *
	 * @param list<ResponseInterface|NetworkFailure|null> $answers Null for a network failure.
	 */
	private static function answering( array $answers ): BatchClient {
		return new class( $answers ) implements BatchClient {

			/**
			 * @param list<ResponseInterface|NetworkFailure|null> $answers Answers in turn.
			 */
			public function __construct( private array $answers ) {
			}

			public function sendRequest( RequestInterface $request ): ResponseInterface {
				$answer = array_shift( $this->answers );
				if ( ! $answer instanceof ResponseInterface ) {
					throw new NetworkFailure( $request, 'cURL error 28' );
				}
				return $answer;
			}

			public function send_all( array $requests ): array {
				return array_map(
					function ( RequestInterface $request ) {
						$answer = array_shift( $this->answers );
						return $answer instanceof ResponseInterface ? $answer : new NetworkFailure( $request, 'cURL error 28' );
					},
					$requests
				);
			}
		};
	}

	private static function clock(): \Closure {
		$times = array( self::STARTED_AT, self::STARTED_AT + self::TOOK_SECONDS );
		return static function () use ( &$times ): float {
			return array_shift( $times ) ?? self::STARTED_AT;
		};
	}

	public function test_an_unexpected_answer_logs_its_ray_id_headers_path_and_duration(): void {
		$logger   = new RecordingLogger();
		$log      = new UnexpectedAnswerLog( self::answering( array( self::cloudflare_520() ) ), $logger, self::clock() );
		$response = $log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/mockup.png?blankId=b1&variant=red', array( 'Authorization' => 'Bearer ik_live_secret' ) ) );

		$this->assertSame( 520, $response->getStatusCode() );
		$this->assertCount( 1, $logger->entries );
		$entry = $logger->entries[0];
		$this->assertSame( 'error', $entry['level'] );
		$this->assertStringContainsString( 'GET /v1/t/tee%401/mockup.png', $entry['message'] );
		$this->assertStringContainsString( 'Ray ID ' . self::RAY_ID, $entry['message'] );
		$this->assertSame(
			array(
				'method'          => 'GET',
				'path'            => '/v1/t/tee%401/mockup.png',
				'status'          => 520,
				'duration_ms'     => self::TOOK_MS,
				'cf_ray'          => self::CF_RAY,
				'body_ray_id'     => self::RAY_ID,
				'server'          => 'cloudflare',
				'cf_cache_status' => 'DYNAMIC',
				'content_type'    => 'text/html; charset=UTF-8',
				'request_id'      => '',
			),
			$entry['context']
		);
		$logged = (string) json_encode( $entry ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WordPress in the unit suite.
		$this->assertStringNotContainsString( 'ik_live_secret', $logged );
		$this->assertStringNotContainsString( '__cf_bm', $logged );
		$this->assertStringNotContainsString( 'variant=red', $logged );
	}

	public function test_a_key_in_the_path_is_redacted(): void {
		$logger = new RecordingLogger();
		$log    = new UnexpectedAnswerLog( self::answering( array( new Response( 502, array(), 'Bad gateway' ) ) ), $logger, self::clock() );

		$log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/designer-links/link_abc123' ) );

		$this->assertSame( '/v1/designer-links/link_[redacted]', $logger->entries[0]['context']['path'] );
		$this->assertSame( '', $logger->entries[0]['context']['cf_ray'] );
		$this->assertSame( '', $logger->entries[0]['context']['body_ray_id'] );
	}

	public function test_a_success_a_pixonaut_error_and_no_answer_log_nothing(): void {
		$logger  = new RecordingLogger();
		$log     = new UnexpectedAnswerLog(
			self::answering(
				array(
					new Response( 200, array( 'content-type' => 'image/png' ), 'png' ),
					new Response( 503, array( 'content-type' => 'application/json' ), '{"error":"unavailable","retryable":true}' ),
					null,
				)
			),
			$logger,
			self::clock()
		);
		$request = new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/preview.png' );

		$log->sendRequest( $request );
		$log->sendRequest( $request );
		try {
			$log->sendRequest( $request );
			$this->fail( 'No answer should pass on as a network failure.' );
		} catch ( NetworkFailure $failure ) {
			$this->assertSame( 'cURL error 28', $failure->getMessage() );
		}

		$this->assertSame( array(), $logger->entries );
	}

	public function test_a_batch_logs_each_unexpected_answer_and_passes_every_answer_on(): void {
		$logger  = new RecordingLogger();
		$log     = new UnexpectedAnswerLog( self::answering( array( new Response( 200 ), self::cloudflare_520(), null ) ), $logger, self::clock() );
		$request = new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/mockup.png' );

		$answers = $log->send_all( array( $request, $request, $request ) );

		$this->assertSame( 200, $answers[0] instanceof ResponseInterface ? $answers[0]->getStatusCode() : 0 );
		$this->assertSame( 520, $answers[1] instanceof ResponseInterface ? $answers[1]->getStatusCode() : 0 );
		$this->assertInstanceOf( NetworkFailure::class, $answers[2] );
		$this->assertCount( 1, $logger->entries );
		$this->assertSame( self::RAY_ID, $logger->entries[0]['context']['body_ray_id'] );
		$this->assertSame( self::TOOK_MS, $logger->entries[0]['context']['duration_ms'] );
	}

	public function test_each_send_of_a_520_through_the_sdk_fails_as_before_and_logs_its_ray_id(): void {
		$http   = new ScriptedClient();
		$logger = new RecordingLogger();
		$sdk    = $http->pixonaut( logger: $logger )->sdk();
		$call   = $sdk->prepare(
			'templates.mockup.get',
			array( 'id' => 'tee@1' ),
			array(
				'blankId'     => 'b1',
				'placementId' => 'front',
				'viewId'      => 'v1',
			)
		);

		for ( $send = 0; $send < self::SENDS; ++$send ) {
			$http->off_spec( self::cloudflare_520() );
			try {
				$sdk->send( $call );
				$this->fail( 'A 520 should fail.' );
			} catch ( ApiException $error ) {
				$this->assertSame( 520, $error->status );
				$this->assertSame( ApiException::UNEXPECTED_RESPONSE, $error->errorCode );
				$this->assertTrue( $error->retryable );
			}
		}

		$this->assertCount( self::SENDS, $http->sent );
		$logged = array_values( array_filter( $logger->entries, static fn ( array $entry ): bool => isset( $entry['context']['body_ray_id'] ) ) );
		$this->assertCount( self::SENDS, $logged );
		foreach ( $logged as $entry ) {
			$this->assertSame( self::RAY_ID, $entry['context']['body_ray_id'] );
			$this->assertSame( 'GET', $entry['context']['method'] );
		}
	}

	public function test_a_header_of_another_shape_is_not_logged(): void {
		$logger = new RecordingLogger();
		$answer = new Response(
			502,
			array(
				'server'       => 'proxy for jane@example.com',
				'x-request-id' => 'Bearer sk_live_abc',
				'cf-ray'       => 'not-a-ray',
				'content-type' => 'text/html; name=jane@example.com',
			),
			'Bad gateway'
		);
		$log    = new UnexpectedAnswerLog( self::answering( array( $answer ) ), $logger, self::clock() );

		$log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/preview.png' ) );

		$context = $logger->entries[0]['context'];
		foreach ( array( 'server', 'request_id', 'cf_ray', 'content_type' ) as $key ) {
			$this->assertSame( UnexpectedAnswerLog::NOT_LOGGED, $context[ $key ], $key );
		}
		$logged = (string) json_encode( $logger->entries[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WordPress in the unit suite.
		$this->assertStringNotContainsString( 'jane@example.com', $logged );
		$this->assertStringNotContainsString( 'sk_live', $logged );
	}

	public function test_a_redirect_is_logged_as_the_sdk_fails_it_too(): void {
		$logger = new RecordingLogger();
		$log    = new UnexpectedAnswerLog( self::answering( array( new Response( 302, array( 'location' => 'https://elsewhere.test/' ), '' ) ) ), $logger, self::clock() );

		$log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/preview.png' ) );

		$this->assertSame( 302, $logger->entries[0]['context']['status'] );
	}

	public function test_the_body_is_left_where_it_was(): void {
		$logger   = new RecordingLogger();
		$log      = new UnexpectedAnswerLog( self::answering( array( self::cloudflare_520() ) ), $logger, self::clock() );
		$response = $log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/mockup.png' ) );

		$this->assertSame( 0, $response->getBody()->tell() );
		$this->assertStringContainsString( self::RAY_ID, (string) $response->getBody() );
	}

	public function test_a_body_that_cannot_be_read_again_is_not_read_and_passes_on(): void {
		$stream = $this->createMock( StreamInterface::class );
		$stream->method( 'isSeekable' )->willReturn( false );
		$stream->method( 'isReadable' )->willReturn( true );
		$stream->expects( $this->never() )->method( 'read' );
		$stream->expects( $this->never() )->method( 'rewind' );
		$stream->expects( $this->never() )->method( '__toString' );
		$answer = ( new Response( 520, array( 'cf-ray' => self::CF_RAY ) ) )->withBody( $stream );
		$logger = new RecordingLogger();
		$log    = new UnexpectedAnswerLog( self::answering( array( $answer ) ), $logger, self::clock() );

		$this->assertSame( $answer, $log->sendRequest( new Request( 'GET', 'https://api.pixonaut.test/v1/t/tee%401/mockup.png' ) ) );
		$this->assertSame( self::CF_RAY, $logger->entries[0]['context']['cf_ray'] );
		$this->assertSame( '', $logger->entries[0]['context']['body_ray_id'] );
	}

	public function test_a_body_that_fails_to_read_passes_on_to_the_sdk(): void {
		$stream = $this->createMock( StreamInterface::class );
		$stream->method( 'isSeekable' )->willReturn( true );
		$stream->method( 'isReadable' )->willReturn( true );
		$stream->method( 'read' )->willThrowException( new \RuntimeException( 'Connection reset' ) );
		$answer = ( new Response( 520 ) )->withBody( $stream );
		$logger = new RecordingLogger();
		$log    = new UnexpectedAnswerLog( self::answering( array( new Response( 200 ), $answer ) ), $logger, self::clock() );
		$batch  = array( new Request( 'GET', 'https://api.pixonaut.test/a' ), new Request( 'GET', 'https://api.pixonaut.test/b' ) );

		$answers = $log->send_all( $batch );

		$this->assertSame( $answer, $answers[1] );
		$this->assertSame( '', $logger->entries[0]['context']['body_ray_id'] );
	}
}
