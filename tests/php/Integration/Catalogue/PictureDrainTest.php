<?php
/**
 * A long process that runs picture jobs one after another.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Catalogue;

use Pixonaut\WooCommerce\Api\Pictures;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Tests\Support\RecordingLogger;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use stdClass;
use WP_UnitTestCase;

/**
 * A drain runs job after job in one process, as `wp pixonaut pictures
 * drain` does: what each job leaves in reference cycles, such as the HTTP
 * layer's cURL handles, is freed when it ends, and a request that could
 * not be sent says why in the log.
 */
final class PictureDrainTest extends WP_UnitTestCase {

	use PicturedProducts;

	/**
	 * What cURL says when the process has no file left to open a socket with.
	 */
	private const NO_SOCKET = 'cURL error 7: Failed to connect: Too many open files';

	public function set_up(): void {
		parent::set_up();
		$this->set_up_pictures();
	}

	public function tear_down(): void {
		$this->tear_down_pictures();
		parent::tear_down();
	}

	public function test_what_a_job_left_in_a_reference_cycle_is_freed_when_it_ends(): void {
		$freed      = new stdClass();
		$freed->yes = false;
		self::cycle( $freed );
		$this->assertFalse( $freed->yes, 'a cycle outlives its last reference' );

		do_action( 'action_scheduler_after_execute', 0 );

		$this->assertTrue( $freed->yes );
	}

	public function test_a_drawing_pixonaut_could_not_be_reached_for_logs_what_the_http_layer_said(): void {
		$product = $this->product( self::config() );
		$logger  = new RecordingLogger();
		$jobs    = new ProductPictures(
			new Pictures( $this->plugin->pixonaut() ),
			$this->plugin->catalogue(),
			$this->plugin->catalogue_cache(),
			$logger,
			$this->plugin->settings(),
			null,
			static function (): void {
			}
		);
		// A picture that gets no answer is asked for again, as one Pixonaut is still drawing.
		for ( $ask = 0; $ask <= ProductPictures::STILL_DRAWING_ASKS; $ask++ ) {
			$this->recorder->fail( self::NO_SOCKET );
		}

		$jobs->refresh( $product->get_id() );

		$warnings = array_values( array_filter( $logger->entries, static fn ( array $entry ): bool => 'warning' === $entry['level'] ) );
		$this->assertNotSame( array(), $warnings, implode( ' ', array_column( $this->recorder->requests, 'url' ) ) );
		$this->assertSame( ApiException::TRANSPORT_FAILED, $warnings[0]['context']['code'] ?? null );
		$this->assertStringContainsString( 'Too many open files', (string) ( $warnings[0]['context']['transport'] ?? '' ) );
	}

	/**
	 * Leaves an object in a reference cycle that notes in $freed once PHP's
	 * cycle collector frees it, as the HTTP layer's transports are.
	 *
	 * @param stdClass $freed Its `yes` is set when it is freed.
	 */
	private static function cycle( stdClass $freed ): void {
		$held       = new class( $freed ) {
			public ?object $self = null;

			/**
			 * @param stdClass $freed Its `yes` is set when it is freed.
			 */
			public function __construct( private readonly stdClass $freed ) {
			}

			public function __destruct() {
				$this->freed->yes = true;
			}
		};
		$held->self = $held;
	}
}
