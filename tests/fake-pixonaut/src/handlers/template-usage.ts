// The template usage a store reports: per product, the template version each
// side sells and the layouts and themes it sells and excludes. Each listed
// product's report replaces the one before; one listed with no sides is
// dropped; one not listed keeps its own. The fake keeps them per store so a
// test can read what the store sent.
import { callerStore } from './connect';
import type { Handler } from './types';

type ReportedProduct = {
	storeProductId: string;
	sides: { side: string; templateId: string }[];
};

/** `PUT /v1/connect/template-usage`: the contract has already checked the
 *  body's shape. A side naming a version the workspace never published is
 *  refused `template_not_found`, naming it, and nothing is kept. */
export const reportTemplateUsage: Handler = (context) => {
	const store = callerStore(context);
	const { products } = context.body as { products: ReportedProduct[] };
	for (const product of products) {
		for (const { templateId } of product.sides) {
			const template = context.state.templates.get(templateId);
			if (template === undefined || template.tenantId !== store.tenantId) {
				return {
					status: 422,
					body: { error: 'template_not_found', templateId },
				};
			}
		}
	}
	for (const product of products) {
		if (product.sides.length === 0) {
			store.templateUsage.delete(product.storeProductId);
		} else {
			store.templateUsage.set(product.storeProductId, product);
		}
	}
	return { status: 204 };
};
