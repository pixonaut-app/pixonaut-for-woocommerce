// What `env:start` writes to .wp-env.override.json.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { MEMORY_LIMIT, overrideConfig } from '../../bin/wp-env-override.mjs';
import { BIN } from './support/scripts';

/** What `fakeConstants` returns, as far as the override is concerned. */
const CONSTANTS = { PIXONAUT_WC_API_BASE: 'http://localhost:8864' };
/** The constants the override writes: the fake's, and the memory limit. */
const WRITTEN = { ...CONSTANTS, WP_MEMORY_LIMIT: MEMORY_LIMIT };
const PINNED = 'https://downloads.wordpress.org/plugin/woocommerce.11.1.2.zip';

const { plugins } = JSON.parse(
	readFileSync(join(BIN, '..', '.wp-env.json'), 'utf8'),
);

describe('overrideConfig', () => {
	it('points the plugin at the fake and leaves the plugins alone by default', () => {
		expect(overrideConfig(CONSTANTS, '', '')).toEqual({
			config: WRITTEN,
		});
	});

	it('installs the given WooCommerce in place of the latest, keeping the other plugins', () => {
		const override = overrideConfig(CONSTANTS, PINNED, '');

		expect(override.config).toEqual(WRITTEN);
		expect(override.plugins).toEqual(
			plugins.map((source: string) =>
				source.includes('/woocommerce.') ? PINNED : source,
			),
		);
		expect(override.plugins).toContain(PINNED);
	});

	it("adds the compatibility tests' themes and builders on top of the lists", () => {
		const override = overrideConfig(CONSTANTS, '', '1');
		expect(override.plugins).toEqual(expect.arrayContaining(plugins));
		expect(override.plugins).toContain(
			'https://downloads.wordpress.org/plugin/elementor.zip',
		);
		expect(override.themes).toContain(
			'https://downloads.wordpress.org/theme/kadence.zip',
		);
		expect(new Set(override.themes).size).toBe(override.themes?.length);
	});

	it('raises the memory limit on every site', () => {
		expect(MEMORY_LIMIT).toMatch(/^\d+M$/);
		for (const [woocommerce, compat] of [
			['', ''],
			[PINNED, ''],
			['', '1'],
		]) {
			expect(
				overrideConfig(CONSTANTS, woocommerce, compat).config,
			).toStrictEqual(WRITTEN);
		}
	});
});
