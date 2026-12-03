<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Storefront;

use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\ShowcaseImages;
use Pixonaut\WooCommerce\Catalogue\SplitCardLooks;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Catalogue\SplitListing;
use Pixonaut\WooCommerce\Tests\Support\SplitPosters;
use WC_Product;
use WC_Query;
use WP_UnitTestCase;

/**
 * An unfiltered card of a split product shows its product's pictures in the
 * product's showcase order: the first set's as its picture, the second's as
 * its gallery, which a theme shows while the card is hovered.
 */
final class SplitCardShowcaseOrderTest extends WP_UnitTestCase {

	use SplitPosters;

	/**
	 * The attribute the poster is listed by.
	 */
	private const PICTURE = 'Bild';

	private const SIZE = 'Storlek';

	/**
	 * The showcase set the poster's pictures are drawn with.
	 */
	private const SET = 'anna';

	public function set_up(): void {
		parent::set_up();
		$this->set_up_posters();
		SplitListing::set_attribute_mode( $this->attributes[ self::PICTURE ], SplitListing::ON );
	}

	public function tear_down(): void {
		$this->tear_down_posters();
		$_GET = array();
		( new \ReflectionProperty( WC_Query::class, 'chosen_attributes' ) )->setValue( null, null );
		parent::tear_down();
	}

	public function test_a_product_shown_first_on_its_photo_shows_each_cards_studio_picture_and_hovers_its_flat_one(): void {
		$poster = $this->poster();
		$this->showcase( $poster, ShowcaseImages::MOCKUP, ShowcaseImages::PREVIEW );
		$with    = $this->drawn( $poster, 'med-bild' );
		$without = $this->drawn( $poster, 'utan-bild' );

		$cards = $this->shop();

		$this->assertSame( array( $with['studio'], $without['studio'] ), array_column( $cards, 'image' ), 'each card\'s variation on its photo' );
		$this->assertSame( array( array( $with['flat'] ), array( $without['flat'] ) ), array_column( $cards, 'gallery' ), 'each card\'s variation flat, while hovered' );
	}

	public function test_a_card_hovers_its_variations_picture_of_its_products_second_set(): void {
		$poster = $this->poster();
		ShowcaseImages::save(
			$poster,
			array(
				array(
					'id'   => self::SET,
					'name' => self::SET,
					'kind' => ShowcaseImages::MOCKUP,
				),
				array(
					'id'   => 'ben',
					'name' => 'ben',
					'kind' => ShowcaseImages::MOCKUP,
				),
			)
		);
		$poster->save();
		$with    = $this->drawn( $poster, 'med-bild', true );
		$without = $this->drawn( $poster, 'utan-bild', true );

		$cards = $this->shop();

		$this->assertSame( array( $with['studio'], $without['studio'] ), array_column( $cards, 'image' ) );
		$this->assertSame( array( array( $with['hover'] ), array( $without['hover'] ) ), array_column( $cards, 'gallery' ) );
	}

	public function test_a_product_shown_first_flat_keeps_showing_the_flat_design(): void {
		$poster = $this->poster();
		$this->showcase( $poster, ShowcaseImages::PREVIEW, ShowcaseImages::MOCKUP );
		$with    = $this->drawn( $poster, 'med-bild' );
		$without = $this->drawn( $poster, 'utan-bild' );

		$cards = $this->shop();

		$this->assertSame( array( $with['flat'], $without['flat'] ), array_column( $cards, 'image' ), 'each card\'s design flat' );
		$this->assertSame( array( array( $with['studio'] ), array( $without['studio'] ) ), array_column( $cards, 'gallery' ), 'on its photo while hovered' );
	}

	public function test_a_product_with_one_set_hovers_no_other_variations_picture(): void {
		$poster = $this->poster();
		$this->showcase( $poster, ShowcaseImages::MOCKUP );
		$with = $this->drawn( $poster, 'med-bild' );
		$this->drawn( $poster, 'utan-bild' );
		$poster->set_gallery_image_ids( array( $this->image() ) );
		$poster->save();

		$cards = $this->shop();

		$this->assertSame( $with['studio'], $cards[0]['image'] );
		$this->assertSame( array( array(), array() ), array_column( $cards, 'gallery' ), 'not the product\'s gallery, drawn for another variation' );
	}

