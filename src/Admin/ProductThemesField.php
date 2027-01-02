<?php
/**
 * The Themes section of a product's Pixonaut tab.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Admin;

use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Pages\CardSettings;
use Pixonaut\WooCommerce\Pages\PageCards;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Pages\PageWriteFailed;
use Pixonaut\WooCommerce\Templates;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\Projection;
use WC_Product;

/**
 * Lists the themes and layouts a product's templates have: each sold,
 * excluded by the merchant, or not sold (retired, not ready, not on every
 * side), with a box to stop selling one or sell it again, and, when a newer
 * template version was not taken because it lacks one the product sells,
 * what is missing and how to move on. The looks that are the product's
 * pages are listed in the Pages section after it (`ProductPagesField`),
 * with the same boxes.
 */
final class ProductThemesField {

	/**
	 * The posted fields holding the theme keys and layout handles sold,
	 * and the ones listed, so a box left unticked reads as excluded.
	 */
	public const THEMES_FIELD = 'pixonaut_sold_themes';

	public const LAYOUTS_FIELD = 'pixonaut_sold_layouts';

	public const LISTED_FIELD = 'pixonaut_listed_looks';

	/**
	 * The posted fields of how the product's pages are listed as cards (`CardSettings`).
	 */
	public const CAP_FIELD = 'pixonaut_card_cap';

	public const SORT_FIELD = 'pixonaut_card_sort';

	public const COLLECTION_FIELD = 'pixonaut_card_collection';

	/**
	 * @param Templates              $templates  Renders the section.
	 * @param Projection             $projection Works out what the product sells after a change.
	 * @param ProductPagesField|null $pages      The Pages section, shown after it; null for none.
	 */
	public function __construct(
		private readonly Templates $templates,
		private readonly Projection $projection,
		private readonly ?ProductPagesField $pages = null,
	) {
	}

