<?php
/**
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Tests\Integration\Pages;

use Pixonaut\WooCommerce\Abilities\Abilities;
use Pixonaut\WooCommerce\Admin\ProductPagesField;
use Pixonaut\WooCommerce\Pages\PageContent;
use Pixonaut\WooCommerce\Pages\PageGate;
use Pixonaut\WooCommerce\Pages\PageKey;
use Pixonaut\WooCommerce\Pages\PageLanguages;
use Pixonaut\WooCommerce\Pages\PagePins;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageTable;
use Pixonaut\WooCommerce\Pages\PageText;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Plugin;
use Pixonaut\WooCommerce\Schema;
use Pixonaut\WooCommerce\Themes\ProductThemes;
use Pixonaut\WooCommerce\Themes\ThemeAttribute;
use WP_Ability;
use WP_Error;
use WP_Post;

/**
 * A page of a product shows the content made for it until the merchant
 * writes and approves a text of its own, and search engines list it only
 * once it has one that is long enough and unlike its product's and its
 * siblings'. Texts are drafted and approved in bulk through abilities, and
 * from the product's Pages section; a text is read in the request's
 * language.
 */
final class PageTextsTest extends PagesTestCase {

	private const GET_PAGES = Abilities::NAMESPACE . '/get-product-pages';

	private const GET_TEXTS = Abilities::NAMESPACE . '/get-page-texts';

	private const SET_TEXTS = Abilities::NAMESPACE . '/set-page-texts';

	private const APPROVE = Abilities::NAMESPACE . '/approve-page-texts';

	private const SETTINGS = Abilities::NAMESPACE . '/set-page-settings';

	private const THEME_PAGES = Abilities::NAMESPACE . '/get-theme-pages';

	/**
	 * Every ability of a product's pages.
	 */
	public const ABILITIES = array( self::GET_PAGES, self::GET_TEXTS, self::SET_TEXTS, self::APPROVE, self::SETTINGS, self::THEME_PAGES, Abilities::NAMESPACE . '/rebuild-product-pages' );

	/**
	 * Words in a text long enough for the gate.
	 */
	private const LONG = 130;

	/**
	 * Words in one too short.
	 */
	private const SHORT = 40;

	/**
	 * A post's language, by post id, as a multilingual plugin answers it.
	 *
	 * @var array<int, string>
	 */
	private array $languages = array();

	private string $current_language = 'sv';

	public function set_up(): void {
		parent::set_up();
		Plugin::boot( dirname( __DIR__, 4 ) . '/pixonaut-for-woocommerce.php' );
		PageTexts::forget();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->sell(
			array(
				'arktis' => self::sold(),
				'hav'    => self::sold(),
				'skog'   => array( ProductThemes::UNAVAILABLE, ProductThemes::NOT_READY ),
			)
		);
	}

	public function tear_down(): void {
		PageTexts::forget();
		remove_all_filters( 'wpml_default_language' );
		remove_all_filters( 'wpml_current_language' );
		remove_all_filters( 'wpml_post_language_details' );
		parent::tear_down();
	}

	public function test_a_page_without_an_approved_text_of_its_own_is_kept_out_of_search_engines(): void {
		$this->assertSame( PageGate::NO_TEXT, $this->index( 'hav' )->reason );
		$this->assertFalse( $this->page( 'hav' )->indexable );

		$this->open_page( 'hav' );
		$robots = apply_filters( 'wp_robots', array() );
		$this->assertTrue( $robots['noindex'] ?? false, 'noindex' );
		$this->assertTrue( $robots['follow'] ?? false, 'its links still followed' );
		$this->assertTrue( $this->product()->is_purchasable(), 'still sold' );
		$this->assertSame( home_url( '/produkt/havet-personlig-fodelsetavla/' ), apply_filters( 'wpseo_canonical', 'x' ), 'its canonical address its own' );
	}

