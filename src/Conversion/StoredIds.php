<?php
/**
 * The meta rows in which the shop's products and variations keep the ids of
 * Pixonaut blanks.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use Pixonaut\WooCommerce\Schema;
use stdClass;

/**
 * Read in one query: every product's and variation's row of the meta that
 * names a blank, its variant, or a view or photo of it. A product with
 * several rows of one key is read by its first, as WordPress reads a
 * single value. Nothing else is read: no order, cart or customer.
 *
 * @phpstan-type Row array{meta_id: int, value: string}
 * @phpstan-type Post array{parent: int, type: string, parent_type: string, meta: array<string, Row>}
 */
final class StoredIds {

	/**
	 * WooCommerce's post types of a product and of a variation.
	 */
	public const PRODUCT_TYPE = 'product';

	public const VARIATION_TYPE = 'product_variation';

	/**
	 * The meta keys read.
	 */
	public const KEYS = array(
		Schema::PRODUCT_BLANK_INDEX_META,
		Schema::PRODUCT_VARIANT_META,
		Schema::PRODUCT_CONFIG_META,
		Schema::PICTURE_VIEW_META,
		Schema::PRODUCT_SHOWCASE_IMAGES_META,
	);

	/**
	 * The documents read, by meta row, each decoded once.
	 *
	 * @var array<int, StoredJson|null>
	 */
	private array $decoded = array();

	/**
	 * @param array<int, Post> $posts By post id, in id order.
	 */
	private function __construct( private readonly array $posts ) {
	}

	/**
	 * The rows as the shop holds them now.
	 */
	public static function read(): self {
		global $wpdb;
		$keys = implode( ', ', array_fill( 0, count( self::KEYS ), '%s' ) );
		// One read of every product's ids: a shop of 700 products holds thousands of rows. Not cached: it is run once, from the command line.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the keys' placeholders are built from KEYS, which fills them.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS post_id, p.post_parent AS parent, p.post_type AS type, parent.post_type AS parent_type, m.meta_id, m.meta_key, m.meta_value
				FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID
				LEFT JOIN {$wpdb->posts} AS parent ON parent.ID = p.post_parent
				WHERE p.post_type IN (%s, %s) AND m.meta_key IN ( {$keys} )
				ORDER BY p.ID, m.meta_key, m.meta_id",
				self::PRODUCT_TYPE,
				self::VARIATION_TYPE,
				...self::KEYS
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return self::of_rows( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The rows of a query of `read()`'s shape.
	 *
	 * @param array<mixed> $rows Each with `post_id`, `parent`, `type`, `parent_type` (null without a parent), `meta_id`, `meta_key` and `meta_value`.
	 */
	public static function of_rows( array $rows ): self {
		$posts = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id                             = (int) $row['post_id'];
			$posts[ $id ]                 ??= array(
				'parent'      => (int) $row['parent'],
				'type'        => (string) $row['type'],
				'parent_type' => (string) ( $row['parent_type'] ?? '' ),
				'meta'        => array(),
			);
			$key                            = (string) $row['meta_key'];
			$posts[ $id ]['meta'][ $key ] ??= array(
				'meta_id' => (int) $row['meta_id'],
				'value'   => (string) $row['meta_value'],
			);
		}
		ksort( $posts );
		return new self( $posts );
	}

	/**
	 * Every post read, by id, in id order.
	 *
	 * @return array<int, Post>
	 */
	public function posts(): array {
		return $this->posts;
	}

	/**
	 * A post read; null when it holds none of the meta.
	 *
	 * @param int $post_id A product or variation.
	 * @return Post|null
	 */
	public function post( int $post_id ): ?array {
		return $this->posts[ $post_id ] ?? null;
	}

	/**
	 * The row of a key on a post; null for none.
	 *
	 * @param int    $post_id A product or variation.
	 * @param string $key     One of `KEYS`.
	 * @return Row|null
	 */
	public function row( int $post_id, string $key ): ?array {
		return $this->posts[ $post_id ]['meta'][ $key ] ?? null;
	}

	/**
	 * The document a post keeps under a key, to read and not to change;
	 * null when it keeps none, or not as JSON.
	 *
	 * @param int    $post_id A product or variation.
	 * @param string $key     One of `KEYS`.
	 */
	public function document( int $post_id, string $key ): ?StoredJson {
		$row = $this->row( $post_id, $key );
		if ( null === $row ) {
			return null;
		}
		if ( ! array_key_exists( $row['meta_id'], $this->decoded ) ) {
			$this->decoded[ $row['meta_id'] ] = StoredJson::read( $row['value'] );
		}
		return $this->decoded[ $row['meta_id'] ];
	}

	/**
	 * The blank a post names: its own blank index, else its configuration's
	 * blank, else its product's.
	 *
	 * @param int $post_id A product or variation.
	 */
	public function blank_of( int $post_id ): ?string {
		$post = $this->post( $post_id );
		if ( null === $post ) {
			return null;
		}
		$own = $post['meta'][ Schema::PRODUCT_BLANK_INDEX_META ]['value'] ?? '';
		if ( '' !== $own ) {
			return $own;
		}
		$config = $this->document( $post_id, Schema::PRODUCT_CONFIG_META )?->value;
		$blank  = $config instanceof stdClass ? ( $config->blank ?? null ) : null;
		$id     = $blank instanceof stdClass ? ( $blank->id ?? null ) : null;
		if ( is_string( $id ) && '' !== $id ) {
			return $id;
		}
		return 0 !== $post['parent'] ? $this->blank_of( $post['parent'] ) : null;
	}

	/**
	 * The ref of the blank variant a post sells, as its variant document
	 * holds it; null for none.
	 *
	 * @param int $post_id A product or variation.
	 */
	public function variant_of( int $post_id ): ?string {
		$ref = $this->document( $post_id, Schema::PRODUCT_VARIANT_META )?->get( array( 'ref' ) );
		return is_string( $ref ) && '' !== $ref ? $ref : null;
	}
}
