import type { Look, LooksOptions, LooksState } from '../types/sdk';
import { chosenValue, selectAttributes } from './variations';

/**
 * A product's pages, one per theme it sells (or per layout, on a product
 * whose templates have no themes), each at an address of its own. Picking
 * another theme in the designer turns the page into that theme's page in
 * place: its address is fetched, and the parts of it the WordPress theme
 * marks (`data-pixonaut-page-part`) replace this page's, with the head's
 * title, canonical, robots, alternates, social and structured data tags
 * and the form's page field. The designer and what the shopper entered
 * stay. A theme that does not declare the switch (`swap` false) has its
 * pages opened instead, what the shopper entered carried over in
 * `sessionStorage`.
 *
 * The first page shown in place adds a history entry, later ones replace
 * it, so Back returns to the page the shopper landed on and then to where
 * they came from; Back and Forward show each entry's page, variation
 * choices and look again.
 */

/** On an element of the product form, the switch's settings as JSON. */
export const SETTINGS_ATTRIBUTE = 'data-pixonaut-page-switch';

/** On a part of the product page the WordPress theme marks, its name. */
export const PART_ATTRIBUTE = 'data-pixonaut-page-part';

/** Dispatched on the document once another page's parts are in place. */
export const SWAPPED_EVENT = 'pixonaut:page-swapped';

/** The contract's version this script speaks (`PageSwitch::VERSION`). */
export const CONTRACT_VERSION = 1;

/** The form field naming the page an add to cart buys (`PageCheck::FIELD`). */
const PAGE_FIELD = 'pixonaut_page';

/** The key under which a page opened instead carries the design over. */
const CARRY_KEY = 'pixonaut-page-carry';

/** The designer's form container, in the product form. */
const FORM_SELECTOR = '.pixonaut-form';

/** What marks the designer inside a part: such a part is never replaced. */
const DESIGNER_SELECTOR = '.pixonaut-form, .pixonaut-preview';

/** The head's tags that differ between pages, replaced with the new page's. */
const HEAD_SELECTOR = [
	'link[rel="canonical"]',
	'link[rel="alternate"][hreflang]',
	'meta[name="robots"]',
	'meta[name="description"]',
	'meta[property^="og:"]',
	'meta[name^="twitter:"]',
].join(', ');

/** Structured data, in the head or the body (WooCommerce prints the
 *  product's in the footer): replaced with the new page's, but inside a
 *  part, which comes with its own. */
const DATA_SELECTOR = 'script[type="application/ld+json"]';

/** The pages fetched ahead, at most, kept for a pick. */
const FETCHED_PAGES = 8;

/** One page of the product the switch can show. */
export type SwitchPage = {
	key: string;
	url: string;
	/** The name of its theme or layout, which its look is picked by. */
	label: string;
	/** The page's own name, as its heading and analytics name it. */
	name: string;
	/** The look the product sells on the page: a theme's page names its
	 *  theme key and the layout the product sells it in (none where its
	 *  templates have no layouts), a layout's page its layout alone. */
	theme?: string;
	layout?: string;
};

/** What `PageSwitch::settings()` prints in the product form. */
export type PageSwitchSettings = {
	version: number;
	swap: boolean;
	parts: string[];
	page: string;
	item: { id: string; name: string };
	pages: SwitchPage[];
};

/** The variation choices the form holds, by field name. */
export type Choices = Record<string, string>;

/** What the history entry of a page holds. */
type EntryState = { key: string; choices: Choices; landed: boolean };

/** The key an entry's state keeps its page under, beside a theme's own. */
const ENTRY_KEY = 'pixonautPage';

/** What a page opened instead finds carried over. */
export type Carried = {
	page: string;
	values: Record<string, unknown>;
	choices: Choices;
};

export type PageSwitchDeps = {
	/** The page at `url`, as HTML. */
	fetchPage: (url: string) => Promise<string>;
	/** Opens `url` in place of this page; `replace` keeps history as it is. */
	navigate: (url: string, replace: boolean) => void;
	/** Analytics: `view_item`, `select_item_variant`. */
	track: (event: string, params: Record<string, unknown>) => void;
	/** What the shopper entered in each side, kept across a page opened instead. */
	values: () => Record<string, unknown>;
	/** Shows the look of `key` in the designer, as Back or Forward restores it. */
	showLook: (key: string) => Promise<void>;
	storage?: Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> | null;
};

