import type { APIRequestContext, Locator, Page } from '@playwright/test';
import { expect, restUrl, signIn, test } from '../fixtures';
import { openCheckouts, pay } from '../orders';
import {
	addToCartButton,
	connectFixtureStore,
	PERSONALISED,
} from '../personalised';
import { publish } from '../products';

/** Read by the e2e support mu-plugin: how many products a page of the shop
 *  lists for this browser context. */
const PER_PAGE_COOKIE = 'pixonaut_e2e_per_page';

/** The first configuration version with an option's own group. */
const SCHEMA_VERSION = 12;

/** Most digits of the clock a unique slug takes: attribute slugs are short. */
const SLUG_CLOCK_DIGITS = 8;

type SplitProducts = {
	poster: { id: number; permalink: string };
	vase: { id: number; permalink: string };
	/** The poster's featured image, then its gallery's. */
	images: number[];
	category: string;
	taxonomies: Record<'bild' | 'storlek', { id: number; taxonomy: string }>;
};

test.beforeEach(async ({ request, baseURL }) => {
	await connectFixtureStore(request, baseURL ?? '');
});

test.afterEach(async ({ request }) => {
	await request.delete(restUrl('/pixonaut-e2e/v1/connection'));
});

/** A poster listed once per picture, and a vase, in a category of their own;
 *  removed again after `run`. The designer's form holds both of the
 *  poster's options. */
async function withSplitProducts(
	request: APIRequestContext,
	run: (products: SplitProducts) => Promise<void>,
	{
		sizes,
		pictures,
	}: {
		/** The sizes list a card per value only while a filter chooses one. */
		sizes?: 'filtered';
		/** The poster's pictures are never drawn: its cards show its own images. */
		pictures?: 'held';
	} = {},
): Promise<void> {
	const key = String(Date.now()).slice(-SLUG_CLOCK_DIGITS);
	const config = (taxonomies: string[]) => ({
		...PERSONALISED,
		v: SCHEMA_VERSION,
		sides: PERSONALISED.sides.map((side) => ({
			...side,
			formGroups: {
				groups: [
					{
						id: 'options-front',
						title: 'Your poster',
						items: taxonomies.map((attribute) => ({ attribute })),
					},
				],
			},
		})),
	});
	const response = await request.post(
		restUrl('/pixonaut-e2e/v1/split-products'),
		{
			data: {
				key,
				pixonaut: config([`pa_bild${key}`, `pa_storlek${key}`]),
				...(sizes ? { sizes } : {}),
				...(pictures ? { pictures } : {}),
			},
		},
	);
	expect(response.status()).toBe(201);
	try {
		await run((await response.json()) as SplitProducts);
	} finally {
		await request.delete(restUrl('/pixonaut-e2e/v1/split-products'), {
			params: { key },
		});
	}
}

/** The listing's cards: a classic theme's and a Product Collection's. */
function cards(page: Page): Locator {
	return page.locator('main li.product');
}

/** "Showing 1–2 of 3 results": a classic theme prints it over and under
 *  the cards. */
function resultCount(page: Page): Locator {
	return page.locator('.woocommerce-result-count').first();
}

/** Each card's link to its product. */
async function cardLinks(page: Page): Promise<string[]> {
	return cards(page).evaluateAll((items) =>
		items.map(
			(item) => (item.querySelector('a[href]') as HTMLAnchorElement).href,
		),
	);
}

/** The name a global attribute goes by in an address: its slug, `pa_` off. */
function short(taxonomy: string): string {
	return taxonomy.replace(/^pa_/, '');
}

/** A link's query parameters naming an attribute: a custom one's field, or a global one's short name. */
function chosen(url: string): Record<string, string> {
	return Object.fromEntries(
		[...new URL(url).searchParams].filter(
			([name]) => name.startsWith('attribute_') || ATTRIBUTE_NAMES.has(name),
		),
	);
}

/** The short names of the attributes the specs make, filled as each makes them. */
const ATTRIBUTE_NAMES = new Set<string>();

