<?php
/**
 * Pages, a section of the Pixonaut tab of a product that has pages: one
 * row per page, with whether it is sold, whether search engines list it,
 * its pin, its slug and its text.
 *
 * Override by copying to yourtheme/woocommerce/pixonaut/admin/product-pages.php.
 * Field names are what the plugin reads; keep them.
 *
 * @package Pixonaut\WooCommerce
 * @version 1.53.0
 *
 * @var list<array{key: string, value: string, kind: string, name: string, url: string, slug: string, look: array{name: string, state: string, reason: string|null}, reason: string, index: string, listed: bool, pinned: bool, text: string, edit_url: string}> $rows The pages, in the order they are listed: `value` is the theme key or layout handle, `kind` `themes` or `layouts`, `reason` why the page is not sold (empty when it is or the merchant stopped selling it), `index` whether search engines list the page or why not, `text` `none`, `draft`, `approved` or `rewrite` (an approved text with a draft waiting).
 * @var string $sold_field    The posted field holding the looks sold, as `[]` of theme keys or layout handles (the Themes section's).
 * @var string $listed_field  The posted field holding the looks listed, as `[themes][]` and `[layouts][]` (the Themes section's).
 * @var string $pins_field    The posted field holding the page keys pinned.
 * @var string $slugs_field   The posted field holding each page's slug, by page key.
 * @var string $approve_field The posted field holding the page keys whose draft is approved.
 * @var string $pages_listed  The posted field saying the section was on the form.
 */

defined( 'ABSPATH' ) || exit;

