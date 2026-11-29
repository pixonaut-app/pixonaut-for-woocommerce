<?php
/**
 * The ability that arranges a product's designer form.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Abilities;

use LogicException;
use Pixonaut\WooCommerce\Catalogue\FormGroups;
use Pixonaut\WooCommerce\Catalogue\PostedSides;
use Pixonaut\WooCommerce\Catalogue\ProductConfig;
use Pixonaut\WooCommerce\Catalogue\Side;
use Pixonaut\WooCommerce\Catalogue\VariationAttributes;
use Pixonaut\WooCommerce\FormLayout;
use Pixonaut\WooCommerce\GroupNumbers;
use Pixonaut\WooCommerce\Layout;
use Pixonaut\WooCommerce\OptionGroups;
use Pixonaut\WooCommerce\Storefront\FormGroupsMount;
use WC_Product;
use WP_Error;
use WP_Http;

/**
 * Sets what the Pixonaut tab arranges of a simple or variable product's
 * designer form, and nothing else: the groups of the sides named, where
 * the product's options stand, whether the groups are numbered, and the
 * layouts. The sides themselves, their templates, placements and print
 * sizes, and the variations' own setups stay as they are, and Pixonaut is
 * not asked to check the product again. A side only variations with a
 * setup of their own have is arranged on each of them. An arrangement is
 * checked against the product and its template before anything is saved:
 * one naming an option the product does not have, or a field or group the
 * template does not offer, refuses the whole call and says each. Whoever
 * may edit the product may set it.
 *
 * @phpstan-import-type VariationSetup from GetProductForm
 */
final class SetProductForm implements Ability {

	/**
	 * The choices a call may set; `''` takes one back to the store's.
	 */
	private const CHOICES = array( 'layout', 'form_layout', 'option_groups', 'group_numbers' );

	/**
	 * @param GetProductForm $read Reads the template's groups, and answers what the product has now.
	 */
	public function __construct( private readonly GetProductForm $read ) {
	}

	public function name(): string {
		return 'set-product-form';
	}

