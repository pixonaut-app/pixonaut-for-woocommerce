import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { expect, type FakePixonaut, restUrl, test } from '../fixtures';
import { connectFixtureStore, PERSONALISED } from '../personalised';

// A product whose template has themes has a page per theme. Picking another
// theme in the designer turns the page into that theme's page: in place
// under a theme that declares the switch and marks its parts, by opening
// the page under one that does not, with what the shopper entered kept
// either way.

/** The cookie the tests site's page switch mu-plugin reads. */
const PAGE_PARTS_COOKIE = 'pixonaut_e2e_page_parts';

const THEMES = [
	{ handle: 'hav', key: 'hav', name: 'Havet', status: 'ready' },
	{ handle: 'arktis', key: 'arktis', name: 'Arktis', status: 'ready' },
	{ handle: 'skog', key: 'skog', name: 'Skogen', status: 'ready' },
];

/** How long a pick's page may take to answer when it is held back. */
const HELD_MS = 1500;

type Pages = Record<'hav' | 'arktis' | 'skog', string>;

// The parts marked are the classic summary's, which the mu-plugin wraps.
test.skip(
	({ theme }) => theme !== 'storefront',
	'the parts are marked in the classic product summary',
);

/** Gives the tee's template three themes and sells a product on it, with a
 *  page per theme; each page's address by theme key. */
async function sellInThemes(
	request: APIRequestContext,
	fake: FakePixonaut,
	baseURL: string,
	name: string,
): Promise<Pages> {
	await connectFixtureStore(request, baseURL);
	const looks = await fake.control.post(
		`/__fake/templates/${FIXTURE.template.live}/looks`,
		{ data: { themes: THEMES } },
	);
	expect(looks.ok(), 'the template has themes').toBe(true);
	const created = await request.post(restUrl('/pixonaut-e2e/v1/products'), {
		data: { name: `${name} ${Date.now()}`, pixonaut: PERSONALISED },
	});
	expect(created.status()).toBe(201);
	const { id } = await created.json();
	const projected = await request.post(
		restUrl(`/pixonaut-e2e/v1/products/${id}/pages`),
	);
	expect(projected.ok(), 'the product has its pages').toBe(true);
	const { pages } = await projected.json();
	return {
		hav: pages['theme:hav'],
		arktis: pages['theme:arktis'],
		skog: pages['theme:skog'],
	};
}

async function switchInPlace(page: Page, baseURL: string): Promise<void> {
	await page
		.context()
		.addCookies([{ name: PAGE_PARTS_COOKIE, value: '1', url: baseURL }]);
}

function tile(page: Page, name: string): Locator {
	return page
		.getByTestId('pixonaut-looks-theme')
		.getByRole('radio', { name, exact: true });
}

function nameField(page: Page): Locator {
	return page.locator('#pixonaut-form-front').getByRole('textbox').first();
}

function pageField(page: Page): Locator {
	return page.locator('form.cart input[name="pixonaut_page"]').first();
}

/** The marked parts of the page shown, as HTML by name. */
function shownParts(page: Page): Promise<Record<string, string>> {
	return page.evaluate(() =>
		Object.fromEntries(
			Array.from(document.querySelectorAll('[data-pixonaut-page-part]')).map(
				(part) => [
					part.getAttribute('data-pixonaut-page-part'),
					part.outerHTML,
				],
			),
		),
	);
}

/** The marked parts of `url` as the server renders it for the browser. */
function renderedParts(
	page: Page,
	url: string,
): Promise<Record<string, string>> {
	return page.evaluate(async (address) => {
		const html = await (
			await fetch(address, { credentials: 'same-origin' })
		).text();
		const rendered = new DOMParser().parseFromString(html, 'text/html');
		return Object.fromEntries(
			Array.from(rendered.querySelectorAll('[data-pixonaut-page-part]')).map(
				(part) => [
					part.getAttribute('data-pixonaut-page-part'),
					part.outerHTML,
				],
			),
		);
	}, url);
}

