<?php
/**
 * The pictures of products' pages, kept as files of the store's.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Catalogue\SmallerImage;
use Pixonaut\WooCommerce\Schema;

/**
 * Each picture a page shows in its look is a file under the uploads, in
 * `DIRECTORY`, named by what it is drawn from (`PagePicture::name()`): a
 * WebP where the server's image editor writes one, else Pixonaut's PNG. It
 * is never drawn again, and goes when the media library lets go of the
 * picture it was drawn from. A picture Pixonaut refused to draw in the
 * look is remembered beside them, by the same name, so it is not asked for
 * again.
 */
final class PagePictureFiles {

	public const DIRECTORY = Schema::PAGE_PICTURE_DIRECTORY;

	/**
	 * The quality a picture is written at: a photo, shown at most at its own size.
	 */
	private const QUALITY = 80;

	private const WEBP = 'webp';

	private const PNG = 'png';

	/**
	 * Ends the name of a picture Pixonaut refused to draw.
	 */
	private const REFUSED = 'refused';

	/**
	 * Where a page prints a picture: its file once kept, else the store's
	 * address that draws it (`PagePictureRoute`).
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	public function address( PagePicture $picture, int $edge ): string {
		$kept = $this->kept( $picture, $edge );
		return null === $kept ? PagePictureRoute::url( $picture, $edge ) : $this->url_of( $kept );
	}

	/**
	 * The picture's kept file; null while it is not drawn.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	public function kept( PagePicture $picture, int $edge ): ?string {
		$directory = self::directory();
		if ( null === $directory ) {
			return null;
		}
		foreach ( array( self::WEBP, self::PNG ) as $extension ) {
			$file = $directory . '/' . $picture->name( $edge ) . '.' . $extension;
			if ( is_file( $file ) ) {
				return $file;
			}
		}
		return null;
	}

	/**
	 * Keeps a picture Pixonaut drew; null when it could not be written.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 * @param string      $png     Pixonaut's PNG.
	 * @return string|null The kept file.
	 */
	public function keep( PagePicture $picture, int $edge, string $png ): ?string {
		$directory = self::directory();
		if ( null === $directory || ! wp_mkdir_p( $directory ) ) {
			return null;
		}
		$name    = $directory . '/' . $picture->name( $edge );
		$drawing = $name . '-drawing.' . self::PNG;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file of the uploads, written as WordPress writes its own.
		if ( false === file_put_contents( $drawing, $png ) ) {
			return null;
		}
		$size = wp_getimagesize( $drawing );
		if ( ! is_array( $size ) || $size[0] <= 0 || $size[1] <= 0 ) {
			wp_delete_file( $drawing );
			return null;
		}
		$smaller = SmallerImage::write( $drawing, $name, array( self::WEBP => 'image/webp' ), self::QUALITY );
		if ( null !== $smaller ) {
			wp_delete_file( $drawing );
			return $smaller;
		}
		$kept = $name . '.' . self::PNG;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moves a file of the uploads within its directory.
		return rename( $drawing, $kept ) ? $kept : null;
	}

	/**
	 * Remembers that Pixonaut refused to draw the picture in its look.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	public function refuse( PagePicture $picture, int $edge ): void {
		$directory = self::directory();
		if ( null !== $directory && wp_mkdir_p( $directory ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- an empty file of the uploads, marking the refusal.
			touch( $directory . '/' . $picture->name( $edge ) . '.' . self::REFUSED );
		}
	}

	/**
	 * Whether Pixonaut refused to draw the picture in its look.
	 *
	 * @param PagePicture $picture The picture.
	 * @param int         $edge    Its long edge in pixels.
	 */
	public function refused( PagePicture $picture, int $edge ): bool {
		$directory = self::directory();
		return null !== $directory && is_file( $directory . '/' . $picture->name( $edge ) . '.' . self::REFUSED );
	}

	/**
	 * Deletes every page picture drawn from an attachment.
	 *
	 * @param int $attachment The attachment.
	 */
	public function delete_of( int $attachment ): void {
		$directory = self::directory();
		$files     = null === $directory ? false : glob( $directory . '/' . $attachment . '-*' );
		foreach ( false === $files ? array() : $files as $file ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * The address of a kept file.
	 *
	 * @param string $file The file.
	 */
	public function url_of( string $file ): string {
		$upload = wp_upload_dir( null, false );
		return $upload['baseurl'] . '/' . self::DIRECTORY . '/' . basename( $file );
	}

	/**
	 * The pictures' directory; null when the uploads have none.
	 */
	public static function directory(): ?string {
		$upload = wp_upload_dir( null, false );
		return '' !== $upload['basedir'] ? $upload['basedir'] . '/' . self::DIRECTORY : null;
	}
}
