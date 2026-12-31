import type { PixonautDesigner } from '../types/sdk';

/** The designer call a refused side's fields are named through. Releases
 *  before `getFieldTexts()` cannot name them. */
type FieldNamer = Partial<Pick<PixonautDesigner, 'getFieldTexts'>>;

/** A refused design's field, as Pixonaut names it in a violation. */
type Violation = { layerId: string; prop: string };

function isViolation(value: unknown): value is Violation {
	return (
		typeof value === 'object' &&
		value !== null &&
		typeof (value as { layerId?: unknown }).layerId === 'string' &&
		typeof (value as { prop?: unknown }).prop === 'string'
	);
}

/** The fields a design was refused for: a refusal carrying `violations`,
 *  whether the SDK found them before sending or Pixonaut answered 422
 *  `constraint_violation`, or `stitchFindings`, the parts an embroidery
 *  machine cannot stitch (`design_not_stitchable`). Empty for any other
 *  failure; an entry naming no field is left out. */
function violationsOf(error: unknown): Violation[] {
	if (typeof error !== 'object' || error === null) {
		return [];
	}
	const { violations, stitchFindings } = error as {
		violations?: unknown;
		stitchFindings?: unknown;
	};
	return [violations, stitchFindings].flatMap((list) =>
		Array.isArray(list) ? list.filter(isViolation) : [],
	);
}

/**
 * The labels of the fields the customer must change before a refused design
 * is taken, each once, in the order the refusal names them; empty when the
 * refusal names no field the form heads (or the error is not a refusal of
 * the design's fields).
 */
export function refusedFieldLabels(
	error: unknown,
	designer: FieldNamer | undefined,
): string[] {
	const violations = violationsOf(error);
	if (violations.length === 0 || designer?.getFieldTexts === undefined) {
		return [];
	}
	const labels = new Map<string, string>();
	for (const text of designer.getFieldTexts()) {
		labels.set(`${text.layerId}.${text.prop}`, text.label);
	}
	const named = new Set<string>();
	for (const { layerId, prop } of violations) {
		const label = labels.get(`${layerId}.${prop}`);
		if (label !== undefined && label !== '') {
			named.add(label);
		}
	}
	return [...named];
}

/** The SDK calls that name a book's pages still lacking what their
 *  template requires and show the first of them. Releases before them have
 *  neither, and the refusal names the fields alone. */
export type MissingPagesNamer = Partial<{
	getMissingPages(): { pages: number[]; text: string } | null;
	showMissingPage(): Promise<number | null>;
}>;

/** What a refusal of a book's page says, in the SDK's words: how many pages
 *  lack what they must have and the first ("27 sidor saknar bild. Första:
 *  sida 2."); null for a refusal of no page, or a release that cannot say. */
export function missingPagesText(
	error: unknown,
	designer: MissingPagesNamer | undefined,
): string | null {
	const page = (error as { page?: unknown } | null)?.page;
	if (typeof page !== 'number') {
		return null;
	}
	return designer?.getMissingPages?.()?.text ?? null;
}

/** A refusal's `prop` that names the print size rather than a field: the
 *  size asked for, or the placement whose area gave it. */
const SIZE_PROPS: ReadonlySet<string> = new Set([
	'widthMm',
	'heightMm',
	'placementId',
]);

/** Pixonaut's verdicts on a print size, as a violation's `rule`. */
const SIZE_RULES: ReadonlySet<string> = new Set([
	'too_large',
	'wrong_ratio',
	'print_size_not_area',
]);

/** Whether a refusal is of the print size, not of a field: a violation of
 *  the whole design (no layer) on the size, or under a size verdict. */
export function isPrintSizeRefusal(error: unknown): boolean {
	if (typeof error !== 'object' || error === null) {
		return false;
	}
	const { violations } = error as { violations?: unknown };
	if (!Array.isArray(violations)) {
		return false;
	}
	return violations.some((violation: unknown) => {
		if (typeof violation !== 'object' || violation === null) {
			return false;
		}
		const { layerId, prop, rule } = violation as {
			layerId?: unknown;
			prop?: unknown;
			rule?: unknown;
		};
		return (
			(layerId === undefined || layerId === '') &&
			((typeof prop === 'string' && SIZE_PROPS.has(prop)) ||
				(typeof rule === 'string' && SIZE_RULES.has(rule)))
		);
	});
}

/** What Pixonaut answered with a refusal: the fields the SDK copies from
 *  its body onto the error, for the console. */
export function refusalBody(error: unknown): Record<string, unknown> {
	return typeof error === 'object' && error !== null
		? { ...(error as Record<string, unknown>) }
		: { error };
}

/** `labels` as one list in `locale`'s words ("Name, Class and Photo"); the
 *  page's own language when `locale` is not one the browser knows. */
export function joinLabels(
	labels: string[],
	locale: string | undefined,
): string {
	try {
		return new Intl.ListFormat(locale, { type: 'conjunction' }).format(labels);
	} catch {
		return new Intl.ListFormat(undefined, { type: 'conjunction' }).format(
			labels,
		);
	}
}
