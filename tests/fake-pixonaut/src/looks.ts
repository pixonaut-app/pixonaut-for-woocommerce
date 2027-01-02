// A template version's layouts and themes, as a read answers them, and what
// publishing a version with other ones changes: `template.published` names
// the layouts, themes and pairs added, retired and made unready.
import { type Body, type Read, refused } from './control';
import type {
	LookStatus,
	TemplateLayout,
	TemplateTheme,
	TemplateVersion,
} from './state';

/** The layout a template without layouts is read in. */
export const DEFAULT_LAYOUT = 'default';

const STATUSES: LookStatus[] = ['ready', 'draft', 'retired'];

/** One pair a read answers, by layout handle and theme key. */
type PairState = {
	layout: TemplateLayout | undefined;
	theme: TemplateTheme | undefined;
	status: 'ready' | 'unavailable';
	reason?: 'layout_retired' | 'theme_retired' | 'cell_not_ready';
};

type LookDiff = { added: string[]; retired: string[]; unready: string[] };

type PairKey = { layout: string; theme: string | null };

function isStatus(value: unknown): value is LookStatus {
	return typeof value === 'string' && STATUSES.includes(value as LookStatus);
}

/** A list of layouts (or themes, `withKey`) as a control body gives them. */
function readLooks<T extends TemplateLayout>(
	value: unknown,
	field: string,
	withKey: boolean,
): Read<T[]> {
	if (!Array.isArray(value)) {
		return refused(`\`${field}\` is a list`);
	}
	const looks: T[] = [];
	for (const item of value as Body[]) {
		const { id, handle, name, status, key, description } = item ?? {};
		if (
			typeof handle !== 'string' ||
			typeof name !== 'string' ||
			!isStatus(status) ||
			(withKey && typeof key !== 'string')
		) {
			return refused(
				`each of \`${field}\` has a \`handle\`, a \`name\` and a \`status\` (${STATUSES.join(', ')})${withKey ? ', and a `key`' : ''}`,
			);
		}
		looks.push({
			id: typeof id === 'string' ? id : handle,
			handle,
			name,
			status,
			...(typeof description === 'string' ? { description } : {}),
			...(withKey ? { key } : {}),
		} as T);
	}
	return { ok: true, value: looks };
}

/** The looks a control body sets: `layouts`, `themes` and `uncheckedPairs`,
 *  each left as it was when the body leaves it out. */
export function readLooksBody(
	body: Body,
): Read<Pick<TemplateVersion, 'layouts' | 'themes' | 'uncheckedPairs'>> {
	const looks: Pick<TemplateVersion, 'layouts' | 'themes' | 'uncheckedPairs'> =
		{};
	if (body.layouts !== undefined) {
		const layouts = readLooks<TemplateLayout>(body.layouts, 'layouts', false);
		if (!layouts.ok) {
			return layouts;
		}
		looks.layouts = layouts.value;
	}
	if (body.themes !== undefined) {
		const themes = readLooks<TemplateTheme>(body.themes, 'themes', true);
		if (!themes.ok) {
			return themes;
		}
		looks.themes = themes.value;
	}
	if (body.uncheckedPairs !== undefined) {
		const pairs = body.uncheckedPairs;
		if (
			!Array.isArray(pairs) ||
			!pairs.every(
				(pair: Body) =>
					typeof pair?.layout === 'string' && typeof pair?.theme === 'string',
			)
		) {
			return refused(
				'`uncheckedPairs` is a list of `{layout, theme}`, by handle and key',
			);
		}
		looks.uncheckedPairs = pairs as { layout: string; theme: string }[];
	}
	return { ok: true, value: looks };
}

/** Every layout in every theme of a version, whether a new design may be
 *  made in it, and why not. */
function pairsOf(template: TemplateVersion): PairState[] {
	const layouts: (TemplateLayout | undefined)[] =
		(template.layouts ?? []).length > 0
			? (template.layouts ?? [])
			: [undefined];
	const themes: (TemplateTheme | undefined)[] =
		(template.themes ?? []).length > 0 ? (template.themes ?? []) : [undefined];
	const pairs: PairState[] = [];
	for (const layout of layouts) {
		for (const theme of themes) {
			const unchecked = (template.uncheckedPairs ?? []).some(
				(pair) => pair.layout === layout?.handle && pair.theme === theme?.key,
			);
			const reason =
				layout?.status === 'retired'
					? 'layout_retired'
					: theme?.status === 'retired'
						? 'theme_retired'
						: layout?.status === 'draft' ||
								theme?.status === 'draft' ||
								unchecked
							? 'cell_not_ready'
							: undefined;
			pairs.push({
				layout,
				theme,
				status: reason === undefined ? 'ready' : 'unavailable',
				...(reason === undefined ? {} : { reason }),
			});
		}
	}
	return pairs;
}

const describe = ({
	id,
	handle,
	name,
	status,
	description,
}: TemplateLayout) => ({
	id,
	handle,
	name,
	status,
	...(description === undefined ? {} : { description }),
});

