<?php
/**
 * A theme's screen: the fields on the screens that add and edit a value of
 * the Theme attribute (pa_tema), which names one of the workspace's themes,
 * such as Havet.
 *
 * Override by copying to yourtheme/woocommerce/pixonaut/admin/theme-screen.php.
 * Field names are what the plugin reads; keep them.
 *
 * @package Pixonaut\WooCommerce
 * @version 1.53.0
 *
 * @var bool                                    $editing       Whether the theme's edit screen shows it, table rows; else the add form.
 * @var string                                  $key           The theme's key, the value's slug; empty on the add form.
 * @var string                                  $field         The posted field holding the picture's attachment id.
 * @var int                                     $picture_id    The picture's attachment id; 0 for none.
 * @var string                                  $picture_src   The picture's preview; empty for none.
 * @var list<array{name: string, url: string}>  $products      The products sold in the theme, at most the first hundred.
 * @var int                                     $product_count How many products are sold in it.
 * @var string                                  $archive_url   The theme's page in the shop; empty on the add form.
 * @var string                                  $nonce_field   The fields' nonce field.
 */

defined( 'ABSPATH' ) || exit;

/* translators: Label of the picture field on the screen that adds or edits a theme, such as Havet, a value of the Theme product attribute. */
$pixonaut_picture_label = __( 'Picture', 'pixonaut-for-woocommerce' );
/* translators: Help under the picture field on the screen that adds or edits a theme, such as Havet. */
$pixonaut_picture_help = __( 'Shown beside the theme’s “About the theme” text (the description) on the theme’s page in the shop.', 'pixonaut-for-woocommerce' );
$pixonaut_picture      = static function () use ( $field, $picture_id, $picture_src ): void {
	?>
	<div class="pixonaut-theme-picture">
		<input type="hidden" class="pixonaut-theme-picture__id" id="pixonaut_theme_picture" name="<?php echo esc_attr( $field ); ?>" value="<?php echo $picture_id > 0 ? esc_attr( (string) $picture_id ) : ''; ?>" />
		<img class="pixonaut-theme-picture__preview" src="<?php echo esc_url( $picture_src ); ?>" alt="" width="80" <?php echo $picture_id > 0 ? '' : 'hidden'; ?> />
		<p>
			<button type="button" class="button pixonaut-theme-picture__choose" data-frame-title="<?php /* translators: Title of the media library window choosing a theme's picture. */ esc_attr_e( 'Choose the theme’s picture', 'pixonaut-for-woocommerce' ); ?>" data-frame-button="<?php /* translators: Button of the media library window choosing a theme's picture. */ esc_attr_e( 'Use this picture', 'pixonaut-for-woocommerce' ); ?>"><?php /* translators: Button opening the media library to choose a theme's picture. */ esc_html_e( 'Choose picture', 'pixonaut-for-woocommerce' ); ?></button>
			<button type="button" class="button-link pixonaut-theme-picture__remove" <?php echo $picture_id > 0 ? '' : 'hidden'; ?>><?php /* translators: Button taking a theme's picture off. */ esc_html_e( 'Remove picture', 'pixonaut-for-woocommerce' ); ?></button>
		</p>
	</div>
	<?php
};
?>
<?php if ( $editing ) : ?>
	<tr class="form-field pixonaut-theme-key">
		<th scope="row"><?php /* translators: Label of a theme's key, such as hav, on the screen that edits the theme: the workspace's name for the look, which never changes. */ esc_html_e( 'Theme key', 'pixonaut-for-woocommerce' ); ?></th>
		<td>
			<code><?php echo esc_html( $key ); ?></code>
			<p class="description"><?php esc_html_e( 'The theme’s key in Pixonaut, shared by every template drawn in it. It is the value’s slug and never changes, so the theme’s addresses stay. Its name and text are yours to change.', 'pixonaut-for-woocommerce' ); ?></p>
		</td>
	</tr>
	<tr class="form-field pixonaut-theme-picture-row">
		<th scope="row"><label for="pixonaut_theme_picture"><?php echo esc_html( $pixonaut_picture_label ); ?></label></th>
		<td>
			<?php $pixonaut_picture(); ?>
			<p class="description"><?php echo esc_html( $pixonaut_picture_help ); ?></p>
			<?php echo $nonce_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wp_nonce_field(). ?>
		</td>
	</tr>
	<tr class="form-field pixonaut-theme-products">
		<th scope="row"><?php /* translators: Heading of the list of products sold in a theme, such as Havet, on the screen that edits the theme. */ esc_html_e( 'Products in this theme', 'pixonaut-for-woocommerce' ); ?></th>
		<td>
			<?php if ( array() === $products ) : ?>
				<p><?php esc_html_e( 'No product is sold in this theme yet. A product whose template has the theme sells it by itself, unless the product excludes it.', 'pixonaut-for-woocommerce' ); ?></p>
			<?php else : ?>
				<ul class="pixonaut-theme-products__list">
					<?php foreach ( $products as $pixonaut_product ) : ?>
						<li><a href="<?php echo esc_url( $pixonaut_product['url'] ); ?>"><?php echo esc_html( $pixonaut_product['name'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $product_count > count( $products ) ) : ?>
					<p>
						<?php
						/* translators: %d: how many more products are sold in the theme than the list shows. On the screen that edits a theme. */
						echo esc_html( sprintf( _n( 'And %d more.', 'And %d more.', $product_count - count( $products ), 'pixonaut-for-woocommerce' ), $product_count - count( $products ) ) );
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( '' !== $archive_url ) : ?>
				<p><a href="<?php echo esc_url( $archive_url ); ?>"><?php /* translators: Link to the page of the shop that lists every product in a theme, such as Havet. */ esc_html_e( 'View the theme’s page in the shop', 'pixonaut-for-woocommerce' ); ?></a></p>
			<?php endif; ?>
		</td>
	</tr>
<?php else : ?>
	<div class="form-field pixonaut-theme-picture-row">
		<label for="pixonaut_theme_picture"><?php echo esc_html( $pixonaut_picture_label ); ?></label>
		<?php $pixonaut_picture(); ?>
		<p><?php echo esc_html( $pixonaut_picture_help ); ?></p>
		<?php echo $nonce_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wp_nonce_field(). ?>
	</div>
<?php endif; ?>
