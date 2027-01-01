<?php
/**
 * The layout or theme of its template a design was made in, as Pixonaut answers it.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Api\Answers;

use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\UnexpectedResponse;

/**
 * A design's `layout` or `theme`: which of its template's layouts or
 * themes it was made in, as its version named them. A theme also names
 * the workspace theme key it stands for (`hav`), which a layout has none of.
 */
final class DesignLook {

	/**
	 * @param string      $id     `id`, in the template.
	 * @param string      $handle `handle`, its word in a URL or a store's settings.
	 * @param string      $name   `name`.
	 * @param string|null $key    `key`, a theme's workspace theme key; null for a layout.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $handle,
		public readonly string $name,
		public readonly ?string $key = null,
	) {
	}

	/**
	 * A design's `layout`.
	 *
	 * @param array<string, mixed> $data The object.
	 * @param string               $path Where it is in the answer.
	 *
	 * @throws UnexpectedResponse When a field is missing or of another type.
	 */
	public static function layout_from_answer( array $data, string $path ): self {
		return new self(
			id: Read::string( $data, 'id', $path ),
			handle: Read::string( $data, 'handle', $path ),
			name: Read::string( $data, 'name', $path ),
		);
	}

	/**
	 * A design's `theme`.
	 *
	 * @param array<string, mixed> $data The object.
	 * @param string               $path Where it is in the answer.
	 *
	 * @throws UnexpectedResponse When a field is missing or of another type.
	 */
	public static function theme_from_answer( array $data, string $path ): self {
		return new self(
			id: Read::string( $data, 'id', $path ),
			handle: Read::string( $data, 'handle', $path ),
			name: Read::string( $data, 'name', $path ),
			key: Read::string( $data, 'key', $path ),
		);
	}
}
