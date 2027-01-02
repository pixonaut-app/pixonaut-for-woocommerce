<?php
/**
 * A product's pictures, on one of its pages, drawn in the page's look.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\SharedPictures;
use Pixonaut\WooCommerce\Connection\ConnectionStore;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Themes\ProductThemes;

/**
 * A product's Pixonaut pictures (`ProductPictures`) are media-library
 * attachments drawn in its templates' own look. On one of its pages, each
 * is shown as the same picture drawn in the page's look (`PageLook`): the
 * same template version, blank, view or photo, variant, showcase set,
 * value set and print size, which the picture job records on the
 * attachment (`record()`), with the page's layout and theme. So the
 * gallery, the classic gallery and the gallery blocks alike, keeps what
 * the product shows, slot for slot; a variation's picture, which WooCommerce
 * sends the variation form when the customer picks it, shows that
 * variation's frame or colour in the page's theme; and the product's
 * featured image stays its attachment, for every other page, the admin,
 * the cart, emails and third-party plugins. Nothing is added to the media
 * library per page.
 *
 * Every lookup of the attachment's image and address on a page request
 * (`wp_get_attachment_image_src`, `wp_get_attachment_url`) answers the page's
 * picture, with no `srcset` of the attachment's sizes, which are of the
 * other look. An attachment the picture job drew for another product, and
 * an image the store manager uploaded, are left as they are.
 *
 * A picture of a page is a file under the uploads (`PagePictureFiles`)
 * named by everything it is drawn from, which never changes: a template
 * version is immutable, and a product drawn again from something else gets
 * a new attachment. A page prints the file's address once it is kept, and
 * before then the store's own address for it (`PagePictureRoute`), which
 * draws it from Pixonaut the first time a browser loads it. Pixonaut's
 * own picture addresses cannot be printed: they need the store's key, and
 * its keyless links expire within hours.
 */
final class PagePictures {

	/**
	 * The long edge of a page's larger picture, in pixels: the product's
	 * own pictures' (`ProductPictures::SIZE`), shown in the gallery and
	 * opened in its lightbox.
	 */
	public const LARGE_EDGE = ProductPictures::SIZE;

	/**
	 * The long edge of its smaller one: a gallery's thumbnails, on a screen
	 * of twice the density or more.
	 */
	public const SMALL_EDGE = 300;

	public const DRAWN_FROM_META = Schema::PICTURE_DRAWN_FROM_META;

	/**
	 * Arguments of `wp_get_attachment_image_src`: the image, the attachment, the size and whether an icon may stand in.
	 */
	private const IMAGE_SRC_ARGS = 4;

	/**
	 * Arguments of `wp_calculate_image_srcset`: the sources, the size, the image's address, its metadata and the attachment.
	 */
	private const SRCSET_ARGS = 5;

	/**
	 * Each attachment's page picture in this request, by attachment id and
	 * look; false for one shown as it is.
	 *
	 * @var array<string, PagePicture|false>
	 */
	private array $pictures = array();

	/**
	 * @param ConnectionStore  $connections Names the connection a picture is drawn for.
	 * @param PagePictureFiles $files       Keeps the pictures.
	 */
	public function __construct(
		private readonly ConnectionStore $connections,
		private readonly PagePictureFiles $files,
	) {
	}

	public function register(): void {
		add_filter( 'wp_get_attachment_image_src', array( $this, 'image_src' ), 10, self::IMAGE_SRC_ARGS );
		add_filter( 'wp_get_attachment_url', array( $this, 'url' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'srcset' ), 10, self::SRCSET_ARGS );
		add_action( 'delete_attachment', array( $this, 'deleted' ) );
		add_action( 'wp', array( $this, 'forget' ) );
	}

	/**
	 * Forgets the pictures a request found, as a new request starts without them.
	 */
	public function forget(): void {
		$this->pictures = array();
	}

	/**
	 * Records on a picture what it was drawn from, so a page can draw it in its look.
	 *
	 * @param int                  $attachment The picture.
	 * @param array<string, mixed> $source     What it was drawn from, as `PictureSources` lists it, with the showcase set it was drawn with alone.
	 */
	public static function record( int $attachment, array $source ): void {
		$drawn = array_intersect_key( $source, array_flip( PagePicture::SOURCE_FIELDS ) );
		update_post_meta( $attachment, self::DRAWN_FROM_META, wp_slash( (string) wp_json_encode( $drawn ) ) );
	}

