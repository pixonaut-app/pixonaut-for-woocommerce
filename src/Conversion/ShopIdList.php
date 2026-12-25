<?php
/**
 * The list of the ids the shop holds of Pixonaut blanks, as Pixonaut's
 * blank conversion reads it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use Pixonaut\WooCommerce\Schema;
use stdClass;

/**
 * When Pixonaut converts every stored blank to its new model, the ids of
 * its blanks, variants, views and photos are kept, but a row of a view drawn
 * from a scene or a dye can get a photo of its own, and a row that needs
 * another fit a view of its own. Pixonaut cannot see what the shop keeps,
 * so the shop lists it (format 1): one entry per place a product or
 * variation names a blank's variant, view or photo (`Place`), each with the
 * blank, the variant the post sells where it sells one, and the view and
 * photo the place names. The conversion reports, for each that names an id
 * that moved, what it names now (`IdRewrite`).
 *
 * The list holds the ids alone: no customer's data, no order and no cart.
 * A cart line keeps the variant it was sold as, and no view or photo; the
 * conversion keeps every variant's id.
 *
 * @phpstan-type Entry array{workspaceId: string, store: string, productId: string, variationId: string|null, where: string, blankId: string, variantRef: string|null, viewId: string|null, photoId: string|null}
 */
final class ShopIdList {

	/**
	 * The format of the list, as the conversion reads it.
	 */
	public const FORMAT = 1;

	/**
	 * The longest text of an entry the conversion reads.
	 */
	public const MAX_TEXT = 200;

	/**
	 * The list of the ids the posts hold.
	 *
	 * @param StoredIds $stored    The shop's rows.
	 * @param string    $workspace The connection's workspace.
	 * @param string    $store     The shop, as the workspace's store connection names it.
	 * @return array{format: int, entries: list<Entry>}
	 */
	public static function of( StoredIds $stored, string $workspace, string $store ): array {
		$entries = array();
		foreach ( $stored->posts() as $post_id => $post ) {
			$blank     = $stored->blank_of( $post_id );
			$variation = StoredIds::VARIATION_TYPE === $post['type'];
			// A variation whose product is gone is sold by none.
			if ( null === $blank || ( $variation && StoredIds::PRODUCT_TYPE !== $post['parent_type'] ) ) {
				continue;
			}
			$variant = $stored->variant_of( $post_id );
			$base    = array(
				'workspaceId' => $workspace,
				'store'       => $store,
				'productId'   => (string) ( $variation ? $post['parent'] : $post_id ),
				'variationId' => $variation ? (string) $post_id : null,
			);
			foreach ( self::places( $stored, $post_id, null !== $variant ) as $found ) {
				$entries[] = $base + array(
					'where'      => $found['place']->where,
					'blankId'    => $blank,
					'variantRef' => $variant,
					'viewId'     => $found['view'],
					'photoId'    => $found['photo'],
				);
			}
		}
		return array(
			'format'  => self::FORMAT,
			'entries' => $entries,
		);
	}

	/**
	 * The first entry holding a text the conversion refuses, which would
	 * refuse the whole list: empty, longer than `MAX_TEXT`, or with a
	 * control character; null when there is none.
	 *
	 * @param array{format: int, entries: list<Entry>} $shop_list As `of()` makes it.
	 * @return array{index: int, entry: Entry}|null
	 */
	public static function unreadable( array $shop_list ): ?array {
		foreach ( $shop_list['entries'] as $index => $entry ) {
			foreach ( $entry as $text ) {
				if ( null !== $text && ( '' === $text || mb_strlen( $text ) > self::MAX_TEXT || 1 === preg_match( '/\p{Cc}/u', $text ) ) ) {
					return array(
						'index' => $index,
						'entry' => $entry,
					);
				}
			}
		}
		return null;
	}

