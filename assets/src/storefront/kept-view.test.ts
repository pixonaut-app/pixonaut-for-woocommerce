import { describe, expect, it } from 'vitest';
import { listsView, shownViewOf, showsPhoto } from './kept-view';

function designer(
	shown: string | undefined,
	views: string[],
	hidden = '',
	standIn = '',
) {
	return {
		getView: () => shown,
		getViews: () =>
			views.map((viewId) => ({
				viewId,
				hasPhoto: viewId !== hidden && viewId !== standIn,
				...(viewId === standIn ? { standIn: { shows: {}, yours: {} } } : {}),
			})),
	} as unknown as Parameters<typeof shownViewOf>[0];
}

describe('shownViewOf', () => {
	it('names the view shown and its place among the views with a photo', () => {
		expect(
			shownViewOf(designer('wall', ['studio', 'gone', 'wall'], 'gone')),
		).toEqual({ viewId: 'wall', index: 1 });
	});

	it('gives a view that is not listed with a photo no place', () => {
		expect(shownViewOf(designer('design', ['studio', 'wall']))).toEqual({
			viewId: 'design',
			index: -1,
		});
	});

	it("counts a view showing another variant's photo in its place, as the SDK does", () => {
		expect(
			shownViewOf(designer('wall', ['front', 'back', 'wall'], '', 'back')),
		).toEqual({ viewId: 'wall', index: 2 });
	});

	it('names none for a designer that shows no view', () => {
		expect(shownViewOf(designer(undefined, []))).toBeUndefined();
	});
});

describe('showsPhoto', () => {
	it('is true for a photo of its own or a stand-in, false for neither', () => {
		expect(showsPhoto({ hasPhoto: true })).toBe(true);
		expect(
			showsPhoto({
				hasPhoto: false,
				standIn: {} as NonNullable<Parameters<typeof showsPhoto>[0]['standIn']>,
			}),
		).toBe(true);
		expect(showsPhoto({ hasPhoto: false })).toBe(false);
	});
});

describe('listsView', () => {
	const kept = { viewId: 'wall', index: 1 };

	it('is true for a designer that lists the view with a photo', () => {
		expect(listsView(designer('own_a', ['own_a', 'wall']), kept)).toBe(true);
	});

	it('is false without the view, or without its photo', () => {
		expect(listsView(designer('own_a', ['own_a', 'own_b']), kept)).toBe(false);
		expect(listsView(designer('own_a', ['own_a', 'wall'], 'wall'), kept)).toBe(
			false,
		);
	});
});
