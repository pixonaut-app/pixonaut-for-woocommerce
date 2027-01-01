// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { initThemeScreen } from './theme-screen';
import type { ChosenAttachment } from './wp-media';

const FIELD = `
	<div class="pixonaut-theme-picture">
		<input type="hidden" class="pixonaut-theme-picture__id" value="" />
		<img class="pixonaut-theme-picture__preview" src="" hidden />
		<button type="button" class="pixonaut-theme-picture__choose" data-frame-title="Choose" data-frame-button="Use">Choose picture</button>
		<button type="button" class="pixonaut-theme-picture__remove" hidden>Remove picture</button>
	</div>`;

const CHOSEN_ID = 41;

function field(): {
	id: HTMLInputElement;
	preview: HTMLImageElement;
	remove: HTMLElement;
} {
	const get = <T extends Element>(selector: string): T => {
		const element = document.querySelector<T>(selector);
		if (!element) {
			throw new Error(`No ${selector}`);
		}
		return element;
	};
	return {
		id: get('.pixonaut-theme-picture__id'),
		preview: get('.pixonaut-theme-picture__preview'),
		remove: get('.pixonaut-theme-picture__remove'),
	};
}

/** A media library that chooses `chosen` as soon as it opens. */
function library(chosen: ChosenAttachment): ReturnType<typeof vi.fn> {
	const media = vi.fn(() => {
		let select = (): void => {};
		return {
			on: (_event: 'select', handler: () => void) => {
				select = handler;
			},
			open: () => select(),
			state: () => ({
				get: () => ({ first: () => ({ toJSON: () => chosen }) }),
			}),
		};
	});
	window.wp = { media };
	return media;
}

initThemeScreen(document);

afterEach(() => {
	document.body.innerHTML = '';
	delete window.wp;
});

describe('the theme picture field', () => {
	it('keeps the picture chosen in the media library and previews its thumbnail', () => {
		document.body.innerHTML = FIELD;
		const media = library({
			id: CHOSEN_ID,
			url: 'full.jpg',
			sizes: { thumbnail: { url: 'thumb.jpg' } },
		});

		document
			.querySelector<HTMLElement>('.pixonaut-theme-picture__choose')
			?.click();

		expect(media).toHaveBeenCalledWith(
			expect.objectContaining({ library: { type: 'image' }, multiple: false }),
		);
		const { id, preview, remove } = field();
		expect(id.value).toBe(String(CHOSEN_ID));
		expect(preview.getAttribute('src')).toBe('thumb.jpg');
		expect(preview.hidden).toBe(false);
		expect(remove.hidden).toBe(false);
	});

	it('takes the picture off', () => {
		document.body.innerHTML = FIELD;
		library({ id: CHOSEN_ID, url: 'full.jpg' });
		document
			.querySelector<HTMLElement>('.pixonaut-theme-picture__choose')
			?.click();

		field().remove.click();

		const { id, preview, remove } = field();
		expect(id.value).toBe('');
		expect(preview.hidden).toBe(true);
		expect(remove.hidden).toBe(true);
	});
});
