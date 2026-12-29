<?php
/**
 * `wp pixonaut blank-ids`: the shop's side of Pixonaut's blank conversion.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce\Conversion;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the reasons here are plain text WP-CLI prints on a terminal, never HTML.

use Closure;
use Pixonaut\WooCommerce\Api\CheckSlowdown;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use RuntimeException;

/**
 * Lists the ids the shop holds of Pixonaut blanks, for the conversion, and
 * applies the rewrites the conversion reports for them.
 *
 * Run once after the cutover, with the shop closed: `list` before the
 * conversion, `rewrite` after it, then `redraw`. Each reads and writes this
 * shop's database alone, and asks nothing of Pixonaut, so they can be tried
 * on a copy of the shop that reaches nothing. Each prints counts and ids,
 * never a customer's data.
 *
 * ## EXAMPLES
 *
 *     wp pixonaut blank-ids list shop-ids.json
 *     wp pixonaut blank-ids rewrite convert/ws_123.json
 *     wp pixonaut blank-ids rewrite convert/ws_123.json --write
 *     wp pixonaut blank-ids redraw convert/ws_123.json --write
 *     wp pixonaut blank-ids rewrite convert/ws_123.json --back --write
 */
final class BlankIdsCommand {

	/**
	 * @param Closure      $connection `fn(): ?StoredConnection` the shop's connection; null when it has none.
	 * @param Closure      $out        `fn(string): void` prints a line.
	 * @param Closure      $fail       `fn(string): void` prints why it stopped and ends the command with an error; it does not return.
	 * @param Closure|null $stored     `fn(): StoredIds` the shop's rows; `StoredIds::read()` when null.
	 * @param Closure|null $follow     `fn(bool $write): array{followed: int, left: int}` re-checks the products a live template version passed, before a redraw, and counts those it could not move; none when null.
	 */
	public function __construct(
		private readonly Closure $connection,
		private readonly Closure $out,
		private readonly Closure $fail,
		private readonly ?Closure $stored = null,
		private readonly ?Closure $follow = null,
	) {
	}

