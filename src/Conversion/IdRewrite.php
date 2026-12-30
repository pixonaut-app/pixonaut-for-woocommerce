<?php
/**
 * Writes the blank conversion's rewrites into the shop's product meta, and
 * puts back what they replaced.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the reasons here are plain text WP-CLI prints on a terminal, never HTML.

use JsonException;
use Pixonaut\WooCommerce\Catalogue\BlankPictureGenerations;
use Pixonaut\WooCommerce\Catalogue\ProductMeta;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\Transaction;
use WC_Product;

/**
 * Pixonaut's blank conversion reports, per workspace, each place of the
 * shop's list (`ShopIdList`) that names an id that moved (`shop`: its
 * `blankId`, `on`, `field`, `from`, `to` and `why`). A run forward writes
 * `to` in place of `from` wherever the place still holds `from`; a run back
 * writes `from` wherever it still holds `to`, so that forward then back
 * leaves every meta value as it was, byte for byte. An entry with `to: null`
 * names an id the blank no longer has: it is left as it is, and listed, and
 * the plugin falls back as it does for a removed view or photo.
 *
 * Nothing is written until every entry is known to be this shop's: the
 * report is of the connection's workspace, each entry names this shop, a
 * product and variation it has, and a place the plugin keeps an id in.
 * Then every write lands in one transaction, each only over the value it
 * was planned from. No order, cart or customer is read or written, and
 * nothing is asked of Pixonaut. The pictures are drawn again in a step of
 * its own (`redraw()`), so that a trial on a copy of the shop can leave it
 * out.
 *
 * @phpstan-type Finding array{blankId: string, on: string, field: string, from: string, to: string|null, why: string|null}
 * @phpstan-type Target array{post: int, product: int, variation: int|null, place: Place, aim: array{key: string, paths: list<list<string|int>>}|null, finding: Finding}
 * @phpstan-type Write array{post: int, product: int, meta_id: int, old: string, new: string}
 */
final class IdRewrite {

	/**
	 * The fields an entry of the report rewrites.
	 */
	private const FIELDS = array( Place::VIEW_ID, Place::PHOTO_ID, Place::VARIANT_REF, Place::VIEWS );

	/**
	 * How the report joins the ids of a list (`views`).
	 */
	private const LIST_SEPARATOR = ',';

	/**
	 * The field of an entry the conversion could not check, as for a blank
	 * the workspace no longer holds or the run did not convert: it names
	 * the blank, with nothing to write.
	 */
	private const UNCHECKED = 'blankId';

	/**
	 * What follows the shop's name in an entry's `on`: the product, the
	 * variation where it is one, and the place.
	 */
	private const ON_PATTERN = '/^product ([1-9][0-9]*)(?: variation ([1-9][0-9]*))? (\S+)$/';

	/**
	 * Whether rewrites are being written now: the post caches they clear
	 * queue no picture (`PictureQueue`), as drawing again is a step of its own.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * @param StoredIds $stored    The shop's rows.
	 * @param string    $workspace The connection's workspace.
	 * @param string    $store     The shop, as the workspace's store connection names it.
	 */
	public function __construct(
		private readonly StoredIds $stored,
		private readonly string $workspace,
		private readonly string $store,
	) {
	}

	/**
	 * Whether rewrites are being written now.
	 */
	public static function writing(): bool {
		return self::$writing;
	}

