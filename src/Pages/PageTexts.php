<?php
/**
 * The pages' own texts, one post per page and language.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

use Pixonaut\WooCommerce\Schema;
use WP_Error;
use WP_Post;

/**
 * A page of a product has no post of its own: it shows the content made
 * for it (`PageContent`) until the merchant writes something for it, in the
 * block editor or in bulk through an ability. Only then is there a
 * `pixonaut_page` post, naming its product and page key, in the language a
 * multilingual plugin gives it (`PageLanguages`); WPML and Polylang
 * translate it as any post, copying the page it is of.
 *
 * A text is a draft until the merchant approves it, which publishes its
 * post; shoppers and search engines see approved texts only. A draft
 * written over an approved text (`write_draft()`) is a post of its own,
 * naming the approved one, so the approved text stays on the page until
 * the draft is approved in its place; approving it copies it into the
 * approved post, as a revision, and deletes it.
 *
 * The post type is not in the admin's menu and has no address: a page's
 * text is reached from the product's Pages section (`ProductPagesField`),
 * and shows on the page's own address.
 */
final class PageTexts {

	public const POST_TYPE = Schema::PAGE_TEXT_POST_TYPE;

	/**
	 * The statuses of a page's text: a draft, awaiting approval, or approved.
	 */
	private const STATUSES = array( 'draft', 'pending', 'publish' );

	/**
	 * The status of a draft written through an ability.
	 */
	private const DRAFT_STATUS = 'draft';

	/**
	 * The longest name or heading a text gives its page.
	 */
	public const MAX_TITLE_LENGTH = 200;

	/**
	 * Arguments of `map_meta_cap`.
	 */
	private const MAP_META_CAP_ARGS = 4;

	/**
	 * The capabilities checked on one post that a text maps to its product.
	 */
	private const POST_CAPS = array( 'edit_post', 'delete_post', 'read_post', 'publish_post' );

	/**
	 * The product of each text being deleted, by post.
	 *
	 * @var array<int, int>
	 */
	private static array $deleting = array();

	/**
	 * A product's texts read this request, by product and language.
	 *
	 * @var array<string, array<string, array{approved: PageText|null, draft: PageText|null}>>
	 */
	private static array $read = array();

	public function register(): void {
		add_action( 'init', array( $this, 'register_type' ) );
		add_filter( 'pll_get_post_types', array( $this, 'translatable' ) );
		add_filter( 'pll_copy_post_metas', array( $this, 'copied_meta' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'changed' ) );
		add_action( 'before_delete_post', array( $this, 'deleting' ) );
		add_action( 'deleted_post', array( $this, 'deleted' ) );
		add_action( 'trashed_post', array( $this, 'changed' ) );
		add_action( 'untrashed_post', array( $this, 'changed' ) );
		add_filter( 'map_meta_cap', array( $this, 'product_caps' ), 10, self::MAP_META_CAP_ARGS );
	}

