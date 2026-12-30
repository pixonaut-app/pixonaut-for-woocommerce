<?php
/**
 * What a run of the conversion's rewrites writes, and what it leaves.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

/**
 * Counted by id: an id is one field of one place. An entry naming the same
 * field as another before it (a post's variant, named by each of its
 * places) is counted once.
 *
 * @phpstan-type Write array{post: int, product: int, meta_id: int, old: string, new: string}
 */
final class RewritePlan {

	/**
	 * The ids to write.
	 *
	 * @var int
	 */
	public int $ids = 0;

	/**
	 * The ids that hold what the run writes already.
	 *
	 * @var int
	 */
	public int $already = 0;

	/**
	 * The ids that hold neither what the run replaces nor what it writes,
	 * or are of a post on another blank now: left as they are.
	 *
	 * @var int
	 */
	public int $other = 0;

	/**
	 * Each entry naming an id the blank no longer has, left as it is: the
	 * product, variation, place, field, id and why, by ids alone.
	 *
	 * @var list<string>
	 */
	public array $nothing = array();

	/**
	 * Each meta value holding ids to write that is not stored as the plugin
	 * writes it, so that writing it would change more than its ids: left as
	 * it is, by post, place and ids.
	 *
	 * @var list<string>
	 */
	public array $unwritable = array();

	/**
	 * The meta values to write, each over the value it was planned from.
	 *
	 * @var list<Write>
	 */
	public array $writes = array();

	/**
	 * The products the run changes, by id.
	 *
	 * @var array<int, true>
	 */
	public array $products = array();

	/**
	 * The products holding what the run writes already, by id.
	 *
	 * @var array<int, true>
	 */
	public array $holding = array();

	/**
	 * @param int $entries The report's shop entries.
	 */
	public function __construct( public readonly int $entries ) {
	}

	/**
	 * The plan's counts, one line each, by ids alone.
	 *
	 * @param bool $back    Whether the run puts `from` back.
	 * @param bool $written Whether it was written.
	 * @return list<string>
	 */
	public function lines( bool $back, bool $written ): array {
		$verb  = $back ? ( $written ? 'Put back' : 'To put back' ) : ( $written ? 'Written' : 'To write' );
		$lines = array(
			sprintf( 'Entries in the report: %d.', $this->entries ),
			sprintf( '%s: ids %d, in meta values %d, of products %d.', $verb, $this->ids, count( $this->writes ), count( $this->products ) ),
			sprintf( 'Ids holding them already: %d.', $this->already ),
			sprintf( 'Ids holding another id, left as they are: %d.', $this->other ),
			sprintf( 'Ids without a rewrite (to: null), left as they are: %d.', count( $this->nothing ) ),
		);
		foreach ( $this->nothing as $line ) {
			$lines[] = '  ' . $line;
		}
		if ( array() !== $this->unwritable ) {
			$lines[] = sprintf( 'Meta values not stored as the plugin writes them, left as they are: %d.', count( $this->unwritable ) );
			foreach ( $this->unwritable as $line ) {
				$lines[] = '  ' . $line;
			}
		}
		return $lines;
	}
}
