<?php
/**
 * A place a product or variation keeps a blank's id in, as the list of the
 * shop's ids names it (`where`).
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

use Pixonaut\WooCommerce\Schema;

/**
 * A meta field, with the entry's place in it where it holds a list:
 *
 * - `_pixonaut_variant`: the variant document, its `ref`;
 * - `_pixonaut_variant.views[<n>]`: a view the variant has a photo in, as
 *   the document keeps what Pixonaut said of it;
 * - `_pixonaut_picture_view`: the view and photo a picture is drawn on;
 * - `_pixonaut_showcase_images[<n>]`: those of a showcase image;
 * - `_pixonaut_config.views[<n>]`, `_pixonaut_config.initialView`: the
 *   views the designer shows, and the one it starts on.
 *
 * Each names the paths in its document of the fields a rewrite of the
 * conversion can change: `viewId`, `photoId`, and `variantRef`, which is
 * the variant document's wherever the entry is.
 */
final class Place {

	public const VIEW_ID = 'viewId';

	public const PHOTO_ID = 'photoId';

	public const VARIANT_REF = 'variantRef';

	/**
	 * A whole list of ids, as the report gives it: the ids joined by `,`.
	 */
	public const VIEWS = 'views';

	/**
	 * The designer's whole list of views, which the report rewrites as one
	 * where a product's variations moved to views of their own.
	 */
	public const CONFIG_VIEWS = Schema::PRODUCT_CONFIG_META . '.views';

	public const VARIANT = Schema::PRODUCT_VARIANT_META;

	public const PICTURE_VIEW = Schema::PICTURE_VIEW_META;

	public const INITIAL_VIEW = Schema::PRODUCT_CONFIG_META . '.initialView';

	/**
	 * The variant a store manager picked is written with the one used where
	 * it is the same.
	 */
	private const VARIANT_PATHS = array( array( 'ref' ), array( 'pick' ) );

	/**
	 * A place in a list, and the list's key and field.
	 */
	private const LISTED = '/^(_pixonaut_variant\.views|_pixonaut_showcase_images|_pixonaut_config\.views)\[(0|[1-9][0-9]*)\]$/';

	/**
	 * @param string                                $where How the list names it.
	 * @param string                                $key   The meta key.
	 * @param array<string, list<list<string|int>>> $paths By field, the paths a rewrite writes: the first must hold the id, the others are written where they hold it too.
	 */
	private function __construct(
		public readonly string $where,
		public readonly string $key,
		private readonly array $paths,
	) {
	}

	/**
	 * The variant document's `ref`.
	 */
	public static function variant(): self {
		return new self( self::VARIANT, self::VARIANT, array() );
	}

	/**
	 * A view of the variant document's list.
	 *
	 * @param int $index Its position.
	 */
	public static function variant_view( int $index ): self {
		return new self( self::VARIANT . ".views[{$index}]", self::VARIANT, array( self::VIEW_ID => array( array( 'views', $index, 'id' ) ) ) );
	}

	/**
	 * The view and photo a picture is drawn on.
	 */
	public static function picture_view(): self {
		return new self( self::PICTURE_VIEW, self::PICTURE_VIEW, self::view_and_photo( array() ) );
	}

	/**
	 * A showcase image.
	 *
	 * @param int $index Its position in the product's list.
	 */
	public static function showcase( int $index ): self {
		return new self( Schema::PRODUCT_SHOWCASE_IMAGES_META . "[{$index}]", Schema::PRODUCT_SHOWCASE_IMAGES_META, self::view_and_photo( array( $index ) ) );
	}

	/**
	 * A view the designer shows.
	 *
	 * @param int $index Its position in the configuration's list.
	 */
	public static function config_view( int $index ): self {
		return new self( Schema::PRODUCT_CONFIG_META . ".views[{$index}]", Schema::PRODUCT_CONFIG_META, array( self::VIEW_ID => array( array( 'views', $index ) ) ) );
	}

	/**
	 * The view the designer starts on.
	 */
	public static function initial_view(): self {
		return new self( self::INITIAL_VIEW, Schema::PRODUCT_CONFIG_META, array( self::VIEW_ID => array( array( 'initialView' ) ) ) );
	}

	/**
	 * The place a `where` names; null when the plugin keeps no id there.
	 *
	 * @param string $where As the list names it.
	 */
	public static function parse( string $where ): ?self {
		if ( self::VARIANT === $where ) {
			return self::variant();
		}
		if ( self::PICTURE_VIEW === $where ) {
			return self::picture_view();
		}
		if ( self::INITIAL_VIEW === $where ) {
			return self::initial_view();
		}
		if ( self::CONFIG_VIEWS === $where ) {
			return new self( self::CONFIG_VIEWS, Schema::PRODUCT_CONFIG_META, array( self::VIEWS => array( array( 'views' ) ) ) );
		}
		if ( 1 !== preg_match( self::LISTED, $where, $match ) ) {
			return null;
		}
		$index = (int) $match[2];
		return match ( $match[1] ) {
			self::VARIANT . '.views'                    => self::variant_view( $index ),
			Schema::PRODUCT_SHOWCASE_IMAGES_META        => self::showcase( $index ),
			default                                     => self::config_view( $index ),
		};
	}

	/**
	 * The meta key and paths a field of the place is written at; null when
	 * the place holds no such field.
	 *
	 * @param string $field `viewId`, `photoId` or `variantRef`.
	 * @return array{key: string, paths: list<list<string|int>>}|null
	 */
	public function target( string $field ): ?array {
		if ( self::VARIANT_REF === $field ) {
			return array(
				'key'   => self::VARIANT,
				'paths' => self::VARIANT_PATHS,
			);
		}
		$paths = $this->paths[ $field ] ?? null;
		return null === $paths ? null : array(
			'key'   => $this->key,
			'paths' => $paths,
		);
	}

	/**
	 * @param array $at Where the `{view, photo}` object is.
	 * @phpstan-param list<int> $at
	 * @return array<string, list<list<string|int>>>
	 */
	private static function view_and_photo( array $at ): array {
		return array(
			self::VIEW_ID  => array( array_merge( $at, array( 'view' ) ) ),
			self::PHOTO_ID => array( array_merge( $at, array( 'photo' ) ) ),
		);
	}
}
