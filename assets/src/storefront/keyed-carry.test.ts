import { describe, expect, it, vi } from 'vitest';
import type { PixonautDesigner } from '../types/sdk';
import { KeyedCarry } from './keyed-carry';

type Layer = { id: string; props: Record<string, { fieldKey?: string }> };

/** A side's designer on a template of `layers`, whose values start at the
 *  template's `own` and tell `onChange` of each write, as the SDK's do. */
function side(layers: Layer[], own: Record<string, unknown> = {}) {
	const values = new Map<string, unknown>(Object.entries(own));
	let onChange: () => void = () => undefined;
	const designer = {
		getTemplate: () => ({ layers }),
		getValue: (layerId: string, prop: string) =>
			values.get(`${layerId}:${prop}`),
		setValue: vi.fn((layerId: string, prop: string, value: unknown) => {
			values.set(`${layerId}:${prop}`, value);
			onChange();
		}),
	};
	return {
		designer: designer as unknown as PixonautDesigner & {
			setValue: typeof designer.setValue;
		},
		/** The customer writes in this side's form. */
		type(layerId: string, prop: string, value: unknown) {
			values.set(`${layerId}:${prop}`, value);
			onChange();
		},
		listen(handler: () => void) {
			onChange = handler;
		},
		value: (layerId: string, prop: string) => values.get(`${layerId}:${prop}`),
	};
}

const motif = (id: string): Layer => ({
	id,
	props: { src: { fieldKey: 'motiv' } },
});

/** Two sides carried between, each telling the carry of its changes. */
function twoSides(
	front = side([motif('front-motif')], { 'front-motif:src': 'sloth' }),
	back = side([motif('back-motif')], { 'back-motif:src': 'sloth' }),
) {
	const designers = new Map<string, PixonautDesigner>();
	const carry = new KeyedCarry(
		(name) => designers.get(name),
		() => [...designers.keys()],
	);
	const mount = (name: string, mounted: ReturnType<typeof side>) => {
		mounted.listen(() => carry.changed(name));
		designers.set(name, mounted.designer);
		carry.mounted(name);
	};
	return { front, back, designers, carry, mount };
}

describe('KeyedCarry', () => {
	it('gives the other sides a value the customer picks on one, by field key', () => {
		const { front, back, mount } = twoSides();
		mount('front', front);
		mount('back', back);

		front.type('front-motif', 'src', 'dinosaur');

		expect(back.value('back-motif', 'src')).toBe('dinosaur');
		expect(back.designer.setValue).toHaveBeenCalledTimes(1);
	});

	it('does not write a side back the value it just carried from', () => {
		const { front, back, mount } = twoSides();
		mount('front', front);
		mount('back', back);

		front.type('front-motif', 'src', 'dinosaur');

		expect(front.designer.setValue).not.toHaveBeenCalled();
	});

	it('leaves the other sides as they are when a field without a key changes', () => {
		const front = side(
			[motif('front-motif'), { id: 'name', props: { content: {} } }],
			{
				'front-motif:src': 'sloth',
			},
		);
		const back = side([motif('back-motif')], { 'back-motif:src': 'unicorn' });
		const { mount } = twoSides(front, back);
		mount('front', front);
		mount('back', back);

		front.type('name', 'content', 'Alva');

		// The back's own start stays: only a keyed value the customer gave carries.
		expect(back.value('back-motif', 'src')).toBe('unicorn');
		expect(back.designer.setValue).not.toHaveBeenCalled();
	});

	it('gives a side mounted later the keyed values the customer gave before', () => {
		const { front, back, mount } = twoSides();
		mount('front', front);
		front.type('front-motif', 'src', 'dinosaur');

		mount('back', back);

		expect(back.value('back-motif', 'src')).toBe('dinosaur');
	});

	it('skips a side whose template has no field of the key', () => {
		const back = side([{ id: 'greeting', props: { content: {} } }]);
		const { front, mount } = twoSides(undefined, back);
		mount('front', front);
		mount('back', back);

		front.type('front-motif', 'src', 'dinosaur');

		expect(back.designer.setValue).not.toHaveBeenCalled();
	});

	it('keeps carrying to the other sides when one refuses the value', () => {
		const third = side([motif('third-motif')], { 'third-motif:src': 'sloth' });
		const { front, back, mount } = twoSides();
		mount('front', front);
		mount('back', back);
		mount('third', third);
		back.designer.setValue.mockImplementationOnce(() => {
			throw new TypeError('setValue');
		});
		const error = vi
			.spyOn(console, 'error')
			.mockImplementation(() => undefined);

		front.type('front-motif', 'src', 'dinosaur');

		expect(third.value('third-motif', 'src')).toBe('dinosaur');
		expect(error).toHaveBeenCalled();
		error.mockRestore();
	});

	it("does not take a value a side refused for the customer's at its next change", () => {
		const back = side(
			[motif('back-motif'), { id: 'name', props: { content: {} } }],
			{ 'back-motif:src': 'sloth' },
		);
		const { front, mount } = twoSides(undefined, back);
		mount('front', front);
		mount('back', back);
		back.designer.setValue.mockImplementationOnce(() => {
			throw new TypeError('setValue');
		});
		const error = vi
			.spyOn(console, 'error')
			.mockImplementation(() => undefined);

		front.type('front-motif', 'src', 'dinosaur');
		back.type('name', 'content', 'Alva');

		expect(front.value('front-motif', 'src')).toBe('dinosaur');
		expect(front.designer.setValue).not.toHaveBeenCalled();
		error.mockRestore();
	});

	it('compares values by what they hold, not by identity', () => {
		const picture = { assetId: 'up_1' };
		const front = side([motif('front-motif')], { 'front-motif:src': picture });
		const back = side([motif('back-motif')], {
			'back-motif:src': { assetId: 'up_1' },
		});
		const { mount } = twoSides(front, back);
		mount('front', front);
		mount('back', back);

		front.type('front-motif', 'src', { assetId: 'up_2' });

		expect(back.value('back-motif', 'src')).toEqual({ assetId: 'up_2' });
		front.type('front-motif', 'src', { assetId: 'up_2' });
		expect(back.designer.setValue).toHaveBeenCalledTimes(1);
	});
});
