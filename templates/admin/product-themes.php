<?php
/**
 * Themes, a section of the Pixonaut tab of a product whose templates have
 * themes or layouts: each one, whether the product sells it, and a box to
 * stop selling it or sell it again.
 *
 * Override by copying to yourtheme/woocommerce/pixonaut/admin/product-themes.php.
 * Field names are what the plugin reads; keep them.
 *
 * @package Pixonaut\WooCommerce
 * @version 1.53.0
 *
 * @var array<string, array{name: string, state: string, reason: string|null}> $themes  By theme key, in the order the product's pages list them.
 * @var array<string, array{name: string, state: string, reason: string|null}> $layouts By layout handle.
 * @var string $themes_field  The posted field holding the theme keys sold.
 * @var string $layouts_field The posted field holding the layout handles sold.
 * @var string $listed_field  The posted field holding the looks listed, as `[themes][]` and `[layouts][]`.
 * @var string $held          Why the product stays on its templates' previous versions; empty when it does not.
 * @var int    $sold          How many themes the product sells.
 * @var array<string, string> $reasons What each reason a look is not sold says, by reason.
 * @var \Pixonaut\WooCommerce\Pages\CardSettings|null $cards How the product's pages are listed as cards; null for a product without pages.
 * @var array{cap: string, sort: string, collection: string} $card_fields The posted fields of the card settings.
 *
 * The themes, or the layouts, that are the product's pages are left out of
 * `$themes` and `$layouts`: the Pages section after this one lists them.
 */

defined( 'ABSPATH' ) || exit;

