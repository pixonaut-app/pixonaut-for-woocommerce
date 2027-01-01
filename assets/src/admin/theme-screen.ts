// The picture of a theme, on the screens that add and edit a value of the
// Theme attribute (pa_tema): chosen from the media library, or taken off.

import { domReady } from '../shared/dom-ready';
import './wp-media';

const FIELD_SELECTOR = '.pixonaut-theme-picture';

export const CHOOSE_SELECTOR = '.pixonaut-theme-picture__choose';

export const REMOVE_SELECTOR = '.pixonaut-theme-picture__remove';

/** The image size the chosen picture is previewed at, as the screen draws it. */
const PREVIEW_SIZE = 'thumbnail';

/** Sets the theme's picture, or takes it off with an id of 0. */
export function setThemePicture(field: Element, id: number, url = ''): void {
	const input = field.querySelector<HTMLInputElement>(
		'.pixonaut-theme-picture__id',
	);
	const preview = field.querySelector<HTMLImageElement>(
		'.pixonaut-theme-picture__preview',
	);
	const remove = field.querySelector<HTMLElement>(REMOVE_SELECTOR);
	if (!input) {
		return;
	}
	input.value = id > 0 ? String(id) : '';
	if (preview) {
		preview.src = url;
		preview.hidden = id < 1;
	}
	if (remove) {
		remove.hidden = id < 1;
	}
}

/** Opens the media library to choose the theme's picture. */
export function chooseThemePicture(button: HTMLElement): void {
	const field = button.closest(FIELD_SELECTOR);
	const media = window.wp?.media;
	if (!field || !media) {
		return;
	}
	const frame = media({
		title: button.dataset.frameTitle ?? '',
		button: { text: button.dataset.frameButton ?? '' },
		library: { type: 'image' },
		multiple: false,
	});
	frame.on('select', () => {
		const chosen = frame.state().get('selection').first().toJSON();
		setThemePicture(
			field,
			chosen.id,
			chosen.sizes?.[PREVIEW_SIZE]?.url ?? chosen.url,
		);
	});
	frame.open();
}

/** Handles the field's buttons. */
export function initThemeScreen(root: Document): void {
	root.addEventListener('click', (event) => {
		const target = event.target as Element | null;
		const choose = target?.closest<HTMLElement>(CHOOSE_SELECTOR);
		if (choose) {
			event.preventDefault();
			chooseThemePicture(choose);
			return;
		}
		const remove = target?.closest<HTMLElement>(REMOVE_SELECTOR);
		const field = remove?.closest(FIELD_SELECTOR);
		if (field) {
			event.preventDefault();
			setThemePicture(field, 0);
		}
	});
}

domReady(() => initThemeScreen(document));