test('a category lists a card per picture that opens with it chosen', async ({
	page,
	request,
}) => {
	await withSplitProducts(request, async ({ poster, category, taxonomies }) => {
		const picture = short(taxonomies.bild.taxonomy);
		const size = short(taxonomies.storlek.taxonomy);
		ATTRIBUTE_NAMES.add(picture).add(size);
		const pictureField = `attribute_${taxonomies.bild.taxonomy}`;
		const sizeField = `attribute_${taxonomies.storlek.taxonomy}`;

		await page.goto(category);
		await expect(cards(page)).toHaveCount(3);
		await expect(resultCount(page)).toContainText('3 results');
		// A Product Collection keys its cards by product; each card has its own.
		const keys = await cards(page).evaluateAll((items) =>
			items.map((item) => item.getAttribute('data-wp-key')).filter(Boolean),
		);
		expect(new Set(keys).size).toBe(keys.length);
		const links = await cardLinks(page);
		expect(links.map(chosen)).toEqual([
			{ [picture]: 'med-bild' },
			// Without a photo comes in 30x40 only, so its card chooses that too.
			{ [picture]: 'utan-bild', [size]: '30x40' },
			{},
		]);
		expect(new URL(links[0]).searchParams.get('product')).toBe(
			new URL(poster.permalink).searchParams.get('product'),
		);

		await cards(page).nth(1).locator('a[href]').first().click();
		const form = page.locator(
			'#pixonaut-form-front [data-testid="pixonaut-form"]',
		);
		await expect(form.locator(`select[name="${pictureField}"]`)).toHaveValue(
			'utan-bild',
		);
		await expect(form.locator(`select[name="${sizeField}"]`)).toHaveValue(
			'30x40',
		);

		await page.goBack();
		await cards(page).first().locator('a[href]').first().click();
		await expect(form.locator(`select[name="${pictureField}"]`)).toHaveValue(
			'med-bild',
		);
		// The card names no size: the page opens on the first variation sold
		// with the picture, so the form holds a whole choice.
		await expect(form.locator(`select[name="${sizeField}"]`)).toHaveValue(
			'30x40',
		);
	});
});

/** WordPress's sitemap of the cards' pages, on a site with plain permalinks. */
const CARD_SITEMAP = '/?sitemap=pixonautcards&paged=1';

/** The same sitemap as the plugin serves it, for an SEO plugin's index. */
const SERVED_CARD_SITEMAP = '/?pixonaut_wc_card_sitemap=1';

/** A page's canonical address, as its head names it. */
async function canonical(page: Page): Promise<string> {
	return (
		(await page.locator('link[rel="canonical"]').getAttribute('href')) ?? ''
	);
}

test('a card’s page names itself in its head, a size on top of it names the card, and the address follows the choice', async ({
	page,
	request,
	baseURL,
}) => {
	await withSplitProducts(request, async ({ poster, category, taxonomies }) => {
		const picture = short(taxonomies.bild.taxonomy);
		const size = short(taxonomies.storlek.taxonomy);
		ATTRIBUTE_NAMES.add(picture).add(size);
		const pictureField = `attribute_${taxonomies.bild.taxonomy}`;
		const sizeField = `attribute_${taxonomies.storlek.taxonomy}`;

		await page.goto(category);
		const card = (await cardLinks(page))[0];
		await cards(page).first().locator('a[href]').first().click();
		const form = page.locator(
			'#pixonaut-form-front [data-testid="pixonaut-form"]',
		);
		await expect(form.locator(`select[name="${pictureField}"]`)).toHaveValue(
			'med-bild',
		);
		expect(await canonical(page)).toBe(card);
		await expect(page).toHaveTitle(/Med bild/);
		await expect(page.locator('meta[property="og:url"]')).toHaveAttribute(
			'content',
			card,
		);
		await expect(page.locator('meta[property="og:title"]')).toHaveAttribute(
			'content',
			/Med bild/,
		);
		await expect(page.locator('meta[name="description"]')).toHaveAttribute(
			'content',
			/^Med bild/,
		);

		// The customer picks a size: the address follows, in place.
		const entries = await page.evaluate(() => history.length);
		await form.locator(`select[name="${sizeField}"]`).selectOption('50x70');
		await expect
			.poll(() => chosen(page.url()))
			.toEqual({ [picture]: 'med-bild', [size]: '50x70' });
		expect(await page.evaluate(() => history.length)).toBe(entries);

		// The address shared opens on the same choice, and names the card's page.
		const shared = page.url();
		await page.goto(shared);
		await expect(form.locator(`select[name="${sizeField}"]`)).toHaveValue(
			'50x70',
		);
		await expect(form.locator(`select[name="${pictureField}"]`)).toHaveValue(
			'med-bild',
		);
		expect(await canonical(page)).toBe(card);

		// The product's own address stays its own page.
		await page.goto(poster.permalink);
		expect(chosen(await canonical(page))).toEqual({});
		// WooCommerce 11.4 and later print the product's own Open Graph tags.
		const ogUrls = await page
			.locator('meta[property="og:url"]')
			.evaluateAll((tags) =>
				tags.map((tag) => (tag as HTMLMetaElement).content),
			);
		for (const url of ogUrls) {
			expect(chosen(url)).toEqual({});
		}

		// WordPress's sitemap, and the one the plugin serves for an SEO plugin's index.
		for (const address of [CARD_SITEMAP, SERVED_CARD_SITEMAP]) {
			const sitemap = await request.get(`${baseURL ?? ''}${address}`);
			expect(sitemap.status()).toBe(200);
			const listed = [
				...(await sitemap.text()).matchAll(/<loc>([^<]+)<\/loc>/g),
			]
				.map(([, location]) =>
					location.replaceAll('&amp;', '&').replaceAll('&#038;', '&'),
				)
				.filter(
					(location) =>
						new URL(location).searchParams.get('product') ===
						new URL(poster.permalink).searchParams.get('product'),
				);
			expect(listed.map(chosen)).toEqual([
				{ [picture]: 'med-bild' },
				{ [picture]: 'utan-bild', [size]: '30x40' },
			]);
		}
	});
});