	/**
	 * The entry's name in the conversion's report (`on`).
	 *
	 * @param string      $store        The shop.
	 * @param string      $product_id   The product.
	 * @param string|null $variation_id The variation; null for the product's own.
	 * @param string      $where        The place.
	 */
	public static function entry_name( string $store, string $product_id, ?string $variation_id, string $where ): string {
		return "{$store} product {$product_id}" . ( null === $variation_id ? '' : " variation {$variation_id}" ) . " {$where}";
	}

	/**
	 * The places a post names a variant, view or photo at, in the order
	 * listed: its variant, the variant's views, its picture's view, its
	 * showcase images, and its configuration's views.
	 *
	 * @param StoredIds $stored   The shop's rows.
	 * @param int       $post_id  The post.
	 * @param bool      $variant  Whether it sells a variant.
	 * @return list<array{place: Place, view: string|null, photo: string|null}>
	 */
	private static function places( StoredIds $stored, int $post_id, bool $variant ): array {
		$found = array();
		if ( $variant ) {
			$found[] = array(
				'place' => Place::variant(),
				'view'  => null,
				'photo' => null,
			);
			$views   = $stored->document( $post_id, Schema::PRODUCT_VARIANT_META )?->get( array( 'views' ) );
			foreach ( is_array( $views ) ? $views : array() as $index => $view ) {
				$id = $view instanceof stdClass ? self::text( $view->id ?? null ) : null;
				if ( null !== $id ) {
					$found[] = array(
						'place' => Place::variant_view( $index ),
						'view'  => $id,
						'photo' => null,
					);
				}
			}
		}
		$picture = self::view_ref( $stored->document( $post_id, Schema::PICTURE_VIEW_META )?->value );
		if ( null !== $picture ) {
			$found[] = array( 'place' => Place::picture_view() ) + $picture;
		}
		$showcases = $stored->document( $post_id, Schema::PRODUCT_SHOWCASE_IMAGES_META )?->value;
		foreach ( is_array( $showcases ) ? $showcases : array() as $index => $showcase ) {
			$ref = self::view_ref( $showcase );
			if ( null !== $ref ) {
				$found[] = array( 'place' => Place::showcase( $index ) ) + $ref;
			}
		}
		$config = $stored->document( $post_id, Schema::PRODUCT_CONFIG_META )?->value;
		if ( $config instanceof stdClass && self::blank_reads( $config ) ) {
			foreach ( is_array( $config->views ?? null ) ? $config->views : array() as $index => $view ) {
				$id = self::text( $view );
				if ( null !== $id ) {
					$found[] = array(
						'place' => Place::config_view( $index ),
						'view'  => $id,
						'photo' => null,
					);
				}
			}
			$initial = self::text( $config->initialView ?? null );
			if ( null !== $initial ) {
				$found[] = array(
					'place' => Place::initial_view(),
					'view'  => $initial,
					'photo' => null,
				);
			}
		}
		return $found;
	}

	/**
	 * The view and photo a `{kind, view?, photo?}` names; null when it names
	 * neither, or is not one.
	 *
	 * @param mixed $value A decoded choice.
	 * @return array{view: string|null, photo: string|null}|null
	 */
	private static function view_ref( mixed $value ): ?array {
		if ( ! $value instanceof stdClass ) {
			return null;
		}
		foreach ( array( 'view', 'photo' ) as $part ) {
			if ( property_exists( $value, $part ) && ! is_string( $value->{$part} ) ) {
				return null;
			}
		}
		$view  = self::text( $value->view ?? null );
		$photo = self::text( $value->photo ?? null );
		return null === $view && null === $photo ? null : array(
			'view'  => $view,
			'photo' => $photo,
		);
	}

	/**
	 * Whether a configuration's blank reads as the conversion reads it:
	 * none, or one with an id.
	 *
	 * @param stdClass $config A decoded configuration.
	 */
	private static function blank_reads( stdClass $config ): bool {
		$blank = $config->blank ?? null;
		return null === $blank || ( $blank instanceof stdClass && is_string( $blank->id ?? null ) );
	}

	/**
	 * @param mixed $value A decoded value.
	 */
	private static function text( mixed $value ): ?string {
		return is_string( $value ) && '' !== $value ? $value : null;
	}
}