$pixonaut_reasons = $reasons ?? array();
$pixonaut_sold    = $sold ?? 0;
$pixonaut_list    = static function ( string $kind, array $looks, string $field, string $listed_field ) use ( $pixonaut_reasons ): void {
	?>
	<ul class="pixonaut-themes__list">
		<?php foreach ( $looks as $pixonaut_key => $pixonaut_look ) : ?>
			<?php $pixonaut_id = 'pixonaut_look_' . $kind . '_' . $pixonaut_key; ?>
			<li class="pixonaut-themes__look" data-state="<?php echo esc_attr( $pixonaut_look['state'] ); ?>">
				<input type="hidden" name="<?php echo esc_attr( $listed_field . '[' . $kind . '][]' ); ?>" value="<?php echo esc_attr( (string) $pixonaut_key ); ?>" />
				<label for="<?php echo esc_attr( $pixonaut_id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $pixonaut_id ); ?>" name="<?php echo esc_attr( $field . '[]' ); ?>" value="<?php echo esc_attr( (string) $pixonaut_key ); ?>" <?php checked( \Pixonaut\WooCommerce\Themes\ProductThemes::EXCLUDED !== $pixonaut_look['state'] ); ?> />
					<?php echo esc_html( $pixonaut_look['name'] ); ?>
				</label>
				<?php if ( null !== $pixonaut_look['reason'] && isset( $pixonaut_reasons[ $pixonaut_look['reason'] ] ) ) : ?>
					<span class="description"><?php echo esc_html( $pixonaut_reasons[ $pixonaut_look['reason'] ] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
};
?>
<details class="pixonaut-group pixonaut-disclosure pixonaut-themes" data-disclosure="themes" <?php echo '' !== $held ? 'open' : ''; ?>>
	<summary>
		<strong><?php /* translators: Heading of a closed section in the Pixonaut tab of the product edit page: the themes, such as Havet, the product's templates are drawn in. */ echo esc_html_x( 'Themes', 'product section', 'pixonaut-for-woocommerce' ); ?></strong>
		<span class="pixonaut-disclosure__summary">
			<?php
			/* translators: %d: how many themes the product sells. Summary of the Themes section of the product edit page. */
			echo esc_html( sprintf( _n( '%d theme sold', '%d themes sold', $pixonaut_sold, 'pixonaut-for-woocommerce' ), $pixonaut_sold ) );
			?>
		</span>
	</summary>
	<?php if ( '' !== $held ) : ?>
		<div class="notice notice-warning inline pixonaut-themes__held"><p><?php echo esc_html( $held ); ?></p></div>
	<?php endif; ?>
	<p class="pixonaut-group__intro"><?php esc_html_e( 'Each theme the product’s templates are drawn in is a page of the product, listed under the product’s Theme attribute. Untick one to stop selling it here; it stays in Pixonaut.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php if ( array() !== $themes ) : ?>
		<?php $pixonaut_list( 'themes', $themes, $themes_field, $listed_field ); ?>
	<?php endif; ?>
	<?php if ( array() !== $layouts ) : ?>
		<h4><?php /* translators: Heading of the layouts, such as Stående, in the Themes section of the product edit page. */ esc_html_e( 'Layouts', 'pixonaut-for-woocommerce' ); ?></h4>
		<?php $pixonaut_list( 'layouts', $layouts, $layouts_field, $listed_field ); ?>
	<?php endif; ?>
	<?php if ( null !== $cards ) : ?>
		<?php
		$pixonaut_sorts = array(
			/* translators: An order of a product's cards in the shop's listings. Product's Pixonaut tab. */
			\Pixonaut\WooCommerce\Pages\CardSettings::ALPHABETICAL => __( 'By name', 'pixonaut-for-woocommerce' ),
			/* translators: An order of a product's cards in the shop's listings. Product's Pixonaut tab. */
			\Pixonaut\WooCommerce\Pages\CardSettings::POPULAR      => __( 'Best sellers first', 'pixonaut-for-woocommerce' ),
			/* translators: An order of a product's cards in the shop's listings, set through the store's AI tools. Product's Pixonaut tab. */
			\Pixonaut\WooCommerce\Pages\CardSettings::MANUAL       => __( 'Your own order', 'pixonaut-for-woocommerce' ),
			/* translators: An order of a product's cards in the shop's listings. Product's Pixonaut tab. */
			\Pixonaut\WooCommerce\Pages\CardSettings::NEWEST       => __( 'Newest first', 'pixonaut-for-woocommerce' ),
		);
		?>
		<h4><?php /* translators: Heading of how a product's pages are shown in the shop's listings, in the Themes section of the product edit page. */ esc_html_e( 'Cards in the shop', 'pixonaut-for-woocommerce' ); ?></h4>
		<p class="pixonaut-group__intro"><?php esc_html_e( 'The shop lists a card for each page sold: each theme, or each layout of a product without themes. Its own category, a theme’s page and a filter by theme list them all; the shop page, tags and other categories list the first ones.', 'pixonaut-for-woocommerce' ); ?></p>
		<p class="form-field">
			<label for="<?php echo esc_attr( $card_fields['cap'] ); ?>"><?php esc_html_e( 'Cards listed elsewhere', 'pixonaut-for-woocommerce' ); ?></label>
			<input type="number" min="1" step="1" class="short" id="<?php echo esc_attr( $card_fields['cap'] ); ?>" name="<?php echo esc_attr( $card_fields['cap'] ); ?>" value="<?php echo esc_attr( null === $cards->cap ? '' : (string) $cards->cap ); ?>" placeholder="<?php /* translators: Placeholder of an empty limit on a product's cards: every card is listed. */ esc_attr_e( 'All', 'pixonaut-for-woocommerce' ); ?>" />
		</p>
		<p class="form-field">
			<label for="<?php echo esc_attr( $card_fields['sort'] ); ?>"><?php esc_html_e( 'Order of cards', 'pixonaut-for-woocommerce' ); ?></label>
			<select id="<?php echo esc_attr( $card_fields['sort'] ); ?>" name="<?php echo esc_attr( $card_fields['sort'] ); ?>">
				<?php foreach ( $pixonaut_sorts as $pixonaut_sort => $pixonaut_label ) : ?>
					<option value="<?php echo esc_attr( $pixonaut_sort ); ?>" <?php selected( $cards->sort, $pixonaut_sort ); ?>><?php echo esc_html( $pixonaut_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-field">
			<label for="<?php echo esc_attr( $card_fields['collection'] ); ?>"><?php esc_html_e( 'Cards in product collections', 'pixonaut-for-woocommerce' ); ?></label>
			<input type="number" min="1" step="1" class="short" id="<?php echo esc_attr( $card_fields['collection'] ); ?>" name="<?php echo esc_attr( $card_fields['collection'] ); ?>" value="<?php echo esc_attr( (string) $cards->collection ); ?>" />
		</p>
	<?php endif; ?>
</details>