/** The switch's settings in `root`; null without them, or for another
 *  version of the contract. */
export function readPageSwitch(root: ParentNode): PageSwitchSettings | null {
	const element = root.querySelector(`[${SETTINGS_ATTRIBUTE}]`);
	if (element === null) {
		return null;
	}
	try {
		const settings = JSON.parse(
			element.getAttribute(SETTINGS_ATTRIBUTE) ?? '',
		) as PageSwitchSettings;
		return settings?.version === CONTRACT_VERSION &&
			Array.isArray(settings.pages) &&
			settings.pages.some((page) => page.key === settings.page)
			? settings
			: null;
	} catch {
		return null;
	}
}

/** The looks the designer offers for `settings`' pages, each by its page
 *  key, and the look it opens in: the page `key`'s. A product with one page
 *  offers none: only its page's look is sold. */
export function pageLooks(
	settings: PageSwitchSettings,
	key: string,
): LooksOptions {
	const offered = settings.pages.length > 1 ? settings.pages : [];
	const looks: Look[] = offered.map((page) => ({
		key: page.key,
		label: page.label,
		...(page.theme === undefined ? {} : { theme: page.theme }),
		...(page.layout === undefined ? {} : { layout: page.layout }),
	}));
	const page = settings.pages.find((each) => each.key === key);
	return {
		looks,
		look: {
			...(page?.theme === undefined ? {} : { theme: page.theme }),
			...(page?.layout === undefined ? {} : { layout: page.layout }),
		},
	};
}

/** The page of the look the designer shows; undefined for none of them. */
export function pageOfLooks(
	pages: readonly SwitchPage[],
	state: LooksState,
): SwitchPage | undefined {
	return pages.find((page) =>
		page.theme !== undefined
			? page.theme === state.theme
			: page.layout !== undefined && page.layout === state.layout,
	);
}

/** The variation choices `form` holds, by field name. */
export function formChoices(form: HTMLFormElement | null): Choices {
	const choices: Choices = {};
	for (const field of Array.from(
		form?.querySelectorAll<HTMLInputElement | HTMLSelectElement>(
			'select, input',
		) ?? [],
	)) {
		if (field.name.startsWith('attribute_') && !(field.name in choices)) {
			choices[field.name] = chosenValue(form as HTMLFormElement, field.name);
		}
	}
	return choices;
}

/** What a page opened instead finds carried over for `page`, taken once. */
export function takeCarried(
	storage: PageSwitchDeps['storage'],
	page: string,
): Carried | undefined {
	try {
		const raw = storage?.getItem(CARRY_KEY);
		if (raw === null || raw === undefined) {
			return undefined;
		}
		storage?.removeItem(CARRY_KEY);
		const carried = JSON.parse(raw) as Carried;
		return carried?.page === page ? carried : undefined;
	} catch {
		return undefined;
	}
}

/** `url` with the query of `current` it lacks: the options a link chose. */
function withQuery(url: string, current: string): string {
	const next = new URL(url, current);
	for (const [name, value] of new URL(current).searchParams) {
		if (!next.searchParams.has(name)) {
			next.searchParams.set(name, value);
		}
	}
	return next.toString();
}

/**
 * The switch over one product form: `options()` for each mount, `shown()`
 * on each `looks` event of a designer, `prefetch()` on a look's tile.
 */
export class PageSwitch {
	private settings: PageSwitchSettings;

	/** Whether the history entry now is the page the shopper landed on. */
	private landed = true;

	/** Bumped by every move: a move later than another wins. */
	private moves = 0;

	/** The page the latest move is on its way to; null while none is. */
	private target: string | null = null;

	private readonly fetched = new Map<string, Promise<string>>();

	/** The pages shown in place, once each in analytics. */
	private readonly viewed = new Set<string>();

	constructor(
		private readonly document: Document,
		private readonly form: HTMLFormElement,
		settings: PageSwitchSettings,
		private readonly deps: PageSwitchDeps,
	) {
		this.settings = settings;
	}

	/** The page shown now. */
	get page(): string {
		return this.settings.page;
	}

	/** Records the landed page in its history entry and follows Back and
	 *  Forward, and the variation choices made on the page. */
	start(): void {
		const window = this.document.defaultView;
		this.write('replace', { landed: true });
		window?.addEventListener('popstate', (event) => {
			void this.restore(event.state);
		});
		this.form.addEventListener('change', () => {
			if (this.entry() !== undefined) {
				this.write('replace', { landed: this.landed });
			}
		});
	}