	/**
	 * Writes the ids the shop holds of Pixonaut blanks, as the conversion reads them (`--shop-ids`).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Where to write the list.
	 *
	 * @subcommand list
	 *
	 * @param array                      $args       The file.
	 * @phpstan-param list<string> $args
	 * @param array<string, string|bool> $assoc_args Unused.
	 */
	public function list_ids( array $args, array $assoc_args = array() ): void {
		unset( $assoc_args );
		$this->stopping(
			function () use ( $args ): void {
				[ $workspace, $store ] = $this->shop();
				$list                  = ShopIdList::of( $this->stored(), $workspace, $store );
				$refused               = ShopIdList::unreadable( $list );
				if ( null !== $refused ) {
					throw new RewriteRefused( sprintf( 'Entry %d (product %s, %s) holds a text the conversion refuses: empty, longer than %d characters, or with a control character.', $refused['index'] + 1, $refused['entry']['productId'], $refused['entry']['where'], ShopIdList::MAX_TEXT ) );
				}
				$json = wp_json_encode( $list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a file the operator names, written from the command line.
				if ( false === $json || false === file_put_contents( $args[0], $json . "\n" ) ) {
					throw new RewriteRefused( sprintf( 'The list could not be written to %s.', $args[0] ) );
				}
				$products = array_unique( array_column( $list['entries'], 'productId' ) );
				( $this->out )( sprintf( 'Entries listed: %d, of products %d, for workspace %s, shop %s.', count( $list['entries'] ), count( $products ), $workspace, $store ) );
			}
		);
	}

	/**
	 * Writes the conversion's rewrites into the shop's products: `to` in place of `from`, where it still holds `from`.
	 *
	 * Without --write it prints what it would write, and writes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <report>
	 * : The conversion's report of the shop's workspace (`<workspace>.json`).
	 *
	 * [--write]
	 * : Write it.
	 *
	 * [--back]
	 * : Put `from` back in place of `to`, where it still holds `to`.
	 *
	 * @param array                      $args       The report.
	 * @phpstan-param list<string> $args
	 * @param array<string, string|bool> $assoc_args `write`, `back`.
	 */
	public function rewrite( array $args, array $assoc_args = array() ): void {
		$write = self::flag( $assoc_args, 'write' );
		$back  = self::flag( $assoc_args, 'back' );
		$this->stopping(
			function () use ( $args, $write, $back ): void {
				$report = $this->report( $args[0] );
				$plan   = $this->rewrite_of()->plan( $report, $back );
				if ( $write ) {
					IdRewrite::write( $plan );
					MovedVariants::record( $report['shop'], $back );
				}
				$this->print( $plan->lines( $back, $write ), $write );
				if ( $write && array() !== $plan->writes ) {
					( $this->out )( 'Draw the pictures of the products changed again with: wp pixonaut blank-ids redraw <report>' . ( $back ? ' --back' : '' ) . ' --write' );
				}
			}
		);
	}

	/**
	 * Draws again the pictures of the products holding the conversion's rewrites, and of every product on the blanks the report names; with --back, those holding what they replaced.
	 *
	 * It first re-checks the products a live template version has passed, so their pictures are drawn from the versions they sell, then moves each product's picture generation and the picture number of each blank the conversion converted, which queue their drawing. The conversion's own blank.updated events and the template.published events made before it then draw nothing again. Without --write it counts them, and writes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <report>
	 * : The conversion's report of the shop's workspace (`<workspace>.json`).
	 *
	 * [--write]
	 * : Queue the drawings.
	 *
	 * [--back]
	 * : The products put back.
	 *
	 * @param array                      $args       The report.
	 * @phpstan-param list<string> $args
	 * @param array<string, string|bool> $assoc_args `write`, `back`.
	 */
	public function redraw( array $args, array $assoc_args = array() ): void {
		$write = self::flag( $assoc_args, 'write' );
		$back  = self::flag( $assoc_args, 'back' );
		$this->stopping(
			function () use ( $args, $write, $back ): void {
				$report = $this->report( $args[0] );
				$plan   = $this->rewrite_of()->plan( $report, $back );
				// First, so the drawings queued below are of the template versions the products sell from now on.
				/** @var array{followed: int, left: int}|null $follow */
				$follow   = null === $this->follow ? null : ( $this->follow )( $write );
				$followed = $follow['followed'] ?? null;
				if ( null !== $follow && $follow['left'] > 0 ) {
					// Drawn now, those would be drawn from the versions they leave, and drawn again once moved.
					$held = CheckSlowdown::until();
					throw new RuntimeException( sprintf( '%d products are not yet on their templates\' live versions: Pixonaut %s. Nothing was drawn and no blank moved: run the redraw again then.', $follow['left'], null === $held ? 'did not check them now' : 'holds the store\'s checks back until ' . gmdate( 'H:i:s', $held ) . ' UTC' ) );
				}
				$drawn  = IdRewrite::redraw( $plan, $write );
				$blanks = IdRewrite::redraw_blanks( $report, $write );
				$this->print(
					array_merge(
						null === $followed ? array() : array( sprintf( '%s: %d.', $write ? 'Products moved onto their templates\' live versions first' : 'Products to move onto their templates\' live versions first', $followed ) ),
						array(
							sprintf( '%s: products %d.', $write ? 'Pictures queued to be drawn again' : 'Pictures to draw again', $drawn ),
							sprintf( '%s: %d.', $write ? 'Blanks whose products are checked for pictures to draw again' : 'Blanks whose products to check for pictures to draw again', $blanks ),
						)
					),
					$write
				);
			}
		);
	}

	/**
	 * @param array $lines   What to print.
	 * @phpstan-param list<string> $lines
	 * @param bool  $written Whether the run wrote.
	 */
	private function print( array $lines, bool $written ): void {
		foreach ( $lines as $line ) {
			( $this->out )( $line );
		}
		if ( ! $written ) {
			( $this->out )( 'Dry run: nothing was written. Add --write to write.' );
		}
	}

	private function rewrite_of(): IdRewrite {
		[ $workspace, $store ] = $this->shop();
		return new IdRewrite( $this->stored(), $workspace, $store );
	}

	/**
	 * The report in a file.
	 *
	 * @param string $file The file.
	 * @return array{workspaceId: string, shop: list<array{blankId: string, on: string, field: string, from: string, to: string|null, why: string|null}>, converted: list<string>}
	 *
	 * @throws RewriteRefused When it cannot be read, or is not a report.
	 */
	private function report( string $file ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file the operator names.
		$text = is_readable( $file ) ? file_get_contents( $file ) : false;
		if ( false === $text ) {
			throw new RewriteRefused( sprintf( 'The report %s cannot be read.', $file ) );
		}
		return IdRewrite::report( $text );
	}

	/**
	 * The connection's workspace, and the shop as its store connection names it.
	 *
	 * @return array{0: string, 1: string}
	 *
	 * @throws RewriteRefused When the shop is not connected, or its connection cannot be read.
	 */
	private function shop(): array {
		$connection = ( $this->connection )();
		if ( ! $connection instanceof StoredConnection ) {
			throw new RewriteRefused( 'The shop is not connected to Pixonaut, or its connection cannot be read.' );
		}
		return array( $connection->tenant_id, untrailingslashit( $connection->home_url ) );
	}

	private function stored(): StoredIds {
		$stored = null === $this->stored ? null : ( $this->stored )();
		return $stored instanceof StoredIds ? $stored : StoredIds::read();
	}

	/**
	 * Whether a flag is on: `--write` is, `--no-write` and `--write=0` are not.
	 *
	 * @param array<string, string|bool> $assoc_args The command's flags.
	 * @param string                     $name       The flag.
	 */
	private static function flag( array $assoc_args, string $name ): bool {
		$value = $assoc_args[ $name ] ?? false;
		return true === $value || ( is_string( $value ) && in_array( strtolower( $value ), array( '1', 'true', 'yes' ), true ) );
	}

	/**
	 * Runs a command, ending it with its reason when it stops.
	 *
	 * @param Closure $run `fn(): void` the command.
	 */
	private function stopping( Closure $run ): void {
		try {
			$run();
		} catch ( RuntimeException $stopped ) {
			// A refusal, or a transaction the database would not open or commit.
			( $this->fail )( $stopped->getMessage() );
		}
	}
}
