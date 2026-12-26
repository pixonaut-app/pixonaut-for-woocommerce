<?php
/**
 * An integrated printshop's catalogue, as the store browses and imports it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages here are reasons and log text, never printed as they are: whoever shows one escapes it.

use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Pixonaut as Sdk;

/**
 * The products a print partner such as Gelato sells, through one of the
 * workspace's printshop connections, each with the blank Pixonaut imported
 * it as; and the import that makes a blank of one, which Pixonaut fills in
 * in the background (`importing` until it is done).
 */
final class PrintshopCatalogue {

	/**
	 * Products per search page: enough to pick from, small enough to answer fast.
	 */
	public const PAGE_SIZE = 20;

	public function __construct( private readonly Sdk $pixonaut ) {
	}

	/**
	 * `GET /v1/printshop-catalogue-products`: a page of the connection's
	 * products whose name holds the search.
	 *
	 * @param string $connection_id The printshop connection.
	 * @param string $search        Search text; empty for all.
	 * @param int    $page          Page, from 1.
	 * @return array{rows: list<array{id: string, name: string, image: string, variants: int|null, blank: string|null}>, more: bool} Each product's id, name, picture (empty without one), how many variants it is sold in when the printshop says, and the blank it was imported as (null when it was not); and whether a later page has more.
	 *
	 * @throws ApiException When Pixonaut refused, could not be reached, or answered without the list.
	 */
	public function products( string $connection_id, string $search, int $page = 1 ): array {
		$page   = max( 1, $page );
		$answer = $this->list( $connection_id, $search, self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE );
		$total  = $answer['total'] ?? null;
		$rows   = self::rows( $answer );
		return array(
			'rows' => $rows,
			// A printshop that does not say how many it has may have more after a full page.
			'more' => is_numeric( $total ) ? $page * self::PAGE_SIZE < (int) $total : self::PAGE_SIZE === count( $rows ),
		);
	}

	/**
	 * `POST /v1/blanks/from-catalogue`: imports each product as a blank of
	 * the workspace, every colour and view, under the printshop's name for
	 * it. One request holds several products, and each has its own result:
	 * `started` (Pixonaut fills the blank in, `importing` until it is
	 * done), `already_here` (imported through the connection before: that
	 * blank), `name_taken` (the workspace has a blank of that name) or
	 * `refused`, with Pixonaut's code and reason.
	 *
	 * @param string   $connection_id The printshop connection.
	 * @param string[] $product_ids   The products.
	 * @phpstan-param list<string> $product_ids
	 * @return array<string, array{state: string, blank: string|null, code: string|null, reason: string|null}> Each product's result, by its id; a product Pixonaut gave no result for is left out.
	 *
	 * @throws ApiException When Pixonaut refused the whole request (`404 connection_not_found` for a connection gone) or could not be reached.
	 */
	public function import( string $connection_id, array $product_ids ): array {
		$answer  = $this->pixonaut->call(
			'blanks.fromCatalogue',
			array(),
			array(),
			array(
				'connectionId' => $connection_id,
				'products'     => array_map( static fn ( string $id ): array => array( 'productId' => $id ), $product_ids ),
			)
		)->object();
		$results = array();
		foreach ( is_array( $answer['results'] ?? null ) ? $answer['results'] : array() as $result ) {
			if ( ! is_array( $result ) || ! is_string( $result['productId'] ?? null ) || ! is_string( $result['state'] ?? null ) ) {
				continue;
			}
			$blank                           = $result['blankId'] ?? null;
			$results[ $result['productId'] ] = array(
				'state'  => $result['state'],
				'blank'  => is_string( $blank ) && '' !== $blank ? $blank : null,
				'code'   => is_string( $result['code'] ?? null ) ? $result['code'] : null,
				'reason' => is_string( $result['reason'] ?? null ) ? $result['reason'] : null,
			);
		}
		return $results;
	}

	/**
	 * `GET /v1/blanks/{id}`: a blank's name and status, `importing` while
	 * Pixonaut fills it in.
	 *
	 * @param string $blank_id The blank.
	 * @return array{name: string|null, status: string}
	 *
	 * @throws ApiException When Pixonaut refused or could not be reached.
	 */
	public function blank( string $blank_id ): array {
		$blank = $this->pixonaut->call( 'blanks.get', array( 'id' => $blank_id ) )->object();
		return array(
			'name'   => is_string( $blank['name'] ?? null ) && '' !== $blank['name'] ? $blank['name'] : null,
			'status' => is_string( $blank['status'] ?? null ) ? $blank['status'] : Catalogue::BLANK_READY,
		);
	}

	/**
	 * One read of the list.
	 *
	 * @param string $connection_id The printshop connection.
	 * @param string $search        Search text; empty for all.
	 * @param int    $limit         Most products.
	 * @param int    $offset        Products skipped.
	 * @return array<string, mixed>
	 *
	 * @throws ApiException When Pixonaut refused or could not be reached.
	 */
	private function list( string $connection_id, string $search, int $limit, int $offset ): array {
		$search = trim( $search );
		return $this->pixonaut->call(
			'printshopCatalogueProducts.list',
			array(),
			array(
				'connectionId' => $connection_id,
				'search'       => '' === $search ? null : $search,
				'limit'        => $limit,
				'offset'       => $offset,
			)
		)->object();
	}

	/**
	 * The products of a list answer; one without an id or a name is left out.
	 *
	 * @param array<string, mixed> $answer The answer.
	 * @return list<array{id: string, name: string, image: string, variants: int|null, blank: string|null}>
	 *
	 * @throws ApiException When the answer has no list.
	 */
	private static function rows( array $answer ): array {
		$products = $answer['products'] ?? null;
		if ( ! is_array( $products ) || ! array_is_list( $products ) ) {
			throw new ApiException( 'printshopCatalogueProducts.list', 200, ApiException::UNEXPECTED_RESPONSE, false );
		}
		$rows = array();
		foreach ( $products as $product ) {
			if ( ! is_array( $product ) || ! is_string( $product['productId'] ?? null ) || '' === $product['productId'] || ! is_string( $product['name'] ?? null ) ) {
				continue;
			}
			$variants = is_array( $product['holds'] ?? null ) ? ( $product['holds']['variants'] ?? null ) : null;
			$blank    = $product['importedBlankId'] ?? null;
			$rows[]   = array(
				'id'       => $product['productId'],
				'name'     => $product['name'],
				'image'    => is_string( $product['imageUrl'] ?? null ) ? $product['imageUrl'] : '',
				'variants' => is_int( $variants ) ? $variants : null,
				'blank'    => is_string( $blank ) && '' !== $blank ? $blank : null,
			);
		}
		return $rows;
	}
}
