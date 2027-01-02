<?php
/**
 * A template version's layouts and themes, and which pairs of them sell.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

/**
 * Pixonaut's read of a template version lists its layouts (what is asked
 * and where it sits: "med bild", "utan bild") and its themes (looks, each
 * naming a workspace-wide theme key such as `hav`), each `ready`, `draft` or
 * `retired`, and every layout in every theme as a pair a new design may or
 * may not be made in. A template without layouts has one, `default`; one
 * without themes has its own look alone. A version never changes, so what it
 * lists never does either.
 */
final class TemplateLooks {

	public const READY = 'ready';

	public const RETIRED = 'retired';

	/**
	 * The layout a template without layouts is read in.
	 */
	public const DEFAULT_LAYOUT = 'default';

	/**
	 * @param array<string, array{handle: string, name: string, status: string}>              $layouts By id, in order.
	 * @param array<string, array{handle: string, key: string, name: string, status: string}> $themes  By id, in order.
	 * @param list<array{layout: string, theme: string|null, ready: bool}>                    $pairs   By layout and theme id.
	 */
	public function __construct(
		public readonly array $layouts = array(),
		public readonly array $themes = array(),
		public readonly array $pairs = array(),
	) {
	}

	/**
	 * The looks a read answers, as Pixonaut sent them; what is not a look is left out.
	 *
	 * @param array<string, mixed> $read `GET /v1/templates/{id}`.
	 */
	public static function from_read( array $read ): self {
		$layouts = array();
		foreach ( self::list_of( $read['layouts'] ?? null ) as $layout ) {
			$id = self::text( $layout['id'] ?? null );
			if ( null !== $id && null !== self::text( $layout['handle'] ?? null ) ) {
				$layouts[ $id ] = array(
					'handle' => (string) self::text( $layout['handle'] ),
					'name'   => self::text( $layout['name'] ?? null ) ?? (string) self::text( $layout['handle'] ),
					'status' => self::text( $layout['status'] ?? null ) ?? self::READY,
				);
			}
		}
		$themes = array();
		foreach ( self::list_of( $read['themes'] ?? null ) as $theme ) {
			$id  = self::text( $theme['id'] ?? null );
			$key = self::text( $theme['key'] ?? null );
			if ( null !== $id && null !== $key ) {
				$themes[ $id ] = array(
					'handle' => self::text( $theme['handle'] ?? null ) ?? $key,
					'key'    => $key,
					'name'   => self::text( $theme['name'] ?? null ) ?? $key,
					'status' => self::text( $theme['status'] ?? null ) ?? self::READY,
				);
			}
		}
		$pairs = array();
		foreach ( self::list_of( $read['pairs'] ?? null ) as $pair ) {
			$layout = self::text( $pair['layout'] ?? null );
			if ( null !== $layout ) {
				$pairs[] = array(
					'layout' => $layout,
					'theme'  => self::text( $pair['theme'] ?? null ),
					'ready'  => self::READY === ( $pair['status'] ?? null ),
				);
			}
		}
		return new self( $layouts, $themes, $pairs );
	}

	/**
	 * The looks as the product's record keeps them.
	 *
	 * @return array{layouts: list<string>, themes: list<string>}
	 */
	public function keys(): array {
		return array(
			'layouts' => array_values( array_map( static fn ( array $layout ): string => $layout['handle'], $this->layouts ) ),
			'themes'  => array_values( array_map( static fn ( array $theme ): string => $theme['key'], $this->themes ) ),
		);
	}

	public function has_themes(): bool {
		return array() !== $this->themes;
	}

	public function has_layouts(): bool {
		return array() !== $this->layouts;
	}

	/**
	 * The theme naming a key; null when the version has none.
	 *
	 * @param string $key A theme key.
	 * @return array{handle: string, key: string, name: string, status: string}|null
	 */
	public function theme( string $key ): ?array {
		foreach ( $this->themes as $theme ) {
			if ( $theme['key'] === $key ) {
				return $theme;
			}
		}
		return null;
	}

	/**
	 * The layout with a handle; null when the version has none.
	 *
	 * @param string $handle A layout handle.
	 * @return array{handle: string, name: string, status: string}|null
	 */
	public function layout( string $handle ): ?array {
		foreach ( $this->layouts as $layout ) {
			if ( $layout['handle'] === $handle ) {
				return $layout;
			}
		}
		return null;
	}

	/**
	 * Whether a layout is the one the template is read in when none is
	 * named: the first ready one. Null names it too, as does any handle on
	 * a template without layouts.
	 *
	 * @param string|null $handle A layout handle; null for none named.
	 */
	public function is_default( ?string $handle ): bool {
		if ( null === $handle ) {
			return true;
		}
		foreach ( $this->layouts as $layout ) {
			if ( self::READY === $layout['status'] ) {
				return $layout['handle'] === $handle;
			}
		}
		return true;
	}

	/**
	 * Whether a new design may be made in the theme, in some layout.
	 *
	 * @param string $key A theme key.
	 */
	public function theme_ready( string $key ): bool {
		$id = array_search( $key, array_map( static fn ( array $theme ): string => $theme['key'], $this->themes ), true );
		return is_string( $id ) && $this->any_ready( static fn ( array $pair ): bool => $pair['theme'] === $id );
	}

	/**
	 * Whether a new design may be made in the layout, in some theme.
	 *
	 * @param string $handle A layout handle.
	 */
	public function layout_ready( string $handle ): bool {
		$id = array_search( $handle, array_map( static fn ( array $layout ): string => $layout['handle'], $this->layouts ), true );
		return is_string( $id ) && $this->any_ready( static fn ( array $pair ): bool => $pair['layout'] === $id );
	}

	/**
	 * @param callable(array{layout: string, theme: string|null, ready: bool}): bool $matches Which pairs count.
	 */
	private function any_ready( callable $matches ): bool {
		foreach ( $this->pairs as $pair ) {
			if ( $pair['ready'] && $matches( $pair ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param mixed $value A list of objects, or anything else.
	 * @return list<array<mixed>>
	 */
	private static function list_of( mixed $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	/**
	 * @param mixed $value A text, or anything else.
	 */
	private static function text( mixed $value ): ?string {
		return is_string( $value ) && '' !== $value ? $value : null;
	}
}
