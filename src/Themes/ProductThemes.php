<?php
/**
 * What a product sells of its templates' themes and layouts.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Schema;
use WC_Product;

/**
 * A product's record of its looks, kept in the product's meta (a variation
 * reads its product's): the themes and layouts the merchant excluded, and
 * what `Projection` last worked out from the template version each side is
 * on. A theme is sold when it is ready on every side of the product that
 * has themes (of one of its configurations: the product's own, or a
 * variation's own setup) and not excluded; new themes are sold by
 * themselves. One not sold says why: excluded, retired, or not ready
 * (a draft, a pair whose fitting is not checked, or a side without it).
 * Layouts are worked out alike. A template's themes that the product does
 * not sell are listed too, so the merchant can see them.
 *
 * `held` says why the product's sides last stayed on their versions
 * (`Adoption`): a newer version of one has no theme or layout it sells.
 */
final class ProductThemes {

	public const META_KEY = Schema::PRODUCT_THEMES_META;

	public const SOLD = 'sold';

	public const EXCLUDED = 'excluded';

	public const UNAVAILABLE = 'unavailable';

	/**
	 * Why a look is not sold: a side's template retired it.
	 */
	public const RETIRED = 'retired';

	/**
	 * Why a look is not sold: a draft, or a pair whose fitting is not checked.
	 */
	public const NOT_READY = 'not_ready';

	/**
	 * Why a look is not sold: a side of the product has no such look.
	 */
	public const NOT_ON_EVERY_SIDE = 'not_on_every_side';

	/**
	 * What kind of look a held adoption misses.
	 */
	public const THEME = 'theme';

	public const LAYOUT = 'layout';

	/**
	 * @param string[]                                                                                    $excluded_themes  Theme keys the merchant does not sell.
	 * @phpstan-param list<string> $excluded_themes
	 * @param string[]                                                                                    $excluded_layouts Layout handles the merchant does not sell.
	 * @phpstan-param list<string> $excluded_layouts
	 * @param array<string, array{template: string, themes: list<string>, layouts: list<string>}>         $sides     Each side's template version and its looks, by `<product or variation id>:<side key>`.
	 * @param array<string, array{name: string, state: string, reason: string|null}>                      $themes  By theme key, in the order pages list them.
	 * @param array<string, array{name: string, state: string, reason: string|null}>                      $layouts By layout handle, in order.
	 * @param array<int, list<string>>                                                                    $configs The theme keys ready on every side with themes of each configuration, by the product's or variation's id.
	 * @param array{template: string, missing: list<array{kind: string, key: string, name: string}>}|null $held Why the sides last stayed on their versions; null when they moved.
	 */
	public function __construct(
		public readonly array $excluded_themes = array(),
		public readonly array $excluded_layouts = array(),
		public readonly array $sides = array(),
		public readonly array $themes = array(),
		public readonly array $layouts = array(),
		public readonly array $configs = array(),
		public readonly ?array $held = null,
	) {
	}

	/**
	 * The record of a product, or of a variation's product; an empty one when it has none.
	 *
	 * @param WC_Product $product A product or variation.
	 */
	public static function of( WC_Product $product ): self {
		return self::of_id( self::product_id( $product ) );
	}

	/**
	 * The record of a product by its id, not a variation's; an empty one when it has none.
	 *
	 * @param int $product_id A product.
	 */
	public static function of_id( int $product_id ): self {
		$raw = get_post_meta( $product_id, self::META_KEY, true );
		return is_string( $raw ) && '' !== $raw ? self::from_json( $raw ) : new self();
	}

	/**
	 * The id of the product a product or variation records its looks on.
	 *
	 * @param WC_Product $product A product or variation.
	 */
	public static function product_id( WC_Product $product ): int {
		return $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
	}

