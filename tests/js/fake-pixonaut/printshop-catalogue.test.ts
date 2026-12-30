import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createFake } from '../../fake-pixonaut/src/app';
import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { bearer, MAIN, SITE_URL, send } from './support';

const fake = createFake();
const asStore = { headers: bearer(MAIN.integrationKey) };
const asSandbox = { headers: bearer(FIXTURE.store.sandbox.integrationKey) };

const GELATO = FIXTURE.printshop.integrated;
const POSTER = FIXTURE.catalogue.poster;

function products(connection: string, query = '') {
	return send(
		fake,
		`/v1/printshop-catalogue-products?connectionId=${connection}${query}`,
		asStore,
	);
}

function importPoster(
	products: { productId: string; name?: string }[] = [{ productId: POSTER }],
) {
	return send(fake, '/v1/blanks/from-catalogue', {
		...asStore,
		method: 'POST',
		json: { connectionId: GELATO, products },
	});
}

/** The blank a product's import started. */
async function startedBlank(response: Response): Promise<string> {
	const { results } = await response.json();
	expect(results[0]).toMatchObject({ state: 'started' });
	return results[0].blankId;
}

function control(path: string, json: unknown) {
	return send(fake, `/__fake/${path}`, { method: 'POST', json });
}

beforeEach(async () => {
	fake.reset('default', SITE_URL);
	await control('webhooks/drop', { store: MAIN.id, drop: true });
});

afterEach(() => {
	expect(fake.violations).toEqual([]);
});

describe('GET /v1/printshop-catalogue-products', () => {
	it("lists the printshop's products by name", async () => {
		const response = await products(GELATO, '&search=post');

		expect(response.status).toBe(200);
		expect(await response.json()).toMatchObject({
			total: 1,
			catalogueTotal: 2,
			products: [
				{
					productId: POSTER,
					name: 'Classic poster',
					holds: { variants: 3 },
					hasImportedBlank: false,
					importedBlankId: null,
				},
			],
		});
	});

	it('marks a product with the blank it was imported as', async () => {
		const imported = await startedBlank(await importPoster());

		const listed = await (await products(GELATO)).json();

		expect(
			listed.products.find(
				(p: { productId: string }) => p.productId === POSTER,
			),
		).toMatchObject({
			hasImportedBlank: true,
			importedBlankId: imported,
		});
	});

	it.each([
		['a printshop without a catalogue', FIXTURE.printshop.main, 409],
		['no such printshop', 'ps_nope', 404],
	])('refuses %s', async (_, connection, status) => {
		expect((await products(connection)).status).toBe(status);
	});

	it("refuses another workspace's printshop", async () => {
		const response = await send(
			fake,
			`/v1/printshop-catalogue-products?connectionId=${GELATO}`,
			asSandbox,
		);

		expect(response.status).toBe(404);
	});
});

describe('POST /v1/blanks/from-catalogue', () => {
	it('makes a ready blank of the product, its sizes its variants', async () => {
		const response = await importPoster();

		expect(response.status).toBe(200);
		const { results } = await response.json();
		expect(results).toEqual([
			{ productId: POSTER, state: 'started', blankId: expect.any(String) },
		]);
		const blank = await (
			await send(fake, `/v1/blanks/${results[0].blankId}`, asStore)
		).json();
		expect(blank).toMatchObject({ name: 'Classic poster', status: 'ready' });
		const variants = await (
			await send(fake, `/v1/blanks/${blank.id}/variants`, asStore)
		).json();
		expect(variants.variants.map((v: { ref: string }) => v.ref)).toEqual([
			FIXTURE.variant.poster50x70,
			FIXTURE.variant.poster70x100,
			FIXTURE.variant.poster30x40,
		]);
	});

	it('keeps a held import importing until the control API finishes it', async () => {
		await control('catalogue/imports', { held: true });
		const blankId = await startedBlank(await importPoster());

		const importing = await (
			await send(fake, `/v1/blanks/${blankId}`, asStore)
		).json();
		expect(importing.status).toBe('importing');

		const finished = await control('blanks/finish-import', { blank: blankId });

		expect(finished.status).toBe(200);
		const read = await (
			await send(fake, `/v1/blanks/${blankId}`, asStore)
		).json();
		expect(read).toMatchObject({ status: 'ready', areasVaryBy: ['Size'] });
		const events = await (await send(fake, '/v1/events', asStore)).json();
		expect(events.events).toEqual([
			expect.objectContaining({
				type: 'blank.updated',
				payload: {
					blankId,
					fields: ['status', 'placements', 'variants'],
				},
			}),
		]);
	});

	it('answers the blank imported before rather than importing again', async () => {
		const first = await startedBlank(await importPoster());

		const again = await importPoster();

		expect((await again.json()).results).toEqual([
			{ productId: POSTER, state: 'already_here', blankId: first },
		]);
	});

	it('answers each product its own result, a name taken and nothing to print on among them', async () => {
		await importPoster([{ productId: POSTER, name: 'Taken' }]);

		const response = await importPoster([
			{ productId: FIXTURE.catalogue.unprintable },
			{ productId: POSTER, name: 'Taken' },
		]);

		expect((await response.json()).results).toEqual([
			{
				productId: FIXTURE.catalogue.unprintable,
				state: 'refused',
				code: 'no_printable_placement',
				reason: expect.any(String),
			},
			{ productId: POSTER, state: 'already_here', blankId: expect.any(String) },
		]);
	});

	it('answers a name the workspace has as taken', async () => {
		await importPoster();
		const other = FIXTURE.catalogue.unprintable;

		const response = await importPoster([
			{ productId: other, name: 'Classic poster' },
		]);

		expect((await response.json()).results).toEqual([
			{ productId: other, state: 'name_taken' },
		]);
	});

	it("refuses another workspace's printshop", async () => {
		const response = await send(fake, '/v1/blanks/from-catalogue', {
			...asSandbox,
			method: 'POST',
			json: { connectionId: GELATO, products: [{ productId: POSTER }] },
		});

		expect(response.status).toBe(404);
		expect(await response.json()).toEqual({ error: 'connection_not_found' });
	});
});