	public function test_the_gate_lets_in_only_a_sold_page_with_its_own_long_text(): void {
		$this->approve( 'hav', self::words( 'hav', self::SHORT ) );
		$this->assertSame( PageGate::TOO_SHORT, $this->index( 'hav' )->reason );
		$this->assertSame( self::SHORT, $this->index( 'hav' )->words );

		$this->approve( 'hav', self::words( 'hav', self::LONG ) );
		$this->assertTrue( $this->index( 'hav' )->indexable );
		$this->assertTrue( $this->page( 'hav' )->indexable, 'stored for the sitemap' );
		$this->assertGreaterThan( 0, $this->page( 'hav' )->text_post_id );
		$this->open_page( 'hav' );
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', array() ) );

		$this->approve( 'skog', self::words( 'skog', self::LONG ) );
		$this->assertSame( PageGate::NOT_SOLD, $this->index( 'skog' )->reason, 'a page not checked yet, whatever its text' );
	}

	public function test_a_page_turned_off_stays_out_whatever_its_text(): void {
		$this->approve( 'hav', self::words( 'hav', self::LONG ) );

		$answer = $this->run_ability(
			self::SETTINGS,
			array(
				'product_id' => $this->product_id,
				'pages'      => array(
					array(
						'key'   => PageKey::theme( 'hav' ),
						'index' => PageText::INDEX_NEVER,
					),
				),
			)
		);

		$this->assertSame( array(), $answer['errors'] );
		$this->assertSame( PageGate::TURNED_OFF, $this->index( 'hav' )->reason );
		$this->assertFalse( $this->page( 'hav' )->indexable );
	}

	public function test_a_text_too_like_an_earlier_siblings_is_kept_out_and_names_it(): void {
		$text = self::words( 'hav', self::LONG );
		$this->approve( 'hav', $text );
		// The same text with a few words changed.
		$this->approve( 'arktis', str_replace( array( 'hav3 ', 'hav50 ', 'hav90 ' ), array( 'is ', 'snö ', 'björn ' ), $text ) );

		$index = $this->index( 'arktis' );
		$this->assertSame( PageGate::TOO_SIMILAR, $index->reason );
		$this->assertSame( PageKey::theme( 'hav' ), $index->similar_to );
		$this->assertStringContainsString( 'Havet – Personlig födelsetavla', $index->text( fn ( string $key ): string => \Pixonaut\WooCommerce\Pages\PageNames::name( $this->product(), $key ) ) );
		$this->assertTrue( $this->index( 'hav' )->indexable, 'the page approved first keeps its place' );
	}

	public function test_a_text_copying_the_products_own_description_is_kept_out(): void {
		$text    = self::words( 'produkt', self::LONG );
		$product = $this->product();
		$product->set_description( $text );
		$product->save();

		$this->approve( 'hav', $text );

		$this->assertSame( PageGate::TOO_SIMILAR, $this->index( 'hav' )->reason );
		$this->assertSame( PageGate::PRODUCT_TEXT, $this->index( 'hav' )->similar_to );
	}

	public function test_a_short_text_copied_out_of_a_longer_description_is_kept_out(): void {
		$product = $this->product();
		$product->set_description( self::words( 'produkt', self::LONG * 4 ) );
		$product->save();

		$this->approve( 'hav', '<p>' . implode( ' ', array_map( static fn ( int $at ): string => 'produkt' . $at, range( self::LONG, self::LONG * 2 ) ) ) . '</p>' );

		$this->assertSame( PageGate::TOO_SIMILAR, $this->index( 'hav' )->reason );
	}