	/**
	 * Stores the record on a product, or of a variation's product; an empty
	 * record is removed. Written to the post's meta directly, so storing it
	 * saves nothing else of the product.
	 *
	 * @param WC_Product $product A product or variation.
	 * @return bool Whether anything changed.
	 */
	public function save_to( WC_Product $product ): bool {
		$product_id = self::product_id( $product );
		$before     = get_post_meta( $product_id, self::META_KEY, true );
		if ( $this->is_empty() ) {
			return '' !== $before && delete_post_meta( $product_id, self::META_KEY );
		}
		$json = (string) wp_json_encode( $this->to_array(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( $json === $before ) {
			return false;
		}
		update_post_meta( $product_id, self::META_KEY, wp_slash( $json ) );
		return true;
	}

	public function is_empty(): bool {
		return array() === $this->excluded_themes && array() === $this->excluded_layouts && array() === $this->sides && null === $this->held;
	}

	/**
	 * Whether the product has pages: its templates have themes.
	 */
	public function has_themes(): bool {
		return array() !== $this->themes;
	}

	/**
	 * The themes sold, by key, with their names, in the order pages list them.
	 *
	 * @return array<string, string>
	 */
	public function sold_themes(): array {
		return self::sold( $this->themes );
	}

	/**
	 * The layouts sold, by handle, with their names, in order.
	 *
	 * @return array<string, string>
	 */
	public function sold_layouts(): array {
		return self::sold( $this->layouts );
	}

	/**
	 * The page a shopper lands on when none is named: the first theme sold.
	 * Null when the product sells none.
	 */
	public function default_theme(): ?string {
		$sold = array_keys( $this->sold_themes() );
		return $sold[0] ?? null;
	}

	/**
	 * A copy with other exclusions, kept as given in their order, without repeats.
	 *
	 * @param string[] $themes  Theme keys.
	 * @phpstan-param list<string> $themes
	 * @param string[] $layouts Layout handles.
	 * @phpstan-param list<string> $layouts
	 */
	public function with_exclusions( array $themes, array $layouts ): self {
		return new self( array_values( array_unique( $themes ) ), array_values( array_unique( $layouts ) ), $this->sides, $this->themes, $this->layouts, $this->configs, $this->held );
	}

	/**
	 * A copy saying why the sides stayed, or that they moved (null).
	 *
	 * @param array{template: string, missing: list<array{kind: string, key: string, name: string}>}|null $held Why they stayed.
	 */
	public function with_held( ?array $held ): self {
		return new self( $this->excluded_themes, $this->excluded_layouts, $this->sides, $this->themes, $this->layouts, $this->configs, $held );
	}

	/**
	 * The record worked out again from the looks of each configuration's
	 * sides, keeping the merchant's exclusions and what held the sides.
	 *
	 * @param array<int, array<string, array{template: string, looks: TemplateLooks}>> $configs Each configuration's sides, by side key, by the product's or variation's id; the product's own first.
	 */
	public function projected( array $configs ): self {
		$sides  = array();
		$names  = array();
		$layout = array();
		$ready  = array();
		$themed = array();
		$laid   = array();
		$placed = array();
		foreach ( $configs as $config_id => $config_sides ) {
			$ready[ $config_id ] = null;
			$own_layouts         = null;
			foreach ( $config_sides as $key => $side ) {
				$looks                            = $side['looks'];
				$sides[ $config_id . ':' . $key ] = array( 'template' => $side['template'] ) + $looks->keys();
				if ( $looks->has_themes() ) {
					$themed[]            = $looks;
					$here                = array_values( array_filter( array_keys( self::theme_names( $looks ) ), static fn ( string $key ): bool => $looks->theme_ready( $key ) ) );
					$ready[ $config_id ] = null === $ready[ $config_id ] ? $here : array_values( array_intersect( $ready[ $config_id ], $here ) );
					$names              += self::theme_names( $looks );
				}
				if ( $looks->has_layouts() ) {
					$laid[]      = $looks;
					$here        = array_values( array_filter( $looks->keys()['layouts'], static fn ( string $handle ): bool => $looks->layout_ready( $handle ) ) );
					$own_layouts = null === $own_layouts ? $here : array_values( array_intersect( $own_layouts, $here ) );
					foreach ( $looks->layouts as $one ) {
						$layout[ $one['handle'] ] ??= $one['name'];
					}
				}
			}
			$placed[ $config_id ] = $own_layouts ?? array();
		}
		$ready        = array_map( static fn ( ?array $keys ): array => $keys ?? array(), $ready );
		$sold         = array_values( array_unique( array_merge( array(), ...array_values( $ready ) ) ) );
		$sold_layouts = array_values( array_unique( array_merge( array(), ...array_values( $placed ) ) ) );

		$themes = array();
		foreach ( self::in_name_order( $names ) as $key => $name ) {
			$themes[ $key ] = self::state( $key, $name, $sold, $this->excluded_themes, $themed, static fn ( TemplateLooks $looks, string $key ): ?array => $looks->theme( $key ) );
		}
		$layouts = array();
		foreach ( $layout as $handle => $name ) {
			$layouts[ $handle ] = self::state( $handle, $name, $sold_layouts, $this->excluded_layouts, $laid, static fn ( TemplateLooks $looks, string $handle ): ?array => $looks->layout( $handle ) );
		}
		return new self( $this->excluded_themes, $this->excluded_layouts, $sides, $themes, $layouts, array_filter( $ready, static fn ( array $keys ): bool => array() !== $keys ), $this->held );
	}

	/**
	 * Whether a look is sold, and why not.
	 *
	 * @param string                                                        $key      The theme key or layout handle.
	 * @param string                                                        $name     Its name.
	 * @param string[]                                                      $sold     The keys ready on every side of some configuration.
	 * @phpstan-param list<string> $sold
	 * @param string[]                                                      $excluded The keys the merchant excluded.
	 * @phpstan-param list<string> $excluded
	 * @param TemplateLooks[]                                               $sides    The looks of every side that has such looks.
	 * @phpstan-param list<TemplateLooks> $sides
	 * @param callable(TemplateLooks, string): (array{status: string}|null) $find     Finds the look on a side.
	 * @return array{name: string, state: string, reason: string|null}
	 */
	private static function state( string $key, string $name, array $sold, array $excluded, array $sides, callable $find ): array {
		if ( in_array( $key, $excluded, true ) ) {
			return array(
				'name'   => $name,
				'state'  => self::EXCLUDED,
				'reason' => null,
			);
		}
		if ( in_array( $key, $sold, true ) ) {
			return array(
				'name'   => $name,
				'state'  => self::SOLD,
				'reason' => null,
			);
		}
		$reason = self::NOT_READY;
		foreach ( $sides as $looks ) {
			$look = $find( $looks, $key );
			if ( null === $look ) {
				$reason = self::NOT_ON_EVERY_SIDE;
			} elseif ( TemplateLooks::RETIRED === $look['status'] ) {
				$reason = self::RETIRED;
				break;
			}
		}
		return array(
			'name'   => $name,
			'state'  => self::UNAVAILABLE,
			'reason' => $reason,
		);
	}

	/**
	 * A side's themes' names, by key.
	 *
	 * @param TemplateLooks $looks A side's looks.
	 * @return array<string, string>
	 */
	private static function theme_names( TemplateLooks $looks ): array {
		$names = array();
		foreach ( $looks->themes as $theme ) {
			$names[ $theme['key'] ] = $theme['name'];
		}
		return $names;
	}

	/**
	 * Looks in the order their pages are listed: by name, as a shopper reads
	 * it, then by key.
	 *
	 * @param array<string, string> $names Names by key.
	 * @return array<string, string>
	 */
	private static function in_name_order( array $names ): array {
		uksort(
			$names,
			static fn ( int|string $a, int|string $b ): int => array( strtolower( remove_accents( $names[ $a ] ) ), (string) $a ) <=> array( strtolower( remove_accents( $names[ $b ] ) ), (string) $b )
		);
		return $names;
	}

	/**
	 * @param array<string, array{name: string, state: string, reason: string|null}> $looks By key.
	 * @return array<string, string>
	 */
	private static function sold( array $looks ): array {
		$sold = array();
		foreach ( $looks as $key => $look ) {
			if ( self::SOLD === $look['state'] ) {
				$sold[ $key ] = $look['name'];
			}
		}
		return $sold;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'excluded_themes'  => $this->excluded_themes,
			'excluded_layouts' => $this->excluded_layouts,
			'sides'            => (object) $this->sides,
			'themes'           => (object) $this->themes,
			'layouts'          => (object) $this->layouts,
			'configs'          => (object) $this->configs,
			'held'             => $this->held,
		);
	}

	/**
	 * A stored record; what it does not hold reads as nothing.
	 *
	 * @param string $json As `save_to()` stored it.
	 */
	public static function from_json( string $json ): self {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return new self();
		}
		$texts = static fn ( mixed $values ): array => is_array( $values ) ? array_values( array_filter( $values, 'is_string' ) ) : array();
		$sides = array();
		foreach ( is_array( $data['sides'] ?? null ) ? $data['sides'] : array() as $key => $side ) {
			if ( is_array( $side ) && is_string( $side['template'] ?? null ) ) {
				$sides[ (string) $key ] = array(
					'template' => $side['template'],
					'themes'   => $texts( $side['themes'] ?? null ),
					'layouts'  => $texts( $side['layouts'] ?? null ),
				);
			}
		}
		$looks   = static function ( mixed $stored ): array {
			$read = array();
			foreach ( is_array( $stored ) ? $stored : array() as $key => $look ) {
				if ( is_array( $look ) && is_string( $look['name'] ?? null ) && is_string( $look['state'] ?? null ) ) {
					$read[ (string) $key ] = array(
						'name'   => $look['name'],
						'state'  => $look['state'],
						'reason' => is_string( $look['reason'] ?? null ) ? $look['reason'] : null,
					);
				}
			}
			return $read;
		};
		$configs = array();
		foreach ( is_array( $data['configs'] ?? null ) ? $data['configs'] : array() as $id => $keys ) {
			$configs[ (int) $id ] = $texts( $keys );
		}
		$held = $data['held'] ?? null;
		if ( is_array( $held ) && is_string( $held['template'] ?? null ) && is_array( $held['missing'] ?? null ) ) {
			$missing = array();
			foreach ( $held['missing'] as $item ) {
				if ( is_array( $item ) && is_string( $item['kind'] ?? null ) && is_string( $item['key'] ?? null ) && is_string( $item['name'] ?? null ) ) {
					$missing[] = array(
						'kind' => $item['kind'],
						'key'  => $item['key'],
						'name' => $item['name'],
					);
				}
			}
			$held = array(
				'template' => $held['template'],
				'missing'  => $missing,
			);
		} else {
			$held = null;
		}
		return new self( $texts( $data['excluded_themes'] ?? null ), $texts( $data['excluded_layouts'] ?? null ), $sides, $looks( $data['themes'] ?? null ), $looks( $data['layouts'] ?? null ), $configs, $held );
	}
}
