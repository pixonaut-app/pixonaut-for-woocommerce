import type { APIRequestContext, Page } from '@playwright/test';
import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { expect, type FakePixonaut, restUrl, test } from '../fixtures';
import {
	addToCartButton,
	connectFixtureStore,
	PERSONALISED,
} from '../personalised';

// A theme's page mounts the designer in that theme, and in the layout the
// product sells: a product sold without its template's first layout draws
// its second on every page.

const LAYOUTS = [
	{ handle: 'syster', name: 'Syster', status: 'ready' },
	{ handle: 'bror', name: 'Bror', status: 'ready' },
];

const THEMES = [
	{ handle: 'hav', key: 'hav', name: 'Havet', status: 'ready' },
	{ handle: 'arktis', key: 'arktis', name: 'Arktis', status: 'ready' },
];

type Pages = Record<'hav' | 'arktis', string>;

/** Gives the tee's template two layouts and two themes and sells a product
 *  on it, without the layouts `excluded` names; each page's address by
 *  theme key. */
async function sellInLooks(
	request: APIRequestContext,
	fake: FakePixonaut,
	baseURL: string,
	name: string,
	excluded: string[],
	variations?: { sizes: string[]; overrides?: Record<string, object> },
): Promise<Pages> {
	await connectFixtureStore(request, baseURL);
	const looks = await fake.control.post(
		`/__fake/templates/${FIXTURE.template.live}/looks`,
		{ data: { layouts: LAYOUTS, themes: THEMES } },
	);
	expect(looks.ok(), 'the template has layouts and themes').toBe(true);
	const created = await request.post(restUrl('/pixonaut-e2e/v1/products'), {
		data: {
			name: `${name} ${Date.now()}`,
			pixonaut: PERSONALISED,
			...(variations === undefined
				? {}
				: { variations: variations.sizes, overrides: variations.overrides }),
		},
	});
	expect(created.status()).toBe(201);
	const { id } = await created.json();
	const projected = await request.post(
		restUrl(`/pixonaut-e2e/v1/products/${id}/pages`),
		{ data: { excludedLayouts: excluded } },
	);
	expect(projected.ok(), 'the product has its pages').toBe(true);
	const { pages } = await projected.json();
	return { hav: pages['theme:hav'], arktis: pages['theme:arktis'] };
}

/** The SDK's calls that mount a designer. */
const MOUNTING = ['mount', 'createDesigner'];

/** Keeps each designer the page mounts in `window.designers`, through the
 *  SDK's global. Call before the page loads. */
async function keepDesigners(page: Page): Promise<void> {
	await page.addInitScript((MOUNTING: string[]) => {
		const kept = window as unknown as { designers: unknown[] };
		kept.designers = [];
		let sdk: object | undefined;
		Object.defineProperty(window, 'Pixonaut', {
			configurable: true,
			get: () => sdk,
			set: (loaded: object) => {
				sdk = new Proxy(loaded, {
					get(target, key) {
						const value = Reflect.get(target, key);
						if (
							!MOUNTING.includes(String(key)) ||
							typeof value !== 'function'
						) {
							return value;
						}
						return (...args: unknown[]) => {
							const mounted = value.apply(target, args);
							void Promise.resolve(mounted).then((designer) => {
								kept.designers.push(designer);
							});
							return mounted;
						};
					},
				});
			},
		});
	}, MOUNTING);
}

/** The layout and theme the last designer mounted shows; nulls before
 *  one has mounted. */
function lookShown(
	page: Page,
): Promise<{ layout: string | null; theme: string | null }> {
	return page.evaluate(() => {
		const { designers } = window as unknown as {
			designers: { getLooks(): { layout?: string; theme?: string } }[];
		};
		const looks = designers[designers.length - 1]?.getLooks();
		return { layout: looks?.layout ?? null, theme: looks?.theme ?? null };
	});
}

/** Opens `url` and waits until its designer shows `look`. */
async function expectLook(
	page: Page,
	url: string,
	look: { layout: string; theme: string },
): Promise<void> {
	await keepDesigners(page);
	await page.goto(url);
	await expect(
		page.locator('#pixonaut-form-front').getByRole('textbox').first(),
	).toBeVisible();
	await expect.poll(() => lookShown(page)).toEqual(look);
}

/** The layout and theme the page's server read of the front side's
 *  template is in, by id. */
function lookPrinted(
	page: Page,
): Promise<{ layout: string | null; theme: string | null }> {
	return page.evaluate(() => {
		const reads = JSON.parse(
			document.querySelector('script.pixonaut-reads')?.textContent ?? '{}',
		);
		const template = reads.front?.template ?? {};
		return { layout: template.layout ?? null, theme: template.theme ?? null };
	});
}

test('a theme page mounts the designer in its theme', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInLooks(request, fake, baseURL ?? '', 'Look', []);

	await expectLook(page, pages.arktis, { layout: 'syster', theme: 'arktis' });
});

test('a product sold without the first layout mounts its second on every page', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInLooks(request, fake, baseURL ?? '', 'Bror', [
		'syster',
	]);

	await expectLook(page, pages.hav, { layout: 'bror', theme: 'hav' });
	await expectLook(page, pages.arktis, { layout: 'bror', theme: 'arktis' });
	expect(await lookPrinted(page), 'the page reads it in the same look').toEqual(
		{ layout: 'bror', theme: 'arktis' },
	);
});

test('a variable product whose variations have their own setups mounts each page in its look', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInLooks(
		request,
		fake,
		baseURL ?? '',
		'Variable',
		['syster'],
		{ sizes: ['S', 'M'], overrides: { S: PERSONALISED, M: PERSONALISED } },
	);

	await expectLook(page, pages.arktis, { layout: 'bror', theme: 'arktis' });
});

test('the cart line and the design record the page’s theme and the layout sold', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInLooks(request, fake, baseURL ?? '', 'Cart', [
		'syster',
	]);
	await expectLook(page, pages.arktis, { layout: 'bror', theme: 'arktis' });
	await page
		.locator('#pixonaut-form-front')
		.getByRole('textbox')
		.first()
		.fill('Leo');
	const proof = page.waitForRequest(
		(r) => r.method() === 'POST' && new URL(r.url()).pathname === '/v1/proofs',
	);

	await addToCartButton(page).click();

	const proofed = new URL((await proof).url());
	expect({
		layout: proofed.searchParams.get('layout'),
		theme: proofed.searchParams.get('theme'),
	}).toEqual({ layout: 'bror', theme: 'arktis' });
	await expect(page.getByText(/has been added to your cart/)).toBeVisible();
	const lines = await page.request.get(restUrl('/pixonaut-e2e/v1/cart/pages'));
	expect(await lines.json()).toEqual([{ page: 'arktis', layout: 'bror' }]);
});