	/**
	 * A picture's image in the page's look.
	 *
	 * @param mixed $image         `[url, width, height, is_intermediate]`, or false.
	 * @param mixed $attachment_id The attachment.
	 * @param mixed $size          The size asked for: a name, or `[width, height]`.
	 * @param mixed $icon          Whether an icon may stand in.
	 * @return mixed
	 */
	public function image_src( mixed $image, mixed $attachment_id, mixed $size = 'thumbnail', mixed $icon = false ): mixed {
		unset( $icon );
		$picture = is_numeric( $attachment_id ) ? $this->on_page( (int) $attachment_id ) : null;
		if ( null === $picture ) {
			return $image;
		}
		$edge                   = self::edge_for( $size );
		list( $width, $height ) = $picture->dimensions( $edge );
		return array( $this->files->address( $picture, $edge ), $width, $height, false );
	}

	/**
	 * A picture's address in the page's look: its larger one.
	 *
	 * @param mixed $url           The attachment's address.
	 * @param mixed $attachment_id The attachment.
	 * @return mixed
	 */
	public function url( mixed $url, mixed $attachment_id ): mixed {
		$picture = is_numeric( $attachment_id ) ? $this->on_page( (int) $attachment_id ) : null;
		return null === $picture ? $url : $this->files->address( $picture, self::LARGE_EDGE );
	}

	/**
	 * No `srcset` for a picture in the page's look: the attachment's sizes are of its own.
	 *
	 * @param mixed $sources       The attachment's sizes.
	 * @param mixed $size_array    The size asked for.
	 * @param mixed $image_src     The image's address.
	 * @param mixed $image_meta    Its metadata.
	 * @param mixed $attachment_id The attachment.
	 * @return mixed
	 */
	public function srcset( mixed $sources, mixed $size_array = null, mixed $image_src = null, mixed $image_meta = null, mixed $attachment_id = 0 ): mixed {
		unset( $size_array, $image_src, $image_meta );
		return is_numeric( $attachment_id ) && null !== $this->on_page( (int) $attachment_id ) ? array() : $sources;
	}

	/**
	 * Deletes the page pictures of a picture the media library lets go.
	 *
	 * @param mixed $attachment_id The attachment.
	 */
	public function deleted( mixed $attachment_id ): void {
		if ( is_numeric( $attachment_id ) ) {
			$this->files->delete_of( (int) $attachment_id );
		}
	}

	/**
	 * The page picture of an attachment on this request's page; null for an
	 * attachment shown as it is, or a request that shows no page.
	 *
	 * @param int $attachment The attachment.
	 */
	private function on_page( int $attachment ): ?PagePicture {
		$look = PageLook::current();
		$page = PageRequest::current();
		if ( null === $look || null === $page || $attachment <= 0 ) {
			return null;
		}
		$key = $attachment . '|' . wp_json_encode( $look->query() );
		if ( ! isset( $this->pictures[ $key ] ) ) {
			$this->pictures[ $key ] = self::of_product( $attachment, $page->product_id ) ? ( PagePicture::of( $attachment, $look, $this->connection() ) ?? false ) : false;
		}
		return false === $this->pictures[ $key ] ? null : $this->pictures[ $key ];
	}

	/**
	 * Whether a picture is one the picture job drew for a product or one of its variations.
	 *
	 * @param int $attachment The attachment.
	 * @param int $product_id The product.
	 */
	private static function of_product( int $attachment, int $product_id ): bool {
		foreach ( SharedPictures::owners( $attachment ) as $owner ) {
			if ( $owner === $product_id || wp_get_post_parent_id( $owner ) === $product_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a page has a picture drawn in its own look. Pixonaut draws
	 * every ready pair of a template's layouts and themes when it is
	 * published, so a look the product sells (it is ready on every printed
	 * side) has them.
	 *
	 * @param ProductThemes $record   The product's record.
	 * @param string        $page_key The page's key.
	 */
	public static function has_own( ProductThemes $record, string $page_key ): bool {
		$look = PageRows::axis( $record )[ $page_key ] ?? null;
		return null !== $look && ProductThemes::SOLD === $look['state'];
	}

	/**
	 * Which of a page's pictures a size asks for: the smaller one for a
	 * thumbnail, the larger one for anything bigger.
	 *
	 * @param mixed $size A size's name, or `[width, height]`.
	 */
	public static function edge_for( mixed $size ): int {
		if ( is_array( $size ) ) {
			$sides = array_map( 'intval', array_slice( array_values( $size ), 0, 2 ) );
			$asked = array() === $sides ? 0 : max( $sides );
		} else {
			$named = is_string( $size ) ? ( wp_get_registered_image_subsizes()[ $size ] ?? null ) : null;
			$asked = null === $named ? self::LARGE_EDGE : max( (int) $named['width'], (int) $named['height'] );
		}
		// A size of no width or height is unbounded.
		return $asked > 0 && $asked <= self::SMALL_EDGE ? self::SMALL_EDGE : self::LARGE_EDGE;
	}

	/**
	 * The current connection's id; empty without one.
	 */
	private function connection(): string {
		return $this->connections->load()->connection_id ?? '';
	}
}