	/** The looks a designer mounts with: the page's pages, in its own. */
	options(): LooksOptions {
		return pageLooks(this.settings, this.settings.page);
	}

	/** A designer shows `state`: a look picked that is another page's turns
	 *  the page into it. */
	shown(state: LooksState): void {
		const page = pageOfLooks(this.settings.pages, state);
		if (page === undefined || page.key === (this.target ?? this.page)) {
			return;
		}
		this.deps.track('select_item_variant', this.item(page));
		if (page.key === this.page) {
			// Back to the page shown before the move under way arrived: it stays.
			this.moves++;
			this.target = null;
			return;
		}
		void this.go(page, true);
	}

	/** Fetches the page of look `key` ahead, as the shopper points at it. */
	prefetch(key: string): void {
		const page = this.settings.pages.find((each) => each.key === key);
		if (this.settings.swap && page !== undefined && page.key !== this.page) {
			void this.load(page.url).catch(() => undefined);
		}
	}

	/** Fetches the look tiles' pages ahead within `root` as the shopper
	 *  points at them or moves to them. */
	prefetchFrom(root: HTMLElement): void {
		const ahead = (event: Event) => {
			for (const target of event.composedPath()) {
				const key =
					target instanceof HTMLElement ? target.dataset.look : undefined;
				if (key !== undefined) {
					this.prefetch(key);
					return;
				}
			}
		};
		root.addEventListener('pointerover', ahead);
		root.addEventListener('focusin', ahead);
	}

	/** Shows `page` in place, or opens it; `pick` writes history. */
	private async go(page: SwitchPage, pick: boolean): Promise<boolean> {
		const move = ++this.moves;
		this.target = page.key;
		if (!this.settings.swap) {
			this.leave(page, !pick);
			return false;
		}
		let next: Document;
		try {
			next = new DOMParser().parseFromString(
				await this.load(page.url),
				'text/html',
			);
		} catch (error) {
			console.error('Pixonaut: the page could not be fetched.', error);
			if (move === this.moves) {
				this.leave(page, !pick);
			}
			return false;
		}
		if (move !== this.moves) {
			return false;
		}
		this.target = null;
		const settings = readPageSwitch(next);
		const parts = settings === null ? null : this.parts(next);
		if (settings === null || settings.page !== page.key || parts === null) {
			this.leave(page, !pick);
			return false;
		}
		const placed = parts.map(([here, there]) => {
			const part = this.document.importNode(there, true);
			here.replaceWith(part);
			return part;
		});
		restartGalleries(this.document.defaultView, placed);
		this.swapHead(next);
		this.swapData(next);
		this.swapForm(next);
		this.settings = settings;
		if (pick) {
			this.write(this.landed ? 'push' : 'replace', { landed: false }, page);
		}
		this.document.dispatchEvent(
			new CustomEvent(SWAPPED_EVENT, {
				detail: {
					page: page.key,
					url: page.url,
					parts: parts.map(([here]) => here.getAttribute(PART_ATTRIBUTE)),
				},
			}),
		);
		if (!this.viewed.has(page.key)) {
			this.viewed.add(page.key);
			this.deps.track('view_item', this.item(page));
		}
		return true;
	}

	/**
	 * Each part of this page beside its like in `next`, but one holding the
	 * designer; null when the two pages mark other parts, which the switch
	 * cannot put in place.
	 */
	private parts(next: Document): Array<[Element, Element]> | null {
		const pairs: Array<[Element, Element]> = [];
		for (const name of this.settings.parts) {
			const selector = `[${PART_ATTRIBUTE}="${CSS.escape(name)}"]`;
			const here = Array.from(this.document.querySelectorAll(selector));
			const there = Array.from(next.querySelectorAll(selector));
			if (here.length !== there.length) {
				return null;
			}
			here.forEach((part, index) => {
				const other = there[index];
				if (
					other !== undefined &&
					part.querySelector(DESIGNER_SELECTOR) === null
				) {
					pairs.push([part, other]);
				}
			});
		}
		return pairs;
	}

	private swapHead(next: Document): void {
		this.document.title = next.title;
		const head = this.document.head;
		const anchor = head.querySelector(HEAD_SELECTOR);
		const added = Array.from(next.head.querySelectorAll(HEAD_SELECTOR)).map(
			(tag) => this.document.importNode(tag, true),
		);
		if (anchor === null) {
			head.append(...added);
		} else {
			anchor.before(...added);
		}
		for (const tag of Array.from(head.querySelectorAll(HEAD_SELECTOR))) {
			if (!added.includes(tag)) {
				tag.remove();
			}
		}
	}

