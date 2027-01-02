<?php
/**
 * The ability that reads a product's pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use Pixonaut\WooCommerce\Pages\PageGate;
use Pixonaut\WooCommerce\Pages\PageNames;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PageRow;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use WC_Product;
use WP_Error;

/**
 * Reads a product's pages, as its Pages section lists them: each page's
 * key, name, address and slug, whether it is sold, whether it is pinned,
 * whether search engines list it and why not, the state of its own text,
 * and its settings. Whoever may edit the product may read it.
 */
final class GetProductPages implements Ability {

	/**
	 * A text's state: none, a draft, approved, or approved with a draft waiting.
	 */
	public const TEXT_STATES = array( 'none', 'draft', 'approved', 'rewrite' );

	public function name(): string {
		return 'get-product-pages';
	}

	public function definition(): array {
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Read a product’s pages', 'pixonaut-for-woocommerce' ),
			'description'         => sprintf(
				/* translators: 1: the fewest words of a page's own text. 2: the tool that writes drafts. 3: the tool that approves them. 4: the tool that changes pages' settings. */
				__( 'Reads the pages of a product that sells its templates\' themes (one page per theme, such as Havet) or layouts: each page\'s `key` (`theme:<theme key>` or `layout:<handle>`), `name`, `url`, `slug`, `state` (`sold`, `unchecked`: shown but not sold yet, `retired`, `excluded`, `gone`), `pinned`, and `index`: whether search engines list it (`indexable`) and, when not, `reason`: `not_sold`, `turned_off`, `no_text`, `too_short` (fewer than %1$d words), `too_similar` (with `similar_to`, the page key or `product` whose text it is too like; the page approved first keeps its place), or `no_picture`. `text` is `none` (the page shows the product\'s own text), `draft`, `approved`, or `rewrite` (approved, with a new draft waiting). `settings` has `index` (`auto` or `noindex`) and `gallery`, the gallery\'s order by picture key. `default_page` is the page the product\'s address opens. Write drafts with `%2$s`, approve them with `%3$s`, and pin, rename or turn listing off with `%4$s`.', 'pixonaut-for-woocommerce' ),
				PageGate::MIN_WORDS,
				Abilities::tool( 'set-page-texts' ),
				Abilities::tool( 'approve-page-texts' ),
				Abilities::tool( 'set-page-settings' )
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => self::output_schema(),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( ProductLinks::class, 'can_edit' ),
			'annotations'         => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * @param mixed $input `product_id`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = self::product( $input );
		return $product instanceof WC_Product ? self::answer( $product ) : $product;
	}

	/**
	 * The product named in the input, when it is a product, not a variation.
	 *
	 * @param mixed $input The ability's input, with `product_id`.
	 */
	public static function product( mixed $input ): WC_Product|WP_Error {
		$product = ProductLinks::product( $input );
		if ( $product instanceof WC_Product && $product->get_parent_id() > 0 ) {
			return new WP_Error( 'pixonaut_wc_pages_on_variation', __( 'Pages are the product\'s, not one of its variations\': give the product\'s id.', 'pixonaut-for-woocommerce' ) );
		}
		return $product;
	}

	/**
	 * A product's pages, as this ability and the ones changing them answer.
	 *
	 * @param WC_Product $product A product.
	 * @return array<string, mixed>
	 */
	public static function answer( WC_Product $product ): array {
		PageTexts::forget();
		$record  = ProductThemes::of( $product );
		$axis    = PageRows::axis( $record );
		$judged  = PageGate::judge_all( $product, $record );
		$texts   = PageTexts::of_product( $product->get_id() );
		$pins    = PagePins::of( $product->get_id() );
		$default = PageTable::default_page( $product->get_id() );
		$pages   = array();
		foreach ( PageTable::pages_of( $product->get_id() ) as $page ) {
			$key = (string) $page->page_key;
			if ( ! isset( $axis[ $key ], $judged[ $key ] ) ) {
				continue;
			}
			$pages[] = self::page( $product, $page, $judged[ $key ]->to_array() + array( 'message' => $judged[ $key ]->text( static fn ( string $other ): string => PageNames::name( $product, $other ) ) ), $texts[ $key ] ?? null, in_array( $key, $pins, true ) );
		}
		return array(
			'product_id'   => $product->get_id(),
			'pages'        => $pages,
			'pins'         => $pins,
			'default_page' => $default?->page_key,
		);
	}

	/**
	 * One page's answer.
	 *
	 * @param WC_Product                                                $product The product.
	 * @param PageRow                                                   $page    The page.
	 * @param array<string, mixed>                                      $index   What the gate made of it.
	 * @param array{approved: PageText|null, draft: PageText|null}|null $text    Its texts.
	 * @param bool                                                      $pinned  Whether it is pinned.
	 * @return array<string, mixed>
	 */
	private static function page( WC_Product $product, PageRow $page, array $index, ?array $text, bool $pinned ): array {
		$approved = $text['approved'] ?? null;
		$held     = $text['draft'] ?? null;
		$draft    = PageText::waiting( $held );
		$settings = $approved ?? $held;
		return array(
			'key'      => (string) $page->page_key,
			'name'     => PageNames::name( $product, (string) $page->page_key ),
			'url'      => PageUrls::of_row( $page ),
			'slug'     => $page->slug,
			'state'    => $page->state,
			'pinned'   => $pinned,
			'index'    => $index,
			'text'     => null === $approved ? ( null === $draft ? 'none' : 'draft' ) : ( null === $draft ? 'approved' : 'rewrite' ),
			'settings' => array(
				'index'   => $settings->index ?? PageText::INDEX_AUTO,
				'gallery' => $settings->gallery ?? array(),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'product_id'   => array( 'type' => 'integer' ),
				'pages'        => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'key'      => array( 'type' => 'string' ),
							'name'     => array( 'type' => 'string' ),
							'url'      => array( 'type' => array( 'string', 'null' ) ),
							'slug'     => array( 'type' => 'string' ),
							'state'    => array(
								'type' => 'string',
								'enum' => array( PageRow::SOLD, PageRow::UNCHECKED, PageRow::RETIRED, PageRow::EXCLUDED, PageRow::GONE ),
							),
							'pinned'   => array( 'type' => 'boolean' ),
							'index'    => self::index_schema(),
							'text'     => array(
								'type' => 'string',
								'enum' => self::TEXT_STATES,
							),
							'settings' => array(
								'type'       => 'object',
								'properties' => array(
									'index'   => array(
										'type' => 'string',
										'enum' => array( PageText::INDEX_AUTO, PageText::INDEX_NEVER ),
									),
									'gallery' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
								),
							),
						),
					),
				),
				'pins'         => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'default_page' => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * What the gate made of a page.
	 *
	 * @return array<string, mixed>
	 */
	public static function index_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'indexable'  => array( 'type' => 'boolean' ),
				'reason'     => array(
					'type' => array( 'string', 'null' ),
					'enum' => array( PageGate::NOT_SOLD, PageGate::TURNED_OFF, PageGate::NO_TEXT, PageGate::TOO_SHORT, PageGate::TOO_SIMILAR, PageGate::NO_PICTURE, null ),
				),
				'similar_to' => array( 'type' => array( 'string', 'null' ) ),
				'words'      => array( 'type' => 'integer' ),
				'message'    => array( 'type' => 'string' ),
			),
		);
	}
}