	public function definition(): array {
		$choice = static fn ( array $available, string $what ): array => array(
			'type'        => 'string',
			'description' => $what,
			'enum'        => array_merge( array( '' ), $available ),
		);
		return array(
			/* translators: Name of an ability an AI assistant or an MCP client can use on the store. */
			'label'               => __( 'Arrange a product\'s designer form', 'pixonaut-for-woocommerce' ),
			'description'         => __( 'Arranges a simple or variable product\'s designer form, as its Pixonaut tab does: the `form_groups` of each side named by its `key` (null for the template\'s own form), `option_groups`, `group_numbers`, `form_layout` and `layout`. Only what is given changes: a side left out keeps its arrangement, and the sides, their templates, placements and print sizes, and the variations\' own setups are kept. A side only variations with a setup of their own have, such as a back the product itself does not print, is arranged on each of them, checked against each of their templates. Read what an arrangement may name with `get-product-form`: an option the product does not have, or a field or group its template does not offer, refuses the whole call and the answer says each. The answer is the product\'s form now, as `get-product-form` gives it.', 'pixonaut-for-woocommerce' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id'    => array(
						'type'        => 'integer',
						'description' => __( 'A simple or variable product.', 'pixonaut-for-woocommerce' ),
						'minimum'     => 1,
					),
					'sides'         => array(
						'type'     => 'array',
						'maxItems' => PostedSides::MAX_SIDES,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'key'         => array(
									'type'        => 'string',
									'description' => __( 'One of the product\'s sides, by its key.', 'pixonaut-for-woocommerce' ),
								),
								'form_groups' => GetProductForm::form_groups_schema(),
							),
							'required'             => array( 'key', 'form_groups' ),
							'additionalProperties' => false,
						),
					),
					'layout'        => $choice( Layout::available(), __( 'The product page layout; empty for the store\'s.', 'pixonaut-for-woocommerce' ) ),
					'form_layout'   => $choice( FormLayout::available(), __( 'The form layout; empty for the store\'s.', 'pixonaut-for-woocommerce' ) ),
					'option_groups' => $choice( OptionGroups::available(), __( 'Where the product\'s options stand on a side not arranged by hand: `on_top`, unnumbered, or each in a group of its own, `first` or `last`; empty for the store\'s.', 'pixonaut-for-woocommerce' ) ),
					'group_numbers' => $choice( GroupNumbers::available(), __( 'Whether the form numbers its groups; empty for the store\'s.', 'pixonaut-for-woocommerce' ) ),
				),
				'required'             => array( 'product_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => GetProductForm::output_schema(),
			'execute_callback'    => array( $this, 'execute' ),
			'permission_callback' => array( ProductLinks::class, 'can_edit' ),
			'annotations'         => array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			),
		);
	}

	/**
	 * @param mixed $input `product_id`, and what to set.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( mixed $input = null ): array|WP_Error {
		$product = ProductLinks::product( $input );
		if ( ! $product instanceof WC_Product ) {
			return $product;
		}
		$input = (array) $input;
		if ( ! is_array( $input['sides'] ?? null ) && array() === array_intersect_key( $input, array_flip( self::CHOICES ) ) ) {
			return new WP_Error( 'pixonaut_wc_ability_nothing_to_set', __( 'Give `sides`, `option_groups`, `group_numbers`, `form_layout` or `layout`.', 'pixonaut-for-woocommerce' ) );
		}
		if ( ! ProductConfig::writable_on( $product ) ) {
			return self::newer_configuration();
		}
		$document = ProductConfig::document_on( $product );
		if ( null === $document ) {
			return new WP_Error( 'pixonaut_wc_ability_not_set_up', __( 'The product has no Pixonaut setup, so it has no form to arrange. Link it to a template first.', 'pixonaut-for-woocommerce' ) );
		}
		$config   = ProductConfig::stored_on( $product );
		$arranged = $this->arranged( $product, $config, is_array( $input['sides'] ?? null ) ? $input['sides'] : array() );
		if ( $arranged instanceof WP_Error ) {
			return $arranged;
		}
		[ $sides, $variations ] = $arranged;
		$changed                = self::with_choices( $config->with_sides( $sides ), $input );
		// The variations first, then the product: a conflict on any of them puts back what was written, so nothing changes.
		$written = array();
		try {
			foreach ( $variations as $arranged_variation ) {
				if ( ! $arranged_variation['after']->replace_on( $arranged_variation['variation'], $arranged_variation['document'] ) ) {
					self::put_back( $written );
					return self::changed_meanwhile();
				}
				$written[] = $arranged_variation;
			}
			if ( ! $changed->replace_on( $product, $document ) ) {
				self::put_back( $written );
				return self::changed_meanwhile();
			}
		} catch ( LogicException $e ) {
			self::put_back( $written );
			return self::newer_configuration();
		}
		$saved = wc_get_product( $product->get_id() );
		return $this->read->answer( $saved instanceof WC_Product ? $saved : $product );
	}

	/**
	 * The product's sides with the arrangements given, and the variations
	 * whose own setup has a side the product lacks with theirs, each with
	 * the document it was read from; or why the call is refused: every
	 * problem found, so one call says them all.
	 *
	 * @param WC_Product    $product The product.
	 * @param ProductConfig $config  Its configuration.
	 * @param array<mixed>  $rows    The input's `sides`.
	 * @return array{0: list<Side>, 1: list<array{variation: WC_Product, config: ProductConfig, document: string, after: ProductConfig}>}|WP_Error
	 */
	private function arranged( WC_Product $product, ProductConfig $config, array $rows ): array|WP_Error {
		$sides       = $config->sides;
		$keys        = array_flip( array_map( static fn ( Side $side ): string => $side->key, $sides ) );
		$theirs      = GetProductForm::variation_sides( $product, $config );
		$options     = array_column( VariationAttributes::of( $product ), 'slug' );
		$problems    = array();
		$seen        = array();
		$arrangement = array();
		foreach ( $rows as $row ) {
			$key = is_array( $row ) && is_string( $row['key'] ?? null ) ? $row['key'] : '';
			if ( ! isset( $keys[ $key ] ) && ! isset( $theirs[ $key ] ) ) {
				/* translators: %s: a side's key. Why an AI assistant's change to the store was refused. */
				$problems[] = sprintf( __( 'the product has no side `%s`', 'pixonaut-for-woocommerce' ), $key );
				continue;
			}
			if ( isset( $seen[ $key ] ) ) {
				/* translators: %s: a side's key. Why an AI assistant's change to the store was refused. */
				$problems[] = sprintf( __( 'side `%s` is given twice', 'pixonaut-for-woocommerce' ), $key );
				continue;
			}
			$seen[ $key ] = true;
			$given        = is_array( $row ) ? ( $row['form_groups'] ?? null ) : null;
			// A side only variations have is checked as each of them has it: their templates may differ.
			$checked = isset( $keys[ $key ] )
				? $this->checked( $sides[ $keys[ $key ] ], $given, $options )
				: $this->checked_on_each( $key, $theirs[ $key ]['variations'], $given, $options );
			if ( $checked instanceof WP_Error ) {
				return $checked;
			}
			$problems = array_merge( $problems, $checked );
			if ( array() !== $checked ) {
				continue;
			}
			if ( isset( $keys[ $key ] ) ) {
				$sides[ $keys[ $key ] ] = $sides[ $keys[ $key ] ]->with_form_groups( FormGroups::from_array( $given ) );
			} else {
				$arrangement[ $key ] = FormGroups::from_array( $given );
			}
		}
		if ( array() !== $problems ) {
			/* translators: %s: every problem found, joined by semicolons. Why an AI assistant's change to the store was refused. */
			return new WP_Error( 'pixonaut_wc_ability_form_not_offered', sprintf( __( 'Nothing was saved: %s.', 'pixonaut-for-woocommerce' ), implode( '; ', array_values( array_unique( $problems ) ) ) ) );
		}
		return array( array_values( $sides ), self::variations_arranged( $arrangement, $theirs ) );
	}

	/**
	 * What an arrangement of side `$key` names that a variation's side of
	 * that key does not have, for each variation that has it; or the
	 * refusal when a template could not be read to check it.
	 *
	 * @param string   $key        The side's key.
	 * @param array[]  $variations The variations with a setup of their own that have it, as read.
	 * @param mixed    $given      Its `form_groups`.
	 * @param string[] $options    The product's options, by attribute slug.
	 * @phpstan-param list<VariationSetup> $variations
	 * @phpstan-param list<string> $options
	 * @return list<string>|WP_Error
	 */
	private function checked_on_each( string $key, array $variations, mixed $given, array $options ): array|WP_Error {
		$problems = array();
		$checked  = array();
		foreach ( $variations as $variation ) {
			foreach ( $variation['config']->sides as $side ) {
				$template = GetProductForm::template_of( $side );
				if ( $side->key !== $key || isset( $checked[ (string) $template ] ) ) {
					continue;
				}
				$checked[ (string) $template ] = true;
				$found                         = $this->checked( $side, $given, $options );
				if ( $found instanceof WP_Error ) {
					return $found;
				}
				$problems = array_merge( $problems, $found );
			}
		}
		return array_values( array_unique( $problems ) );
	}

	/**
	 * Each variation with a setup of its own whose sides take an
	 * arrangement given: its setup as read and checked, the document it was
	 * read from, and the setup arranged.
	 *
	 * @param array<string, FormGroups|null> $arrangement The arrangements of sides only variations have, by key.
	 * @param array<string, mixed>           $theirs      Those sides, as `GetProductForm::variation_sides()` found them.
	 * @phpstan-param array<string, array{side: Side, variations: list<VariationSetup>}> $theirs
	 * @return list<array{variation: WC_Product, config: ProductConfig, document: string, after: ProductConfig}>
	 */
	private static function variations_arranged( array $arrangement, array $theirs ): array {
		$arranged = array();
		foreach ( array_keys( $arrangement ) as $key ) {
			foreach ( $theirs[ $key ]['variations'] as $read ) {
				$id              = $read['variation']->get_id();
				$own             = $arranged[ $id ]['after'] ?? $read['config'];
				$sides           = array_map( static fn ( Side $side ): Side => array_key_exists( $side->key, $arrangement ) ? $side->with_form_groups( $arrangement[ $side->key ] ) : $side, $own->sides );
				$arranged[ $id ] = $read + array( 'after' => $own->with_sides( $sides ) );
			}
		}
		return array_values( $arranged );
	}

	/**
	 * Puts back the setups of variations written before a conflict, each
	 * only while it still holds what was written.
	 *
	 * @param array<int, mixed> $written The variations written.
	 * @phpstan-param list<array{variation: WC_Product, config: ProductConfig, document: string, after: ProductConfig}> $written
	 */
	private static function put_back( array $written ): void {
		foreach ( $written as $variation ) {
			try {
				$variation['config']->replace_on( $variation['variation'], $variation['after']->to_json() );
			} catch ( LogicException $e ) {
				// A newer plugin's setup was written meanwhile; it is left as it is.
				continue;
			}
		}
	}

	/**
	 * What one side's arrangement names that the product or its template
	 * does not have, in words; or the refusal when the template could not be
	 * read to check it.
	 *
	 * @param Side     $side    The side.
	 * @param mixed    $given   Its `form_groups`.
	 * @param string[] $options The product's options, by attribute slug.
	 * @phpstan-param list<string> $options
	 * @return list<string>|WP_Error
	 */
	private function checked( Side $side, mixed $given, array $options ): array|WP_Error {
		if ( null === $given ) {
			return array();
		}
		$shape = self::misshapen( $side, $given );
		if ( array() !== $shape ) {
			return $shape;
		}
		$groups   = is_array( $given ) && is_array( $given['groups'] ?? null ) ? $given['groups'] : array();
		$template = $this->read->template_groups( $side );
		if ( null === $template ) {
			return null === GetProductForm::template_of( $side )
				/* translators: %s: a side's key. Why an AI assistant's change to the store was refused. */
				? array( sprintf( __( 'side `%s` has no template to arrange', 'pixonaut-for-woocommerce' ), $side->key ) )
				: new WP_Error( 'pixonaut_wc_ability_template_unread', __( 'Pixonaut could not be asked for the template\'s fields, so the arrangement was not checked and nothing was saved. Try again.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::BAD_GATEWAY ) );
		}
		$group_ids = array_column( $template, 'id' );
		$fields    = array_column( array_merge( array(), ...array_column( $template, 'fields' ) ), 'field' );
		$problems  = array();
		foreach ( $groups as $group ) {
			$id    = is_array( $group ) && is_string( $group['id'] ?? null ) ? $group['id'] : '';
			$title = is_array( $group ) && is_string( $group['title'] ?? null ) ? trim( $group['title'] ) : '';
			if ( in_array( $id, FormGroupsMount::RESERVED_GROUP_IDS, true ) ) {
				/* translators: 1: a group's id; 2: a side's key. Why an AI assistant's change to the store was refused. */
				$problems[] = sprintf( __( 'group `%1$s` on side `%2$s` takes an id the product page uses for itself: pick another', 'pixonaut-for-woocommerce' ), $id, $side->key );
			} elseif ( FormGroups::is_own( $id ) ? '' === $title : ! in_array( $id, $group_ids, true ) ) {
				$problems[] = FormGroups::is_own( $id )
					/* translators: 1: a group's id; 2: a side's key. Why an AI assistant's change to the store was refused. */
					? sprintf( __( 'group `%1$s` on side `%2$s` is the product\'s own and needs a title', 'pixonaut-for-woocommerce' ), $id, $side->key )
					/* translators: 1: a group's id; 2: a side's key; 3: the prefix of a group of the product's own. Why an AI assistant's change to the store was refused. */
					: sprintf( __( 'the template of side `%2$s` has no group `%1$s` (a group of the product\'s own takes an id starting with `%3$s`)', 'pixonaut-for-woocommerce' ), $id, $side->key, FormGroups::OWN_GROUP_PREFIX );
			}
			foreach ( is_array( $group ) && is_array( $group['items'] ?? null ) ? $group['items'] : array() as $item ) {
				$attribute = is_array( $item ) && is_string( $item['attribute'] ?? null ) ? $item['attribute'] : null;
				$field     = is_array( $item ) && is_string( $item['field'] ?? null ) ? $item['field'] : null;
				if ( null !== $attribute && ! in_array( sanitize_title( $attribute ), $options, true ) ) {
					/* translators: %s: an attribute's slug. Why an AI assistant's change to the store was refused. */
					$problems[] = sprintf( __( 'the product has no option `%s` its customers choose a variation by', 'pixonaut-for-woocommerce' ), $attribute );
				} elseif ( null === $attribute && null !== $field && ! in_array( $field, $fields, true ) ) {
					/* translators: 1: a field, `<layerId>:<prop>`; 2: a side's key. Why an AI assistant's change to the store was refused. */
					$problems[] = sprintf( __( 'the template of side `%2$s` offers no field `%1$s`', 'pixonaut-for-woocommerce' ), $field, $side->key );
				}
			}
		}
		return array_values( array_unique( $problems ) );
	}

	/**
	 * What makes an arrangement no arrangement at all, in words: one stored
	 * as given would lose part of it, or be none and take the side's off.
	 *
	 * @param Side  $side  The side.
	 * @param mixed $given Its `form_groups`, not null.
	 * @return list<string>
	 */
	private static function misshapen( Side $side, mixed $given ): array {
		$groups = is_array( $given ) ? ( $given['groups'] ?? null ) : null;
		if ( ! is_array( $groups ) || array() === $groups ) {
			/* translators: %s: a side's key. Why an AI assistant's change to the store was refused. */
			return array( sprintf( __( 'the form of side `%s` names no `groups`: give null for the template\'s own form', 'pixonaut-for-woocommerce' ), $side->key ) );
		}
		if ( count( $groups ) > FormGroups::MAX_GROUPS ) {
			/* translators: 1: a side's key; 2: the most groups a form keeps. Why an AI assistant's change to the store was refused. */
			return array( sprintf( __( 'the form of side `%1$s` has more than %2$d groups', 'pixonaut-for-woocommerce' ), $side->key, FormGroups::MAX_GROUPS ) );
		}
		$problems = array();
		foreach ( $groups as $group ) {
			$items = is_array( $group ) ? ( $group['items'] ?? null ) : null;
			if ( ! is_array( $group ) || ! is_string( $group['id'] ?? null ) || '' === trim( $group['id'] ) || ! is_array( $items ) ) {
				/* translators: %s: a side's key. Why an AI assistant's change to the store was refused. */
				$problems[] = sprintf( __( 'a group on side `%s` needs an `id` and its `items`', 'pixonaut-for-woocommerce' ), $side->key );
				continue;
			}
			if ( count( $items ) > FormGroups::MAX_ITEMS ) {
				/* translators: 1: a group's id; 2: the most items a group keeps. Why an AI assistant's change to the store was refused. */
				$problems[] = sprintf( __( 'group `%1$s` has more than %2$d items', 'pixonaut-for-woocommerce' ), $group['id'], FormGroups::MAX_ITEMS );
			}
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || isset( $item['field'], $item['attribute'] ) || ( ! is_string( $item['field'] ?? null ) && ! is_string( $item['attribute'] ?? null ) ) ) {
					/* translators: %s: a group's id. Why an AI assistant's change to the store was refused. */
					$problems[] = sprintf( __( 'each item of group `%s` names either a `field` or an `attribute`', 'pixonaut-for-woocommerce' ), $group['id'] );
				}
			}
		}
		return array_values( array_unique( $problems ) );
	}

	/**
	 * The configuration with the choices given; `''` takes one back to the store's.
	 *
	 * @param ProductConfig $config The configuration.
	 * @param array<mixed>  $input  The input.
	 */
	private static function with_choices( ProductConfig $config, array $input ): ProductConfig {
		$value = static fn ( string $key, ?string $current ): ?string => is_string( $input[ $key ] ?? null ) ? ( '' === $input[ $key ] ? null : $input[ $key ] ) : $current;
		return $config
			->with_layout( $value( 'layout', $config->layout ) )
			->with_form_layout( $value( 'form_layout', $config->form_layout ) )
			->with_option_groups( $value( 'option_groups', $config->option_groups ) )
			->with_group_numbers( $value( 'group_numbers', $config->group_numbers ) );
	}

	/**
	 * The refusal when the setup changed after it was read.
	 */
	private static function changed_meanwhile(): WP_Error {
		return new WP_Error( 'pixonaut_wc_ability_changed_meanwhile', __( 'The product\'s Pixonaut setup was changed while this was saved, so nothing was changed. Read it again with `get-product-form`, then set it.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::CONFLICT ) );
	}

	/**
	 * The refusal when the product's configuration is a newer plugin version's.
	 */
	private static function newer_configuration(): WP_Error {
		return new WP_Error( 'pixonaut_wc_ability_newer_configuration', __( 'The product\'s Pixonaut configuration comes from a newer version of the plugin, so it is not changed. Update the plugin.', 'pixonaut-for-woocommerce' ), array( 'status' => WP_Http::CONFLICT ) );
	}
}
