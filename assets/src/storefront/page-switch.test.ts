// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { LooksState } from '../types/sdk';
import {
	CONTRACT_VERSION,
	googleTag,
	PageSwitch,
	type PageSwitchDeps,
	type PageSwitchSettings,
	pageLooks,
	readPageSwitch,
	restartGalleries,
	SETTINGS_ATTRIBUTE,
	SWAPPED_EVENT,
	takeCarried,
} from './page-switch';

const PRODUCT_ID = '7';

const THEMES = {
	hav: 'Havet',
	arktis: 'Arktis',
	skog: 'Skogen',
} as const;

type Theme = keyof typeof THEMES;

const url = (theme: Theme) =>
	new URL(`/produkt/${theme}-poster/`, window.location.href).toString();

function settings(theme: Theme, swap = true): PageSwitchSettings {
	return {
		version: CONTRACT_VERSION,
		swap,
		parts: ['title', 'summary', 'gallery'],
		page: `theme:${theme}`,
		item: { id: 'POSTER', name: 'Poster' },
		pages: (Object.keys(THEMES) as Theme[]).map((key) => ({
			key: `theme:${key}`,
			url: url(key),
			label: THEMES[key],
			name: `${THEMES[key]} – Poster`,
			theme: key,
		})),
	};
}

/** The product page of `theme`, as the server renders it. */
function render(theme: Theme, swap = true, parts = true): string {
	const name = `${THEMES[theme]} – Poster`;
	const json = JSON.stringify(settings(theme, swap)).replaceAll('"', '&quot;');
	return `<!DOCTYPE html><html><head><title>${name}</title>
<link rel="canonical" href="${url(theme)}">
<meta name="robots" content="${theme === 'hav' ? 'index' : 'noindex'}">
<meta property="og:title" content="${name}">
</head><body>
<script type="application/ld+json">{"name":"${name}"}</script>
${parts ? `<h1 data-pixonaut-page-part="title">${name}</h1>` : ''}
<div data-pixonaut-page-part="summary"><p>About ${THEMES[theme]}</p></div>
<div data-pixonaut-page-part="gallery"><div class="pixonaut-preview" id="stage-${theme}" data-pixonaut-product="${PRODUCT_ID}"></div></div>
<form class="cart" action="${url(theme)}">
<div class="pixonaut-form" data-pixonaut-product="${PRODUCT_ID}"></div>
<select name="attribute_size"><option value="">Choose</option><option value="30x40">30x40</option><option value="50x70">50x70</option></select>
<input type="hidden" name="pixonaut_page" value="${theme}">
<span hidden ${SETTINGS_ATTRIBUTE}="${json}"></span>
</form></body></html>`;
}

function land(theme: Theme, swap = true): HTMLFormElement {
	const page = new DOMParser().parseFromString(
		render(theme, swap),
		'text/html',
	);
	document.head.innerHTML = page.head.innerHTML;
	document.title = page.title;
	document.body.innerHTML = page.body.innerHTML;
	window.history.replaceState(null, '', url(theme));
	return document.querySelector('form') as HTMLFormElement;
}

function looks(theme: Theme): LooksState {
	return {
		theme,
		looks: (Object.keys(THEMES) as Theme[]).map((key) => ({
			key: `theme:${key}`,
			label: THEMES[key],
			theme: key,
			selected: key === theme,
			price: 0,
		})),
	};
}

type Deps = PageSwitchDeps & {
	fetchPage: ReturnType<typeof vi.fn>;
	navigate: ReturnType<typeof vi.fn>;
	track: ReturnType<typeof vi.fn>;
	showLook: ReturnType<typeof vi.fn>;
};

function deps(overrides: Partial<PageSwitchDeps> = {}): Deps {
	return {
		fetchPage: vi.fn(async (at: string) => {
			const theme = (Object.keys(THEMES) as Theme[]).find(
				(key) => url(key) === at,
			) as Theme;
			return render(theme);
		}),
		navigate: vi.fn(),
		track: vi.fn(),
		values: () => ({ front: { name: { text: 'Ada' } } }),
		showLook: vi.fn(async () => undefined),
		storage: window.sessionStorage,
		...overrides,
	} as Deps;
}

function start(theme: Theme, with_: Deps, swap = true): PageSwitch {
	const form = land(theme, swap);
	const pages = new PageSwitch(
		document,
		form,
		readPageSwitch(form) as PageSwitchSettings,
		with_,
	);
	pages.start();
	return pages;
}

/** Lets every pending fetch and swap run. */
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