	private swapData(next: Document): void {
		const outside = (root: Document) =>
			Array.from(root.querySelectorAll(DATA_SELECTOR)).filter(
				(tag) => tag.closest(`[${PART_ATTRIBUTE}]`) === null,
			);
		const old = outside(this.document);
		const added = outside(next).map((tag) =>
			this.document.importNode(tag, true),
		);
		const [first] = old;
		if (first === undefined) {
			this.document.body.append(...added);
		} else {
			first.before(...added);
		}
		for (const tag of old) {
			tag.remove();
		}
	}

	/** The form buys the new page: its page field, action and settings. */
	private swapForm(next: Document): void {
		const product = this.form.querySelector<HTMLElement>(
			`${FORM_SELECTOR}[data-pixonaut-product]`,
		)?.dataset.pixonautProduct;
		const form = (
			(product === undefined
				? null
				: next.querySelector(
						`${FORM_SELECTOR}[data-pixonaut-product="${CSS.escape(product)}"]`,
					)) ?? next.querySelector(`[${SETTINGS_ATTRIBUTE}]`)
		)?.closest('form');
		if (!(form instanceof HTMLFormElement)) {
			return;
		}
		const values = Array.from(
			form.querySelectorAll<HTMLInputElement>(`input[name="${PAGE_FIELD}"]`),
		).map((field) => field.value);
		for (const [index, field] of Array.from(
			this.form.querySelectorAll<HTMLInputElement>(
				`input[name="${PAGE_FIELD}"]`,
			),
		).entries()) {
			field.value = values[index] ?? values[0] ?? field.value;
		}
		const action = form.getAttribute('action');
		if (action !== null) {
			this.form.setAttribute('action', action);
		}
		const settings = form.querySelector(`[${SETTINGS_ATTRIBUTE}]`);
		this.form
			.querySelector(`[${SETTINGS_ATTRIBUTE}]`)
			?.setAttribute(
				SETTINGS_ATTRIBUTE,
				settings?.getAttribute(SETTINGS_ATTRIBUTE) ?? '',
			);
	}

	/** Back or Forward to an entry: its page, choices and look. */
	private async restore(state: unknown): Promise<void> {
		const entry = (state as Record<string, unknown> | null)?.[ENTRY_KEY] as
			| EntryState
			| undefined;
		// An entry the browser added itself, for a link to a part of the page
		// (`#reviews`), has no state: its address says which page it is.
		const page =
			entry === undefined
				? this.pageAt(this.location())
				: this.settings.pages.find((each) => each.key === entry.key);
		if (page === undefined) {
			return;
		}
		this.landed = entry?.landed ?? true;
		if (page.key !== this.settings.page && !(await this.go(page, false))) {
			return;
		}
		if (entry !== undefined) {
			selectAttributes(this.form, entry.choices);
		}
		await this.deps.showLook(page.key).catch((error: unknown) => {
			console.error('Pixonaut: the look could not be shown again.', error);
		});
	}

	/** The page at `address`, whatever else its query or hash holds. */
	private pageAt(address: string): SwitchPage | undefined {
		const here = new URL(address);
		return this.settings.pages.find((page) => {
			const url = new URL(page.url, address);
			return (
				url.origin === here.origin &&
				url.pathname === here.pathname &&
				[...url.searchParams].every(
					([name, value]) => here.searchParams.get(name) === value,
				)
			);
		});
	}

	/** Opens `page` in place of this one, carrying the design over;
	 *  `replace` for Back or Forward, whose entry it takes. */
	private leave(page: SwitchPage, replace: boolean): void {
		const carried: Carried = {
			page: page.key,
			values: this.deps.values(),
			choices: formChoices(this.form),
		};
		try {
			this.deps.storage?.setItem(CARRY_KEY, JSON.stringify(carried));
		} catch (error) {
			console.error('Pixonaut: the design could not be carried over.', error);
		}
		this.deps.navigate(withQuery(page.url, this.location()), replace);
	}

