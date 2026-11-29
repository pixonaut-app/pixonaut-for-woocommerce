/**
 * An attribute every value of which has a picture (a calendar's motifs),
 * drawn as the designer draws its own picture choices: a square picture
 * with the value's name under it, in rows the count balances, six as
 * 3 + 3 and never 5 + 1. A picture as small as a chip's look cannot be
 * read on a phone, and a name shown only as a tooltip is not shown on one.
 */

import { type AttributeLooks, lookOf } from './swatch-looks';
import type { AttributeChoice } from './theme-fields';

/** On a group of swatches drawn as picture tiles. */
export const PICTURES_CLASS = 'pixonaut-swatches--pictures';

/** The custom property the stylesheet reads the columns from. */
const COLUMNS_PROPERTY = '--pixonaut-swatches-columns';

/** The narrowest a picture tile is drawn, in px, as in the designer: still
 *  read at a phone's width. */
const MIN_TILE_PX = 64;
/** The space between columns, in px, as the stylesheet sets it. */
const COLUMN_GAP_PX = 8;
/** The width a group is laid out for before it has been measured, in px: a
 *  phone's form, so a group never starts wider than it may be. */
const UNMEASURED_PX = 326;

/** Each group's watch on its width, so a redraw does not add another. */
const watched = new WeakSet<HTMLElement>();

/**
 * How many columns `cells` tiles take in `widthPx`: as many as fit at the
 * narrowest tile, then the fewest rows those need, then the fewest columns
 * that keep that many rows. The designer lays its picture choices out the
 * same way.
 */
export function balancedColumns(cells: number, widthPx: number): number {
	const fit = Math.max(
		1,
		Math.floor((widthPx + COLUMN_GAP_PX) / (MIN_TILE_PX + COLUMN_GAP_PX)),
	);
	const count = Math.max(1, cells);
	const rows = Math.ceil(count / Math.min(count, fit));
	return Math.ceil(count / rows);
}

/** Whether every one of `choices` has a picture in `looks`. */
export function allPictured(
	choices: readonly AttributeChoice[],
	looks: AttributeLooks | undefined,
): boolean {
	return (
		choices.length > 0 &&
		choices.every((choice) => lookOf(looks, choice.value)?.kind === 'image')
	);
}

/** Marks `group` as picture tiles, or not, and lays it out in columns its
 *  count balances, again whenever its width changes. */
export function layOutPictures(
	group: HTMLElement,
	pictured: boolean,
	count: number,
): void {
	group.classList.toggle(PICTURES_CLASS, pictured);
	if (!pictured) {
		group.style.removeProperty(COLUMNS_PROPERTY);
		return;
	}
	group.dataset.pixonautCount = String(count);
	columns(group, group.clientWidth > 0 ? group.clientWidth : UNMEASURED_PX);
	if (watched.has(group) || typeof ResizeObserver === 'undefined') {
		return;
	}
	watched.add(group);
	// Once the group has left the page (its swatches taken away), its
	// watch ends.
	let shown = false;
	const watch = new ResizeObserver((entries) => {
		if (!group.isConnected) {
			if (shown) {
				watch.disconnect();
				watched.delete(group);
			}
			return;
		}
		shown = true;
		const width = entries[entries.length - 1]?.contentRect.width ?? 0;
		if (width > 0 && group.classList.contains(PICTURES_CLASS)) {
			columns(group, width);
		}
	});
	watch.observe(group);
}

/** Sets the columns of `group`'s tiles, as many as it last drew, for
 *  `widthPx`. */
function columns(group: HTMLElement, widthPx: number): void {
	const count = Number(group.dataset.pixonautCount ?? '0');
	group.style.setProperty(
		COLUMNS_PROPERTY,
		String(balancedColumns(count, widthPx)),
	);
}
