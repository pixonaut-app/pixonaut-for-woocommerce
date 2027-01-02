<?php
/**
 * The box in the editor of a product page's text: the page it is the text
 * of, its own heading, and whether search engines list it.
 *
 * Override by copying to yourtheme/woocommerce/pixonaut/admin/page-text-box.php.
 * Field names are what the plugin reads; keep them.
 *
 * @package Pixonaut\WooCommerce
 * @version 1.53.0
 *
 * @var string $nonce         The box's nonce field, as HTML.
 * @var string $product_field The posted field holding a new text's product.
 * @var string $page_field    The posted field holding a new text's page key.
 * @var string $heading_field The posted field holding the page's own heading.
 * @var string $index_field   The posted field holding whether search engines may list the page: `auto` or `noindex`.
 * @var int    $product_id    The product; 0 when the text is of none.
 * @var string $page_key      The page's key; empty when the text is of none.
 * @var string $page_name     The name made for the page, "Havet – Personal birth poster"; empty when the text is of none.
 * @var string $page_url      The page's address; empty for none.
 * @var string $product_url   The product's edit screen; empty for none.
 * @var string $heading       The page's own heading; empty for its name.
 * @var string $index         `auto` or `noindex`.
 * @var string $listed        Whether search engines list the page, or why not; empty when the text is of no page.
 * @var bool   $rewrite       Whether it is a draft over an approved text, which publishing replaces.
 */

defined( 'ABSPATH' ) || exit;

echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_nonce_field()'s own markup.
?>
<input type="hidden" name="<?php echo esc_attr( $product_field ); ?>" value="<?php echo esc_attr( (string) $product_id ); ?>" />
<input type="hidden" name="<?php echo esc_attr( $page_field ); ?>" value="<?php echo esc_attr( $page_key ); ?>" />
<?php if ( '' === $page_name ) : ?>
	<p><?php esc_html_e( 'This text is of no product page. Write a page’s text from the Pages section of its product’s Pixonaut tab.', 'pixonaut-for-woocommerce' ); ?></p>
<?php else : ?>
	<p>
		<?php if ( '' !== $page_url ) : ?>
			<a href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( $page_name ); ?></strong></a>
		<?php else : ?>
			<strong><?php echo esc_html( $page_name ); ?></strong>
		<?php endif; ?>
		<?php if ( '' !== $product_url ) : ?>
			<br /><a href="<?php echo esc_url( $product_url ); ?>"><?php /* translators: Link from a product page's text back to the product's edit screen. */ esc_html_e( 'Edit the product', 'pixonaut-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</p>
	<p class="pixonaut-page-text__listed"><?php echo esc_html( $listed ); ?></p>
	<p class="description"><?php esc_html_e( 'The title is the page’s name, the text its description and the excerpt its short description. Shoppers see them once the text is published; until then the page shows the product’s own.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php if ( $rewrite ) : ?>
		<p class="description"><?php esc_html_e( 'This draft replaces the page’s approved text once it is published.', 'pixonaut-for-woocommerce' ); ?></p>
	<?php endif; ?>
<?php endif; ?>
<p>
	<label for="pixonaut-page-heading"><?php /* translators: Field in the editor of a product page's text: the page's main heading, when it is to differ from its name. */ esc_html_e( 'Heading', 'pixonaut-for-woocommerce' ); ?></label>
	<input type="text" class="widefat" id="pixonaut-page-heading" name="<?php echo esc_attr( $heading_field ); ?>" value="<?php echo esc_attr( $heading ); ?>" placeholder="<?php echo esc_attr( $page_name ); ?>" />
</p>
<p>
	<label for="pixonaut-page-index"><?php /* translators: Field in the editor of a product page's text: whether search engines such as Google may list the page. */ esc_html_e( 'Search engines', 'pixonaut-for-woocommerce' ); ?></label>
	<select class="widefat" id="pixonaut-page-index" name="<?php echo esc_attr( $index_field ); ?>">
		<option value="auto" <?php selected( 'noindex' !== $index ); ?>><?php /* translators: Choice: search engines list the product page once it has its own approved text and pictures. */ esc_html_e( 'List it once it qualifies', 'pixonaut-for-woocommerce' ); ?></option>
		<option value="noindex" <?php selected( 'noindex', $index ); ?>><?php /* translators: Choice: search engines never list the product page. */ esc_html_e( 'Never list it', 'pixonaut-for-woocommerce' ); ?></option>
	</select>
</p>
