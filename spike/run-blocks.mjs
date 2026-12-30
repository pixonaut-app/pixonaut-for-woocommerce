// Throwaway: drives the block storefront (cart, checkout, mini-cart) with two
// pages of one product in the cart, then places the order.
// Usage: node spike/run-blocks.mjs <base-url> <out-dir>
import { mkdirSync, writeFileSync } from 'node:fs';
import { chromium } from '@playwright/test';

const [base, out] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const PRODUCT = `${base}/?product=personlig-fodelsetavla`;
const log = (k, v) => {
	console.log(`${k}: ${typeof v === 'string' ? v : JSON.stringify(v)}`);
};

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

// Sign in as the shopper.
await page.goto(`${base}/wp-login.php`);
await page.fill('#user_login', 'shopper');
await page.fill('#user_pass', 'shopper');
await page.click('#wp-submit');
await page.waitForLoadState('networkidle');

// Empty the cart first.
const nonceOf = async () =>
	page.evaluate(async (b) => (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).headers.get('Nonce'), base);
await page.evaluate(
	async ({ b, n }) => fetch(`${b}/?rest_route=/wc/store/v1/cart/items`, { method: 'DELETE', headers: { Nonce: n } }),
	{ b: base, n: await nonceOf() },
);

// 1. Classic product form, page Havet, 30x40.
await page.goto(`${PRODUCT}&pixonaut_page=hav`);
await page.selectOption('select[name=attribute_storlek]', '30x40');
await page.evaluate(() => {
	const input = document.createElement('input');
	input.type = 'hidden';
	input.name = 'pixonaut_page';
	input.value = 'hav';
	document.querySelector('form.variations_form').append(input);
});
await page.waitForSelector('.single_add_to_cart_button:not(.disabled)');
await page.click('.single_add_to_cart_button');
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${out}/1-product-after-add.png`, fullPage: true });

// 2. Store API add-item, page Arktis, same variation.
const added = await page.evaluate(
	async ({ b, n }) => {
		const r = await fetch(`${b}/?rest_route=/wc/store/v1/cart/add-item`, {
			method: 'POST',
			headers: { Nonce: n, 'Content-Type': 'application/json' },
			body: JSON.stringify({ id: 10, quantity: 1, pixonaut_page: 'arktis' }),
		});
		return { status: r.status, body: await r.json() };
	},
	{ b: base, n: await nonceOf() },
);
log('store-api add-item status', added.status);
log('store-api add-item error', added.body.message ?? null);

// 3. Store API add-item without a page: refused?
const bare = await page.evaluate(
	async ({ b, n }) => {
		const r = await fetch(`${b}/?rest_route=/wc/store/v1/cart/add-item`, {
			method: 'POST',
			headers: { Nonce: n, 'Content-Type': 'application/json' },
			body: JSON.stringify({ id: 11, quantity: 1 }),
		});
		return { status: r.status, body: await r.json() };
	},
	{ b: base, n: await nonceOf() },
);
log('store-api add-item without page', `${bare.status} ${bare.body.code ?? ''} ${bare.body.message ?? ''}`);

// Store API cart.
const cart = await page.evaluate(async (b) => (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).json(), base);
writeFileSync(`${out}/store-api-cart.json`, JSON.stringify(cart, null, 2));
for (const item of cart.items) {
	log('store-api line', { key: item.key, name: item.name, permalink: item.permalink, item_data: item.item_data, variation: item.variation });
}

// 4. Cart block.
await page.goto(`${base}/?page_id=5`);
await page.waitForSelector('.wc-block-cart-items__row');
await page.screenshot({ path: `${out}/2-cart-block.png`, fullPage: true });
log(
	'cart block names',
	await page.$$eval('.wc-block-cart-items__row .wc-block-components-product-name', (els) =>
		els.map((e) => `${e.textContent} -> ${e.getAttribute('href')}`),
	),
);

// 5. Mini-cart block (header drawer).
await page.goto(`${base}/?product=personlig-fodelsetavla`);
await page.click('.wc-block-mini-cart__button');
await page.waitForSelector('.wc-block-mini-cart__drawer .wc-block-components-product-name, .wc-block-mini-cart__drawer .wc-block-cart-item__product a', { timeout: 15000 }).catch(() => {});
await page.waitForTimeout(1000);
await page.screenshot({ path: `${out}/3-mini-cart-block.png` });
log(
	'mini-cart block names',
	await page.$$eval('.wc-block-mini-cart__drawer .wc-block-components-product-name', (els) =>
		els.map((e) => `${e.textContent} -> ${e.getAttribute('href')}`),
	),
);

// 6. Checkout block, place the order.
await page.goto(`${base}/?page_id=6`);
await page.waitForSelector('.wc-block-components-order-summary-item');
const fill = async (sel, v) => {
	const f = page.locator(sel);
	if (await f.count()) await f.first().fill(v);
};
await fill('#email', 'shopper@example.test');
await fill('#shipping-first_name', 'Sam');
await fill('#shipping-last_name', 'Shopper');
await fill('#shipping-address_1', 'Storgatan 1');
await fill('#shipping-postcode', '11122');
await fill('#shipping-city', 'Stockholm');
await fill('#billing-first_name', 'Sam');
await fill('#billing-last_name', 'Shopper');
await fill('#billing-address_1', 'Storgatan 1');
await fill('#billing-postcode', '11122');
await fill('#billing-city', 'Stockholm');
await page.waitForTimeout(1500);
await page.screenshot({ path: `${out}/4-checkout-block.png`, fullPage: true });
log(
	'checkout block summary names',
	await page.$$eval('.wc-block-components-order-summary-item__description .wc-block-components-product-name', (els) =>
		els.map((e) => e.textContent),
	),
);
const cod = page.locator('input[value=cod]');
if (await cod.count()) await cod.check();
await page.click('.wc-block-components-checkout-place-order-button');
await page.waitForURL(/order-received/, { timeout: 30000 });
await page.waitForLoadState('networkidle');
await page.screenshot({ path: `${out}/5-order-received.png`, fullPage: true });
log('order received url', page.url());
log(
	'order received names',
	await page.$$eval('.woocommerce-table--order-details .product-name, .wc-block-order-confirmation-totals__product a, .wc-block-order-confirmation-totals__product', (els) =>
		els.map((e) => e.textContent.replace(/\s+/g, ' ').trim()),
	),
);

await browser.close();
