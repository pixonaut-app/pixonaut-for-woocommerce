// `GET /t/{id}/mockup.png` and `GET /t/{id}/preview.png`: a published
// template drawn on a blank's photo, or alone, with its defaults or one of its
// showcase sets, in one of its layouts and themes. The fake checks every id
// the request names as Pixonaut does, and draws one white picture for all.
import { DEFAULT_LAYOUT } from '../looks';
import type { Photo, TemplateVersion } from '../state';
import { tenantBlank } from './catalogue';
import { visibleTemplate } from './templates';
import { type Handler, type HandlerContext, refusal } from './types';
import { namedSet } from './value-sets';

/** An 8×8 white PNG: every picture the fake draws. */
export const WHITE_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAD0lEQVR4nGP4jwMwDC0JALoev0Ewkwr8AAAAAElFTkSuQmCC',
	'base64',
);

/** A published version never changes, so neither does its picture. */
const IMMUTABLE = 'public, max-age=31536000, immutable';

/** The `size` query: a whole number of pixels. */
const SIZE = /^\d+$/;

/** Pixonaut answers every id it cannot find with its router's plain-text
 *  404, naming none. Only a showcase set the template does not have carries
 *  a code. */
const NOT_FOUND = {
	status: 404,
	body: '404 Not Found',
	contentType: 'text/plain; charset=UTF-8',
} as const;

/** Why the version has no reading the query's `layout` and `theme` name:
 *  a layout by its id or handle (`default` on a version without layouts), a
 *  theme by its id or its key, retired or not ready alike; null when it has. */
function lookMissing(
	template: TemplateVersion,
	query: URLSearchParams,
): 'layout_not_found' | 'theme_not_found' | null {
	const layout = query.get('layout');
	const layouts = template.layouts ?? [];
	if (
		layout !== null &&
		!(layouts.length === 0 && layout === DEFAULT_LAYOUT) &&
		!layouts.some((l) => l.id === layout || l.handle === layout)
	) {
		return 'layout_not_found';
	}
	const theme = query.get('theme');
	if (
		theme !== null &&
		!(template.themes ?? []).some((t) => t.id === theme || t.key === theme)
	) {
		return 'theme_not_found';
	}
	return null;
}

/** The picture, unless `showcase` names a set the template does not have,
 *  `valueSet` a value set it holds none by, or `layout` or `theme` a look it
 *  has none by. */
function drawn(
	template: TemplateVersion,
	showcase: string | null,
	context: HandlerContext,
) {
	if (namedSet(context, template) === 'unknown') {
		return refusal(404, 'value_set_not_found');
	}
	const missing = lookMissing(template, context.query);
	if (missing !== null) {
		return refusal(404, missing);
	}
	return showcase === null || template.showcases.some((s) => s.id === showcase)
		? picture()
		: refusal(404, 'showcase_not_found');
}

function picture() {
	return {
		status: 200,
		body: new Uint8Array(WHITE_PNG),
		contentType: 'image/png',
		headers: { 'cache-control': IMMUTABLE },
	};
}

/** Whether a photo shows the variant: one on a blank with no Color axis
 *  shows every variant. */
function shows(photo: Photo, ref: string): boolean {
	return photo.variantRefs.length === 0 || photo.variantRefs.includes(ref);
}

export const readTemplateMockup: Handler = (context) => {
	const { query } = context;
	const size = query.get('size');
	const mockupId = query.get('mockupId');
	const viewId = query.get('viewId');
	const ref = query.get('variant');
	if (
		(size !== null && !SIZE.test(size)) ||
		(mockupId === null) === (viewId === null) ||
		(ref !== null && viewId === null)
	) {
		return refusal(422, 'invalid_query');
	}
	if (query.get('bleed') !== null) {
		return refusal(400, 'bleed_not_compositable');
	}
	const template = visibleTemplate(context, context.params.id ?? '');
	const blank = tenantBlank(context, query.get('blankId') ?? '');
	const placement = blank?.placements.find(
		(p) => p.id === query.get('placementId'),
	);
	if (
		template === undefined ||
		blank === undefined ||
		placement === undefined
	) {
		return NOT_FOUND;
	}
	if (mockupId !== null) {
		return placement.views.some((v) => v.photos.some((m) => m.id === mockupId))
			? drawn(template, query.get('showcase'), context)
			: NOT_FOUND;
	}
	const view = placement.views.find((v) => v.id === viewId);
	if (view === undefined || view.photos.length === 0) {
		return NOT_FOUND;
	}
	if (ref === null) {
		return drawn(template, query.get('showcase'), context);
	}
	const variant = blank.variants.find((v) => v.ref === ref);
	if (variant === undefined) {
		return {
			status: 422,
			body: {
				error: 'unknown_variant',
				reason: `This blank has no variant ${ref}.`,
				ref,
			},
		};
	}
	if (variant.retired !== null) {
		return {
			status: 422,
			body: {
				error: 'variant_retired',
				reason: `Variant ${ref} is retired.`,
				variant: ref,
			},
		};
	}
	if (!view.photos.some((m) => shows(m, ref))) {
		return {
			status: 422,
			body: {
				error: 'variant_has_no_photo',
				reason: `${view.label} has no photo of variant ${ref}.`,
				viewId: view.id,
				view: view.label,
				variant: ref,
			},
		};
	}
	return drawn(template, query.get('showcase'), context);
};

export const readTemplatePreview: Handler = (context) => {
	const size = context.query.get('size');
	if (size !== null && !SIZE.test(size)) {
		return refusal(422, 'invalid_query');
	}
	const template = visibleTemplate(context, context.params.id ?? '');
	return template === undefined
		? NOT_FOUND
		: drawn(template, context.query.get('showcase'), context);
};