async function openDesigner(page: Page, url: string): Promise<void> {
	await page.goto(url);
	await expect(nameField(page)).toBeVisible();
}

test('picking a theme turns the page into its page, as the server renders it, keeping the design', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInThemes(request, fake, baseURL ?? '', 'Switch');
	await switchInPlace(page, baseURL ?? '');
	await openDesigner(page, pages.hav);
	await nameField(page).fill('Ada');
	const loads: string[] = [];
	page.on('load', () => loads.push(page.url()));

	await tile(page, 'Arktis').click();

	await expect(page).toHaveURL(pages.arktis);
	await expect(page.locator('h1')).toContainText('Arktis');
	expect(await shownParts(page)).toEqual(
		await renderedParts(page, pages.arktis),
	);
	await expect(page).toHaveTitle(/Arktis/);
	await expect(pageField(page)).toHaveValue('arktis');
	await expect(nameField(page)).toHaveValue('Ada');
	expect(loads, 'the page was not loaded again').toEqual([]);
});

test('Back and Forward show the landed page and the picked one again', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInThemes(request, fake, baseURL ?? '', 'History');
	await switchInPlace(page, baseURL ?? '');
	await openDesigner(page, pages.hav);
	await tile(page, 'Arktis').click();
	await expect(page).toHaveURL(pages.arktis);
	await tile(page, 'Skogen').click();
	await expect(page).toHaveURL(pages.skog);

	await page.goBack();

	await expect(page).toHaveURL(pages.hav);
	await expect(page.locator('h1')).toContainText('Havet');
	await expect(tile(page, 'Havet')).toHaveAttribute('aria-checked', 'true');
	await expect(pageField(page)).toHaveValue('hav');

	await page.goForward();

	await expect(page).toHaveURL(pages.skog);
	await expect(page.locator('h1')).toContainText('Skogen');
	await expect(tile(page, 'Skogen')).toHaveAttribute('aria-checked', 'true');
	await expect(pageField(page)).toHaveValue('skog');
});

test('the last of rapid picks is the page shown', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInThemes(request, fake, baseURL ?? '', 'Rapid');
	await switchInPlace(page, baseURL ?? '');
	await openDesigner(page, pages.hav);
	// The first pick's page answers after the second's.
	await page.route(
		(url) => url.toString() === pages.arktis,
		async (route) => {
			await new Promise((resolve) => setTimeout(resolve, HELD_MS));
			await route.continue();
		},
	);

	const held = page.waitForResponse(pages.arktis);
	await tile(page, 'Arktis').click();
	await tile(page, 'Skogen').click();
	await held;

	await expect(page).toHaveURL(pages.skog);
	await expect(page.locator('h1')).toContainText('Skogen');
	await expect(pageField(page)).toHaveValue('skog');
	await expect(tile(page, 'Skogen')).toHaveAttribute('aria-checked', 'true');
});

test('a page address opens the designer in its theme', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInThemes(request, fake, baseURL ?? '', 'Entry');
	await switchInPlace(page, baseURL ?? '');

	await openDesigner(page, pages.arktis);

	await expect(tile(page, 'Arktis')).toHaveAttribute('aria-checked', 'true');
	await expect(pageField(page)).toHaveValue('arktis');
});

test('under a theme without the switch, a pick opens the page with the design carried over', async ({
	page,
	request,
	fake,
	baseURL,
}) => {
	const pages = await sellInThemes(request, fake, baseURL ?? '', 'Fallback');
	await openDesigner(page, pages.hav);
	await nameField(page).fill('Ada');

	await tile(page, 'Arktis').click();
	await page.waitForURL(pages.arktis);

	await expect(page.locator('h1')).toContainText('Arktis');
	await expect(tile(page, 'Arktis')).toHaveAttribute('aria-checked', 'true');
	await expect(nameField(page)).toHaveValue('Ada');
	await expect(pageField(page)).toHaveValue('arktis');
});
