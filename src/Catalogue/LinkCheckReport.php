<?php
/**
 * What the check of linked products after an update found, in words.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Catalogue;

/**
 * The notice `LinkCheck` shows once done: that nothing was changed, and,
 * for each place it could not find, the product to open and what it names.
 *
 * @phpstan-import-type Finding from LinkCheck
 */
final class LinkCheckReport {

	/**
	 * The notice's text.
	 *
	 * @param int   $products  Linked products checked.
	 * @param array $findings  The places not found.
	 * @param int   $unchecked Blanks Pixonaut could not be asked about.
	 * @phpstan-param list<Finding> $findings
	 */
	public static function message( int $products, array $findings, int $unchecked ): string {
		if ( array() === $findings && 0 === $unchecked ) {
			return sprintf(
				/* translators: %d: how many products are linked to a Pixonaut blank. */
				_n(
					'After the update, Pixonaut checked the %d product linked to a blank and found its blank, variants, views and photos. Nothing was changed.',
					'After the update, Pixonaut checked the %d products linked to a blank and found their blanks, variants, views and photos. Nothing was changed.',
					$products,
					'pixonaut-for-woocommerce'
				),
				$products
			);
		}
		$text = esc_html__( 'After the update, Pixonaut checked the products linked to a blank. Nothing was changed.', 'pixonaut-for-woocommerce' );
		if ( array() !== $findings ) {
			$text .= ' ' . esc_html__( 'These products name something of their blank that Pixonaut no longer has. Open each and choose again:', 'pixonaut-for-woocommerce' );
			$items = array();
			foreach ( array_slice( $findings, 0, LinkCheck::NAMED_IN_NOTICE ) as $finding ) {
				$items[] = '<li>' . self::product_link( $finding ) . ': ' . esc_html( self::missing( $finding ) ) . '</li>';
			}
			$text .= '<ul>' . implode( '', $items ) . '</ul>';
			$more  = count( $findings ) - LinkCheck::NAMED_IN_NOTICE;
			if ( $more > 0 ) {
				$text .= ' ' . esc_html(
					sprintf(
						/* translators: %d: how many more products the notice does not name. */
						_n( 'And %d more, listed in the Pixonaut log under WooCommerce > Status > Logs.', 'And %d more, listed in the Pixonaut log under WooCommerce > Status > Logs.', $more, 'pixonaut-for-woocommerce' ),
						$more
					)
				);
			}
		}
		if ( $unchecked > 0 ) {
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: %d: how many blanks Pixonaut could not be asked about. */
					_n( 'Pixonaut could not be asked about %d blank, so its products were not checked. The Pixonaut log under WooCommerce > Status > Logs names it.', 'Pixonaut could not be asked about %d blanks, so their products were not checked. The Pixonaut log under WooCommerce > Status > Logs names them.', $unchecked, 'pixonaut-for-woocommerce' ),
					$unchecked
				)
			);
		}
		return $text;
	}

	/**
	 * A link to the product's edit screen, named as the product, and its
	 * variation when the place is a variation's.
	 *
	 * @param array $finding A place not found.
	 * @phpstan-param Finding $finding
	 */
	private static function product_link( array $finding ): string {
		$name = get_the_title( $finding['product'] );
		if ( null !== $finding['variation'] ) {
			$name = sprintf(
				/* translators: 1: the product's name, 2: the variation's number. */
				__( '%1$s, variation #%2$d', 'pixonaut-for-woocommerce' ),
				$name,
				$finding['variation']
			);
		}
		$url = get_edit_post_link( $finding['product'], 'raw' );
		return null === $url || '' === $url ? esc_html( $name ) : '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
	}

	/**
	 * What the place names that Pixonaut does not have.
	 *
	 * @param array $finding A place not found.
	 * @phpstan-param Finding $finding
	 */
	private static function missing( array $finding ): string {
		return match ( $finding['missing'] ) {
			/* translators: %s: the id of a Pixonaut blank. */
			LinkCheck::MISSING_BLANK   => sprintf( __( 'the blank %s', 'pixonaut-for-woocommerce' ), $finding['id'] ),
			/* translators: %s: the id of a variant of a Pixonaut blank, e.g. "black-m". */
			LinkCheck::MISSING_VARIANT => sprintf( __( 'the blank variant %s', 'pixonaut-for-woocommerce' ), $finding['id'] ),
			/* translators: %s: the id of a view of a Pixonaut blank. */
			LinkCheck::MISSING_VIEW    => sprintf( __( 'the view %s', 'pixonaut-for-woocommerce' ), $finding['id'] ),
			/* translators: %s: the id of a photo of a Pixonaut blank. */
			default                    => sprintf( __( 'the photo %s', 'pixonaut-for-woocommerce' ), $finding['id'] ),
		};
	}
}
