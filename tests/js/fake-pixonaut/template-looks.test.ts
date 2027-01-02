import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createFake } from '../../fake-pixonaut/src/app';
import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { storefront } from './storefront-support';
import {
	bearer,
	MAIN,
	SITE_ORIGIN,
	SITE_URL,
	send,
	templatePath,
} from './support';

const fake = createFake();
const asStore = { headers: bearer(MAIN.integrationKey) };

const BASE = 'mini-tee';
const VERSION = 2;
const UNPROCESSABLE = 422;

const SEA = { handle: 'hav', key: 'hav', name: 'Havet', status: 'ready' };
const ARCTIC = {
	handle: 'arktis',
	key: 'arktis',
	name: 'Arktis',
	status: 'ready',
};
const PHOTO = { handle: 'med-bild', name: 'Med bild', status: 'ready' };
const PLAIN = { handle: 'utan-bild', name: 'Utan bild', status: 'ready' };

function control(path: string, json: unknown) {
	return send(fake, `/__fake/${path}`, { method: 'POST', json });
}

async function read(id: string, query = '') {
	const response = await send(fake, templatePath(id, query), asStore);
	expect(response.status).toBe(200);
	return response.json();
}

async function pulled(): Promise<{ type: string; payload: unknown }[]> {
	const response = await send(fake, '/v1/events', {
		headers: bearer(MAIN.integrationKey),
	});
	return (await response.json()).events;
}

function report(json: unknown) {
	return send(fake, '/v1/connect/template-usage', {
		method: 'PUT',
		headers: bearer(MAIN.integrationKey),
		json,
	});
}

async function usage() {
	const response = await send(fake, '/__fake/template-usage');
	return ((await response.json()) as { reports: unknown[] }).reports;
}

function product(id: string, templateId: string | null) {
	return {
		storeProductId: id,
		name: 'Personlig födelsetavla',
		sides: templateId === null ? [] : [{ side: 'front', templateId }],
		layouts: { sold: [], excluded: [] },
		themes: { sold: ['hav'], excluded: ['arktis'] },
	};
}

beforeEach(async () => {
	fake.reset('default', SITE_URL);
	await control('webhooks/drop', { store: MAIN.id, drop: true });
});

afterEach(() => {
	expect(fake.violations).toEqual([]);
});