test('sizes listed only while filtered make no cards until a filter chooses one, then the card of each picture with it', async ({
	page,
	request,
}) => {
	await withSplitProducts(
		request,
		async ({ category, taxonomies }) => {
			const picture = short(taxonomies.bild.taxonomy);
			const size = short(taxonomies.storlek.taxonomy);
			ATTRIBUTE_NAMES.add(picture).add(size);

			await page.goto(category);
			// Med bild and Utan bild, and the vase.
			await expect(cards(page)).toHaveCount(3);
			expect(
				(await cardLinks(page)).map(chosen).map((values) => values[picture]),
			).toEqual(['med-bild', 'utan-bild', undefined]);

			const filtered = new URL(category);
			filtered.searchParams.set(size, '30x40');
			// The vase has no size, so the filter leaves it out.
			await page.goto(filtered.toString());
			await expect(cards(page)).toHaveCount(2);
			expect((await cardLinks(page)).map(chosen)).toEqual([
				{ [picture]: 'med-bild', [size]: '30x40' },
				{ [picture]: 'utan-bild', [size]: '30x40' },
			]);

			filtered.searchParams.set(size, '50x70');
			await page.goto(filtered.toString());
			// Only Med bild is sold in 50x70.
			await expect(cards(page)).toHaveCount(1);
			expect((await cardLinks(page)).map(chosen)).toEqual([
				{ [picture]: 'med-bild', [size]: '50x70' },
			]);
		},
		{ sizes: 'filtered' },
	);
});

test('a filter by picture keeps that picture’s card', async ({
	page,
	request,
}) => {
	await withSplitProducts(request, async ({ category, taxonomies }) => {
		const picture = short(taxonomies.bild.taxonomy);
		ATTRIBUTE_NAMES.add(picture);
		const filtered = new URL(category);
		filtered.searchParams.set(picture, 'utan-bild');

		await page.goto(filtered.toString());

		await expect(cards(page)).toHaveCount(1);
		expect((await cardLinks(page)).map(chosen)).toEqual([
			expect.objectContaining({ [picture]: 'utan-bild' }),
		]);
	});
});

test('a product search lists a card per picture', async ({ page, request }) => {
	await withSplitProducts(request, async ({ poster }) => {
		const product = await request.get(
			restUrl(`/wc/store/v1/products/${poster.id}`),
		);
		const { name } = (await product.json()) as { name: string };
		const search = new URL(poster.permalink);
		search.search = new URLSearchParams({
			s: name,
			post_type: 'product',
		}).toString();

		await page.goto(search.toString());

		await expect(cards(page)).toHaveCount(2);
	});
});

test('the cards are counted and paged as products', async ({
	page,
	request,
	baseURL,
}) => {
	await page
		.context()
		.addCookies([{ name: PER_PAGE_COOKIE, value: '2', url: baseURL ?? '' }]);
	await withSplitProducts(request, async ({ category }) => {
		await page.goto(category);
		await expect(cards(page)).toHaveCount(2);
		await expect(resultCount(page)).toContainText(/1.2 of 3 results/);
		const first = await cardLinks(page);

		const second = new URL(category);
		second.searchParams.set('paged', '2');
		await page.goto(second.toString());
		await expect(cards(page)).toHaveCount(1);
		const rest = await cardLinks(page);
		expect(new Set([...first, ...rest]).size).toBe(3);
	});
});

