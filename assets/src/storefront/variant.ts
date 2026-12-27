import type { PixonautDesigner } from '../types/sdk';
import type { PixonautSdk } from './sdk-loader';
import type { Variations } from './variations';

/**
 * The variant ref the designer shows, the one the order is placed with: on a
 * variable product the chosen variation's (none before one is chosen, or
 * when it has none); else the product's own, from the form container's
 * `data-pixonaut-variant` (none on a product without one).
 */
export function variantRef(
	container: HTMLElement,
	variations: Variations | null,
	id: string,
): string | undefined {
	if (variations === null) {
		const own = container.dataset.pixonautVariant;
		return own === '' ? undefined : own;
	}
	const variation = variations[id];
	return variation?.state === 'personalised' ? variation.variant : undefined;
}

/**
 * The variant each designer was told to show, by `initialVariant`,
 * `setVariant()` or the customer's pick in it. The SDK sizes a design on a
 * blank whose print areas change with an option by that variant alone: the
 * one it starts on when none is named is shown, not chosen, and a proof of
 * it prints at the blank's reference size.
 */
const named = new WeakMap<PixonautDesigner, string>();

/** Notes that `designer` was told to show variant `ref`. */
export function noteVariantNamed(
	designer: PixonautDesigner,
	ref: string,
): void {
	named.set(designer, ref);
}

/**
 * Shows variant `ref` in each designer that was not told to show it yet. False
 * once Pixonaut cannot show it (the SDK's `VariantUnavailableError`: an
 * unknown or retired variant); any other failure rejects. A variant no view
 * has a photo of is shown on the Design view.
 */
export async function showVariant(
	designers: Iterable<PixonautDesigner>,
	ref: string,
	sdk: PixonautSdk,
): Promise<boolean> {
	// The sides as they are now: one remounted meanwhile is not visited twice.
	for (const designer of [...designers]) {
		if (named.get(designer) === ref && designer.getVariant() === ref) {
			continue;
		}
		try {
			await designer.setVariant(ref);
			noteVariantNamed(designer, ref);
		} catch (error) {
			if (!(error instanceof sdk.VariantUnavailableError)) {
				throw error;
			}
			console.error(
				`Pixonaut: variant ${ref} cannot be shown (${error.reason}).`,
				error,
			);
			return false;
		}
	}
	return true;
}

/**
 * The variant a designer mounted without an `initialVariant` starts on: the
 * first it offers with a photo of its own, else the first, which a view
 * shows on another's photo in its place (`standIn`): a product may sell
 * only colours the blank has no photo of.
 */
export function startingVariant(
	designer: PixonautDesigner,
): string | undefined {
	const variants = designer.getVariants();
	return (variants.find((variant) => variant.hasPhoto) ?? variants[0])?.ref;
}
