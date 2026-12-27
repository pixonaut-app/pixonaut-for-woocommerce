import { describe, expect, it } from 'vitest';
import { startingVariant } from './variant';

function designer(variants: Array<{ ref: string; hasPhoto: boolean }>) {
	return { getVariants: () => variants } as unknown as Parameters<
		typeof startingVariant
	>[0];
}

describe('startingVariant', () => {
	it('is the first variant with a photo of its own', () => {
		expect(
			startingVariant(
				designer([
					{ ref: 'sand', hasPhoto: false },
					{ ref: 'grey', hasPhoto: true },
				]),
			),
		).toBe('grey');
	});

	it('is the first variant when none has a photo of its own, as each is shown on a stand-in', () => {
		expect(
			startingVariant(
				designer([
					{ ref: 'sand', hasPhoto: false },
					{ ref: 'navy', hasPhoto: false },
				]),
			),
		).toBe('sand');
	});

	it('is none for a product without variants', () => {
		expect(startingVariant(designer([]))).toBeUndefined();
	});
});