const part = (name: string, root: ParentNode = document) =>
	root.querySelector(`[data-pixonaut-page-part="${name}"]`);

beforeEach(() => {
	window.sessionStorage.clear();
	vi.spyOn(window.history, 'pushState');
});

afterEach(() => {
	vi.restoreAllMocks();
});

describe('readPageSwitch', () => {
	it('reads the settings the form carries', () => {
		const form = land('hav');

		expect(readPageSwitch(form)?.page).toBe('theme:hav');
	});

	it('reads none of another version of the contract', () => {
		const form = land('hav');
		const element = form.querySelector(`[${SETTINGS_ATTRIBUTE}]`) as Element;
		element.setAttribute(
			SETTINGS_ATTRIBUTE,
			JSON.stringify({ ...settings('hav'), version: CONTRACT_VERSION + 1 }),
		);

		expect(readPageSwitch(form)).toBeNull();
	});
});

describe('pageLooks', () => {
	it('offers every page as a look by its key, and opens on the page shown', () => {
		expect(pageLooks(settings('arktis'), 'theme:arktis')).toEqual({
			looks: [
				{ key: 'theme:hav', label: 'Havet', theme: 'hav' },
				{ key: 'theme:arktis', label: 'Arktis', theme: 'arktis' },
				{ key: 'theme:skog', label: 'Skogen', theme: 'skog' },
			],
			look: { theme: 'arktis' },
		});
	});

	it('opens in the layout the product sells its pages in', () => {
		const laid = settings('arktis');
		laid.pages = laid.pages.map((page) => ({ ...page, layout: 'bror' }));

		const options = pageLooks(laid, 'theme:arktis');

		expect(options.look).toEqual({ theme: 'arktis', layout: 'bror' });
		expect(options.looks?.[0]).toEqual({
			key: 'theme:hav',
			label: 'Havet',
			theme: 'hav',
			layout: 'bror',
		});
	});

	it('offers no look on a product with one page, and opens in its look', () => {
		const one = settings('hav');
		one.pages = one.pages.slice(0, 1);

		expect(pageLooks(one, 'theme:hav')).toEqual({
			looks: [],
			look: { theme: 'hav' },
		});
	});
});

