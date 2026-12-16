import { switchFrames, watchBoxes, watchSwitch } from '../designer-watch';
import { expect, test, usePlainPermalinks } from '../fixtures';

/** How late the page paints here: longer than a call from the test to the
 *  page and back takes. */
const LATE_FRAME_MS = 300;

test('a frame watch has the page as it stood before the test goes on', async ({
	page,
}) => {
	await page.goto('/');
	await page.evaluate((late) => {
		const next = window.requestAnimationFrame.bind(window);
		window.requestAnimationFrame = (callback) =>
			window.setTimeout(() => next(callback), late);
	}, LATE_FRAME_MS);

	await watchSwitch(page, 'front');
	expect((await switchFrames(page)).length).toBeGreaterThan(0);

	await watchBoxes(page, { page: 'body' });
	expect(
		await page.evaluate(
			() => (window as unknown as { samples: unknown[] }).samples.length,
		),
	).toBeGreaterThan(0);
});

test('the product screen’s editor does not resize itself once the page has loaded', async ({
	connectedStore: page,
	baseURL,
}) => {
	await usePlainPermalinks(page, baseURL);
	await page.goto('/wp-admin/post-new.php?post_type=product');

	// The class WordPress's script looks for to fit the editor to its text.
	await expect(page.locator('#postdivrich')).toBeVisible();
	await expect(page.locator('#postdivrich.wp-editor-expand')).toHaveCount(0);
});
