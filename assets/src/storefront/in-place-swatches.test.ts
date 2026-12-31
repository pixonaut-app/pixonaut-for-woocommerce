// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ProductDesigner } from './designer';
import {
	fakeSdk,
	MOUNTS,
	pageDeps,
	productPage,
	TWO_SIDES,
} from './test-support';
import { VARIATION_SETTLE_MS } from './variations';

// A product with several sides keeps its variation fields where the theme
// printed them, above the sides' tabs: no one side's designer can draw them
// in its form. They are still drawn as swatches there, so an attribute whose
// values have pictures (a calendar's motif) shows them.

const VARIATIONS = {
	'11': {
		state: 'personalised',
		attributes: { attribute_size: 'S' },
		approvalMode: 'add_to_cart',
		sides: {
			front: { templateId: 'mini-tee@2', blankId: 'blank_tee' },
			back: { templateId: 'mini-tee@2', blankId: 'blank_tee' },
		},
	},
};

function started(mounts: object) {
	const page = productPage(mounts, { variations: VARIATIONS });
	const removed = vi.fn();
	const attributeSwatches = vi.fn((_part: HTMLElement) => removed);
	const sdk = fakeSdk();
	new ProductDesigner(page.container, {
		loadSdk: () => Promise.resolve(sdk.sdk),
		label: (key) => `label:${key}`,
		report: vi.fn(),
		attributeSwatches,
		...pageDeps(),
	}).start();
	return { ...page, attributeSwatches };
}

describe('the variation fields of a product with several sides', () => {
	// The form's choices settle on a timer: the fake clock runs it within the
	// test, and what is left is cleared before the page goes, so it never
	// fires on a torn-down document.
	beforeEach(() => {
		vi.useFakeTimers(); // fake-timer: the choices' settle timer
	});

	afterEach(() => {
		vi.clearAllTimers();
		vi.useRealTimers();
		vi.restoreAllMocks();
	});

	it('are drawn as swatches where the theme printed them', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => undefined);
		const page = started(TWO_SIDES);
		await vi.advanceTimersByTimeAsync(VARIATION_SETTLE_MS);

		expect(page.attributeSwatches).toHaveBeenCalledOnce();
		expect(page.attributeSwatches).toHaveBeenCalledWith(page.form);
	});

	it('are left to the designer to lend on a product with one side', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => undefined);
		const page = started(MOUNTS);
		await vi.advanceTimersByTimeAsync(VARIATION_SETTLE_MS);

		expect(page.attributeSwatches).not.toHaveBeenCalledWith(page.form);
	});
});