	public function test_a_text_is_the_products_to_edit_whoever_wrote_it(): void {
		$role = 'pixonaut_own_products_editor';
		add_role(
			$role,
			'Own products',
			array(
				'edit_products'           => true,
				'edit_published_products' => true,
				'publish_products'        => true,
				'delete_products'         => true,
				'read'                    => true,
			)
		);
		$writer = self::factory()->user->create( array( 'role' => $role ) );
		$text   = $this->approve( 'hav', self::words( 'hav', self::LONG ) );
		wp_update_post(
			array(
				'ID'          => $text->post_id,
				'post_author' => $writer,
			)
		);

		wp_set_current_user( $writer );
		$this->assertFalse( current_user_can( 'edit_post', $text->post_id ), 'the product is another’s' );
		$this->assertFalse( current_user_can( 'delete_post', $text->post_id ) );
		$this->assertFalse( current_user_can( 'publish_post', $text->post_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertTrue( current_user_can( 'edit_post', $text->post_id ) );
		remove_role( $role );
	}

	public function test_editing_an_approved_text_opens_a_draft_over_it_with_its_settings(): void {
		$approved = $this->approve( 'hav', self::words( 'hav', self::LONG ) );
		PageTexts::set_settings( $this->product_id, PageKey::theme( 'hav' ), array( 'index' => PageText::INDEX_NEVER ) );

		$html = Plugin::instance()->product_pages_field()->html(
			$this->product(),
			array(
				'field'  => 'pixonaut_sold_themes',
				'listed' => 'pixonaut_listed_looks',
			)
		);
		$this->assertStringContainsString( esc_url( ProductPagesField::rewrite_url( $this->product_id, PageKey::theme( 'hav' ) ) ), $html );
		$this->assertStringNotContainsString( esc_url( (string) get_edit_post_link( $approved->post_id, 'raw' ) ), $html, 'never the live text itself' );

		$draft = $this->draft( 'hav', array() );
		$this->assertSame( $approved->post_id, $draft->rewrite_of );
		$this->assertSame( $approved->body, $draft->body, 'made from the approved text' );
		$this->assertSame( PageText::INDEX_NEVER, $draft->index, 'with its settings' );
	}

	public function test_a_rewrite_published_in_the_editor_takes_the_approved_texts_place_and_settings(): void {
		$approved = $this->approve( 'hav', self::words( 'hav', self::LONG ) );
		$draft    = $this->draft( 'hav', array( 'body' => self::words( 'ny', self::LONG ) ) );
		PageTexts::set_settings( $this->product_id, PageKey::theme( 'hav' ), array( 'gallery' => array( 'attachment:7' ) ) );

		wp_update_post(
			array(
				'ID'          => $draft->post_id,
				'post_status' => 'publish',
			)
		);

		PageTexts::forget();
		$texts = PageTexts::of( $this->product_id, PageKey::theme( 'hav' ) );
		$this->assertSame( $draft->post_id, $texts['approved']?->post_id );
		$this->assertSame( array( 'attachment:7' ), $texts['approved']->gallery, 'the gallery order set while it waited' );
		$this->assertSame( 0, $texts['approved']->rewrite_of );
		$this->assertSame( 'trash', get_post_status( $approved->post_id ) );
	}

	public function test_a_rewrite_pointing_at_another_post_replaces_nothing(): void {
		$other = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$draft = $this->draft( 'hav', array( 'body' => self::words( 'hav', self::LONG ) ) );
		update_post_meta( $draft->post_id, Schema::PAGE_TEXT_REWRITE_OF_META, $other );
		PageTexts::forget();

		$approved = PageTexts::approve( PageTexts::of( $this->product_id, PageKey::theme( 'hav' ) )['draft'] ?? $draft );

		$this->assertInstanceOf( PageText::class, $approved );
		$this->assertSame( $draft->post_id, $approved->post_id, 'the draft itself published' );
		$this->assertSame( 'post', get_post_type( $other ) );
		$this->assertStringNotContainsString( 'hav1 ', (string) get_post_field( 'post_content', $other ) );
	}

	public function test_a_text_deleted_for_good_takes_its_page_out_of_search_engines(): void {
		$approved = $this->approve( 'hav', self::words( 'hav', self::LONG ) );
		$this->assertTrue( $this->page( 'hav' )->indexable );

		wp_delete_post( $approved->post_id, true );

		$this->assertFalse( $this->page( 'hav' )->indexable );
		$this->assertSame( 0, $this->page( 'hav' )->text_post_id );
	}

	public function test_a_page_shows_the_content_made_for_it_until_its_text_is_approved(): void {
		$product = $this->product();
		$product->set_description( '<p>Produktens egen text.</p>' );
		$product->set_short_description( 'Kort om produkten.' );
		$product->save();
		$term = get_term_by( 'slug', 'hav', ThemeAttribute::TAXONOMY );
		if ( $term instanceof \WP_Term ) {
			wp_update_term( $term->term_id, ThemeAttribute::TAXONOMY, array( 'description' => 'Vågor och fyrar.' ) );
		}

		$this->open_page( 'hav' );
		$body = PageContent::body( $this->request_page(), '<p>Produktens egen text.</p>' );
		$this->assertStringContainsString( 'Produktens egen text.', $body );
		if ( $term instanceof \WP_Term ) {
			$this->assertStringContainsString( 'About the theme Havet', $body );
			$this->assertStringContainsString( 'Vågor och fyrar.', $body );
		}

		$draft = $this->draft(
			'hav',
			array(
				'title'   => 'Havets födelsetavla',
				'body'    => '<p>Egen text om havet.</p>',
				'excerpt' => 'Kort om havet.',
			)
		);
		$this->open_page( 'hav' );
		$this->assertStringNotContainsString( 'Egen text om havet.', PageContent::body( $this->request_page(), '' ), 'a draft shows nowhere' );
		$this->assertStringStartsWith( 'Havet – Personlig födelsetavla', html_entity_decode( wp_get_document_title() ) );

		$this->assertNotInstanceOf( WP_Error::class, PageTexts::approve( $draft ) );
		$this->open_page( 'hav' );
		$this->assertSame( '<p>Egen text om havet.</p>', PageContent::body( $this->request_page(), '<p>Produktens egen text.</p>' ) );
		$this->assertStringContainsString( 'Kort om havet.', (string) apply_filters( 'woocommerce_short_description', 'Kort om produkten.' ) );
		$this->assertStringStartsWith( 'Havets födelsetavla', html_entity_decode( wp_get_document_title() ) );
		$this->assertSame( 'havet-personlig-fodelsetavla', $this->page( 'hav' )->slug, 'its address stays' );
	}

	public function test_a_text_approved_or_a_pin_changed_purges_the_products_pages(): void {
		$purges = array();
		$record = static function ( array $tags ) use ( &$purges ): void {
			$purges[] = $tags;
		};
		add_action( 'pixonaut_wc_storefront_purge', $record );
		PagePurge::forget();

		$this->approve( 'hav', self::words( 'hav', self::LONG ) );
		PagePurge::flush();
		PagePins::set( $this->product_id, array( PageKey::theme( 'hav' ) ) );
		PagePurge::flush();

		remove_action( 'pixonaut_wc_storefront_purge', $record );
		$this->assertSame( array( array( 'product-' . $this->product_id ), array( 'product-' . $this->product_id ) ), $purges );
	}

	public function test_texts_are_drafted_and_approved_in_bulk(): void {
		$drafted = $this->run_ability(
			self::SET_TEXTS,
			array(
				'product_id' => $this->product_id,
				'texts'      => array(
					array(
						'key'  => PageKey::theme( 'hav' ),
						'body' => self::words( 'hav', self::LONG ),
					),
					array(
						'key'  => PageKey::theme( 'arktis' ),
						'body' => self::words( 'arktis', self::SHORT ),
					),
					array(
						'key'  => PageKey::theme( 'okänd' ),
						'body' => 'x',
					),
				),
			)
		);
		$this->assertIsInt( $drafted['results'][0]['draft_id'] );
		$this->assertIsInt( $drafted['results'][1]['draft_id'] );
		$this->assertNotNull( $drafted['results'][2]['error'], 'a page the product does not have' );
		$this->assertSame( PageGate::NO_TEXT, $this->index( 'hav' )->reason, 'drafts count for nothing' );
		$pages = $this->run_ability( self::GET_PAGES, array( 'product_id' => $this->product_id ) );
		$this->assertSame( array( 'draft', 'draft', 'none' ), array_column( $pages['pages'], 'text' ) );

		$approved = $this->run_ability(
			self::APPROVE,
			array(
				'product_id' => $this->product_id,
				'page_keys'  => array( PageKey::theme( 'hav' ), PageKey::theme( 'arktis' ), PageKey::theme( 'skog' ) ),
			)
		);

		$by_key = array_column( $approved['results'], null, 'key' );
		$this->assertTrue( $by_key[ PageKey::theme( 'hav' ) ]['approved'] );
		$this->assertTrue( $by_key[ PageKey::theme( 'hav' ) ]['index']['indexable'] );
		$this->assertTrue( $by_key[ PageKey::theme( 'arktis' ) ]['approved'], 'approving always succeeds' );
		$this->assertSame( PageGate::TOO_SHORT, $by_key[ PageKey::theme( 'arktis' ) ]['index']['reason'] );
		$this->assertFalse( $by_key[ PageKey::theme( 'skog' ) ]['approved'], 'no draft to approve' );
		$texts = $this->run_ability( self::GET_TEXTS, array( 'product_id' => $this->product_id ) );
		$this->assertSame( self::words( 'hav', self::LONG ), array_column( $texts['texts'], null, 'key' )[ PageKey::theme( 'hav' ) ]['approved']['body'] );
	}

	public function test_a_draft_over_an_approved_text_leaves_it_on_the_page_until_approved_in_its_place(): void {
		$approved = $this->approve( 'hav', self::words( 'hav', self::LONG ) );

		$this->run_ability(
			self::SET_TEXTS,
			array(
				'product_id' => $this->product_id,
				'texts'      => array(
					array(
						'key'  => PageKey::theme( 'hav' ),
						'body' => self::words( 'ny', self::LONG ),
					),
				),
			)
		);

		$texts = PageTexts::of( $this->product_id, PageKey::theme( 'hav' ) );
		$this->assertSame( $approved->post_id, $texts['approved']?->post_id, 'the approved text stays' );
		$this->assertSame( $approved->post_id, $texts['draft']?->rewrite_of );
		$this->assertTrue( $this->index( 'hav' )->indexable, 'and keeps the page listed' );
		$draft_id = (int) $texts['draft']->post_id;

		$this->run_ability(
			self::APPROVE,
			array(
				'product_id' => $this->product_id,
				'page_keys'  => array( PageKey::theme( 'hav' ) ),
			)
		);

		$after = PageTexts::of( $this->product_id, PageKey::theme( 'hav' ) );
		$this->assertSame( $approved->post_id, $after['approved']?->post_id, 'the same post' );
		$this->assertSame( self::words( 'ny', self::LONG ), $after['approved']->body );
		$this->assertNull( $after['draft'] );
		$this->assertNull( get_post( $draft_id ), 'the draft is gone' );
		$this->assertNotEmpty( wp_get_post_revisions( $approved->post_id ), 'the text before kept as a revision' );
	}

	public function test_a_translated_page_shows_and_is_judged_in_the_requests_language(): void {
		$this->speak_languages();
		$swedish = $this->approve( 'hav', self::words( 'hav', self::LONG ) );
		$english = $this->approve( 'hav', self::words( 'sea', self::SHORT ), array( 'title' => 'Sea – Personal birth poster' ), 'en' );
		$this->assertNotSame( $swedish->post_id, $english->post_id, 'a post per language' );
		$this->assertSame( 'en', PageLanguages::of_post( $english->post_id ) );

		$this->assertTrue( $this->page( 'hav' )->indexable, 'stored in the shop’s own language' );
		$this->assertSame( $swedish->post_id, $this->page( 'hav' )->text_post_id );

		$this->current_language = 'en';
		$this->open_page( 'hav' );
		$this->assertStringStartsWith( 'Sea – Personal birth poster', html_entity_decode( wp_get_document_title() ) );
		$this->assertSame( self::words( 'sea', self::SHORT ), PageContent::body( $this->request_page(), '' ) );
		$this->assertTrue( apply_filters( 'wp_robots', array() )['noindex'] ?? false, 'its English text is too short' );

		$this->current_language = 'sv';
		$this->open_page( 'hav' );
		$this->assertStringStartsWith( 'Havet – Personlig födelsetavla', html_entity_decode( wp_get_document_title() ) );
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', array() ) );
	}

	public function test_the_first_pinned_page_sold_is_the_default_page(): void {
		$this->assertSame( PageKey::theme( 'arktis' ), PageTable::default_page( $this->product_id )?->page_key );

		$answer = $this->run_ability(
			self::SETTINGS,
			array(
				'product_id' => $this->product_id,
				'pins'       => array( PageKey::theme( 'skog' ), PageKey::theme( 'hav' ) ),
			)
		);

		$this->assertSame( array( PageKey::theme( 'skog' ), PageKey::theme( 'hav' ) ), PagePins::of( $this->product_id ) );
		$this->assertSame( PageKey::theme( 'hav' ), $answer['default_page'], 'a pinned page not sold is passed over' );
		$this->assertSame( home_url( '/produkt/havet-personlig-fodelsetavla/' ), get_permalink( $this->product_id ) );
		$this->assertSame( 'hav', \Pixonaut\WooCommerce\Themes\PageAvailability::of( $this->product(), null )->page, 'a link naming no page buys it' );
	}

	public function test_a_page_is_renamed_through_its_settings_and_its_old_address_moves_on(): void {
		$answer = $this->run_ability(
			self::SETTINGS,
			array(
				'product_id' => $this->product_id,
				'pages'      => array(
					array(
						'key'  => PageKey::theme( 'hav' ),
						'slug' => 'havet-poster',
					),
				),
			)
		);

		$this->assertSame( 'havet-poster', array_column( $answer['pages'], null, 'key' )[ PageKey::theme( 'hav' ) ]['slug'] );
		$this->assertSame( 301, $this->open( home_url( '/produkt/havet-personlig-fodelsetavla/' ) )['status'] ?? null );
	}

	public function test_the_pages_of_a_theme_are_read_across_products(): void {
		$other = new \WC_Product_Simple();
		$other->set_name( 'Mugg' );
		$other->set_status( 'publish' );
		$other_id = $other->save();
		$this->sell( array( 'hav' => self::sold() ), $other_id );

		$answer = $this->run_ability( self::THEME_PAGES, array( 'key' => PageKey::theme( 'hav' ) ) );

		$this->assertSame( array( $this->product_id, $other_id ), array_column( $answer['pages'], 'product_id' ) );
		$this->assertSame( 'Havet – Mugg', $answer['pages'][1]['name'] );
		$this->assertFalse( $answer['more'] );
	}

	public function test_a_product_the_user_may_not_edit_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		foreach ( array( self::GET_PAGES, self::GET_TEXTS ) as $name ) {
			$this->assertInstanceOf( WP_Error::class, $this->ability( $name )->execute( array( 'product_id' => $this->product_id ) ), $name );
		}
		$this->assertInstanceOf(
			WP_Error::class,
			$this->ability( self::SET_TEXTS )->execute(
				array(
					'product_id' => $this->product_id,
					'texts'      => array(
						array(
							'key'  => PageKey::theme( 'hav' ),
							'body' => 'x',
						),
					),
				)
			)
		);
		$this->assertSame( array(), PageTexts::of_product( $this->product_id ), 'nothing written' );
	}

	public function test_the_pages_section_lists_each_page_and_saves_pins_slugs_and_approvals(): void {
		$this->draft( 'hav', array( 'body' => self::words( 'hav', self::LONG ) ) );
		$field = Plugin::instance()->product_pages_field();

		$html = $field->html(
			$this->product(),
			array(
				'field'  => 'pixonaut_sold_themes',
				'listed' => 'pixonaut_listed_looks',
			)
		);

		$this->assertStringContainsString( 'data-page="theme:hav"', $html );
		$this->assertStringContainsString( 'Draft waiting for approval', $html );
		$this->assertStringContainsString( 'Not in search engines: the page has no approved text of its own', $html );
		$this->assertStringContainsString( 'Not ready in Pixonaut yet', $html, 'why skog is not sold' );
		$this->assertStringContainsString( esc_url( ProductPagesField::new_text_url( $this->product_id, PageKey::theme( 'arktis' ) ) ), $html );

		$_POST = array(
			ProductPagesField::LISTED_FIELD  => '1',
			ProductPagesField::PINS_FIELD    => array( PageKey::theme( 'hav' ) ),
			ProductPagesField::SLUGS_FIELD   => array( PageKey::theme( 'arktis' ) => 'arktis-poster' ),
			ProductPagesField::APPROVE_FIELD => array( PageKey::theme( 'hav' ) ),
		);
		$field->save( $this->product_id );
		$_POST = array();

		$this->assertSame( array( PageKey::theme( 'hav' ) ), PagePins::of( $this->product_id ) );
		$this->assertSame( 'arktis-poster', $this->page( 'arktis' )->slug );
		$this->assertTrue( $this->index( 'hav' )->indexable );
	}

	/**
	 * Writes and approves a page's text.
	 *
	 * @param string                $theme  The page's theme.
	 * @param string                $body   Its description.
	 * @param array<string, string> $fields Its other fields.
	 * @param string|null           $lang   For a translation, its language.
	 */
	private function approve( string $theme, string $body, array $fields = array(), ?string $lang = null ): PageText {
		if ( null !== $lang ) {
			$id = wp_insert_post(
				array(
					'post_type'    => PageTexts::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $fields['title'] ?? '',
					'post_content' => $body,
					'meta_input'   => array(
						Schema::PAGE_TEXT_PRODUCT_META => $this->product_id,
						Schema::PAGE_TEXT_KEY_META     => PageKey::theme( $theme ),
					),
				)
			);
			$this->assertGreaterThan( 0, $id );
			$this->languages[ $id ] = $lang;
			PageTexts::forget();
			$post = get_post( $id );
			$this->assertInstanceOf( WP_Post::class, $post );
			return PageText::from_post( $post );
		}
		$approved = PageTexts::approve( $this->draft( $theme, array( 'body' => $body ) + $fields ) );
		$this->assertInstanceOf( PageText::class, $approved );
		return $approved;
	}

	/**
	 * @param string                $theme  The page's theme.
	 * @param array<string, string> $fields What to write.
	 */
	private function draft( string $theme, array $fields ): PageText {
		$draft = PageTexts::write_draft( $this->product_id, PageKey::theme( $theme ), $fields );
		$this->assertInstanceOf( PageText::class, $draft );
		return $draft;
	}

	private function index( string $theme ): \Pixonaut\WooCommerce\Pages\PageIndex {
		PageTexts::forget();
		return PageGate::of_page( $this->page( $theme ) );
	}

	private function open_page( string $theme ): void {
		PageTexts::forget();
		$this->assertNull( $this->open( (string) PageUrls::of_row( $this->page( $theme ) ) ) );
	}

	private function request_page(): \Pixonaut\WooCommerce\Pages\PageRow {
		$page = PageRequest::current();
		$this->assertNotNull( $page );
		return $page;
	}

	/**
	 * A text of distinct words, none another seed's.
	 *
	 * @param string $seed What every word starts with.
	 * @param int    $count How many words.
	 */
	private static function words( string $seed, int $count ): string {
		return '<p>' . implode( ' ', array_map( static fn ( int $at ): string => $seed . $at, range( 1, $count ) ) ) . '</p>';
	}

	/**
	 * Answers WPML's language API as WPML or Polylang would: Swedish is the
	 * shop's language, a post is in the language the test gave it.
	 */
	private function speak_languages(): void {
		add_filter( 'wpml_default_language', static fn (): string => 'sv' );
		add_filter( 'wpml_current_language', fn (): string => $this->current_language );
		add_filter(
			'wpml_post_language_details',
			fn ( mixed $details, mixed $post_id ): array => array( 'language_code' => $this->languages[ (int) $post_id ] ?? 'sv' ),
			10,
			2
		);
	}

	/**
	 * @param string               $name  The ability.
	 * @param array<string, mixed> $input Its input.
	 * @return array<string, mixed>
	 */
	private function run_ability( string $name, array $input ): array {
		$answer = $this->ability( $name )->execute( $input );
		$this->assertIsArray( $answer, $answer instanceof WP_Error ? $answer->get_error_message() : $name );
		return $answer;
	}

	private function ability( string $name ): WP_Ability {
		$ability = wp_get_ability( $name );
		$this->assertInstanceOf( WP_Ability::class, $ability, $name );
		return $ability;
	}
}