$pixonaut_texts  = array(
	/* translators: A product's page has no text of its own: it shows the product's own. Pages section of the product's Pixonaut tab. */
	'none'     => __( 'The product’s own text', 'pixonaut-for-woocommerce' ),
	/* translators: A product's page has a draft of its own text waiting for approval. Pages section of the product's Pixonaut tab. */
	'draft'    => __( 'Draft waiting for approval', 'pixonaut-for-woocommerce' ),
	/* translators: A product's page shows its own approved text. Pages section of the product's Pixonaut tab. */
	'approved' => __( 'Own text, approved', 'pixonaut-for-woocommerce' ),
	/* translators: A product's page shows its own approved text, and a new draft of it waits for approval. Pages section of the product's Pixonaut tab. */
	'rewrite'  => __( 'Own text, approved; a new draft waits', 'pixonaut-for-woocommerce' ),
);
$pixonaut_listed = 0;
foreach ( $rows as $pixonaut_row ) {
	$pixonaut_listed += $pixonaut_row['listed'] ? 1 : 0;
}
$pixonaut_column_sold   = /* translators: Column heading in the Pages section of a product: whether the product sells the page. */ __( 'Sold', 'pixonaut-for-woocommerce' );
$pixonaut_column_pin    = /* translators: Column heading in the Pages section of a product: whether the page is pinned first in listings and is the product's default page. */ _x( 'Pin', 'pin a page first', 'pixonaut-for-woocommerce' );
$pixonaut_column_page   = /* translators: Column heading in the Pages section of a product: the page's name and address. */ _x( 'Page', 'a product page', 'pixonaut-for-woocommerce' );
$pixonaut_column_slug   = /* translators: Column heading in the Pages section of a product: the last part of the page's address, as WordPress calls it. */ __( 'Slug', 'pixonaut-for-woocommerce' );
$pixonaut_column_search = /* translators: Column heading in the Pages section of a product: whether search engines such as Google list the page. */ __( 'Search engines', 'pixonaut-for-woocommerce' );
$pixonaut_column_text   = /* translators: Column heading in the Pages section of a product: the page's own text. */ _x( 'Text', 'a page text', 'pixonaut-for-woocommerce' );
?>
<details class="pixonaut-group pixonaut-disclosure pixonaut-pages" data-disclosure="pages">
	<summary>
		<strong><?php /* translators: Heading of a closed section in the Pixonaut tab of the product edit page: the product's pages, one per theme such as Havet. */ echo esc_html_x( 'Pages', 'product section', 'pixonaut-for-woocommerce' ); ?></strong>
		<span class="pixonaut-disclosure__summary">
			<?php
			/* translators: 1: how many of the product's pages search engines list. 2: how many pages it has. Summary of the Pages section of the product edit page. */
			echo esc_html( sprintf( _n( '%1$d of %2$d page in search engines', '%1$d of %2$d pages in search engines', count( $rows ), 'pixonaut-for-woocommerce' ), $pixonaut_listed, count( $rows ) ) );
			?>
		</span>
	</summary>
	<input type="hidden" name="<?php echo esc_attr( $pages_listed ); ?>" value="1" />
	<p class="pixonaut-group__intro">
	<?php
	echo esc_html(
		sprintf(
			/* translators: %d: the fewest words of a page's own text search engines list it with. Intro of the Pages section of the product edit page. */
			__( 'Each page is sold and linked. Search engines list a page only once it has an approved text of its own of at least %d words, unlike the product’s and the other pages’, and a picture drawn in its theme. A pinned page leads the listings, and the first pinned page sold is where the product’s address opens.', 'pixonaut-for-woocommerce' ),
			\Pixonaut\WooCommerce\Pages\PageGate::MIN_WORDS
		)
	);
	?>
	</p>
	<table class="widefat striped pixonaut-pages__table">
		<thead>
			<tr>
				<th scope="col"><?php echo esc_html( $pixonaut_column_sold ); ?></th>
				<th scope="col"><?php echo esc_html( $pixonaut_column_pin ); ?></th>
				<th scope="col"><?php echo esc_html( $pixonaut_column_page ); ?></th>
				<th scope="col"><?php echo esc_html( $pixonaut_column_slug ); ?></th>
				<th scope="col"><?php echo esc_html( $pixonaut_column_search ); ?></th>
				<th scope="col"><?php echo esc_html( $pixonaut_column_text ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $rows as $pixonaut_row ) : ?>
				<?php $pixonaut_id = 'pixonaut_page_' . sanitize_key( str_replace( ':', '_', $pixonaut_row['key'] ) ); ?>
				<tr class="pixonaut-pages__page" data-page="<?php echo esc_attr( $pixonaut_row['key'] ); ?>" data-state="<?php echo esc_attr( $pixonaut_row['look']['state'] ); ?>">
					<td>
						<input type="hidden" name="<?php echo esc_attr( $listed_field . '[' . $pixonaut_row['kind'] . '][]' ); ?>" value="<?php echo esc_attr( $pixonaut_row['value'] ); ?>" />
						<input type="checkbox" id="<?php echo esc_attr( $pixonaut_id . '_sold' ); ?>" name="<?php echo esc_attr( $sold_field . '[]' ); ?>" value="<?php echo esc_attr( $pixonaut_row['value'] ); ?>" aria-label="<?php echo esc_attr( $pixonaut_column_sold . ': ' . $pixonaut_row['name'] ); ?>" <?php checked( \Pixonaut\WooCommerce\Themes\ProductThemes::EXCLUDED !== $pixonaut_row['look']['state'] ); ?> />
					</td>
					<td>
						<input type="checkbox" id="<?php echo esc_attr( $pixonaut_id . '_pin' ); ?>" name="<?php echo esc_attr( $pins_field . '[]' ); ?>" value="<?php echo esc_attr( $pixonaut_row['key'] ); ?>" aria-label="<?php echo esc_attr( $pixonaut_column_pin . ': ' . $pixonaut_row['name'] ); ?>" <?php checked( $pixonaut_row['pinned'] ); ?> />
					</td>
					<td>
						<?php if ( '' !== $pixonaut_row['url'] ) : ?>
							<a href="<?php echo esc_url( $pixonaut_row['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $pixonaut_row['name'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $pixonaut_row['name'] ); ?>
						<?php endif; ?>
						<?php if ( '' !== $pixonaut_row['reason'] ) : ?>
							<br /><span class="description"><?php echo esc_html( $pixonaut_row['reason'] ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<input type="text" class="regular-text code" id="<?php echo esc_attr( $pixonaut_id . '_slug' ); ?>" name="<?php echo esc_attr( $slugs_field . '[' . $pixonaut_row['key'] . ']' ); ?>" value="<?php echo esc_attr( $pixonaut_row['slug'] ); ?>" aria-label="<?php echo esc_attr( $pixonaut_column_slug . ': ' . $pixonaut_row['name'] ); ?>" />
					</td>
					<td class="pixonaut-pages__index" data-listed="<?php echo $pixonaut_row['listed'] ? '1' : '0'; ?>"><?php echo esc_html( $pixonaut_row['index'] ); ?></td>
					<td>
						<span class="pixonaut-pages__text"><?php echo esc_html( $pixonaut_texts[ $pixonaut_row['text'] ] ?? '' ); ?></span>
						<br />
						<a href="<?php echo esc_url( $pixonaut_row['edit_url'] ); ?>">
							<?php
							echo esc_html(
								'none' === $pixonaut_row['text']
									/* translators: Link opening the editor to write a product page's own text. Pages section of the product's Pixonaut tab. */
									? __( 'Write text', 'pixonaut-for-woocommerce' )
									/* translators: Link opening the editor of a product page's own text. Pages section of the product's Pixonaut tab. */
									: __( 'Edit text', 'pixonaut-for-woocommerce' )
							);
							?>
						</a>
						<?php if ( in_array( $pixonaut_row['text'], array( 'draft', 'rewrite' ), true ) ) : ?>
							<label for="<?php echo esc_attr( $pixonaut_id . '_approve' ); ?>">
								<input type="checkbox" id="<?php echo esc_attr( $pixonaut_id . '_approve' ); ?>" name="<?php echo esc_attr( $approve_field . '[]' ); ?>" value="<?php echo esc_attr( $pixonaut_row['key'] ); ?>" />
								<?php /* translators: Checkbox approving a product page's draft text when the product is saved. Pages section of the product's Pixonaut tab. */ esc_html_e( 'Approve the draft', 'pixonaut-for-woocommerce' ); ?>
							</label>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</details>
