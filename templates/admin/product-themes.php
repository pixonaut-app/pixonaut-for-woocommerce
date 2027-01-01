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
 */

defined( 'ABSPATH' ) || exit;

$pixonaut_reasons = array(
	/* translators: Why a product does not sell a theme or layout: Pixonaut retired it from the template. Product's Pixonaut tab. */
	\Pixonaut\WooCommerce\Themes\ProductThemes::RETIRED   => __( 'Retired in Pixonaut: only reorders of designs made in it', 'pixonaut-for-woocommerce' ),
	/* translators: Why a product does not sell a theme or layout: Pixonaut has not finished it yet. Product's Pixonaut tab. */
	\Pixonaut\WooCommerce\Themes\ProductThemes::NOT_READY => __( 'Not ready in Pixonaut yet', 'pixonaut-for-woocommerce' ),
	/* translators: Why a product does not sell a theme: one of its printed sides has no such theme. Product's Pixonaut tab. */
	\Pixonaut\WooCommerce\Themes\ProductThemes::NOT_ON_EVERY_SIDE => __( 'Not on every printed side', 'pixonaut-for-woocommerce' ),
);
$pixonaut_sold    = 0;
foreach ( $themes as $pixonaut_theme ) {
	$pixonaut_sold += \Pixonaut\WooCommerce\Themes\ProductThemes::SOLD === $pixonaut_theme['state'] ? 1 : 0;
}
$pixonaut_list = static function ( string $kind, array $looks, string $field, string $listed_field ) use ( $pixonaut_reasons ): void {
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
</details>
