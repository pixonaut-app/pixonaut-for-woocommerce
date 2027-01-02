<?php
/**
 * One of a product's pictures, drawn in a page's look.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Catalogue\PrintSize;
use Pixonaut\WooCommerce\Catalogue\SharedPictures;

/**
 * A picture the picture job drew (an attachment), as a page draws it in its
 * look: from what the attachment records it was drawn from, for the
 * connection it is drawn under. Its name says all of that, so a kept file
 * never needs drawing again.
 */
final class PagePicture {

	/**
	 * What a picture's record keeps of its source (`PictureSources`): what
	 * Pixonaut draws it from.
	 */
	public const SOURCE_FIELDS = array( 'template', 'blank', 'placement', 'view', 'variant', 'photo', 'showcase', 'value_set', 'print_size' );

	/**
	 * Characters of a hash in a picture's name.
	 */
	private const HASH_LENGTH = 12;

	/**
	 * @param int                  $attachment The picture the job drew.
	 * @param array<string, mixed> $source     What it was drawn from: a `template`, and `blank`, `placement` and `view` when it is drawn on a photo.
	 * @param string               $source_key The key of what it was drawn from (`SharedPictures::SOURCE_META`).
	 * @param PageLook             $look       The page's look.
	 * @param string               $connection The connection it is drawn under.
	 */
	private function __construct(
		public readonly int $attachment,
		public readonly array $source,
		public readonly string $source_key,
		public readonly PageLook $look,
		public readonly string $connection,
	) {
	}

	/**
	 * An attachment's picture in a look; null for an attachment that records
	 * nothing it was drawn from, or no connection to draw it under.
	 *
	 * @param int      $attachment The attachment.
	 * @param PageLook $look       The look.
	 * @param string   $connection The connection's id.
	 */
	public static function of( int $attachment, PageLook $look, string $connection ): ?self {
		$key   = get_post_meta( $attachment, SharedPictures::SOURCE_META, true );
		$raw   = get_post_meta( $attachment, PagePictures::DRAWN_FROM_META, true );
		$drawn = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		if ( '' === $connection || ! is_string( $key ) || '' === $key || ! is_array( $drawn ) || ! is_string( $drawn['template'] ?? null ) ) {
			return null;
		}
		return new self( $attachment, $drawn, $key, $look, $connection );
	}

	/**
	 * The picture's file name at an edge, without its extension:
	 * `<attachment>-<what it is drawn from>-<edge>`.
	 *
	 * @param int $edge Its long edge in pixels.
	 */
	public function name( int $edge ): string {
		return $this->attachment . '-' . $this->drawn() . '-' . $edge;
	}

	/**
	 * What the picture is drawn from, in short: the attachment's source,
	 * its record, the look and the connection. Another record or another
	 * connection is another picture.
	 */
	public function drawn(): string {
		return substr( md5( (string) wp_json_encode( array( $this->source_key, $this->source, $this->look->query(), $this->connection ) ) ), 0, self::HASH_LENGTH );
	}

	/**
	 * Its width and height at an edge: the attachment's, in proportion, as
	 * the page's look keeps the template's shape on the same photo.
	 *
	 * @param int $edge Its long edge in pixels.
	 * @return array{0: int, 1: int}
	 */
	public function dimensions( int $edge ): array {
		$meta   = wp_get_attachment_metadata( $this->attachment );
		$width  = is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0;
		$height = is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0;
		if ( $width <= 0 || $height <= 0 ) {
			return array( $edge, $edge );
		}
		$scale = $edge / max( $width, $height );
		return array( max( 1, (int) round( $width * $scale ) ), max( 1, (int) round( $height * $scale ) ) );
	}

	/**
	 * Whether it is drawn on a blank's photo, rather than as the template's own preview.
	 */
	public function on_photo(): bool {
		return is_string( $this->source['blank'] ?? null ) && is_string( $this->source['placement'] ?? null ) && is_string( $this->source['view'] ?? null );
	}

	/**
	 * A text field of what it is drawn from; null when it names none.
	 *
	 * @param string $field One of `SOURCE_FIELDS`.
	 */
	public function text( string $field ): ?string {
		$value = $this->source[ $field ] ?? null;
		return is_string( $value ) && '' !== $value ? $value : null;
	}

	/**
	 * The size its print is drawn at; null for its area's own.
	 */
	public function print_size(): ?PrintSize {
		$size   = $this->source['print_size'] ?? null;
		$width  = is_array( $size ) && is_numeric( $size['width_mm'] ?? null ) ? (float) $size['width_mm'] : null;
		$height = is_array( $size ) && is_numeric( $size['height_mm'] ?? null ) ? (float) $size['height_mm'] : null;
		return null !== $width && null !== $height && PrintSize::fits( $width, $height ) ? new PrintSize( $width, $height, '' ) : null;
	}
}
