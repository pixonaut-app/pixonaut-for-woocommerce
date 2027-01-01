<?php
/**
 * Whether a product's sides may move to their templates' newer versions.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Themes;

use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\TemplateId;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Exception\ApiException;
use Pixonaut\WooCommerce\Vendor\Psr\Log\LoggerInterface;
use WC_Product;

/**
 * A product's sides follow their templates' published versions together,
 * or not at all. When a newer version of one side's template no longer has
 * a theme or layout the product sells (not retired: gone), no side moves:
 * the product keeps selling what it sold, and its record names what is
 * missing, so the merchant can restore it in Pixonaut or stop selling it.
 * A theme or layout a version retires, or makes a draft, is no reason to
 * stay: the product moves and stops selling it, or shows its page as not
 * ready. One the merchant excluded is not missing either, so excluding it
 * lets the product move.
 */
final class Adoption {

	/**
	 * @param Projection      $projection Reads the templates' looks.
	 * @param LoggerInterface $logger     Logs a product held on its versions.
	 */
	public function __construct(
		private readonly Projection $projection,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * What keeps a product's or variation's sides on their versions, when
	 * its check moved some; null when they may move.
	 *
	 * @param WC_Product    $product A product or variation.
	 * @param ProductConfig $stored  Its configuration as stored.
	 * @param ProductConfig $checked Its configuration as the check moved it.
	 * @return array{template: string, missing: list<array{kind: string, key: string, name: string}>}|null
	 */
	public function held( WC_Product $product, ProductConfig $stored, ProductConfig $checked ): ?array {
		$record = ProductThemes::of( $product );
		// An exclusion made since the looks were last worked out counts already.
		$themes  = array_values( array_diff( array_map( 'strval', array_keys( $record->sold_themes() ) ), $record->excluded_themes ) );
		$layouts = array_values( array_diff( array_map( 'strval', array_keys( $record->sold_layouts() ) ), $record->excluded_layouts ) );
		if ( array() === $themes && array() === $layouts ) {
			return null;
		}
		$before = array();
		foreach ( $stored->sides as $side ) {
			$before[ $side->key ] = $side;
		}
		foreach ( $checked->personalised_sides() as $side ) {
			$was  = $before[ $side->key ] ?? null;
			$kept = $record->sides[ $product->get_id() . ':' . $side->key ] ?? null;
			if ( null === $side->template_version || null === $kept || ( null !== $was && $was->template_base_id === $side->template_base_id && $was->template_version === $side->template_version ) ) {
				continue;
			}
			$moved_to = (string) new TemplateId( $side->template_base_id, $side->template_version );
			try {
				$looks = $this->projection->looks( $moved_to );
			} catch ( ApiException $e ) {
				// Judged on the next re-check; the check itself read the version, so this is rare.
				continue;
			}
			$missing = array();
			foreach ( array_intersect( $themes, $kept['themes'] ) as $key ) {
				if ( null === $looks->theme( $key ) ) {
					$missing[] = array(
						'kind' => ProductThemes::THEME,
						'key'  => $key,
						'name' => $record->themes[ $key ]['name'] ?? $key,
					);
				}
			}
			foreach ( array_intersect( $layouts, $kept['layouts'] ) as $handle ) {
				if ( null === $looks->layout( $handle ) ) {
					$missing[] = array(
						'kind' => ProductThemes::LAYOUT,
						'key'  => $handle,
						'name' => $record->layouts[ $handle ]['name'] ?? $handle,
					);
				}
			}
			if ( array() !== $missing ) {
				$this->logger->warning(
					'A product stays on its template versions: a newer version has no theme or layout it sells.',
					array(
						'product' => $product->get_id(),
						'from'    => $kept['template'],
						'to'      => $moved_to,
						'missing' => array_column( $missing, 'key' ),
					)
				);
				return array(
					'template' => $side->template_name ?? $side->template_base_id,
					'missing'  => $missing,
				);
			}
		}
		return null;
	}

	/**
	 * Records why the product's sides stayed, or clears it once they move.
	 *
	 * @param WC_Product                                                                                  $product A product or variation.
	 * @param array{template: string, missing: list<array{kind: string, key: string, name: string}>}|null $held    What held them; null when they moved.
	 */
	public function note( WC_Product $product, ?array $held ): void {
		$record = ProductThemes::of( $product );
		if ( $record->held !== $held && ! $record->is_empty() ) {
			$record->with_held( $held )->save_to( $product );
		}
	}
}