	/**
	 * Whoever may edit a text's product may read, edit, publish and delete
	 * the text, and nobody else: in the editor, over REST and in the abilities.
	 *
	 * @param mixed $caps    The capabilities the check needs.
	 * @param mixed $cap     The capability checked.
	 * @param mixed $user_id The user.
	 * @param mixed $args    The post, first.
	 * @return mixed
	 */
	public function product_caps( mixed $caps, mixed $cap, mixed $user_id, mixed $args ): mixed {
		if ( ! in_array( $cap, self::POST_CAPS, true ) || ! is_array( $args ) || ! isset( $args[0] ) ) {
			return $caps;
		}
		$post = get_post( (int) $args[0] );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return $caps;
		}
		$product_id = self::product_of( $post );
		// A new text, not yet given its page, is the editor's own until saved with one.
		return $product_id > 0 ? map_meta_cap( 'edit_post', (int) $user_id, $product_id ) : $caps;
	}

	/**
	 * Keeps the product of a text about to be deleted, to judge its pages
	 * once it is gone.
	 *
	 * @param mixed $post_id The post.
	 */
	public function deleting( mixed $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			self::$deleting[ $post->ID ] = self::product_of( $post );
		}
	}

	/**
	 * Judges the pages of a deleted text's product.
	 *
	 * @param mixed $post_id The post.
	 */
	public function deleted( mixed $post_id ): void {
		$product_id = self::$deleting[ (int) $post_id ] ?? 0;
		unset( self::$deleting[ (int) $post_id ] );
		self::forget();
		if ( $product_id > 0 ) {
			PageRows::judge( $product_id );
			PagePurge::product( $product_id );
		}
	}

	/**
	 * Registers the post type, with the block editor and revisions.
	 */
	public function register_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					/* translators: Name of the post type holding the texts of products' pages (one page per theme, such as Havet), in the admin. */
					'name'          => __( 'Page texts', 'pixonaut-for-woocommerce' ),
					/* translators: Name of one text of a product's page (the page of a theme, such as Havet), in the admin's editor. */
					'singular_name' => __( 'Page text', 'pixonaut-for-woocommerce' ),
					/* translators: Title of the editor writing a new text for a product's page. */
					'add_new_item'  => __( 'Write the page’s text', 'pixonaut-for-woocommerce' ),
					/* translators: Title of the editor changing the text of a product's page. */
					'edit_item'     => __( 'Edit the page’s text', 'pixonaut-for-woocommerce' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'rewrite'             => false,
				'query_var'           => false,
				'has_archive'         => false,
				'capability_type'     => 'product',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor', 'excerpt', 'revisions', 'custom-fields' ),
			)
		);
		foreach ( array( Schema::PAGE_TEXT_PRODUCT_META, Schema::PAGE_TEXT_KEY_META, Schema::PAGE_TEXT_REWRITE_OF_META ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'         => Schema::PAGE_TEXT_KEY_META === $key ? 'string' : 'integer',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/**
	 * Polylang translates the texts.
	 *
	 * @param mixed $types The post types Polylang translates.
	 * @return mixed
	 */
	public function translatable( mixed $types ): mixed {
		if ( is_array( $types ) ) {
			$types[ self::POST_TYPE ] = self::POST_TYPE;
		}
		return $types;
	}

	/**
	 * Polylang copies a text's page to its translations, with its settings.
	 *
	 * @param mixed $keys The meta keys Polylang copies.
	 * @return mixed
	 */
	public function copied_meta( mixed $keys ): mixed {
		if ( is_array( $keys ) ) {
			array_push( $keys, Schema::PAGE_TEXT_PRODUCT_META, Schema::PAGE_TEXT_KEY_META, Schema::PAGE_TEXT_INDEX_META, Schema::PAGE_TEXT_GALLERY_META );
		}
		return $keys;
	}

	/**
	 * Judges a product's pages again after one of its texts changed.
	 *
	 * @param mixed $post_id The post.
	 */
	public function changed( mixed $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return;
		}
		$product_id = self::product_of( $post );
		self::forget();
		if ( $product_id > 0 ) {
			PageRows::judge( $product_id );
			// A text changes its page and may change whether its siblings are listed.
			PagePurge::product( $product_id );
		}
	}

	/**
	 * The texts of a product's pages in a language, by page key: the
	 * approved one and the draft waiting, each null for none.
	 *
	 * @param int    $product_id The product.
	 * @param string $lang       The language (`PageLanguages`).
	 * @return array<string, array{approved: PageText|null, draft: PageText|null}>
	 */
	public static function of_product( int $product_id, string $lang = PageTable::SITE_LANG ): array {
		$key = $product_id . '|' . $lang;
		if ( isset( self::$read[ $key ] ) ) {
			return self::$read[ $key ];
		}
		$texts = array();
		foreach ( self::posts_of( $product_id ) as $post ) {
			$page_key = (string) get_post_meta( $post->ID, Schema::PAGE_TEXT_KEY_META, true );
			if ( '' === $page_key || PageLanguages::of_post( $post->ID ) !== $lang ) {
				continue;
			}
			$text                 = PageText::from_post( $post );
			$slot                 = $text->approved ? 'approved' : 'draft';
			$texts[ $page_key ] ??= array(
				'approved' => null,
				'draft'    => null,
			);
			// The newest of two, as a post the merchant made beside another.
			$texts[ $page_key ][ $slot ] ??= $text;
		}
		self::$read[ $key ] = $texts;
		return $texts;
	}

	/**
	 * The texts of a page in a language.
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 * @param string $lang       The language.
	 * @return array{approved: PageText|null, draft: PageText|null}
	 */
	public static function of( int $product_id, string $page_key, string $lang = PageTable::SITE_LANG ): array {
		return self::of_product( $product_id, $lang )[ $page_key ] ?? array(
			'approved' => null,
			'draft'    => null,
		);
	}

	/**
	 * The post holding a page's settings: its approved text, else its draft.
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 * @param string $lang       The language.
	 */
	public static function settings_of( int $product_id, string $page_key, string $lang = PageTable::SITE_LANG ): ?PageText {
		$texts = self::of( $product_id, $page_key, $lang );
		return $texts['approved'] ?? $texts['draft'];
	}

	/**
	 * Writes a draft of a page's text in the site's language: the draft
	 * waiting, changed, else a new one. Over an approved text, the draft
	 * starts from it and replaces it only once approved; a field not given
	 * keeps what the draft or the approved text says.
	 *
	 * @param int                                                                      $product_id The product.
	 * @param string                                                                   $page_key   The page's key.
	 * @param array{title?: string, heading?: string, body?: string, excerpt?: string} $fields     What to write.
	 * @return PageText|WP_Error The draft.
	 */
	public static function write_draft( int $product_id, string $page_key, array $fields ): PageText|WP_Error {
		$texts = self::of( $product_id, $page_key );
		$base  = $texts['draft'] ?? $texts['approved'];
		$post  = array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => self::DRAFT_STATUS,
			'post_title'   => self::title( $fields['title'] ?? $base->title ?? '' ),
			'post_content' => wp_kses_post( $fields['body'] ?? $base->body ?? '' ),
			'post_excerpt' => wp_kses_post( $fields['excerpt'] ?? $base->excerpt ?? '' ),
			'meta_input'   => array(
				Schema::PAGE_TEXT_PRODUCT_META => $product_id,
				Schema::PAGE_TEXT_KEY_META     => $page_key,
				Schema::PAGE_TEXT_HEADING_META => self::title( $fields['heading'] ?? $base->heading ?? '' ),
			),
		);
		if ( null !== $texts['draft'] ) {
			$post['ID'] = $texts['draft']->post_id;
		} elseif ( null !== $texts['approved'] ) {
			// The draft carries the page's settings, so that publishing it in the editor keeps them.
			$post['meta_input'] += array(
				Schema::PAGE_TEXT_REWRITE_OF_META => $texts['approved']->post_id,
				Schema::PAGE_TEXT_INDEX_META      => $texts['approved']->index,
				Schema::PAGE_TEXT_GALLERY_META    => wp_slash( (string) wp_json_encode( $texts['approved']->gallery ) ),
			);
		}
		// A page's settings are held on a draft before it has any text, which WordPress would refuse as empty.
		$held_empty = static fn ( bool $is_empty, array $data ): bool => $is_empty && self::POST_TYPE !== ( $data['post_type'] ?? '' );
		add_filter( 'wp_insert_post_empty_content', $held_empty, 10, 2 );
		$id         = wp_insert_post( wp_slash( $post ), true );
		remove_filter( 'wp_insert_post_empty_content', $held_empty, 10 );
		self::forget();
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		$written = get_post( $id );
		return $written instanceof WP_Post ? PageText::from_post( $written ) : new WP_Error( 'pixonaut_wc_page_text_not_written', __( 'The page’s text could not be saved.', 'pixonaut-for-woocommerce' ) );
	}

	/**
	 * Approves a page's draft: it is published, or, over an approved text,
	 * copied into it as a new revision and deleted.
	 *
	 * @param PageText $draft The draft.
	 * @return PageText|WP_Error The approved text.
	 */
	public static function approve( PageText $draft ): PageText|WP_Error {
		$into = self::rewritten( $draft->post_id );
		$post = array(
			'ID'          => $into instanceof WP_Post ? $into->ID : $draft->post_id,
			'post_status' => PageText::approved_status(),
		);
		if ( $post['ID'] !== $draft->post_id ) {
			$post += array(
				'post_title'   => $draft->title,
				'post_content' => $draft->body,
				'post_excerpt' => $draft->excerpt,
				'meta_input'   => array( Schema::PAGE_TEXT_HEADING_META => $draft->heading ),
			);
		}
		$id = wp_update_post( wp_slash( $post ), true );
		if ( $id instanceof WP_Error ) {
			self::forget();
			return $id;
		}
		if ( $id !== $draft->post_id ) {
			wp_delete_post( $draft->post_id, true );
		} else {
			delete_post_meta( $id, Schema::PAGE_TEXT_REWRITE_OF_META );
		}
		self::forget();
		$approved = get_post( $id );
		return $approved instanceof WP_Post ? PageText::from_post( $approved ) : new WP_Error( 'pixonaut_wc_page_text_not_written', __( 'The page’s text could not be saved.', 'pixonaut-for-woocommerce' ) );
	}

	/**
	 * Sets a page's settings on the post holding them, making a draft
	 * without text for a page that has none.
	 *
	 * @param int                                           $product_id The product.
	 * @param string                                        $page_key   The page's key.
	 * @param array{index?: string, gallery?: list<string>} $settings   What to set.
	 * @return PageText|WP_Error The post holding them.
	 */
	public static function set_settings( int $product_id, string $page_key, array $settings ): PageText|WP_Error {
		$holder = self::settings_of( $product_id, $page_key );
		if ( null === $holder ) {
			$holder = self::write_draft( $product_id, $page_key, array() );
			if ( $holder instanceof WP_Error ) {
				return $holder;
			}
		}
		if ( isset( $settings['index'] ) ) {
			update_post_meta( $holder->post_id, Schema::PAGE_TEXT_INDEX_META, PageText::INDEX_NEVER === $settings['index'] ? PageText::INDEX_NEVER : PageText::INDEX_AUTO );
		}
		if ( isset( $settings['gallery'] ) ) {
			update_post_meta( $holder->post_id, Schema::PAGE_TEXT_GALLERY_META, wp_slash( (string) wp_json_encode( $settings['gallery'] ) ) );
		}
		self::forget();
		PageRows::judge( $product_id );
		PagePurge::product( $product_id );
		return self::settings_of( $product_id, $page_key ) ?? $holder;
	}

	/**
	 * The approved text a draft was written over: the published text of the
	 * same product, page and language; null for none or any other post.
	 *
	 * @param int $draft_id The draft.
	 */
	public static function rewritten( int $draft_id ): ?WP_Post {
		$draft = get_post( $draft_id );
		$into  = $draft instanceof WP_Post ? get_post( (int) get_post_meta( $draft_id, Schema::PAGE_TEXT_REWRITE_OF_META, true ) ) : null;
		if ( ! $draft instanceof WP_Post || ! $into instanceof WP_Post || $into->ID === $draft->ID || self::POST_TYPE !== $into->post_type || ! PageText::is_approved_status( $into->post_status ) ) {
			return null;
		}
		$same = self::product_of( $into ) === self::product_of( $draft )
			&& get_post_meta( $into->ID, Schema::PAGE_TEXT_KEY_META, true ) === get_post_meta( $draft->ID, Schema::PAGE_TEXT_KEY_META, true )
			&& PageLanguages::of_post( $into->ID ) === PageLanguages::of_post( $draft->ID );
		return $same ? $into : null;
	}

	/**
	 * The product a text is of; 0 for none.
	 *
	 * @param WP_Post $post A `pixonaut_page` post.
	 */
	public static function product_of( WP_Post $post ): int {
		return (int) get_post_meta( $post->ID, Schema::PAGE_TEXT_PRODUCT_META, true );
	}

	/**
	 * Forgets the texts read this request, after a write.
	 */
	public static function forget(): void {
		self::$read = array();
	}

	/**
	 * Every text of a product, in every language, newest first.
	 *
	 * Query filters stay off, as get_posts() leaves them by default, so a
	 * multilingual plugin does not narrow the list to the request's language.
	 *
	 * @param int $product_id The product.
	 * @return list<WP_Post>
	 */
	private static function posts_of( int $product_id ): array {
		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::STATUSES,
				'numberposts' => -1,
				'orderby'     => 'modified',
				'order'       => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one query per product and request, kept above.
				'meta_query'  => array(
					array(
						'key'   => Schema::PAGE_TEXT_PRODUCT_META,
						'value' => $product_id,
						'type'  => 'NUMERIC',
					),
				),
			)
		);
		return array_values( $posts );
	}

	/**
	 * A name or heading as a text may give it: plain, and not too long.
	 *
	 * @param string $title What was written.
	 */
	private static function title( string $title ): string {
		return mb_substr( sanitize_text_field( $title ), 0, self::MAX_TITLE_LENGTH );
	}
}