describe('template looks', () => {
	it('reads a template without layouts or themes in the default layout and its own look', async () => {
		const body = await read(FIXTURE.template.live);

		expect(body).toMatchObject({
			layout: 'default',
			theme: null,
			layouts: [],
			themes: [],
			pairs: [{ layout: 'default', theme: null, status: 'ready' }],
		});
	});

	it('reads the layouts, themes and pairs a version is given', async () => {
		const given = await control(`templates/${FIXTURE.template.live}/looks`, {
			layouts: [PHOTO, { ...PLAIN, status: 'draft' }],
			themes: [SEA, { ...ARCTIC, status: 'retired' }],
		});
		expect(given.status).toBe(200);

		const body = await read(FIXTURE.template.live);

		expect(body.layout).toBe('med-bild');
		expect(body.themes).toEqual([
			{ id: 'hav', handle: 'hav', key: 'hav', name: 'Havet', status: 'ready' },
			{
				id: 'arktis',
				handle: 'arktis',
				key: 'arktis',
				name: 'Arktis',
				status: 'retired',
			},
		]);
		expect(
			body.pairs.map((pair: Record<string, unknown>) => [
				pair.layout,
				pair.theme,
				pair.status,
				pair.reason,
			]),
		).toEqual([
			['med-bild', 'hav', 'ready', undefined],
			['med-bild', 'arktis', 'unavailable', 'theme_retired'],
			['utan-bild', 'hav', 'unavailable', 'cell_not_ready'],
			['utan-bild', 'arktis', 'unavailable', 'theme_retired'],
		]);
	});

	it('reads a template in the layout and theme its query names', async () => {
		await control(`templates/${FIXTURE.template.live}/looks`, {
			layouts: [PHOTO, PLAIN],
			themes: [SEA, ARCTIC],
		});

		const byKey = await read(
			FIXTURE.template.live,
			'?layout=utan-bild&theme=arktis',
		);
		const byId = await read(FIXTURE.template.live, '?theme=hav');

		expect([byKey.layout, byKey.theme]).toEqual(['utan-bild', 'arktis']);
		expect([byId.layout, byId.theme]).toEqual(['med-bild', 'hav']);
	});

	it('refuses a read in a look the version has none by, or one retired', async () => {
		await control(`templates/${FIXTURE.template.live}/looks`, {
			themes: [SEA, { ...ARCTIC, status: 'retired' }],
		});

		const answers = await Promise.all(
			['theme=storm', 'layout=storm', 'theme=arktis'].map(async (query) => {
				const response = await send(
					fake,
					templatePath(FIXTURE.template.live, `?${query}`),
					asStore,
				);
				return [response.status, (await response.json()).error];
			}),
		);

		expect(answers).toEqual([
			[UNPROCESSABLE, 'theme_not_found'],
			[UNPROCESSABLE, 'layout_not_found'],
			[UNPROCESSABLE, 'theme_retired'],
		]);
	});

	it('names what a published version adds, retires and makes unready', async () => {
		await control(`templates/${FIXTURE.template.live}/looks`, {
			layouts: [PHOTO, PLAIN],
			themes: [SEA],
		});

		const published = await control('templates/publish', {
			template: BASE,
			layouts: [PHOTO],
			themes: [SEA, ARCTIC],
			uncheckedPairs: [{ layout: 'med-bild', theme: 'hav' }],
		});
		expect(published.status, await published.clone().text()).toBe(200);

		expect(await pulled()).toMatchObject([
			{
				type: 'template.published',
				payload: {
					templateId: `${BASE}@${VERSION + 1}`,
					layouts: { added: [], retired: ['utan-bild'], unready: [] },
					themes: { added: ['arktis'], retired: [], unready: [] },
					pairs: {
						added: [{ layout: 'med-bild', theme: 'arktis' }],
						retired: [{ layout: 'utan-bild', theme: 'hav' }],
						unready: [{ layout: 'med-bild', theme: 'hav' }],
					},
				},
			},
		]);
		expect((await read(`${BASE}@${VERSION + 1}`)).themes).toHaveLength(2);
	});

	it('refuses looks without a handle, a name or a status', async () => {
		const response = await control(`templates/${FIXTURE.template.live}/looks`, {
			themes: [{ handle: 'hav', name: 'Havet' }],
		});

		expect(response.status).toBe(400);
	});
});

describe('PUT /v1/connect/template-usage', () => {
	it('keeps each product reported, and drops one reported with no sides', async () => {
		const first = await report({
			products: [
				product('41', FIXTURE.template.live),
				product('42', FIXTURE.template.live),
			],
		});
		expect(first.status).toBe(204);

		expect((await report({ products: [product('41', null)] })).status).toBe(
			204,
		);

		expect(await usage()).toEqual([
			{ siteUrl: SITE_URL, products: [product('42', FIXTURE.template.live)] },
		]);
	});

	it('refuses a side naming a version never published, and keeps nothing', async () => {
		const response = await report({
			products: [
				product('41', FIXTURE.template.live),
				product('42', `${BASE}@99`),
			],
		});

		expect(response.status).toBe(UNPROCESSABLE);
		expect(await response.json()).toEqual({
			error: 'template_not_found',
			templateId: `${BASE}@99`,
		});
		expect(await usage()).toEqual([]);
	});

	it('drops the store’s reports when it disconnects', async () => {
		await report({ products: [product('41', FIXTURE.template.live)] });

		await send(fake, '/v1/connect', {
			method: 'DELETE',
			headers: bearer(MAIN.integrationKey),
		});

		expect(await usage()).toEqual([]);
	});
});

