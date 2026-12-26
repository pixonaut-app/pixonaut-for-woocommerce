// An integrated printshop's catalogue, which a store browses and imports
// from with its integration key: a page of the products, each marked with the
// blank it was imported as, and an import that makes a blank of each
// product asked, or answers the one made before. An import is whole at once, or stays `importing` while the control API holds
// imports (`POST /__fake/catalogue/imports`) until it finishes it
// (`POST /__fake/blanks/finish-import`), as Pixonaut's background job does.
import {
	type Blank,
	type CatalogueProduct,
	CUSTOM_ADAPTER,
	type State,
} from '../state';
import { holds } from './catalogue';
import {
	callerOf,
	type Handler,
	type HandlerContext,
	type HandlerResult,
	refusal,
} from './types';

/** A page's size when the request names none, and the most it may name. */
const DEFAULT_LIMIT = 20;

const NOT_FOUND = refusal(404, 'not_found');

/** The tenant's integrated printshop the request names, or why not. */
function catalogueConnection(
	context: HandlerContext,
	id: string,
): { ok: true; id: string } | { ok: false; refused: HandlerResult } {
	const printshop = context.state.printshops.get(id);
	if (printshop?.tenantId !== callerOf(context).tenantId) {
		return { ok: false, refused: NOT_FOUND };
	}
	if (printshop.adapter === CUSTOM_ADAPTER) {
		return { ok: false, refused: refusal(409, 'not_a_catalogue') };
	}
	return { ok: true, id };
}

/** The blank `product` was last imported as through its connection, while
 *  it is not deleted. */
export function importedBlank(
	state: State,
	tenantId: string,
	product: Pick<CatalogueProduct, 'connectionId' | 'productId'>,
): Blank | undefined {
	return [...state.blanks.values()]
		.filter(
			(blank) =>
				blank.tenantId === tenantId &&
				blank.deletedAt === null &&
				blank.importedFrom?.connectionId === product.connectionId &&
				blank.importedFrom.productId === product.productId,
		)
		.sort((a, b) => b.createdAt - a.createdAt)[0];
}

/** `GET /v1/printshop-catalogue-products`. */
export const listCatalogueProducts: Handler = (context) => {
	const connection = catalogueConnection(
		context,
		context.query.get('connectionId') ?? '',
	);
	if (!connection.ok) {
		return connection.refused;
	}
	const { tenantId } = callerOf(context);
	const search = context.query.get('search');
	const limit = Number(context.query.get('limit') ?? DEFAULT_LIMIT);
	const offset = Number(context.query.get('offset') ?? 0);
	const all = [...context.state.catalogue.values()].filter(
		(product) => product.connectionId === connection.id,
	);
	const matching = all.filter((product) =>
		holds(product.name, search === '' ? null : search),
	);
	return {
		status: 200,
		body: {
			total: matching.length,
			catalogueTotal: all.length,
			searchComplete: true,
			searchedProducts: null,
			// The fake's printshop reads every category.
			unreadCategories: [],
			products: matching.slice(offset, offset + limit).map((product) => {
				const imported = importedBlank(context.state, tenantId, product);
				return {
					productId: product.productId,
					name: product.name,
					brand: product.brand,
					imageUrl: null,
					categoryId: null,
					holds: { colours: null, sizes: null, variants: product.variantCount },
					// The fake's printshop says no kind of product, as most do.
					productKind: null,
					// The fake's printshop tells no product's country of origin.
					madeIn: null,
					hasImportedBlank: imported !== undefined,
					importedBlankId: imported?.id ?? null,
				};
			}),
		},
	};
};

/** `POST /v1/blanks/from-catalogue`: each product imported as a blank of its
 *  own, each with its own result. */
export const importFromCatalogue: Handler = (context) => {
	const body = (context.body ?? {}) as {
		connectionId?: unknown;
		products?: { productId: string; name?: string }[];
	};
	const connection = catalogueConnection(
		context,
		typeof body.connectionId === 'string' ? body.connectionId : '',
	);
	if (!connection.ok) {
		return refusal(404, 'connection_not_found');
	}
	const { tenantId } = callerOf(context);
	const results = (body.products ?? []).map((asked) =>
		importProduct(context, tenantId, connection.id, asked),
	);
	return { status: 200, body: { results } };
};

/** One product's import and its result. */
function importProduct(
	context: HandlerContext,
	tenantId: string,
	connectionId: string,
	asked: { productId: string; name?: string },
): Record<string, unknown> {
	const { productId } = asked;
	// A product imported before is answered its blank, not a second one,
	// without asking the printshop.
	const imported = importedBlank(context.state, tenantId, {
		connectionId,
		productId,
	});
	if (imported !== undefined && imported.status !== 'failed') {
		return { productId, state: 'already_here', blankId: imported.id };
	}
	const product = context.state.catalogue.get(productId);
	if (product?.connectionId !== connectionId) {
		return {
			productId,
			state: 'refused',
			code: 'printshop_refused',
			reason: 'The printshop has no such product.',
		};
	}
	const name = asked.name ?? product.name;
	const taken = [...context.state.blanks.values()].some(
		(blank) =>
			blank.tenantId === tenantId &&
			blank.deletedAt === null &&
			blank.name === name,
	);
	if (taken) {
		return { productId, state: 'name_taken' };
	}
	const id = `blank_${product.productId}_${context.state.blanks.size + 1}`;
	const made = product.makes(id);
	if (made.placements.length === 0) {
		return {
			productId,
			state: 'refused',
			code: 'no_printable_placement',
			reason: 'The product has nothing to print on.',
		};
	}
	const now = context.clock.now();
	const held = context.state.catalogueImportsHeld;
	const blank: Blank = {
		id,
		tenantId,
		name,
		defaultPrintshopId: connectionId,
		partnerLocked: true,
		machineProfileId: null,
		// While importing, it has its name and nothing else yet.
		...(held
			? { categoryId: null, placements: [], axes: [], variants: [] }
			: made),
		createdAt: now,
		updatedAt: now,
		deletedAt: null,
		status: held ? 'importing' : 'ready',
		importedFrom: { connectionId, productId: product.productId },
	};
	context.state.blanks.set(id, blank);
	return { productId, state: 'started', blankId: id };
}