	/**
	 * The shop entries of a workspace's report.
	 *
	 * @param string $text The report, as the conversion writes it (`<workspace>.json`).
	 * @return array{workspaceId: string, shop: list<Finding>, converted: list<string>}
	 *
	 * @throws RewriteRefused When it is not one, or of a dry run.
	 */
	public static function report( string $text ): array {
		try {
			$data = json_decode( $text, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			throw new RewriteRefused( 'The report is not JSON.' );
		}
		if ( ! is_array( $data ) || ! is_string( $data['workspaceId'] ?? null ) || ! is_array( $data['shop'] ?? null ) || ! array_is_list( $data['shop'] ) ) {
			throw new RewriteRefused( 'The report is not a workspace\'s report of the blank conversion: it has no workspaceId or shop list.' );
		}
		if ( true === ( $data['dryRun'] ?? null ) ) {
			throw new RewriteRefused( 'The report is of a dry run: Pixonaut kept none of its ids.' );
		}
		$shop = array();
		foreach ( $data['shop'] as $index => $entry ) {
			$finding = self::finding( $entry );
			if ( null === $finding ) {
				throw new RewriteRefused( sprintf( 'Entry %d of the report does not read.', $index + 1 ) );
			}
			$shop[] = $finding;
		}
		$converted = array();
		foreach ( is_array( $data['converted'] ?? null ) ? $data['converted'] : array() as $blank ) {
			if ( is_array( $blank ) && is_string( $blank['blankId'] ?? null ) ) {
				$converted[] = $blank['blankId'];
			}
		}
		return array(
			'workspaceId' => $data['workspaceId'],
			'shop'        => $shop,
			'converted'   => $converted,
		);
	}

	/**
	 * What a run would write, writing nothing.
	 *
	 * @param array{workspaceId: string, shop: list<Finding>, converted: list<string>} $report As `report()` reads it.
	 * @param bool                                                                     $back   Whether to put `from` back in place of `to`.
	 *
	 * @throws RewriteRefused When the report is not this shop's, or cannot be written as it asks.
	 */
	public function plan( array $report, bool $back ): RewritePlan {
		if ( $report['workspaceId'] !== $this->workspace ) {
			throw new RewriteRefused( sprintf( 'The report is of workspace %s; this shop is connected to workspace %s.', $report['workspaceId'], $this->workspace ) );
		}
		$targets = $this->targets( $report['shop'] );
		$plan    = new RewritePlan( count( $report['shop'] ) );
		$docs    = array();
		$seen    = array();
		foreach ( $targets as $target ) {
			$finding = $target['finding'];
			if ( null === $finding['to'] ) {
				$once = implode( "\0", array( $target['post'], $target['place']->where, $finding['field'], $finding['from'] ) );
				if ( isset( $seen[ $once ] ) ) {
					continue;
				}
				$seen[ $once ]   = true;
				$plan->nothing[] = sprintf( 'product %d%s %s %s %s: %s', $target['product'], null === $target['variation'] ? '' : ' variation ' . $target['variation'], $target['place']->where, $finding['field'], $finding['from'], $finding['why'] ?? '' );
				continue;
			}
			$old = $back ? $finding['to'] : $finding['from'];
			$new = $back ? $finding['from'] : $finding['to'];
			$aim = $target['aim'];
			if ( null === $aim ) {
				continue;
			}
			$row = $this->stored->row( $target['post'], $aim['key'] );
			// A field named by several entries, as a post's variant is by each of its places, is counted once.
			$once = implode( "\0", array( $target['post'], $aim['key'], (string) wp_json_encode( $aim['paths'][0] ), $old, $new ) );
			if ( isset( $seen[ $once ] ) ) {
				continue;
			}
			$seen[ $once ] = true;
			if ( null === $row || $this->stored->blank_of( $target['post'] ) !== $finding['blankId'] ) {
				++$plan->other;
				continue;
			}
			$docs[ $row['meta_id'] ] ??= array(
				'post'    => $target['post'],
				'product' => $target['product'],
				'where'   => $target['place']->where,
				'old'     => $row['value'],
				'doc'     => StoredJson::read( $row['value'] ),
				'ids'     => 0,
			);
			$doc                       = $docs[ $row['meta_id'] ]['doc'];
			if ( null === $doc ) {
				++$plan->other;
				continue;
			}
			$list = Place::VIEWS === $finding['field'];
			$held = self::held( $doc->get( $aim['paths'][0] ), $list );
			if ( $held === $new ) {
				++$plan->already;
				$plan->holding[ $target['product'] ] = true;
				continue;
			}
			if ( $held !== $old ) {
				++$plan->other;
				continue;
			}
			foreach ( $aim['paths'] as $at => $path ) {
				if ( 0 === $at || $doc->get( $path ) === $old ) {
					$doc->set( $path, $list ? explode( self::LIST_SEPARATOR, $new ) : $new );
				}
			}
			++$docs[ $row['meta_id'] ]['ids'];
		}
		foreach ( $docs as $meta_id => $planned ) {
			if ( 0 === $planned['ids'] || null === $planned['doc'] ) {
				continue;
			}
			if ( ! $planned['doc']->writable() ) {
				// Writing it would change more than its ids: left as it is, and named.
				$plan->unwritable[] = sprintf( 'post %d %s: %d ids', $planned['post'], $planned['where'], $planned['ids'] );
				continue;
			}
			$plan->ids                            += $planned['ids'];
			$plan->products[ $planned['product'] ] = true;
			$plan->writes[]                        = array(
				'post'    => $planned['post'],
				'product' => $planned['product'],
				'meta_id' => $meta_id,
				'old'     => $planned['old'],
				'new'     => $planned['doc']->text(),
			);
		}
		return $plan;
	}

	/**
	 * What a place holds, as the report names it: an id, or a list of ids
	 * joined as the report joins them; null for anything else.
	 *
	 * @param mixed $value   The value at the place.
	 * @param bool  $is_list Whether the report names a list.
	 */
	private static function held( mixed $value, bool $is_list ): ?string {
		if ( ! $is_list ) {
			return is_string( $value ) ? $value : null;
		}
		if ( ! is_array( $value ) || ! array_is_list( $value ) || array() !== array_filter( $value, static fn ( mixed $id ): bool => ! is_string( $id ) ) ) {
			return null;
		}
		return implode( self::LIST_SEPARATOR, $value );
	}

	/**
	 * Writes a plan, all of it or, when a value changed since it was read,
	 * none of it. No picture is queued: `redraw()` draws them.
	 *
	 * @param RewritePlan $plan As `plan()` made it.
	 *
	 * @throws RewriteRefused When a value changed since it was planned; nothing is written then.
	 */
	public static function write( RewritePlan $plan ): void {
		if ( array() === $plan->writes ) {
			return;
		}
		self::$writing = true;
		try {
			Transaction::run(
				static function () use ( $plan ): void {
					global $wpdb;
					foreach ( $plan->writes as $write ) {
						// One conditional UPDATE per value, over the value it was planned from; the caches are cleared below.
						// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						$updated = $wpdb->update(
							$wpdb->postmeta,
							array( 'meta_value' => $write['new'] ),
							array(
								'meta_id'    => $write['meta_id'],
								'meta_value' => $write['old'],
							)
						);
						// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						if ( false === $updated ) {
							throw new RewriteRefused( sprintf( 'The database refused the write of post %d: nothing was written. %s', $write['post'], $wpdb->last_error ) );
						}
						if ( 1 !== $updated ) {
							throw new RewriteRefused( sprintf( 'Post %d changed while its ids were written: nothing was written. Run it again.', $write['post'] ) );
						}
					}
				}
			);
			foreach ( array_unique( array_column( $plan->writes, 'post' ) ) as $post_id ) {
				ProductMeta::written_directly( $post_id );
			}
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * Draws again the pictures of the products a run wrote: each holding
	 * the ids the run writes (`to`, or `from` back), by moving its picture
	 * generation (`ProductPictures::regenerate()`). Their drawings are
	 * queued; Pixonaut draws them once the queue runs.
	 *
	 * @param RewritePlan $plan  A plan of the same direction, made after the run.
	 * @param bool        $write False to count them alone.
	 * @return int How many products are, or would be, drawn again.
	 */
	public static function redraw( RewritePlan $plan, bool $write ): int {
		$drawn = 0;
		foreach ( array_keys( $plan->holding ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			if ( $write ) {
				ProductPictures::regenerate( $product );
			}
			++$drawn;
		}
		return $drawn;
	}

	/**
	 * Draws again the pictures of every product on the blanks a report
	 * names, those the conversion converted and those its rewrites are
	 * on, whose photos and print areas the conversion changed, by moving
	 * each blank's picture number (`ProductPictures::redraw_blank()`): the
	 * conversion's `blank.updated` events, made before this, then find the
	 * blank moved since and draw nothing again.
	 *
	 * @param array{workspaceId: string, shop: list<Finding>, converted: list<string>} $report As `report()` reads it.
	 * @param bool                                                                     $write  False to count them alone.
	 * @return int How many blanks are, or would be, drawn again.
	 *
	 * @throws RewriteRefused When the check of a blank's products could not be queued.
	 */
	public static function redraw_blanks( array $report, bool $write ): int {
		$blanks = array_values( array_unique( array_merge( $report['converted'], array_column( $report['shop'], 'blankId' ) ) ) );
		if ( $write ) {
			foreach ( $blanks as $blank_id ) {
				if ( ! ProductPictures::redraw_blank( $blank_id, time() * BlankPictureGenerations::MS_PER_SECOND ) ) {
					throw new RewriteRefused( sprintf( 'The check of the products on blank %s could not be queued; run the redraw again.', $blank_id ) );
				}
			}
		}
		return count( $blanks );
	}

	/**
	 * The post, product and place each entry names.
	 *
	 * @param array $shop The report's entries.
	 * @phpstan-param list<Finding> $shop
	 * @return list<Target>
	 *
	 * @throws RewriteRefused When one names another shop, a post this one does not have, or a place the plugin keeps no id in.
	 */
	private function targets( array $shop ): array {
		$prefix  = $this->store . ' ';
		$targets = array();
		foreach ( $shop as $index => $finding ) {
			$number = $index + 1;
			if ( ! str_starts_with( $finding['on'], $prefix ) || 1 !== preg_match( self::ON_PATTERN, substr( $finding['on'], strlen( $prefix ) ), $match ) ) {
				throw new RewriteRefused( sprintf( 'Entry %d names another shop than this one, %s.', $number, $this->store ) );
			}
			$place = Place::parse( $match[3] );
			if ( null === $place ) {
				throw new RewriteRefused( sprintf( 'Entry %d names %s, where the plugin keeps no blank id.', $number, $match[3] ) );
			}
			$aim = $place->target( $finding['field'] );
			if ( null === $aim && null !== $finding['to'] ) {
				throw new RewriteRefused( sprintf( 'Entry %d names %s of %s, which holds none.', $number, $finding['field'], $place->where ) );
			}
			$variation = '' !== $match[2] ? (int) $match[2] : null;
			$targets[] = array(
				'post'      => $variation ?? (int) $match[1],
				'product'   => (int) $match[1],
				'variation' => $variation,
				'place'     => $place,
				'aim'       => $aim,
				'finding'   => $finding,
			);
		}
		$this->check_posts( $targets );
		return $targets;
	}

	/**
	 * Refuses a report naming a product or variation the shop does not
	 * have, naming each.
	 *
	 * @param array $targets What the entries name.
	 * @phpstan-param list<Target> $targets
	 *
	 * @throws RewriteRefused When the shop does not have one.
	 */
	private function check_posts( array $targets ): void {
		$ids = array_values( array_unique( array_merge( array_column( $targets, 'product' ), array_filter( array_column( $targets, 'variation' ) ) ) ) );
		if ( array() === $ids ) {
			return;
		}
		global $wpdb;
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// One read of every post the report names, before anything is written.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- a placeholder for each id.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_parent FROM {$wpdb->posts} WHERE ID IN ( {$placeholders} )", ...$ids ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$posts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$posts[ (int) $row['ID'] ] = array(
				'type'   => (string) $row['post_type'],
				'parent' => (int) $row['post_parent'],
			);
		}
		$missing = array();
		foreach ( $targets as $target ) {
			$product   = $posts[ $target['product'] ] ?? null;
			$variation = null === $target['variation'] ? null : $posts[ $target['variation'] ] ?? null;
			$there     = StoredIds::PRODUCT_TYPE === ( $product['type'] ?? null ) && ( null === $target['variation'] || ( StoredIds::VARIATION_TYPE === ( $variation['type'] ?? null ) && $target['product'] === $variation['parent'] ) );
			if ( ! $there ) {
				$missing[] = 'product ' . $target['product'] . ( null === $target['variation'] ? '' : ' variation ' . $target['variation'] );
			}
		}
		if ( array() !== $missing ) {
			throw new RewriteRefused( sprintf( 'The report names what this shop does not have: %s.', implode( ', ', array_values( array_unique( $missing ) ) ) ) );
		}
	}

	/**
	 * An entry of the report's shop list; null when it does not read.
	 *
	 * @param mixed $entry A decoded entry.
	 * @return Finding|null
	 */
	private static function finding( mixed $entry ): ?array {
		if ( ! is_array( $entry ) ) {
			return null;
		}
		foreach ( array( 'blankId', 'on', 'field', 'from' ) as $text ) {
			if ( ! is_string( $entry[ $text ] ?? null ) || '' === $entry[ $text ] ) {
				return null;
			}
		}
		$to        = $entry['to'] ?? null;
		$why       = $entry['why'] ?? null;
		$unchecked = self::UNCHECKED === $entry['field'] && null === $to;
		if ( ! ( $unchecked || in_array( $entry['field'], self::FIELDS, true ) ) || ! ( null === $to || ( is_string( $to ) && '' !== $to ) ) || ! ( null === $why || is_string( $why ) ) ) {
			return null;
		}
		return array(
			'blankId' => $entry['blankId'],
			'on'      => $entry['on'],
			'field'   => $entry['field'],
			'from'    => $entry['from'],
			'to'      => $to,
			'why'     => $why,
		);
	}
}
