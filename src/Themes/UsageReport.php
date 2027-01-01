<?php
/**
 * Tells Pixonaut which template versions, layouts and themes each product sells.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Admin\TrashedProducts;
use Pixonaut\WooCommerce\Connection\ConnectionStore;
use Pixonaut\WooCommerce\Catalogue\WaitingJob;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Generated\ErrorCode;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Pixonaut as Sdk;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WC_Product;

/**
 * Pixonaut keeps, per store product, the template version each side sells
 * and the layouts and themes it sells and excludes, so a member sees where a
 * template is sold before changing, retiring or deleting it
 * (`PUT /v1/connect/template-usage`). Each product listed replaces what was
 * reported for it; one listed with no sides (not personalised any more,
 * trashed, deleted) is dropped.
 *
 * Products whose looks were worked out are queued, and sent together
 * `DELAY_SECONDS` later, at most `MAX_PRODUCTS` a request. Pixonaut slowing
 * the store down sends them later; one without the route yet keeps them for
 * the next report.
 */
final class UsageReport {

	/**
	 * Action Scheduler hook sending the queued products.
	 */
	public const ACTION = 'pixonaut_wc_themes_usage_report';

	public const GROUP = Schema::ACTION_GROUP;

	/**
	 * Option holding the ids of the products waiting to be reported.
	 */
	public const PENDING_OPTION = Schema::TEMPLATE_USAGE_PENDING_OPTION;

	/**
	 * How long after a product is queued the report is sent, so the
	 * products of one change go in one request.
	 */
	public const DELAY_SECONDS = 30;

	/**
	 * Products one request lists at most, as Pixonaut takes them.
	 */
	public const MAX_PRODUCTS = 500;

	/**
	 * Sides one product lists at most, as Pixonaut takes them.
	 */
	public const MAX_SIDES = 16;

	/**
	 * The longest product name, side name and id Pixonaut takes.
	 */
	public const MAX_NAME_LENGTH = 200;

	public const MAX_SIDE_LENGTH = 64;

	/**
	 * Layouts or themes one product lists sold or excluded, at most.
	 */
	public const MAX_LOOKS = 200;

	/**
	 * How long a report Pixonaut could not take now waits to be sent again.
	 */
	public const RETRY_SECONDS = 600; // Ten minutes.

	/**
	 * How long a report waits for a Pixonaut that has no route for it yet.
	 */
	public const NOT_TAKEN_RETRY_SECONDS = 86400; // A day.

	private const OPERATION = 'connectedStore.reportTemplateUsage';

	/**
	 * The status of a Pixonaut that has no route for the report yet.
	 */
	private const NOT_TAKEN = 404;

	/**
	 * Pixonaut's refusal of a side naming a version it never published.
	 */
	private const TEMPLATE_NOT_FOUND = 'template_not_found';

	/**
	 * @param ConnectionStore $store  Whether the store is connected.
	 * @param Sdk             $api    Sends the report.
	 * @param LoggerInterface $logger Logs a report Pixonaut refused.
	 */
	public function __construct(
		private readonly ConnectionStore $store,
		private readonly Sdk $api,
		private readonly LoggerInterface $logger,
	) {
	}

	public function register(): void {
		add_action( self::ACTION, array( $this, 'send' ), 10, 0 );
		add_action( 'pixonaut_wc_connection_disconnected', array( $this, 'forget' ), 10, 0 );
	}

	/**
	 * Queues a product to be reported, and the report unless one waits.
	 *
	 * @param int $product_id A product.
	 */
	public function queue( int $product_id ): void {
		$pending = self::pending();
		if ( ! in_array( $product_id, $pending, true ) ) {
			$pending[] = $product_id;
			update_option( self::PENDING_OPTION, $pending, false );
		}
		// A report being sent does not count: it may have read the product before this change.
		if ( function_exists( 'as_schedule_single_action' ) && ! WaitingJob::exists( self::ACTION, array(), self::GROUP ) ) {
			as_schedule_single_action( time() + self::DELAY_SECONDS, self::ACTION, array(), self::GROUP );
		}
	}

