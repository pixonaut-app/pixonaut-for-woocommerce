// Throwaway: the page survives a Store API quantity change and a sign-in on another device (persistent cart).
// Usage: node spike/run-persist.mjs <base-url>
import { chromium } from '@playwright/test';

const [base] = process.argv.slice(2);
const browser = await chromium.launch();
async function signedIn() {
	const page = await (await browser.newContext()).newPage();
	await page.goto(`${base}/wp-login.php`);
	await page.fill('#user_login', 'shopper');
	await page.fill('#user_pass', 'shopper');
	await page.click('#wp-submit');
	await page.waitForLoadState('networkidle');
	return page;
}
const api = (page, path, method = 'GET', body) =>
	page.evaluate(
		async ({ b, p, m, d }) => {
			const n = (await fetch(`${b}/?rest_route=/wc/store/v1/cart`)).headers.get('Nonce');
			const r = await fetch(`${b}/?rest_route=/wc/store/v1/${p}`, { method: m, headers: { Nonce: n, 'Content-Type': 'application/json' }, body: d ? JSON.stringify(d) : undefined });
			return r.json();
		},
		{ b: base, p: path, m: method, d: body },
	);
const a = await signedIn();
await api(a, 'cart/items', 'DELETE');
const added = await api(a, 'cart/add-item', 'POST', { id: 11, quantity: 1, pixonaut_page: 'arktis' });
const key = added.items[0].key;
const updated = await api(a, 'cart/update-item', 'POST', { key, quantity: 4 });
console.log('after update-item:', JSON.stringify(updated.items.map((i) => [i.name, i.quantity, i.permalink])));
const b = await signedIn();
const cart = await api(b, 'cart');
console.log('other device after sign-in:', JSON.stringify(cart.items.map((i) => [i.name, i.quantity, i.permalink])));
await api(b, 'cart/items', 'DELETE');
await browser.close();