describe('PageSwitch', () => {
	it('turns the page into the look picked, as the server renders it', async () => {
		const given = deps();
		const swapped = vi.fn();
		document.addEventListener(SWAPPED_EVENT, swapped, { once: true });
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		await settle();

		const server = new DOMParser().parseFromString(
			render('arktis'),
			'text/html',
		);
		expect(part('title')?.outerHTML).toBe(part('title', server)?.outerHTML);
		expect(part('summary')?.outerHTML).toBe(part('summary', server)?.outerHTML);
		expect(document.title).toBe('Arktis – Poster');
		expect(
			document.querySelector('link[rel="canonical"]')?.getAttribute('href'),
		).toBe(url('arktis'));
		expect(
			document.querySelector('meta[name="robots"]')?.getAttribute('content'),
		).toBe('noindex');
		expect(document.querySelectorAll('meta[property="og:title"]')).toHaveLength(
			1,
		);
		expect(
			(
				document.querySelector(
					'input[name="pixonaut_page"]',
				) as HTMLInputElement
			).value,
		).toBe('arktis');
		expect(document.querySelector('form')?.getAttribute('action')).toBe(
			url('arktis'),
		);
		expect(pages.page).toBe('theme:arktis');
		expect(window.location.href).toBe(url('arktis'));
		expect(swapped).toHaveBeenCalledOnce();
		expect(swapped.mock.calls[0]?.[0].detail).toEqual({
			page: 'theme:arktis',
			url: url('arktis'),
			parts: ['title', 'summary'],
		});
	});

	it('keeps the part the designer draws in', async () => {
		const pages = start('hav', deps());
		const stage = document.querySelector('.pixonaut-preview');

		pages.shown(looks('arktis'));
		await settle();

		expect(document.querySelector('.pixonaut-preview')).toBe(stage);
		expect(stage?.id).toBe('stage-hav');
	});

	it('adds a history entry for the first page shown, and replaces it after', async () => {
		const pages = start('hav', deps());

		pages.shown(looks('arktis'));
		await settle();
		pages.shown(looks('skog'));
		await settle();

		expect(window.history.pushState).toHaveBeenCalledOnce();
		expect(window.location.href).toBe(url('skog'));
		expect(window.history.state.pixonautPage).toMatchObject({
			key: 'theme:skog',
			landed: false,
		});
	});

	it('shows the latest pick when an earlier one answers after it', async () => {
		let answerArctic: (html: string) => void = () => undefined;
		const given = deps({
			fetchPage: vi.fn((at: string) =>
				at === url('arktis')
					? new Promise<string>((resolve) => {
							answerArctic = resolve;
						})
					: Promise.resolve(render('skog')),
			),
		});
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		pages.shown(looks('skog'));
		await settle();
		answerArctic(render('arktis'));
		await settle();

		expect(part('title')?.textContent).toBe('Skogen – Poster');
		expect(pages.page).toBe('theme:skog');
		expect(window.history.pushState).toHaveBeenCalledOnce();
	});

	it('shows an entry page, choices and look again on Back and Forward', async () => {
		const given = deps();
		const pages = start('hav', given);
		const size = document.querySelector('select') as HTMLSelectElement;
		size.value = '30x40';
		size.dispatchEvent(new Event('change', { bubbles: true }));
		const landed = window.history.state;

		pages.shown(looks('arktis'));
		await settle();
		(document.querySelector('select') as HTMLSelectElement).value = '50x70';
		window.dispatchEvent(new PopStateEvent('popstate', { state: landed }));
		await settle();

		expect(pages.page).toBe('theme:hav');
		expect(part('title')?.textContent).toBe('Havet – Poster');
		expect((document.querySelector('select') as HTMLSelectElement).value).toBe(
			'30x40',
		);
		expect(given.showLook).toHaveBeenCalledWith('theme:hav');
	});

	it('shows the page of an entry the browser added for a link, by its address', async () => {
		const given = deps();
		const pages = start('hav', given);
		pages.shown(looks('arktis'));
		await settle();
		window.history.replaceState(null, '', `${url('hav')}#reviews`);
		window.dispatchEvent(new PopStateEvent('popstate', { state: null }));
		await settle();

		expect(pages.page).toBe('theme:hav');
		expect(part('title')?.textContent).toBe('Havet – Poster');
		expect(given.showLook).toHaveBeenCalledWith('theme:hav');
	});

	it('opens the page of an entry in its place when Back cannot fetch it', async () => {
		const given = deps();
		const pages = start('hav', given);
		const landed = window.history.state;
		pages.shown(looks('arktis'));
		await settle();
		given.fetchPage.mockRejectedValue(new Error('offline'));
		window.dispatchEvent(new PopStateEvent('popstate', { state: landed }));
		await settle();

		expect(given.navigate).toHaveBeenCalledWith(url('hav'), true);
	});

	it('puts the structured data of the new page in place of the old, wherever it is', async () => {
		const pages = start('hav', deps());

		pages.shown(looks('arktis'));
		await settle();

		const data = Array.from(
			document.querySelectorAll('script[type="application/ld+json"]'),
		).map((tag) => tag.textContent);
		expect(data).toEqual(['{"name":"Arktis – Poster"}']);
	});

	it('adds an entry again for a pick made on the landed page after Back', async () => {
		const pages = start('hav', deps());
		const landed = window.history.state;
		pages.shown(looks('arktis'));
		await settle();
		window.dispatchEvent(new PopStateEvent('popstate', { state: landed }));
		await settle();

		pages.shown(looks('skog'));
		await settle();

		expect(window.history.pushState).toHaveBeenCalledTimes(2);
	});

	it('names each page shown to analytics once, and each pick', async () => {
		const given = deps();
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		await settle();
		pages.shown(looks('hav'));
		await settle();
		pages.shown(looks('arktis'));
		await settle();

		expect(given.track.mock.calls.map(([event]) => event)).toEqual([
			'select_item_variant',
			'view_item',
			'select_item_variant',
			'view_item',
			'select_item_variant',
		]);
		expect(given.track.mock.calls[0]?.[1]).toEqual({
			items: [
				{
					item_id: 'POSTER',
					item_name: 'Arktis – Poster',
					item_variant: 'Arktis',
				},
			],
		});
	});

	it('moves once for a look the designer tells of twice', async () => {
		const given = deps();
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		pages.shown(looks('arktis'));
		await settle();

		expect(given.fetchPage).toHaveBeenCalledOnce();
		expect(
			given.track.mock.calls.filter(
				([event]) => event === 'select_item_variant',
			),
		).toHaveLength(1);
	});

	it('stays on the page shown when its look is picked again before a move arrives', async () => {
		let answer: (html: string) => void = () => undefined;
		const given = deps({
			fetchPage: vi.fn(
				() =>
					new Promise<string>((resolve) => {
						answer = resolve;
					}),
			),
		});
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		pages.shown(looks('hav'));
		answer(render('arktis'));
		await settle();

		expect(pages.page).toBe('theme:hav');
		expect(part('title')?.textContent).toBe('Havet – Poster');
		expect(window.history.pushState).not.toHaveBeenCalled();
	});

	it('does nothing for the look of the page shown', async () => {
		const given = deps();
		const pages = start('hav', given);

		pages.shown(looks('hav'));
		await settle();

		expect(given.fetchPage).not.toHaveBeenCalled();
		expect(given.track).not.toHaveBeenCalled();
	});

	it('fetches a page ahead as the shopper points at its tile, once', async () => {
		const given = deps();
		const pages = start('hav', given);
		const tile = document.createElement('button');
		tile.dataset.look = 'theme:skog';
		document.querySelector('.pixonaut-form')?.append(tile);
		pages.prefetchFrom(document.querySelector('form') as HTMLElement);

		tile.dispatchEvent(new Event('pointerover', { bubbles: true }));
		tile.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
		pages.shown(looks('skog'));
		await settle();

		expect(given.fetchPage).toHaveBeenCalledOnce();
		expect(pages.page).toBe('theme:skog');
	});

	it('opens the page instead under a theme without the switch, carrying the design', async () => {
		const given = deps();
		const pages = start('hav', given, false);
		(document.querySelector('select') as HTMLSelectElement).value = '50x70';

		pages.shown(looks('arktis'));
		await settle();

		expect(given.fetchPage).not.toHaveBeenCalled();
		expect(given.navigate).toHaveBeenCalledWith(url('arktis'), false);
		expect(takeCarried(window.sessionStorage, 'theme:arktis')).toEqual({
			page: 'theme:arktis',
			values: { front: { name: { text: 'Ada' } } },
			choices: { attribute_size: '50x70' },
		});
		expect(takeCarried(window.sessionStorage, 'theme:arktis')).toBeUndefined();
	});

	it('opens the page instead when it marks other parts', async () => {
		const given = deps({
			fetchPage: vi.fn(async () => render('arktis', true, false)),
		});
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		await settle();

		expect(given.navigate).toHaveBeenCalledWith(url('arktis'), false);
		expect(part('title')?.textContent).toBe('Havet – Poster');
	});

	it('opens the page instead when it cannot be fetched', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => undefined);
		const given = deps({
			fetchPage: vi.fn(async () => Promise.reject(new Error('offline'))),
		});
		const pages = start('hav', given);

		pages.shown(looks('arktis'));
		await settle();

		expect(given.navigate).toHaveBeenCalledWith(url('arktis'), false);
	});

	it('leaves a design carried over for another page where it is', () => {
		window.sessionStorage.setItem(
			'pixonaut-page-carry',
			JSON.stringify({ page: 'theme:skog', values: {}, choices: {} }),
		);

		expect(takeCarried(window.sessionStorage, 'theme:hav')).toBeUndefined();
	});
});