	/** The page at `url`, fetched once: a failed fetch is tried again. */
	private load(url: string): Promise<string> {
		let page = this.fetched.get(url);
		if (page === undefined) {
			page = this.deps.fetchPage(url);
			this.fetched.set(url, page);
			page.catch(() => this.fetched.delete(url));
			if (this.fetched.size > FETCHED_PAGES) {
				const [oldest] = this.fetched.keys();
				if (oldest !== undefined) {
					this.fetched.delete(oldest);
				}
			}
		}
		return page;
	}

	/** Writes the history entry of the page shown, `page` when it moves. */
	private write(
		how: 'push' | 'replace',
		{ landed }: { landed: boolean },
		page?: SwitchPage,
	): void {
		const history = this.document.defaultView?.history;
		if (history === undefined) {
			return;
		}
		const state: Record<string, unknown> = {
			...(history.state ?? {}),
			[ENTRY_KEY]: {
				key: page?.key ?? this.settings.page,
				choices: formChoices(this.form),
				landed,
			} satisfies EntryState,
		};
		const url =
			page === undefined ? undefined : withQuery(page.url, this.location());
		if (how === 'push') {
			history.pushState({ [ENTRY_KEY]: state[ENTRY_KEY] }, '', url);
		} else {
			history.replaceState(state, '', url);
		}
		this.landed = landed;
	}

	private entry(): EntryState | undefined {
		return (
			this.document.defaultView?.history.state as Record<string, unknown> | null
		)?.[ENTRY_KEY] as EntryState | undefined;
	}

	private location(): string {
		return this.document.defaultView?.location.href ?? this.document.URL;
	}

	/** What analytics is told of `page`: no value the shopper entered. */
	private item(page: SwitchPage): Record<string, unknown> {
		return {
			items: [
				{
					item_id: this.settings.item.id,
					item_name: page.name,
					item_variant: page.label,
				},
			],
		};
	}
}

/** WooCommerce's product gallery, as its script sets it up on jQuery. */
const GALLERY_SELECTOR = '.woocommerce-product-gallery';

/** WooCommerce's gallery set up on an element, as jQuery wraps it. */
type GalleryJQuery = (element: Element) => {
	trigger(event: string, args: unknown[]): unknown;
	wc_product_gallery?: (params: unknown) => unknown;
};

/** Sets up WooCommerce's gallery in each part put in place, as its script
 *  sets up the galleries a page loads with. */
export function restartGalleries(
	window: Window | null,
	parts: readonly Element[],
): void {
	const page = window as {
		jQuery?: GalleryJQuery;
		wc_single_product_params?: unknown;
	} | null;
	const jQuery = page?.jQuery;
	if (jQuery === undefined) {
		return;
	}
	const params = page?.wc_single_product_params;
	for (const part of parts) {
		const galleries = [
			...(part.matches(GALLERY_SELECTOR) ? [part] : []),
			...Array.from(part.querySelectorAll(GALLERY_SELECTOR)),
		];
		for (const gallery of galleries) {
			jQuery(gallery).trigger('wc-product-gallery-before-init', [
				gallery,
				params,
			]);
			jQuery(gallery).wc_product_gallery?.(params);
			jQuery(gallery).trigger('wc-product-gallery-after-init', [
				gallery,
				params,
			]);
		}
	}
}

type AnalyticsWindow = Window & {
	gtag?: (...args: unknown[]) => void;
	dataLayer?: unknown[];
	wp_has_consent?: (category: string) => boolean;
};

/**
 * Tells the store's Google tag an event, through `gtag` when the page has
 * it, else its `dataLayer`; nothing without either, or when the WP Consent
 * API says the shopper has not consented to statistics. Consent Mode keeps
 * what `gtag` is told from being sent until they do.
 */
export function googleTag(window: AnalyticsWindow) {
	return (event: string, params: Record<string, unknown>): void => {
		if (
			typeof window.wp_has_consent === 'function' &&
			!window.wp_has_consent('statistics')
		) {
			return;
		}
		if (typeof window.gtag === 'function') {
			window.gtag('event', event, params);
		} else if (Array.isArray(window.dataLayer)) {
			// The previous event's ecommerce object is cleared first, as Google asks.
			window.dataLayer.push({ ecommerce: null });
			window.dataLayer.push({ event, ecommerce: params });
		}
	};
}

/** Fetches a page's HTML as the shopper's browser opens it. */
export async function fetchPage(url: string): Promise<string> {
	const response = await fetch(url, {
		credentials: 'same-origin',
		headers: { Accept: 'text/html' },
	});
	if (!response.ok) {
		throw new Error(`The page answered ${response.status}.`);
	}
	return response.text();
}
