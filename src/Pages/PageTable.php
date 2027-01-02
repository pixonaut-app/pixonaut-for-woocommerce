<?php
/**
 * The table of the products' pages.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Pages;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table, which no WordPress API reads.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages here are log text, never printed as they are.

use Pixonaut\WooCommerce\Schema;
use RuntimeException;

/**
 * `{prefix}pixonaut_pages`: a row per page of a product, and one per
 * address a page had before (`PageRow`). A page's slug is unique in its
 * language, among pages and old addresses alike, and a product has one
 * page per key and language.
 *
 * Every write of a slug holds a MySQL named lock, so two never interleave:
 * real transactions would end the test suite's own.
 *
 * A product's rows are kept in the object cache, under the product, and
 * forgotten on each write to them; a query's products have theirs read at
 * once (`prime()`).
 */
final class PageTable {

	/**
	 * The object cache group of a product's rows.
	 */
	public const CACHE_GROUP = 'pixonaut_pages';

	/**
	 * The most characters an index may cover: 767 bytes, the limit of
	 * MySQL's older row formats, over utf8mb4's 4 bytes a character, as
	 * WordPress caps its own indexes.
	 */
	private const MAX_INDEX_CHARS = 191;

	/**
	 * The longest language code, as WordPress writes a locale (`de_DE_formal`).
	 */
	public const MAX_LANG_LENGTH = 20;

	/**
	 * The longest slug the table holds, so a language and a slug together
	 * fit one index.
	 */
	public const MAX_SLUG_LENGTH = self::MAX_INDEX_CHARS - self::MAX_LANG_LENGTH;

	/**
	 * The longest page key.
	 */
	public const MAX_KEY_LENGTH = 100;

	/**
	 * The MySQL named lock, after the site's table prefix, every write of
	 * a slug holds, so two never interleave.
	 */
	private const SLUG_LOCK = 'pixonaut_pages';

	/**
	 * How long a slug write waits for another to finish.
	 */
	private const SLUG_LOCK_WAIT_SECONDS = 5;

	/**
	 * How MySQL and MariaDB begin the error of a unique key taken (1062).
	 */
	private const DUPLICATE_ENTRY = 'Duplicate entry';

	/**
	 * The table's unique keys, which `create()` makes sure of.
	 */
	private const UNIQUE_KEYS = array( 'lang_slug', 'product_page' );

	/**
	 * The longest state and reason.
	 */
	private const MAX_STATE_LENGTH = 20;

	private const MAX_REASON_LENGTH = 40;

	/**
	 * An MD5 in hex.
	 */
	private const HASH_LENGTH = 32;

	/**
	 * The language of the site's own addresses.
	 */
	/**
	 * The columns `PageCards` ranks a page's card in, which listings read.
	 */
	private const CARD_COLUMNS = array( 'card_rank', 'in_cap', 'in_collection' );

	public const SITE_LANG = '';