	/**
	 * Stops reporting: the store disconnected, and Pixonaut dropped its reports.
	 */
	public function forget(): void {
		delete_option( self::PENDING_OPTION );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::ACTION, array(), self::GROUP );
		}
	}

	/**
	 * Sends the products waiting, `MAX_PRODUCTS` a request, and forgets
	 * each sent. A product naming a version Pixonaut does not know is left
	 * out, and logged.
	 */
	public function send(): void {
		if ( null === $this->store->load() ) {
			return;
		}
		$batches = array_chunk( self::pending(), self::MAX_PRODUCTS );
		foreach ( $batches as $i => $batch ) {
			// Out of the queue before it is read, so a product changed while its report is sent is queued again.
			$this->forget_sent( $batch );
			$products = array_map( array( self::class, 'product' ), $batch );
			while ( array() !== $products ) {
				try {
					$this->api->call( self::OPERATION, array(), array(), array( 'products' => $products ) );
					break;
				} catch ( ApiException $e ) {
					$unknown = self::TEMPLATE_NOT_FOUND === $e->errorCode ? $this->unknown_template( $e ) : null;
					$kept    = null === $unknown ? $products : array_values( array_filter( $products, fn ( array $product ): bool => $this->keeps( $product, $unknown ) ) );
					if ( count( $kept ) < count( $products ) ) {
						$products = $kept;
						continue;
					}
					// Not sent: this batch and the ones after it wait for the next try.
					$this->requeue( array_merge( $batch, ...array_slice( $batches, $i + 1 ) ) );
					$this->later( $e );
					return;
				}
			}
		}
	}

	/**
	 * Puts products back in the queue, with those queued meanwhile.
	 *
	 * @param int[] $product_ids Products not reported.
	 * @phpstan-param list<int> $product_ids
	 */
	private function requeue( array $product_ids ): void {
		update_option( self::PENDING_OPTION, array_values( array_unique( array_merge( $product_ids, self::pending() ) ) ), false );
	}

	/**
	 * What the report says of a product.
	 *
	 * @param int $product_id A product.
	 * @return array{storeProductId: string, name: string, sides: list<array{side: string, templateId: string}>, layouts: array{sold: list<string>, excluded: list<string>}, themes: array{sold: list<string>, excluded: list<string>}}
	 */
	public static function product( int $product_id ): array {
		$product = wc_get_product( $product_id );
		$name    = $product instanceof WC_Product ? trim( $product->get_name() ) : '';
		$record  = $product instanceof WC_Product && ! TrashedProducts::in_trash( $product ) ? ProductThemes::of( $product ) : new ProductThemes();
		$sides   = array();
		$named   = array();
		foreach ( $record->sides as $key => $side ) {
			$side_key = substr( $key, (int) strpos( $key, ':' ) + 1 );
			$entry    = $side_key . '@' . $side['template'];
			if ( isset( $named[ $entry ] ) || self::MAX_SIDES === count( $sides ) ) {
				continue;
			}
			$named[ $entry ] = true;
			$taken           = array_column( $sides, 'side' );
			// A side key is unique in the report: a variation's own side on another template is named apart.
			$label   = in_array( $side_key, $taken, true ) ? $side_key . '-' . count( $sides ) : $side_key;
			$sides[] = array(
				'side'       => mb_substr( $label, 0, self::MAX_SIDE_LENGTH ),
				'templateId' => $side['template'],
			);
		}
		return array(
			'storeProductId' => (string) $product_id,
			'name'           => '' === $name ? '#' . $product_id : mb_substr( $name, 0, self::MAX_NAME_LENGTH ),
			'sides'          => $sides,
			'layouts'        => array(
				'sold'     => array_slice( array_keys( $record->sold_layouts() ), 0, self::MAX_LOOKS ),
				'excluded' => array_slice( $record->excluded_layouts, 0, self::MAX_LOOKS ),
			),
			'themes'         => array(
				'sold'     => array_slice( array_map( 'strval', array_keys( $record->sold_themes() ) ), 0, self::MAX_LOOKS ),
				'excluded' => array_slice( $record->excluded_themes, 0, self::MAX_LOOKS ),
			),
		);
	}

	/**
	 * The ids of the products waiting to be reported.
	 *
	 * @return list<int>
	 */
	public static function pending(): array {
		$pending = get_option( self::PENDING_OPTION, array() );
		return is_array( $pending ) ? array_values( array_unique( array_map( 'intval', $pending ) ) ) : array();
	}

	/**
	 * Forgets the products sent, keeping those queued meanwhile.
	 *
	 * @param int[] $sent Products reported.
	 * @phpstan-param list<int> $sent
	 */
	private function forget_sent( array $sent ): void {
		if ( array() === $sent ) {
			return;
		}
		$left = array_values( array_diff( self::pending(), $sent ) );
		if ( array() === $left ) {
			delete_option( self::PENDING_OPTION );
			return;
		}
		update_option( self::PENDING_OPTION, $left, false );
	}

	/**
	 * Sends the report again later, as Pixonaut asked; logs a refusal.
	 *
	 * @param ApiException $e What Pixonaut answered.
	 */
	private function later( ApiException $e ): void {
		if ( ErrorCode::RATE_LIMITED === $e->errorCode ) {
			$this->again( max( 1, $e->retryAfter ?? self::DELAY_SECONDS ) );
			return;
		}
		if ( self::NOT_TAKEN === $e->status ) {
			$this->logger->info( 'Pixonaut does not take the report of the templates the shop sells yet; it is sent again later.', array( 'status' => $e->status ) );
			$this->again( self::NOT_TAKEN_RETRY_SECONDS );
			return;
		}
		$this->logger->warning(
			sprintf( 'Pixonaut did not take the report of the templates the shop sells: %s', $e->getMessage() ),
			array(
				'status' => $e->status,
				'code'   => $e->errorCode,
			)
		);
		if ( $e->retryable ) {
			$this->again( self::RETRY_SECONDS );
		}
	}

	/**
	 * Schedules the report, unless one waits already.
	 *
	 * @param int $seconds How long from now.
	 */
	private function again( int $seconds ): void {
		// The job running now does not count: it is the one giving up.
		if ( ! WaitingJob::exists( self::ACTION, array(), self::GROUP ) ) {
			as_schedule_single_action( time() + $seconds, self::ACTION, array(), self::GROUP );
		}
	}

	/**
	 * The template version a `template_not_found` refusal names; null when it names none.
	 *
	 * @param ApiException $e The refusal.
	 */
	private function unknown_template( ApiException $e ): ?string {
		$id = $e->details['templateId'] ?? null;
		return is_string( $id ) && '' !== $id ? $id : null;
	}

	/**
	 * Whether a product stays in the report: none of its sides names the
	 * version Pixonaut does not know. One that does is logged.
	 *
	 * @param array{storeProductId: string, sides: list<array{side: string, templateId: string}>} $product    The product's report.
	 * @param string                                                                              $unknown The version.
	 */
	private function keeps( array $product, string $unknown ): bool {
		if ( ! in_array( $unknown, array_column( $product['sides'], 'templateId' ), true ) ) {
			return true;
		}
		$this->logger->warning(
			'A product was left out of the report of the templates the shop sells: Pixonaut does not know its template version.',
			array(
				'product'  => $product['storeProductId'],
				'template' => $unknown,
			)
		);
		return false;
	}
}
