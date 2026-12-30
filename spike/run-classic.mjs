// Throwaway: classic cart, classic mini-cart (Storefront header), classic checkout.
// Usage: node spike/run-classic.mjs <base-url> <out-dir>
import { mkdirSync } from 'node:fs';
import { chromium } from '@playwright/test';

const [base, out] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const log = (k, v) => console.log(`${k}: ${typeof v === 'string' ? v : JSON.stringify(v)}`);
const PRODUCT = `${base}/?product=personlig-fodelsetavla`;
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

await page.goto(`${base}/wp-login.php`);
await page.fill('#user_login', 'shopper');
await page.fill('#user_pass', 'shopper');
await page.click('#wp-submit');
await page.waitForLoadState('networkidle');
const nonce = await page.evaluate(async (b) => (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).headers.get('Nonce'), base);
await page.evaluate(
	async ({ b, n }) => fetch(`${b}/?rest_route=/wc/store/v1/cart/items`, { method: 'DELETE', headers: { Nonce: n } }),
	{ b: base, n: nonce },
);

async function add(theme, size) {
	await page.goto(`${PRODUCT}&pixonaut_page=${theme}`);
	await page.selectOption('select[name=attribute_storlek]', size);
	await page.evaluate((t) => {
		const input = document.createElement('input');
		input.type = 'hidden';
		input.name = 'pixonaut_page';
		input.value = t;
		document.querySelector('form.variations_form').append(input);
	}, theme);
	await page.waitForSelector('.single_add_to_cart_button:not(.disabled)');
	await page.click('.single_add_to_cart_button');
	await page.waitForLoadState('networkidle');
}
await add('hav', '50x70');
await add('arktis', '50x70');
await add('hav', '50x70'); // same page and variation again: joins the first line?

await page.goto(`${base}/?page_id=16`);
await page.screenshot({ path: `${out}/9-classic-cart.png`, fullPage: true });
log(
	'classic cart lines',
	await page.$$eval('.woocommerce-cart-form__cart-item', (rows) =>
		rows.map((r) => `${r.querySelector('td.product-name').innerText.replace(/\s+/g, ' ').trim()} | qty ${r.querySelector('input.qty')?.value} -> ${r.querySelector('td.product-name a')?.getAttribute('href')}`),
	),
);
// Change a quantity on the classic cart and update: the line keeps its page?
await page.locator('.woocommerce-cart-form__cart-item input.qty').nth(1).fill('3');
await page.click('button[name=update_cart]');
await page.waitForLoadState('networkidle');
await page.waitForTimeout(1500);
log(
	'classic cart after qty update',
	await page.$$eval('.woocommerce-cart-form__cart-item', (rows) =>
		rows.map((r) => `${r.querySelector('td.product-name').innerText.replace(/\s+/g, ' ').trim()} | qty ${r.querySelector('input.qty')?.value}`),
	),
);

// Storefront header mini-cart (widget_shopping_cart).
await page.goto(PRODUCT);
await page.hover('.site-header-cart');
await page.waitForTimeout(800);
await page.screenshot({ path: `${out}/10-classic-mini-cart.png` });
log(
	'classic mini-cart names',
	await page.$$eval('.widget_shopping_cart .woocommerce-mini-cart-item', (els) => els.map((e) => e.innerText.replace(/\s+/g, ' ').trim())),
);

// Classic checkout.
await page.goto(`${base}/?page_id=17`);
await page.waitForSelector('#order_review .cart_item');
await page.waitForTimeout(1500);
log(
	'classic checkout review',
	await page.$$eval('#order_review .cart_item td.product-name', (els) => els.map((e) => e.innerText.replace(/\s+/g, ' ').trim())),
);
for (const [sel, v] of [
	['#billing_first_name', 'Sam'],
	['#billing_last_name', 'Shopper'],
	['#billing_address_1', 'Storgatan 1'],
	['#billing_postcode', '11122'],
	['#billing_city', 'Stockholm'],
	['#billing_email', 'shopper@example.test'],
	['#billing_phone', '0701234567'],
]) {
	if (await page.locator(sel).count()) await page.fill(sel, v);
}
await page.waitForTimeout(1500);
await page.locator('#payment_method_cod').check().catch(() => {});
await page.waitForTimeout(800);
await page.click('#place_order');
await page.waitForURL(/order-received/, { timeout: 30000 });
await page.screenshot({ path: `${out}/11-classic-order-received.png`, fullPage: true });
log('classic order received', page.url());
log(
	'classic order received names',
	await page.$$eval('.woocommerce-table--order-details td.product-name', (els) => els.map((e) => e.innerText.replace(/\s+/g, ' ').trim())),
);
await browser.close();