	public function register(): void {
		// After the Pixonaut tab stores the product's configuration, at 10.
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ), 20 );
	}

	/**
	 * The section for a product; empty when its templates have no themes or layouts.
	 *
	 * @param WC_Product $product A product.
	 */
	public function html( WC_Product $product ): string {
		$record = ProductThemes::of( $product );
		if ( array() === $record->themes && array() === $record->layouts && null === $record->held ) {
			return '';
		}
		$pages   = null === $this->pages ? '' : $this->pages->html(
			$product,
			array(
				'field'  => $record->has_themes() ? self::THEMES_FIELD : self::LAYOUTS_FIELD,
				'listed' => self::LISTED_FIELD,
			)
		);
		$themes  = $record->themes;
		$layouts = $record->layouts;
		if ( '' !== $pages ) {
			// The looks that are pages are sold or not in the Pages section.
			if ( $record->has_themes() ) {
				$themes = array();
			} else {
				$layouts = array();
			}
		}
		return $this->templates->html(
			'admin/product-themes.php',
			array(
				'themes'        => $themes,
				'layouts'       => $layouts,
				'themes_field'  => self::THEMES_FIELD,
				'layouts_field' => self::LAYOUTS_FIELD,
				'listed_field'  => self::LISTED_FIELD,
				'held'          => null === $record->held ? '' : self::held_text( $record->held ),
				'sold'          => count( $record->sold_themes() ),
				'reasons'       => self::reasons(),
				'cards'         => PageUrls::has_pages( $product->get_id() ) ? CardSettings::of( $product->get_id() ) : null,
				'card_fields'   => array(
					'cap'        => self::CAP_FIELD,
					'sort'       => self::SORT_FIELD,
					'collection' => self::COLLECTION_FIELD,
				),
			)
		) . $pages;
	}

	/**
	 * What each reason a look is not sold says to the merchant, by reason.
	 *
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			/* translators: Why a product does not sell a theme or layout: Pixonaut retired it from the template. Product's Pixonaut tab. */
				ProductThemes::RETIRED       => __( 'Retired in Pixonaut: only reorders of designs made in it', 'pixonaut-for-woocommerce' ),
			/* translators: Why a product does not sell a theme or layout: Pixonaut has not finished it yet. Product's Pixonaut tab. */
			ProductThemes::NOT_READY         => __( 'Not ready in Pixonaut yet', 'pixonaut-for-woocommerce' ),
			/* translators: Why a product does not sell a theme: one of its printed sides has no such theme. Product's Pixonaut tab. */
			ProductThemes::NOT_ON_EVERY_SIDE => __( 'Not on every printed side', 'pixonaut-for-woocommerce' ),
		);
	}

	/**
	 * Stores the looks the merchant stopped or started selling.
	 *
	 * @param mixed $product_id The product saved.
	 */
	public function save( mixed $product_id ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ProductPanel checked the tab's nonce; WooCommerce checked the product form's.
		if ( ! isset( $_POST[ self::LISTED_FIELD ] ) || ! is_array( $_POST[ self::LISTED_FIELD ] ) || ! current_user_can( 'edit_post', (int) $product_id ) ) {
			return;
		}
		$product = wc_get_product( (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$listed  = map_deep( wp_unslash( $_POST[ self::LISTED_FIELD ] ), 'sanitize_key' );
		$themes  = isset( $_POST[ self::THEMES_FIELD ] ) && is_array( $_POST[ self::THEMES_FIELD ] ) ? map_deep( wp_unslash( $_POST[ self::THEMES_FIELD ] ), 'sanitize_key' ) : array();
		$layouts = isset( $_POST[ self::LAYOUTS_FIELD ] ) && is_array( $_POST[ self::LAYOUTS_FIELD ] ) ? map_deep( wp_unslash( $_POST[ self::LAYOUTS_FIELD ] ), 'sanitize_key' ) : array();
		$sort    = isset( $_POST[ self::SORT_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::SORT_FIELD ] ) ) : null;
		$cap     = isset( $_POST[ self::CAP_FIELD ] ) ? absint( wp_unslash( $_POST[ self::CAP_FIELD ] ) ) : 0;
		$cards   = isset( $_POST[ self::COLLECTION_FIELD ] ) ? absint( wp_unslash( $_POST[ self::COLLECTION_FIELD ] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( null !== $sort ) {
			// An empty cap lists every card.
			$this->list_as(
				$product,
				CardSettings::of( $product->get_id() )->with(
					array(
						'cap'        => $cap > 0 ? $cap : null,
						'sort'       => $sort,
						'collection' => $cards,
					)
				)
			);
		}
		$record = ProductThemes::of( $product );
		$this->exclude(
			$product,
			self::excluded( $record->excluded_themes, (array) ( $listed['themes'] ?? array() ), (array) $themes ),
			self::excluded( $record->excluded_layouts, (array) ( $listed['layouts'] ?? array() ), (array) $layouts )
		);
	}

	/**
	 * Stores how a product's pages are listed as cards, and ranks them again.
	 *
	 * @param WC_Product   $product  A product with pages.
	 * @param CardSettings $settings Its card settings.
	 */
	public function list_as( WC_Product $product, CardSettings $settings ): void {
		if ( ! $settings->save_to( $product->get_id() ) ) {
			return;
		}
		try {
			PageCards::rank( $product );
		} catch ( PageWriteFailed ) {
			// Ranked again by the product's next projection.
			$this->projection->queue( $product );
		}
		// A pin changes the page the product's own address sends the shopper to.
		PagePurge::product( $product->get_id() );
	}

	/**
	 * Sets what a product excludes, works out what it sells, and, when an
	 * exclusion could release sides held on their versions, checks them again.
	 *
	 * @param WC_Product $product A product.
	 * @param string[]   $themes  Theme keys it does not sell.
	 * @param string[]   $layouts Layout handles it does not sell.
	 * @phpstan-param list<string> $themes
	 * @phpstan-param list<string> $layouts
	 * @return ProductThemes The record after the change.
	 */
	public function exclude( WC_Product $product, array $themes, array $layouts ): ProductThemes {
		$record = ProductThemes::of( $product );
		$next   = $record->with_exclusions( $themes, $layouts );
		if ( ! $next->save_to( $product ) ) {
			return $record;
		}
		$this->projection->queue( $product );
		if ( null !== $record->held ) {
			ProductRecheck::queue_soon( array( $product->get_id() ) );
		}
		return ProductThemes::of( $product );
	}

	/**
	 * What a product held on its versions says: the template and each look missing.
	 *
	 * @param array{template: string, missing: list<array{kind: string, key: string, name: string}>} $held What held it.
	 */
	public static function held_text( array $held ): string {
		$lacks = array();
		foreach ( $held['missing'] as $missing ) {
			$lacks[] = ProductThemes::THEME === $missing['kind']
				/* translators: %s: a theme's name, such as Havet. Part of the notice on a product held on an older template version: "the new version has no theme Havet". */
				? sprintf( __( 'theme %s', 'pixonaut-for-woocommerce' ), $missing['name'] )
				/* translators: %s: a layout's name, such as Stående. Part of the notice on a product held on an older template version: "the new version has no layout Stående". */
				: sprintf( __( 'layout %s', 'pixonaut-for-woocommerce' ), $missing['name'] );
		}
		return sprintf(
			/* translators: 1: the template's name, such as Födelsetavla. 2: what the new version lacks, such as "theme Havet". 3: the names of the missing themes or layouts, such as Havet. Notice in the product's Pixonaut tab. */
			__( 'Still on the previous version of %1$s: the new version has no %2$s. Stop selling %3$s here, or restore it in Pixonaut.', 'pixonaut-for-woocommerce' ),
			$held['template'],
			wp_sprintf_l( '%l', $lacks ),
			wp_sprintf_l( '%l', array_column( $held['missing'], 'name' ) )
		);
	}

	/**
	 * The looks excluded after the form: those listed and left unticked,
	 * and those excluded before that the form did not list.
	 *
	 * @param string[] $before Excluded before.
	 * @param mixed[]  $listed The ones the form listed.
	 * @param mixed[]  $sold   The ones ticked.
	 * @phpstan-param list<string> $before
	 * @return list<string>
	 */
	private static function excluded( array $before, array $listed, array $sold ): array {
		$listed = array_map( 'strval', $listed );
		$sold   = array_map( 'strval', $sold );
		$kept   = array_values( array_diff( $before, $listed ) );
		return array_values( array_unique( array_merge( $kept, array_diff( $listed, $sold ) ) ) );
	}
}
