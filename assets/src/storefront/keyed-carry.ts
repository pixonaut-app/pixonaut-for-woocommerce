import type { PixonautDesigner } from '../types/sdk';
import { fieldKeys } from './template-carry';

/** A keyed value as it is compared: what it holds, not which object it is. */
type Held = string;

/** A field of a side's template, by layer and prop. */
type Site = { layerId: string; prop: string };

/**
 * Carries the customer's keyed values between the sides of one item. The
 * product page mounts a designer per side, and the SDK shares a value by
 * its field key only within one mount: so a motif picked on the front is
 * written here into every other side's field of the same key, as one mount
 * holding all the sides would (`sideValues: "shared"`). A value the
 * customer gave is also given to a side mounted later. A value only the
 * template starts on stays its side's own.
 */
export class KeyedCarry {
	/** The keyed values the customer gave, by key. */
	private readonly given = new Map<string, unknown>();

	/** Each side's keyed values as last seen, by key, to tell what changed. */
	private readonly seen = new Map<string, Map<string, Held>>();

	/**
	 * @param designerOf The live designer of a side, if it has one.
	 * @param sides      The sides with a live designer.
	 */
	constructor(
		private readonly designerOf: (side: string) => PixonautDesigner | undefined,
		private readonly sides: () => Iterable<string>,
	) {}

	/** Takes in a side just mounted, or shown on another template: it is
	 *  given the keyed values the customer gave on the others. */
	mounted(side: string): void {
		const designer = this.designerOf(side);
		if (designer === undefined) {
			return;
		}
		this.seen.set(side, heldBy(designer));
		this.give(side, designer, this.given);
	}

	/** Hears a change of a side's values: a keyed value the customer changed
	 *  there is written into the other sides. */
	changed(side: string): void {
		const designer = this.designerOf(side);
		const before = this.seen.get(side);
		if (designer === undefined || before === undefined) {
			return;
		}
		const now = heldBy(designer);
		this.seen.set(side, now);
		const changed = new Map<string, unknown>();
		for (const [key, held] of now) {
			if (before.get(key) !== held) {
				changed.set(key, JSON.parse(held));
			}
		}
		if (changed.size === 0) {
			return;
		}
		for (const [key, value] of changed) {
			this.given.set(key, value);
		}
		for (const other of this.sides()) {
			const to = other === side ? undefined : this.designerOf(other);
			if (to !== undefined) {
				this.give(other, to, changed);
			}
		}
	}

	/** Writes `values` into the side's fields of their keys, where it holds
	 *  another value. */
	private give(
		side: string,
		designer: PixonautDesigner,
		values: ReadonlyMap<string, unknown>,
	): void {
		const seen = this.seen.get(side);
		for (const [key, sites] of sitesByKey(designer)) {
			if (!values.has(key)) {
				continue;
			}
			const value = values.get(key);
			const held = JSON.stringify(value);
			// Seen before it is written, so the change it tells of carries nothing back.
			seen?.set(key, held);
			for (const site of sites) {
				if (heldAt(designer, site) === held) {
					continue;
				}
				try {
					designer.setValue(site.layerId, site.prop, value);
				} catch (error) {
					// The side's template refuses the value: it keeps its own.
					console.error(
						'Pixonaut: a value could not be carried to another side.',
						error,
					);
				}
			}
			// What the side holds now, so a value it refused is not taken for
			// the customer's at its next change.
			const [first] = sites;
			if (first !== undefined) {
				seen?.set(key, heldAt(designer, first));
			}
		}
	}
}

/** The fields of each key the side's template gives one. */
function sitesByKey(designer: PixonautDesigner): Map<string, Site[]> {
	const sites = new Map<string, Site[]>();
	for (const [site, key] of fieldKeys(designer)) {
		const at = site.lastIndexOf(':');
		const list = sites.get(key) ?? [];
		list.push({ layerId: site.slice(0, at), prop: site.slice(at + 1) });
		sites.set(key, list);
	}
	return sites;
}

/** The value of each key the side holds now; the SDK shares one value
 *  among the fields of a key, so the first field of each says it. */
function heldBy(designer: PixonautDesigner): Map<string, Held> {
	const held = new Map<string, Held>();
	for (const [key, [first]] of sitesByKey(designer)) {
		if (first !== undefined) {
			held.set(key, heldAt(designer, first));
		}
	}
	return held;
}

/** The value a field holds, as values are compared. */
function heldAt(designer: PixonautDesigner, { layerId, prop }: Site): Held {
	return JSON.stringify(designer.getValue(layerId, prop) ?? null);
}