describe('template pictures in a look', () => {
	const NOT_FOUND = 404;
	const asStorefront = {
		headers: { ...bearer(MAIN.publishableKey), origin: SITE_ORIGIN },
	};

	function mockup(query: Record<string, string>) {
		const search = new URLSearchParams({
			blankId: FIXTURE.blank.tee,
			placementId: FIXTURE.placement.front,
			mockupId: FIXTURE.mockup.front,
			...query,
		});
		return send(
			fake,
			`/t/${encodeURIComponent(FIXTURE.template.live)}/mockup.png?${search}`,
			asStorefront,
		);
	}

	function preview(query: Record<string, string>) {
		return send(
			fake,
			`/t/${encodeURIComponent(FIXTURE.template.live)}/preview.png?${new URLSearchParams(query)}`,
			asStorefront,
		);
	}

	beforeEach(async () => {
		await control(`templates/${FIXTURE.template.live}/looks`, {
			layouts: [PHOTO, { ...PLAIN, id: 'lay_plain' }],
			themes: [SEA, { ...ARCTIC, id: 'thm_arktis', status: 'retired' }],
		});
	});

	it('draws a layout by handle or id and a theme by key or id, retired alike', async () => {
		const looks: Record<string, string>[] = [
			{ layout: 'med-bild', theme: 'hav' },
			{ layout: 'lay_plain', theme: 'thm_arktis' },
			{ theme: 'arktis' },
		];
		for (const query of looks) {
			expect((await mockup(query)).status).toBe(200);
			expect((await preview(query)).status).toBe(200);
		}
	});

	it('refuses a layout or a theme the version has none by', async () => {
		for (const [query, error] of [
			[{ theme: 'skog' }, 'theme_not_found'],
			[{ layout: 'stor-ram' }, 'layout_not_found'],
			[{ layout: 'default' }, 'layout_not_found'],
		] as const) {
			const drawn = await mockup(query);
			expect(drawn.status).toBe(NOT_FOUND);
			expect(await drawn.json()).toEqual({ error });
			expect((await preview(query)).status).toBe(NOT_FOUND);
		}
	});

	it('draws a version without layouts in its default layout', async () => {
		await control(`templates/${FIXTURE.template.live}/looks`, {
			layouts: [],
			themes: [],
		});

		expect((await mockup({ layout: 'default' })).status).toBe(200);
		expect((await mockup({ theme: 'hav' })).status).toBe(NOT_FOUND);
	});
});

describe('designs in a look', () => {
	const id = `${BASE}@${VERSION}`;

	/** A design committed from a proof the designer made with `query`. */
	async function designIn(query: string): Promise<Record<string, unknown>> {
		const proofed = await send(fake, `/v1/proofs${query}`, {
			method: 'POST',
			headers: storefront(),
			json: { templateId: id, values: {} },
		});
		expect(proofed.status).toBe(201);
		const { proofToken } = await proofed.json();
		const committed = await send(fake, '/v1/designs', {
			method: 'POST',
			headers: {
				...bearer(MAIN.integrationKey),
				'idempotency-key': `commit:${proofToken}`,
			},
			json: { proofToken },
		});
		expect(committed.status).toBe(201);
		const { designId } = await committed.json();
		return (await send(fake, `/v1/designs/${designId}`, asStore)).json();
	}

	beforeEach(async () => {
		await control(`templates/${id}/looks`, {
			layouts: [PHOTO, PLAIN],
			themes: [SEA, ARCTIC],
		});
	});

	it('records the layout and theme its proof was made in', async () => {
		const design = await designIn('?layout=utan-bild&theme=arktis');

		expect(design.layout).toEqual({
			handle: 'utan-bild',
			id: 'utan-bild',
			name: 'Utan bild',
		});
		expect(design.theme).toEqual({
			handle: 'arktis',
			id: 'arktis',
			key: 'arktis',
			name: 'Arktis',
		});
	});

	it('records the default layout and the template’s own look when the proof named none', async () => {
		const design = await designIn('');

		expect(design.layout).toMatchObject({ handle: 'med-bild' });
		expect(design.theme).toBeNull();
	});

	it('refuses a proof in a theme the template has none by', async () => {
		const response = await send(fake, '/v1/proofs?theme=skog', {
			method: 'POST',
			headers: storefront(),
			json: { templateId: id, values: {} },
		});

		expect(response.status).toBe(UNPROCESSABLE);
		expect((await response.json()).error).toBe('theme_not_found');
	});
});
