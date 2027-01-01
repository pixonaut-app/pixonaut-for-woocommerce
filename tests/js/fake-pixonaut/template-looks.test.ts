import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createFake } from '../../fake-pixonaut/src/app';
import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { bearer, MAIN, SITE_URL, send, templatePath } from './support';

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

async function read(id: string) {
	const response = await send(fake, templatePath(id), asStore);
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
