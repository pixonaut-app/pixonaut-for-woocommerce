<?php
/**
 * Pictures of a template, as a store shows its product.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api;

use Pixonaut\WooCommerce\Catalogue\PrintSize;
use Pixonaut\WooCommerce\Pages\PageLook;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Http\PreparedRequest;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Http\Result;

/**
 * Template pictures, checked to be PNGs before the store keeps them, and
 * drawn several at once.
 */
final class Pictures {

	/**
	 * The signature every PNG starts with.
	 */
	private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

	private const PNG = 'image/png';

	/**
	 * @param Pixonaut $pixonaut The SDK, and its batched reads.
	 */
	public function __construct( private readonly Pixonaut $pixonaut ) {
	}

	/**
	 * `GET /t/{id}/mockup.png?blankId&placementId&mockupId|viewId&variant&size&showcase&valueSet&printWidthMm&printHeightMm&layout&theme`:
	 * the template drawn into the print area of a view's photo: the photo
	 * named, else the view's of `$variant` when it has one; in a page's look
	 * when one is given.
	 *
	 * @param string         $template_id  `<baseId>@<version>`.
	 * @param string         $blank_id     The blank.
	 * @param string         $placement_id One of its placements.
	 * @param string         $view_id      One of the placement's views.
	 * @param string|null    $variant      A variant ref of the blank; null for the view's default photo.
	 * @param int            $size         The long edge in pixels.
	 * @param string|null    $showcase     One of the template's showcase sets to draw it with; null for its default values.
	 * @param string|null    $photo        One of the view's photos (`mockupId`), drawn whatever `$variant` is; null for the view's photo of the variant.
	 * @param string|null    $value_set    The template's value set to draw it with, under any showcase set; null for none.
	 * @param PrintSize|null $print_size   The size the product is sold at, the print drawn at it on its area; null for the area's own size.
	 * @param PageLook|null  $look         The layout and theme to draw it in; null for the template's default layout and own look.
	 *
	 * @return string The PNG's bytes.
	 *
	 * @throws ApiException When Pixonaut refused (`404` for any unknown id, `showcase_not_found` for an unknown set, `layout_not_found` or `theme_not_found` for a look the version has none by), could not be reached, or answered with no PNG.
	 */
	public function mockup( string $template_id, string $blank_id, string $placement_id, string $view_id, ?string $variant, int $size, ?string $showcase = null, ?string $photo = null, ?string $value_set = null, ?PrintSize $print_size = null, ?PageLook $look = null ): string {
		return $this->one( $this->mockup_of( $template_id, $blank_id, $placement_id, $view_id, $variant, $size, $showcase, $photo, $value_set, $print_size, $look ) );
	}

	/**
	 * The call `mockup()` makes, for `all()`.
	 *
	 * @param string         $template_id  `<baseId>@<version>`.
	 * @param string         $blank_id     The blank.
	 * @param string         $placement_id One of its placements.
	 * @param string         $view_id      One of the placement's views.
	 * @param string|null    $variant      A variant ref of the blank; null for the view's default photo.
	 * @param int            $size         The long edge in pixels.
	 * @param string|null    $showcase     One of the template's showcase sets to draw it with; null for its default values.
	 * @param string|null    $photo        One of the view's photos (`mockupId`), drawn whatever `$variant` is; null for the view's photo of the variant.
	 * @param string|null    $value_set    The template's value set to draw it with, under any showcase set; null for none.
	 * @param PrintSize|null $print_size   The size the product is sold at; null for the area's own size.
	 * @param PageLook|null  $look         The layout and theme to draw it in; null for the template's default layout and own look.
	 */
	public function mockup_of( string $template_id, string $blank_id, string $placement_id, string $view_id, ?string $variant, int $size, ?string $showcase = null, ?string $photo = null, ?string $value_set = null, ?PrintSize $print_size = null, ?PageLook $look = null ): PreparedRequest {
		// Pixonaut takes a photo or a view, not both; a photo shows the variants it shows.
		return $this->pixonaut->sdk()->prepare(
			'templates.mockup.get',
			array( 'id' => $template_id ),
			array(
				'blankId'     => $blank_id,
				'placementId' => $placement_id,
				'mockupId'    => $photo,
				'viewId'      => null === $photo ? $view_id : null,
				'variant'     => null === $photo ? $variant : null,
				'size'        => $size,
				'showcase'    => $showcase,
			) + ValueSetQuery::of( $value_set ) + self::sold_at( $print_size ) + ( $look?->query() ?? array() )
		);
	}

