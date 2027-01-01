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
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::ACTION, array(), self::GROUP ) ) {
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
		$sent = array();
		foreach ( array_chunk( self::pending(), self::MAX_PRODUCTS ) as $batch ) {
			$products = array_map( array( self::class, 'product' ), $batch );
			while ( array() !== $products ) {
				try {
					$this->api->call( self::OPERATION, array(), array(), array( 'products' => $products ) );
					break;
				} catch ( ApiException $e ) {
					$unknown = self::TEMPLATE_NOT_FOUND === $e->errorCode ? $this->unknown_template( $e ) : null;
					if ( null !== $unknown ) {
						$products = array_values( array_filter( $products, fn ( array $product ): bool => $this->keeps( $product, $unknown ) ) );
						continue;
					}
					$this->forget_sent( $sent );
					$this->later( $e );
					return;
				}
			}
			$sent = array_merge( $sent, $batch );
		}
		$this->forget_sent( $sent );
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
			as_schedule_single_action( time() + max( 1, $e->retryAfter ?? self::DELAY_SECONDS ), self::ACTION, array(), self::GROUP );
			return;
		}
		if ( self::NOT_TAKEN === $e->status ) {
			$this->logger->info( 'Pixonaut does not take the report of the templates the shop sells yet; it is sent again later.', array( 'status' => $e->status ) );
			return;
		}
		$this->logger->warning(
			sprintf( 'Pixonaut did not take the report of the templates the shop sells: %s', $e->getMessage() ),
			array(
				'status' => $e->status,
				'code'   => $e->errorCode,
			)
		);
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
