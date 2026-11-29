import { FIXTURE } from '../../fake-pixonaut/src/fixture-ids';
import { expect, restUrl, test } from '../fixtures';
import { connectFixtureStore, PERSONALISED } from '../personalised';

/** The option the tee's print areas change with in this test. */
const VARIES_BY = 'Size';

/** The tee's front per size: each size prints at an area of its own. */
const FRONT_AREAS = [
	{
		row: { [VARIES_BY]: 'S' },
		widthMm: 280,
		heightMm: 360,
		usualWidthMm: 280,
		usualHeightMm: 360,
	},
	{
		row: { [VARIES_BY]: 'M' },
		widthMm: 330,
		heightMm: 420,
		usualWidthMm: 300,
		usualHeightMm: 360,
	},
];

/** The product's setup printed at `area`, as a variation of its own. */
function sizedAt(area: (typeof FRONT_AREAS)[number]) {
	const size = {
		widthMm: area.widthMm,
		heightMm: area.heightMm,
		label: `${area.widthMm} × ${area.heightMm} mm`,
	};
	return {
		...PERSONALISED,
		sides: PERSONALISED.sides.map((side) => ({ ...side, printSizes: [size] })),
	};
}

/** What the customer writes on the fixture tee's text layer. */
const SLOGAN = 'Sized by the opening size';

// The size is held back by holding WooCommerce's classic variation script,
// which the block themes' add-to-cart form does not load.
test.skip(
	({ theme }) => theme === 'twentytwentyfive',
	'the block form chooses its variation without that script',
);

test.beforeEach(async ({ request, baseURL }) => {
	await connectFixtureStore(request, baseURL ?? '');
});

test.afterEach(async ({ request }) => {
	await request.delete(restUrl('/pixonaut-e2e/v1/connection'));
});

test('a product opening on its default size proofs the design at that size', async ({
	page,
	request,
	fake,
}) => {
	const set = await fake.control.post(
		`/__fake/blanks/${FIXTURE.blank.tee}/areas`,
		{
			data: {
				areasVaryBy: [VARIES_BY],
				areas: { [FIXTURE.placement.front]: FRONT_AREAS },
			},
		},
	);
	expect(set.ok(), "the tee's areas vary by size").toBe(true);
	// The small size is the blank's first variant, the one the designer
	// starts on when nothing names another.
	const response = await request.post(restUrl('/pixonaut-e2e/v1/products'), {
		data: {
			name: `Default size ${Date.now()}`,
			pixonaut: PERSONALISED,
			variations: ['S', 'M'],
			default: 'S',
			overrides: {
				S: sizedAt(FRONT_AREAS[0]),
				M: sizedAt(FRONT_AREAS[1]),
			},
			variants: {
				S: FIXTURE.variant.teeWhiteS,
				M: FIXTURE.variant.teeWhiteM,
			},
		},
	});
	expect(response.status()).toBe(201);
	const { permalink } = await response.json();

	// WooCommerce's variation script held until the designer is drawn: the
	// designer mounts before the form holds the size it opens on.
	let release: () => void = () => undefined;
	const released = new Promise<void>((resolve) => {
		release = resolve;
	});
	await page.route('**/add-to-cart-variation*', async (route) => {
		await released;
		await route.continue();
	});
	// Not to its load, which waits for the held script.
	await page.goto(permalink, { waitUntil: 'commit' });
	await page.locator('.pixonaut-preview').first().scrollIntoViewIfNeeded();
	await expect(page.locator('.pixonaut-preview__frame').first()).toHaveClass(
		/is-drawn/,
	);
	release();
	await expect(page.locator('input[name="variation_id"]')).not.toHaveValue(
		/^0?$/,
	);
	await expect(page.locator('select[name="attribute_size"]')).toHaveValue('S');
	await page.getByRole('textbox', { name: /Slogan/ }).fill(SLOGAN);
	const proof = page.waitForRequest(
		(r) => r.method() === 'POST' && new URL(r.url()).pathname === '/v1/proofs',
	);
	await page
		.locator('form.cart')
		.getByRole('button', { name: /add to cart/i })
		.click();
	expect((await proof).postDataJSON()).toMatchObject({
		variant: FIXTURE.variant.teeWhiteS,
	});
});