	public function test_a_cards_showcase_pictures_win_over_its_own_image_which_shows_while_none_is_drawn(): void {
		$poster = $this->poster();
		$this->showcase( $poster, ShowcaseImages::MOCKUP, ShowcaseImages::PREVIEW );
		$with    = $this->drawn( $poster, 'med-bild' );
		$gallery = array( $this->image() );
		$poster->set_gallery_image_ids( $gallery );
		$poster->save();
		/**
		 * Each card's own image, by its key: a lone value's key is a term id.
		 *
		 * @var array<int|string, int> $own
		 */
		$own   = array();
		$looks = array();
		foreach ( SplitCards::keys( $poster ) as $key ) {
			$own[ $key ]   = $this->image();
			$looks[ $key ] = array(
				'title' => '',
				'image' => $own[ $key ],
			);
		}
		SplitCardLooks::save( $poster->get_id(), $looks );

		$cards = $this->shop();

		$this->assertSame( array( $with['studio'], $own[ $this->term( 'utan-bild' ) ] ), array_column( $cards, 'image' ), 'the card\'s own image only while its variation has no picture' );
		$this->assertSame( array( array( $with['flat'] ), $gallery ), array_column( $cards, 'gallery' ), 'a card showing its own image keeps the product\'s gallery' );
	}

	/**
	 * Chooses one showcase set for the product's pictures, drawn each way
	 * given, as a variation draws it beside its image.
	 *
	 * @param WC_Product $poster The poster.
	 * @param string     ...$kinds How each picture is drawn, the first its image.
	 */
	private function showcase( WC_Product $poster, string ...$kinds ): void {
		$images = array();
		foreach ( $kinds as $kind ) {
			$images[] = array(
				'id'   => self::SET,
				'name' => self::SET,
				'kind' => $kind,
			);
		}
		ShowcaseImages::save( $poster, $images );
		$poster->save();
	}

	/**
	 * Records each of the poster's variations of a picture as drawn on its
	 * photo, with its flat picture beside it, as a split product's are.
	 *
	 * @param WC_Product $poster  The poster.
	 * @param string     $picture The picture's slug.
	 * @param bool       $hover   Whether each is drawn with another set too, for a card while hovered.
	 * @return array{studio: int, flat: int, hover: int} The first variation's pictures; `hover` 0 without one.
	 */
	private function drawn( WC_Product $poster, string $picture, bool $hover = false ): array {
		$first = null;
		foreach ( $poster->get_children() as $id ) {
			$variation = wc_get_product( $id );
			if ( ! $variation instanceof WC_Product || $picture !== $variation->get_attributes()['pa_bild'] ) {
				continue;
			}
			$studio  = $this->image();
			$flat    = $this->image();
			$other   = $hover ? $this->image() : 0;
			$gallery = array(
				array(
					'source'     => 'flat',
					'attachment' => $flat,
				),
			);
			if ( $hover ) {
				$gallery[] = array(
					'source'     => 'hover',
					'attachment' => $other,
					'hover'      => true,
				);
			}
			$variation->set_image_id( $studio );
			$variation->update_meta_data(
				ProductPictures::META_KEY,
				(string) wp_json_encode(
					array(
						'basis'      => 'drawn',
						'source'     => 'studio',
						'attachment' => $studio,
						'gallery'    => $gallery,
					)
				)
			);
			$variation->save();
			$first ??= array(
				'studio' => $studio,
				'flat'   => $flat,
				'hover'  => $other,
			);
		}
		$this->assertNotNull( $first, "No variation {$picture}" );
		return $first;
	}

	/**
	 * The category page's cards, each with the image and gallery a theme prints.
	 *
	 * @return list<array{image: int, gallery: list<int>}>
	 */
	private function shop(): array {
		( new \ReflectionProperty( WC_Query::class, 'chosen_attributes' ) )->setValue( null, null );
		$page = get_term_link( $this->category, 'product_cat' );
		$this->assertIsString( $page );
		$this->go_to( $page );
		global $wp_query;
		$cards = array();
		while ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			$product = wc_get_product( (int) get_the_ID() );
			$this->assertInstanceOf( WC_Product::class, $product );
			$cards[] = array(
				'image'   => (int) $product->get_image_id(),
				'gallery' => array_values( array_map( 'intval', $product->get_gallery_image_ids() ) ),
			);
		}
		wp_reset_postdata();
		return $cards;
	}

	/**
	 * An image in the media library.
	 */
	private function image(): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'card.png',
				'post_mime_type' => 'image/png',
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}
}
