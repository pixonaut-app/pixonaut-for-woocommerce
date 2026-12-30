// Throwaway: admin order screen (view, save), then order again as the shopper.
// Usage: node spike/run-admin-again.mjs <base-url> <out-dir> <order-id>
import { mkdirSync } from 'node:fs';
import { chromium } from '@playwright/test';

const [base, out, orderId] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const log = (k, v) => console.log(`${k}: ${typeof v === 'string' ? v : JSON.stringify(v)}`);
const browser = await chromium.launch();

async function login(user, pass) {
	const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
	const page = await context.newPage();
	await page.goto(`${base}/wp-login.php`);
	await page.fill('#user_login', user);
	await page.fill('#user_pass', pass);
	await page.click('#wp-submit');
	await page.waitForLoadState('networkidle');
	return page;
}

// Admin: the order screen, then Update with status Completed.
const admin = await login('admin', 'password');
await admin.goto(`${base}/wp-admin/admin.php?page=wc-orders&action=edit&id=${orderId}`);
await admin.waitForSelector('#order_line_items');
await admin.screenshot({ path: `${out}/6-admin-order.png`, fullPage: true });
log(
	'admin line names',
	await admin.$$eval('#order_line_items .item .name', (els) => els.map((e) => e.innerText.replace(/\s+/g, ' ').trim())),
);
await admin.selectOption('#order_status', 'wc-completed');
await admin.click('button.save_order');
await admin.waitForLoadState('networkidle');
log('admin saved', (await admin.locator('#message, .notice-success').first().innerText().catch(() => '')).trim());

// Shopper: My Account order view, then Order again.
const shopper = await login('shopper', 'shopper');
const nonce = await shopper.evaluate(async (b) => (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).headers.get('Nonce'), base);
await shopper.evaluate(
	async ({ b, n }) => fetch(`${b}/?rest_route=/wc/store/v1/cart/items`, { method: 'DELETE', headers: { Nonce: n } }),
	{ b: base, n: nonce },
);
await shopper.goto(`${base}/?page_id=7&view-order=${orderId}`);
await shopper.screenshot({ path: `${out}/7-my-account-order.png`, fullPage: true });
log(
	'my account names',
	await shopper.$$eval('.woocommerce-table--order-details td.product-name', (els) =>
		els.map((e) => `${e.innerText.replace(/\s+/g, ' ').trim()} -> ${e.querySelector('a')?.getAttribute('href')}`),
	),
);
await shopper.click('a.order-again, .order-again a');
await shopper.waitForLoadState('networkidle');
log('after order again url', shopper.url());
const cart = await shopper.evaluate(async (b) => (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).json(), base);
for (const item of cart.items) log('order-again store-api line', { name: item.name, permalink: item.permalink });
await shopper.goto(`${base}/?page_id=5`);
await shopper.waitForSelector('.wc-block-cart-items .wc-block-components-product-name');
await shopper.screenshot({ path: `${out}/8-cart-after-order-again.png`, fullPage: true });
log(
	'cart block names',
	await shopper.$$eval('.wc-block-cart-items .wc-block-components-product-name', (els) =>
		els.map((e) => `${e.textContent} -> ${e.getAttribute('href')}`),
	),
);
await browser.close();