test('related products show the poster once', async ({ page, request }) => {
	await withSplitProducts(request, async ({ poster, vase }) => {
		await page.goto(vase.permalink);
		const posterId = new URL(poster.permalink).searchParams.get('product');
		const posterCards = cards(page).filter({
			has: page.locator(`a[href*="product=${posterId}"]`),
		});
		await expect(posterCards).toHaveCount(1);
	});
});

/** A card's title: a classic theme's and a Product Collection's. */
function cardTitle(card: Locator): Locator {
	return card.locator('.woocommerce-loop-product__title, .wp-block-post-title');
}

/** A card's price: a classic theme's and a Product Collection's. */
function cardPrice(card: Locator): Locator {
	return card.locator('.price, .wc-block-components-product-price').first();
}

/** A card's image: a classic theme's and a Product Collection's. */
function cardImage(card: Locator): Locator {
	return card.locator('img').first();
}

test('a card shows its own title and image, set on the product, and its lowest price; a customer buys from it', async ({
	page,
	customer,
	request,
	baseURL,
	checkout,
}) => {
	// The product screen, a save, and a purchase.
	test.slow();
	// An unfiltered card shows its variation's flat picture once one is
	// drawn, over its own image; held, the cards show their own images.
	await withSplitProducts(
		request,
		async ({ poster, category, images }) => {
			const [featured, gallery] = images;
			const product = await request.get(
				restUrl(`/wc/store/v1/products/${poster.id}`),
			);
			const { name } = (await product.json()) as { name: string };

			// Unset, each card shows the product's title and image, and from
			// its own variations' lowest price.
			await customer.goto(category);
			const first = cards(customer).nth(0);
			const second = cards(customer).nth(1);
			await expect(cardTitle(first)).toHaveText(name);
			await expect(cardTitle(second)).toHaveText(name);
			await expect(cardImage(second)).toHaveAttribute(
				'src',
				new RegExp(`pixonaut-e2e-picture-${poster.id}-0`),
			);
			await expect(cardPrice(first)).toContainText(/From:.*19/);
			await expect(cardPrice(first)).not.toContainText('29');
			await expect(cardPrice(second)).toContainText('15');
			await expect(cardPrice(second)).not.toContainText('From');

			await signIn(page, baseURL ?? '');
			await page.goto(`/wp-admin/post.php?post=${poster.id}&action=edit`);
			await page.locator('li.attribute_tab a').click();
			const title = page.getByLabel('Title for “Utan bild”');
			if (!(await title.isVisible())) {
				// WooCommerce draws a saved attribute's row closed.
				await page
					.locator('.woocommerce_attribute')
					.filter({ has: title })
					.locator('h3')
					.click();
			}
			await title.fill('Safari without a photo');
			await page
				.getByRole('button', { name: 'Choose an image for “Utan bild”' })
				.click();
			const library = page.locator('.media-modal:visible');
			// WordPress opens a frame on Upload files when it has not loaded the library yet.
			await library.getByRole('tab', { name: 'Media Library' }).click();
			await library.locator(`li.attachment[data-id="${gallery}"]`).click();
			await library.getByRole('button', { name: 'Use this image' }).click();
			await expect(
				page.getByRole('button', { name: 'Remove the image for “Utan bild”' }),
			).toBeVisible();
			await publish(page);

			await customer.goto(category);
			await expect(cardTitle(first)).toHaveText(name);
			await expect(cardTitle(second)).toHaveText('Safari without a photo');
			await expect(cardImage(first)).toHaveAttribute(
				'src',
				new RegExp(`pixonaut-e2e-picture-${poster.id}-0`),
			);
			await expect(cardImage(second)).toHaveAttribute(
				'src',
				new RegExp(`pixonaut-e2e-picture-${poster.id}-1`),
			);
			expect(featured).not.toBe(gallery);

			await second.locator('a[href]').first().click();
			await expect(
				customer.locator('#pixonaut-form-front *').first(),
			).toBeVisible();
			await addToCartButton(customer).click();
			await expect(
				customer.getByText(/has been added to your cart/),
			).toBeVisible();
			await pay(customer, checkout, await openCheckouts(request));
			await expect(customer.getByText('Utan bild').first()).toBeVisible();
		},
		{ pictures: 'held' },
	);
});