	/**
	 * The query naming the size a product is sold at, or none.
	 *
	 * @param PrintSize|null $print_size The size; null for none.
	 *
	 * @return array<string, float>
	 */
	private static function sold_at( ?PrintSize $print_size ): array {
		return null === $print_size ? array() : array(
			'printWidthMm'  => $print_size->width_mm,
			'printHeightMm' => $print_size->height_mm,
		);
	}

	/**
	 * `GET /t/{id}/preview.png?size&showcase&valueSet&layout&theme`: the
	 * template drawn with its own default values, or a showcase set's,
	 * clipped to its shape; in a page's look when one is given.
	 *
	 * @param string        $template_id `<baseId>@<version>`.
	 * @param int           $size        The long edge in pixels.
	 * @param string|null   $showcase    One of the template's showcase sets to draw it with; null for its default values.
	 * @param string|null   $value_set   The template's value set to draw it with, under any showcase set; null for none.
	 * @param PageLook|null $look        The layout and theme to draw it in; null for the template's default layout and own look.
	 *
	 * @return string The PNG's bytes.
	 *
	 * @throws ApiException When Pixonaut refused (`404` for an unknown template, `showcase_not_found` for an unknown set, `layout_not_found` or `theme_not_found` for a look the version has none by), could not be reached, or answered with no PNG.
	 */
	public function preview( string $template_id, int $size, ?string $showcase = null, ?string $value_set = null, ?PageLook $look = null ): string {
		return $this->one( $this->preview_of( $template_id, $size, $showcase, $value_set, $look ) );
	}

	/**
	 * The call `preview()` makes, for `all()`.
	 *
	 * @param string        $template_id `<baseId>@<version>`.
	 * @param int           $size        The long edge in pixels.
	 * @param string|null   $showcase    One of the template's showcase sets to draw it with; null for its default values.
	 * @param string|null   $value_set   The template's value set to draw it with, under any showcase set; null for none.
	 * @param PageLook|null $look        The layout and theme to draw it in; null for the template's default layout and own look.
	 */
	public function preview_of( string $template_id, int $size, ?string $showcase = null, ?string $value_set = null, ?PageLook $look = null ): PreparedRequest {
		return $this->pixonaut->sdk()->prepare(
			'templates.preview.get',
			array( 'id' => $template_id ),
			array(
				'size'     => $size,
				'showcase' => $showcase,
			) + ValueSetQuery::of( $value_set ) + ( $look?->query() ?? array() )
		);
	}

	/**
	 * Draws several pictures at once (`Pixonaut::all()`).
	 *
	 * @param PreparedRequest[] $calls From `mockup_of()` and `preview_of()`.
	 * @phpstan-param list<PreparedRequest> $calls
	 *
	 * @return list<string|ApiException> Each picture's PNG bytes, or why Pixonaut did not draw it, in the order of `$calls`.
	 */
	public function all( array $calls ): array {
		return array_map(
			static fn ( Result|ApiException $answer ): string|ApiException => $answer instanceof ApiException ? $answer : self::png( $answer ),
			$this->pixonaut->all( $calls )
		);
	}

	/**
	 * @param PreparedRequest $call From `mockup_of()` or `preview_of()`.
	 *
	 * @throws ApiException When Pixonaut refused, could not be reached, or answered with no PNG.
	 */
	private function one( PreparedRequest $call ): string {
		$png = self::png( $this->pixonaut->sdk()->send( $call ) );
		if ( $png instanceof ApiException ) {
			throw $png;
		}
		return $png;
	}

	/**
	 * The PNG's bytes, or why the answer holds none.
	 *
	 * @param Result $result Pixonaut's successful answer.
	 */
	private static function png( Result $result ): string|ApiException {
		// A proxy's error page answered 200 must not become the product's picture.
		$media = strtolower( trim( explode( ';', (string) $result->header( 'Content-Type' ) )[0] ) );
		if ( self::PNG !== $media || ! str_starts_with( $result->body, self::PNG_SIGNATURE ) ) {
			return $result->unexpected();
		}
		return $result->body;
	}
}