/** The layout and theme a read names in its query (`layout` by id or
 *  handle, `theme` by id or key), each absent where it names none; the
 *  error a read answers for one the version has none by, or one retired. */
export function lookNamed(
	template: TemplateVersion,
	query: { get(name: string): string | null },
):
	| { ok: true; layout?: TemplateLayout; theme?: TemplateTheme }
	| { ok: false; error: string } {
	const layoutName = query.get('layout');
	const themeName = query.get('theme');
	const layout =
		layoutName === null
			? undefined
			: (template.layouts ?? []).find(
					(each) => each.id === layoutName || each.handle === layoutName,
				);
	const theme =
		themeName === null
			? undefined
			: (template.themes ?? []).find(
					(each) => each.id === themeName || each.key === themeName,
				);
	if (layoutName !== null && layout === undefined) {
		return { ok: false, error: 'layout_not_found' };
	}
	if (themeName !== null && theme === undefined) {
		return { ok: false, error: 'theme_not_found' };
	}
	if (layout?.status === 'retired') {
		return { ok: false, error: 'layout_retired' };
	}
	if (theme?.status === 'retired') {
		return { ok: false, error: 'theme_retired' };
	}
	return {
		ok: true,
		...(layout === undefined ? {} : { layout }),
		...(theme === undefined ? {} : { theme }),
	};
}

/** What a read answers of a version's looks: the layout and theme it is read
 *  in (`named`, else the default layout and the version's own look), the
 *  layouts, the themes, and each pair with its preview. */
export function looksRead(
	template: TemplateVersion,
	previewUrl: string,
	named: { layout?: TemplateLayout; theme?: TemplateTheme } = {},
): Record<string, unknown> {
	const layouts = template.layouts ?? [];
	return {
		layout:
			named.layout?.id ??
			layouts.find((layout) => layout.status === 'ready')?.id ??
			DEFAULT_LAYOUT,
		theme: named.theme?.id ?? null,
		layouts: layouts.map(describe),
		themes: (template.themes ?? []).map((theme) => ({
			...describe(theme),
			key: theme.key,
		})),
		pairs: pairsOf(template).map((pair) => ({
			layout: pair.layout?.id ?? DEFAULT_LAYOUT,
			theme: pair.theme?.id ?? null,
			status: pair.status,
			...(pair.reason === undefined ? {} : { reason: pair.reason }),
			previewUrl,
		})),
	};
}

/** What publishing `next` over `before` changes, as `template.published`
 *  names it: layouts by handle, themes by key, pairs by both. */
export function publishedLooks(
	before: TemplateVersion,
	next: TemplateVersion,
): { layouts: LookDiff; themes: LookDiff; pairs: Record<string, PairKey[]> } {
	const diff = <T extends TemplateLayout>(
		was: T[] | undefined,
		now: T[] | undefined,
		name: (look: T) => string,
	): LookDiff => {
		const status = (looks: T[] | undefined, id: string) =>
			(looks ?? []).find((look) => name(look) === id)?.status;
		const ids = new Set([...(was ?? []), ...(now ?? [])].map(name));
		const changes: LookDiff = { added: [], retired: [], unready: [] };
		for (const id of ids) {
			const from = status(was, id);
			const to = status(now, id);
			if (to === 'ready' && from !== 'ready') {
				changes.added.push(id);
			} else if (from !== 'retired' && (to === 'retired' || to === undefined)) {
				changes.retired.push(id);
			} else if (from === 'ready' && to === 'draft') {
				changes.unready.push(id);
			}
		}
		return changes;
	};
	const pairKey = (pair: PairState): PairKey => ({
		layout: pair.layout?.handle ?? DEFAULT_LAYOUT,
		theme: pair.theme?.key ?? null,
	});
	const same = (a: PairKey, b: PairKey) =>
		a.layout === b.layout && a.theme === b.theme;
	const was = pairsOf(before);
	const now = pairsOf(next);
	const pairs: Record<string, PairKey[]> = {
		added: [],
		retired: [],
		unready: [],
	};
	for (const pair of now) {
		const key = pairKey(pair);
		const old = was.find((other) => same(pairKey(other), key));
		if (pair.status === 'ready' && old?.status !== 'ready') {
			pairs.added?.push(key);
		} else if (pair.status !== 'ready' && old?.status === 'ready') {
			(pair.reason === 'cell_not_ready' ? pairs.unready : pairs.retired)?.push(
				key,
			);
		}
	}
	for (const pair of was) {
		const key = pairKey(pair);
		if (
			pair.status === 'ready' &&
			!now.some((other) => same(pairKey(other), key))
		) {
			pairs.retired?.push(key);
		}
	}
	return {
		layouts: diff(before.layouts, next.layouts, (look) => look.handle),
		themes: diff(before.themes, next.themes, (look) => look.key),
		pairs,
	};
}