describe('restartGalleries', () => {
	it('sets up the WooCommerce gallery in a part put in place', () => {
		const part = document.createElement('div');
		part.innerHTML = '<div class="woocommerce-product-gallery"></div>';
		const gallery = part.firstElementChild as Element;
		const calls: unknown[][] = [];
		const jQuery = (element: Element) => ({
			trigger: (event: string) => calls.push([event, element]),
			wc_product_gallery: (params: unknown) =>
				calls.push(['wc_product_gallery', element, params]),
		});

		restartGalleries(
			{ jQuery, wc_single_product_params: { zoom: true } } as unknown as Window,
			[part],
		);

		expect(calls).toEqual([
			['wc-product-gallery-before-init', gallery],
			['wc_product_gallery', gallery, { zoom: true }],
			['wc-product-gallery-after-init', gallery],
		]);
	});
});

describe('googleTag', () => {
	it('tells gtag, when the page has it', () => {
		const gtag = vi.fn();
		googleTag({ gtag } as unknown as Window)('view_item', { items: [] });

		expect(gtag).toHaveBeenCalledWith('event', 'view_item', { items: [] });
	});

	it('pushes to the data layer without gtag', () => {
		const dataLayer: unknown[] = [];
		googleTag({ dataLayer } as unknown as Window)('view_item', { items: [] });

		expect(dataLayer).toEqual([
			{ ecommerce: null },
			{ event: 'view_item', ecommerce: { items: [] } },
		]);
	});

	it('tells nothing without the shopper’s consent to statistics', () => {
		const gtag = vi.fn();
		googleTag({
			gtag,
			wp_has_consent: () => false,
		} as unknown as Window)('view_item', { items: [] });

		expect(gtag).not.toHaveBeenCalled();
	});
});