	/**
	 * How the slug of a row of a product in the trash begins: the row's id
	 * follows, so the slug it had is free for others meanwhile
	 * (`TrashedPages`).
	 */
	public const TRASHED_PREFIX = '__trashed-';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . Schema::PAGES_TABLE;
	}

	/**
	 * Creates the table, or brings its columns up to date.
	 *
	 * @throws RuntimeException When the table, one of its unique keys or one of its card columns is not there afterwards, so the migration runs again.
	 */
	public static function create(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table    = self::table();
		$charset  = $wpdb->get_charset_collate();
		$slug     = self::MAX_SLUG_LENGTH;
		$key      = self::MAX_KEY_LENGTH;
		$lang     = self::MAX_LANG_LENGTH;
		$state    = self::MAX_STATE_LENGTH;
		$reason   = self::MAX_REASON_LENGTH;
		$hash     = self::HASH_LENGTH;
		$unranked = PageRow::UNRANKED;
		// dbDelta's format: two spaces after PRIMARY KEY, one column per line.
		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
product_id bigint(20) unsigned NOT NULL,
lang varchar({$lang}) NOT NULL DEFAULT '',
page_key varchar({$key}) NULL,
slug varchar({$slug}) NOT NULL,
kind varchar(8) NOT NULL DEFAULT 'page',
target_id bigint(20) unsigned NOT NULL DEFAULT 0,
state varchar({$state}) NOT NULL DEFAULT '',
reason varchar({$reason}) NOT NULL DEFAULT '',
position int(11) NOT NULL DEFAULT 0,
popularity int(11) NOT NULL DEFAULT 0,
indexable tinyint(1) NOT NULL DEFAULT 0,
text_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
source_hash char({$hash}) NOT NULL DEFAULT '',
card_rank int(11) NOT NULL DEFAULT {$unranked},
in_cap tinyint(1) NOT NULL DEFAULT 0,
in_collection tinyint(1) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY lang_slug (lang,slug),
UNIQUE KEY product_page (product_id,lang,page_key),
KEY target_id (target_id),
KEY product_card (product_id,card_rank)
) {$charset};"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check in a migration.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $table !== $found ) {
			throw new RuntimeException( sprintf( 'The table %s could not be created.', $table ) );
		}
		$missing = array_diff( self::UNIQUE_KEYS, self::unique_keys() );
		if ( array() !== $missing ) {
			throw new RuntimeException( sprintf( 'The table %1$s lacks its unique keys %2$s: %3$s', $table, implode( ', ', $missing ), $wpdb->last_error ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema check in a migration.
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
		$missing = array_diff( self::CARD_COLUMNS, is_array( $columns ) ? $columns : array() );
		if ( array() !== $missing ) {
			throw new RuntimeException( sprintf( 'The table %1$s lacks its columns %2$s: %3$s', $table, implode( ', ', $missing ), $wpdb->last_error ) );
		}
	}

	/**
	 * The names of the table's unique keys.
	 *
	 * @return list<string>
	 */
	public static function unique_keys(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; a schema check in a migration.
		$found = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Non_unique = 0" );
		$keys  = array();
		foreach ( is_array( $found ) ? $found : array() as $index ) {
			$keys[] = (string) ( $index->Key_name ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MySQL's column name.
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * A product's pages in a language, in the order they are listed.
	 *
	 * @param int    $product_id The product.
	 * @param string $lang       The language.
	 * @return list<PageRow>
	 */
	public static function pages_of( int $product_id, string $lang = self::SITE_LANG ): array {
		return array_values( array_filter( self::rows_of( $product_id ), static fn ( PageRow $row ): bool => $row->is_page() && $row->lang === $lang ) );
	}

	/**
	 * A product's page of a key.
	 *
	 * @param int    $product_id The product.
	 * @param string $page_key   The page's key.
	 * @param string $lang       The language.
	 */
	public static function page( int $product_id, string $page_key, string $lang = self::SITE_LANG ): ?PageRow {
		foreach ( self::pages_of( $product_id, $lang ) as $row ) {
			if ( $row->page_key === $page_key ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * The page a shopper lands on when none is named: the first page pinned
	 * that is sold (`PagePins`), else the first page sold, in the order
	 * pages are listed, else the first not checked yet. Null when no page
	 * of the product shows.
	 *
	 * @param int    $product_id The product.
	 * @param string $lang       The language.
	 */
	public static function default_page( int $product_id, string $lang = self::SITE_LANG ): ?PageRow {
		$pages  = self::pages_of( $product_id, $lang );
		$pinned = PagePins::first_sold( $product_id, $pages );
		if ( null !== $pinned ) {
			return $pinned;
		}
		$unchecked = null;
		foreach ( $pages as $row ) {
			if ( PageRow::SOLD === $row->state ) {
				return $row;
			}
			$unchecked ??= PageRow::UNCHECKED === $row->state ? $row : null;
		}
		return $unchecked;
	}

	/**
	 * Every row of a product, pages and old addresses, in every language.
	 *
	 * @param int $product_id The product.
	 * @return list<PageRow>
	 */
	public static function rows_of( int $product_id ): array {
		$cached = wp_cache_get( (string) $product_id, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return array_values( array_filter( $cached, static fn ( mixed $row ): bool => $row instanceof PageRow ) );
		}
		$rows = array();
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table's name is the plugin's own.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id = %d ORDER BY position, id", $product_id ) );
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$rows[] = PageRow::from_db( $row );
		}
		wp_cache_set( (string) $product_id, $rows, self::CACHE_GROUP );
		return $rows;
	}

	/**
	 * Reads the rows of many products at once into the object cache, so a
	 * listing's permalinks (`PageUrls`) make no query per product.
	 *
	 * @param int[] $product_ids The products.
	 */
	public static function prime( array $product_ids ): void {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( array() === $ids ) {
			return;
		}
		$cached = wp_cache_get_multiple( array_map( 'strval', $ids ), self::CACHE_GROUP );
		$ids    = array_values( array_filter( $ids, static fn ( int $id ): bool => ! is_array( $cached[ (string) $id ] ?? null ) ) );
		if ( array() === $ids ) {
			return;
		}
		$rows = array_fill_keys( $ids, array() );
		global $wpdb;
		$table = self::table();
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; a placeholder per id; kept in the object cache below.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id IN ({$in}) ORDER BY position, id", ...$ids ) );
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$page                        = PageRow::from_db( $row );
			$rows[ $page->product_id ][] = $page;
		}
		foreach ( $rows as $product_id => $of_product ) {
			wp_cache_set( (string) $product_id, $of_product, self::CACHE_GROUP );
		}
	}

	/**
	 * The pages of a key across every product, such as a theme's.
	 *
	 * @param string $page_key A page key.
	 * @return list<PageRow>
	 */
	public static function pages_keyed( string $page_key ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; read when a theme changes.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE page_key = %s AND kind = %s ORDER BY product_id, id", $page_key, PageRow::PAGE ) );
		return array_map( static fn ( object $row ): PageRow => PageRow::from_db( $row ), is_array( $found ) ? array_values( $found ) : array() );
	}

	/**
	 * The row of an address: a page, or an old address of one.
	 *
	 * @param string $slug The address's last part.
	 * @param string $lang The language.
	 */
	public static function by_slug( string $slug, string $lang = self::SITE_LANG ): ?PageRow {
		if ( '' === $slug ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; a unique index answers it.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE lang = %s AND slug = %s", $lang, $slug ) );
		return is_object( $row ) ? PageRow::from_db( $row ) : null;
	}

	/**
	 * The pages of a key, of every product, in a language, by product.
	 *
	 * @param string $page_key The pages' key.
	 * @param int    $limit    The most read.
	 * @param int    $offset   How many to pass over first.
	 * @param string $lang     The language.
	 * @return list<PageRow>
	 */
	public static function with_key( string $page_key, int $limit, int $offset = 0, string $lang = self::SITE_LANG ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; read for an ability, paged.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND lang = %s AND page_key = %s ORDER BY product_id LIMIT %d OFFSET %d", PageRow::PAGE, $lang, $page_key, $limit, $offset ) );
		$rows  = array();
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$rows[] = PageRow::from_db( $row );
		}
		return $rows;
	}

	/**
	 * The pages search engines may list, of published products, in every
	 * language, in the order they were made.
	 *
	 * @param int $limit  The most read.
	 * @param int $offset How many to pass over first.
	 * @return list<PageRow>
	 */
	public static function indexable( int $limit, int $offset = 0 ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; paged for a sitemap, which WordPress or the SEO plugin caches.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT page.* FROM {$table} page INNER JOIN {$wpdb->posts} product ON product.ID = page.product_id WHERE page.kind = %s AND page.state = %s AND page.indexable = 1 AND product.post_type = 'product' AND product.post_status = 'publish' AND product.post_password = '' ORDER BY page.id LIMIT %d OFFSET %d", PageRow::PAGE, PageRow::SOLD, max( 0, $limit ), max( 0, $offset ) ) );
		$rows  = array();
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$rows[] = PageRow::from_db( $row );
		}
		return $rows;
	}

	/**
	 * How many pages search engines may list (`indexable()`), by the same query.
	 */
	public static function indexable_count(): int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} page INNER JOIN {$wpdb->posts} product ON product.ID = page.product_id WHERE page.kind = %s AND page.state = %s AND page.indexable = 1 AND product.post_type = 'product' AND product.post_status = 'publish' AND product.post_password = ''", PageRow::PAGE, PageRow::SOLD ) );
	}

	/**
	 * The pages sold in a language, of published products, by product in
	 * the order each lists them, for the shopping feed.
	 *
	 * @param string $lang   The language.
	 * @param int    $limit  The most read.
	 * @param int    $offset How many to pass over first.
	 * @return list<PageRow>|null Null when the database refused the read.
	 */
	public static function sold_in( string $lang, int $limit, int $offset = 0 ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; paged by the feed's job.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT page.* FROM {$table} page INNER JOIN {$wpdb->posts} product ON product.ID = page.product_id WHERE page.kind = %s AND page.state = %s AND page.lang = %s AND product.post_type = 'product' AND product.post_status = 'publish' AND product.post_password = '' ORDER BY page.product_id, page.position, page.id LIMIT %d OFFSET %d", PageRow::PAGE, PageRow::SOLD, $lang, max( 0, $limit ), max( 0, $offset ) ) );
		if ( ! is_array( $found ) || '' !== $wpdb->last_error ) {
			return null;
		}
		$rows = array();
		foreach ( $found as $row ) {
			$rows[] = PageRow::from_db( $row );
		}
		return $rows;
	}

	/**
	 * The products that have a page: each a product of the shop's
	 * language whose own address sends the shopper on to a page.
	 *
	 * @return list<int>
	 */
	public static function products_with_pages(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- prepared below; read for a sitemap, which WordPress or the SEO plugin caches.
		$found = $wpdb->get_col( self::products_with_pages_sql() );
		return array_values( array_map( 'intval', is_array( $found ) ? $found : array() ) );
	}

	/**
	 * The query of `products_with_pages()`, prepared, to be read as a subquery.
	 */
	public static function products_with_pages_sql(): string {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table's name is the plugin's own.
		return (string) $wpdb->prepare( "SELECT DISTINCT product_id FROM {$table} WHERE kind = %s AND state <> %s", PageRow::PAGE, PageRow::GONE );
	}

	/**
	 * A row by its id.
	 *
	 * @param int $id The row's id.
	 */
	public static function by_id( int $id ): ?PageRow {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; read by its key.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return is_object( $row ) ? PageRow::from_db( $row ) : null;
	}

	/**
	 * Whether a slug is the address of a page, or was one, in a language.
	 *
	 * @param string $slug The address's last part.
	 * @param string $lang The language.
	 */
	public static function slug_taken( string $slug, string $lang = self::SITE_LANG ): bool {
		return null !== self::by_slug( $slug, $lang );
	}

	/**
	 * Whether a slug is a page's address, or was one, in any language: a
	 * product's slug is every language's.
	 *
	 * @param string $slug The address's last part.
	 */
	public static function slug_used( string $slug ): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; an index answers it.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug ) );
	}

	/**
	 * Adds a page.
	 *
	 * @param int    $product_id The product.
	 * @param string $lang       The language.
	 * @param string $page_key   The page's key.
	 * @param string $slug       Its address's last part, free in the language.
	 * @return int The row's id; 0 when the slug or the key was taken meanwhile.
	 * @throws PageWriteFailed When the database refused it for another reason.
	 */
	public static function add_page( int $product_id, string $lang, string $page_key, string $slug ): int {
		return self::holding_slugs(
			static fn (): int => self::insert(
				array(
					'product_id' => $product_id,
					'lang'       => $lang,
					'page_key'   => $page_key,
					'slug'       => $slug,
					'kind'       => PageRow::PAGE,
					'target_id'  => 0,
				),
				$product_id
			)
		) ?? 0;
	}

	/**
	 * Gives a page a new slug, keeping the one it had as an old address
	 * that sends the shopper on to it. An old address of the page's that
	 * is the new slug is taken back.
	 *
	 * @param PageRow $page The page.
	 * @param string  $slug Its new address's last part, free in its language or an old address of its own.
	 * @return bool Whether it changed.
	 */
	public static function move( PageRow $page, string $slug ): bool {
		return self::holding_slugs( static fn (): bool => self::move_holding( $page, $slug ) ) ?? false;
	}

	/**
	 * `move()`, holding the slug lock.
	 *
	 * @param PageRow $page The page.
	 * @param string  $slug Its new address's last part.
	 */
	private static function move_holding( PageRow $page, string $slug ): bool {
		global $wpdb;
		$table = self::table();
		$own   = self::by_slug( $slug, $page->lang );
		if ( null !== $own ) {
			if ( PageRow::OLD !== $own->kind || $own->target_id !== $page->id ) {
				return false;
			}
			$wpdb->delete( $table, array( 'id' => $own->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		}
		$suppressed = $wpdb->suppress_errors();
		// The unique slug refuses one taken meanwhile.
		$moved = 1 === $wpdb->update( $table, array( 'slug' => $slug ), array( 'id' => $page->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		$wpdb->suppress_errors( $suppressed );
		try {
			$kept = $moved && 0 < self::insert(
				array(
					'product_id' => $page->product_id,
					'lang'       => $page->lang,
					'page_key'   => null,
					'slug'       => $page->slug,
					'kind'       => PageRow::OLD,
					'target_id'  => $page->id,
				),
				$page->product_id
			);
		} catch ( PageWriteFailed ) {
			// Put back below, as when it was taken: the rename is refused either way.
			$kept = false;
		}
		if ( $moved && ! $kept ) {
			// The old address was taken in between: the page keeps it rather than lose it.
			$wpdb->update( $table, array( 'slug' => $page->slug ), array( 'id' => $page->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		}
		if ( ! $kept && null !== $own ) {
			// The old address taken back stays the page's old address.
			self::insert_quietly(
				array(
					'id'         => $own->id,
					'product_id' => $own->product_id,
					'lang'       => $own->lang,
					'page_key'   => null,
					'slug'       => $own->slug,
					'kind'       => PageRow::OLD,
					'target_id'  => $own->target_id,
				),
				$own->product_id
			);
		}
		self::forget( $page->product_id );
		return $kept;
	}

	/**
	 * Gives a row another slug and nothing else: no old address is kept.
	 *
	 * @param PageRow $row  The row.
	 * @param string  $slug Its new address's last part.
	 * @return bool Whether it changed; false when the slug was taken, or the lock not had in time.
	 */
	public static function reslug( PageRow $row, string $slug ): bool {
		return self::holding_slugs(
			static function () use ( $row, $slug ): bool {
				global $wpdb;
				$suppressed = $wpdb->suppress_errors();
				// The unique slug refuses one taken meanwhile.
				$moved = false !== $wpdb->update( self::table(), array( 'slug' => $slug ), array( 'id' => $row->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
				$wpdb->suppress_errors( $suppressed );
				self::forget( $row->product_id );
				return $moved;
			}
		) ?? false;
	}

	/**
	 * Deletes a row.
	 *
	 * @param PageRow $row The row.
	 */
	public static function delete( PageRow $row ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		self::forget( $row->product_id );
	}

	/**
	 * Runs a write of slugs holding the slug lock, so no other takes a
	 * slug between its steps.
	 *
	 * @template T
	 * @param callable(): T $write The write.
	 * @return T|null What it answered; null when the lock was not had in time.
	 */
	private static function holding_slugs( callable $write ): mixed {
		global $wpdb;
		$lock = $wpdb->prefix . self::SLUG_LOCK;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not a read.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, self::SLUG_LOCK_WAIT_SECONDS ) ) ) {
			return null;
		}
		try {
			return $write();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not a read.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Writes what the projection worked out for a page.
	 *
	 * @param PageRow                                                                                                           $page   The page.
	 * @param array{state: string, reason: string|null, position: int, indexable: bool, text_post_id: int, source_hash: string} $worked What it is now.
	 * @return bool Whether it was written; `last_error()` says why not.
	 */
	public static function project( PageRow $page, array $worked ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		$written = false !== $wpdb->update(
			self::table(),
			array(
				'state'        => $worked['state'],
				'reason'       => (string) $worked['reason'],
				'position'     => $worked['position'],
				'indexable'    => $worked['indexable'] ? 1 : 0,
				'text_post_id' => $worked['text_post_id'],
				'source_hash'  => $worked['source_hash'],
			),
			array( 'id' => $page->id ),
			array( '%s', '%s', '%d', '%d', '%d', '%s' ),
			array( '%d' )
		);
		$wpdb->suppress_errors( $suppressed );
		self::forget( $page->product_id );
		return $written;
	}

	/**
	 * Writes where a page is listed as a card (`PageCards`).
	 *
	 * @param PageRow                                                                   $page   The page.
	 * @param array{popularity: int, card_rank: int, in_cap: bool, in_collection: bool} $listed How it is listed now.
	 * @return bool Whether it was written; `last_error()` says why not.
	 */
	public static function rank( PageRow $page, array $listed ): bool {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		$written = false !== $wpdb->update(
			self::table(),
			array(
				'popularity'    => $listed['popularity'],
				'card_rank'     => $listed['card_rank'],
				'in_cap'        => $listed['in_cap'] ? 1 : 0,
				'in_collection' => $listed['in_collection'] ? 1 : 0,
			),
			array( 'id' => $page->id ),
			array( '%d', '%d', '%d', '%d' ),
			array( '%d' )
		);
		$wpdb->suppress_errors( $suppressed );
		self::forget( $page->product_id );
		return $written;
	}

	/**
	 * The database's error of the last write that failed.
	 */
	public static function last_error(): string {
		global $wpdb;
		return (string) $wpdb->last_error;
	}

	/**
	 * Marks every page of a product gone, as when it is deleted.
	 *
	 * @param int $product_id The product.
	 */
	public static function gone( int $product_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		$wpdb->update(
			self::table(),
			array( 'state' => PageRow::GONE ),
			array(
				'product_id' => $product_id,
				'kind'       => PageRow::PAGE,
			),
			array( '%s' ),
			array( '%d', '%s' )
		);
		self::forget( $product_id );
	}

	/**
	 * Every slug of the table a published or private product also has, as
	 * its own slug or one it had before: `{slug, lang, product_id, post_id}`
	 * of each, at most as many as given.
	 *
	 * @param int $limit The most reported.
	 * @return list<array{slug: string, lang: string, product_id: int, post_id: int}>
	 */
	public static function shadowed( int $limit ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; once a night.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT page.slug, page.lang, page.product_id, post.ID AS post_id FROM {$table} page INNER JOIN {$wpdb->posts} post ON post.post_name = page.slug AND post.post_type = 'product' AND post.post_status NOT IN ('trash', 'auto-draft')
				UNION
				SELECT page.slug, page.lang, page.product_id, old.post_id FROM {$table} page INNER JOIN {$wpdb->postmeta} old ON old.meta_key = '_wp_old_slug' AND old.meta_value = page.slug INNER JOIN {$wpdb->posts} post ON post.ID = old.post_id AND post.post_type = 'product'
				LIMIT %d",
				$limit
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		$shadowed = array();
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$shadowed[] = array(
				'slug'       => (string) $row->slug,
				'lang'       => (string) $row->lang,
				'product_id' => (int) $row->product_id,
				'post_id'    => (int) $row->post_id,
			);
		}
		return $shadowed;
	}

	/**
	 * The products in the trash a row of which still holds its slug.
	 *
	 * @return list<int>
	 */
	public static function trashed_holding(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; read by a migration.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT page.product_id FROM {$table} page INNER JOIN {$wpdb->posts} product ON product.ID = page.product_id AND product.post_status = 'trash' WHERE page.slug NOT LIKE %s ORDER BY page.product_id", $wpdb->esc_like( self::TRASHED_PREFIX ) . '%' ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_values( array_map( 'intval', is_array( $found ) ? $found : array() ) );
	}

	/**
	 * Every slug of the table still held for a product that is not there
	 * to use it: `{slug, lang, product_id, post_id}` of each row of a
	 * product in the trash that kept its slug, with `post_id` 0, and of
	 * each row of a product deleted whose slug another product was given
	 * a suffix after (`-2`), with `post_id` that product. At most as many
	 * as given.
	 *
	 * @param int $limit The most reported.
	 * @return list<array{slug: string, lang: string, product_id: int, post_id: int}>
	 */
	public static function held_for_removed( int $limit ): array {
		global $wpdb;
		$table   = self::table();
		$trashed = $wpdb->esc_like( self::TRASHED_PREFIX ) . '%';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- the table's name is the plugin's own; once a night.
		$in_trash = $wpdb->get_results( $wpdb->prepare( "SELECT page.slug, page.lang, page.product_id, 0 AS post_id FROM {$table} page INNER JOIN {$wpdb->posts} product ON product.ID = page.product_id AND product.post_status = 'trash' WHERE page.slug NOT LIKE %s ORDER BY page.id LIMIT %d", $trashed, $limit ) );
		$deleted  = $wpdb->get_results( $wpdb->prepare( "SELECT page.slug, page.lang, page.product_id, post.ID AS post_id, post.post_name FROM {$table} page LEFT JOIN {$wpdb->posts} product ON product.ID = page.product_id INNER JOIN {$wpdb->posts} post ON post.post_type = 'product' AND post.post_status NOT IN ('trash', 'auto-draft') AND post.post_name LIKE CONCAT(page.slug, %s) WHERE product.ID IS NULL ORDER BY page.id LIMIT %d", '-%', $limit ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		$held = array();
		foreach ( array_merge( is_array( $in_trash ) ? $in_trash : array(), is_array( $deleted ) ? $deleted : array() ) as $row ) {
			$slug = (string) ( $row->slug ?? '' );
			// Only a numeric suffix, as WordPress gives one, is the slug held; `LIKE` reads `_` and `%` as wildcards too.
			if ( isset( $row->post_name ) && 1 !== preg_match( '/^' . preg_quote( $slug, '/' ) . '-\d+$/', (string) $row->post_name ) ) {
				continue;
			}
			$held[] = array(
				'slug'       => $slug,
				'lang'       => (string) $row->lang,
				'product_id' => (int) $row->product_id,
				'post_id'    => (int) $row->post_id,
			);
		}
		return array_slice( $held, 0, max( 0, $limit ) );
	}

	/**
	 * Forgets a product's rows kept in the object cache.
	 *
	 * @param int $product_id The product.
	 */
	public static function forget( int $product_id ): void {
		wp_cache_delete( (string) $product_id, self::CACHE_GROUP );
	}

	/**
	 * @param array<string, int|string|null> $row        The row.
	 * @param int                            $product_id Its product, whose rows are forgotten.
	 * @return int The row's id; 0 when a unique key was taken.
	 * @throws PageWriteFailed When the database refused it for another reason.
	 */
	private static function insert( array $row, int $product_id ): int {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors();
		// A unique key taken meanwhile fails the insert rather than doubling a page.
		$done = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the product's rows are forgotten below.
		$wpdb->suppress_errors( $suppressed );
		self::forget( $product_id );
		if ( false !== $done ) {
			return (int) $wpdb->insert_id;
		}
		$error = (string) $wpdb->last_error;
		if ( str_starts_with( $error, self::DUPLICATE_ENTRY ) ) {
			return 0;
		}
		throw new PageWriteFailed( sprintf( 'The row %1$s of product %2$d was not written: %3$s', (string) ( $row['page_key'] ?? $row['slug'] ?? '' ), $product_id, $error ) );
	}

	/**
	 * `insert()`, where nothing more can be done when it is refused: the
	 * write it is part of is refused already.
	 *
	 * @param array<string, int|string|null> $row        The row.
	 * @param int                            $product_id Its product, whose rows are forgotten.
	 */
	private static function insert_quietly( array $row, int $product_id ): void {
		try {
			self::insert( $row, $product_id );
		} catch ( PageWriteFailed ) {
			return;
		}
	}
}
