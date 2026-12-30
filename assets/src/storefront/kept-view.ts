import type { PixonautDesigner } from '../types/sdk';

/** The view a designer showed, to show again in the one mounted after it. */
export type KeptView = {
	/** Its id, the stored view's own key. */
	viewId: string;
	/** Its place among the views the designer listed showing a photo; -1
	 *  when it is not one of them, as the artwork alone is not. */
	index: number;
};

/** The artwork's own view, which every blank has, by the id the SDK gives it. */
export const DESIGN_VIEW_ID = 'design';

type Views = Pick<PixonautDesigner, 'getView' | 'getViews'>;

/**
 * Whether `view` shows a photo: its own, or another's in its place, as a
 * colour with no photo of its own is shown on the view's main photo
 * (`standIn`). The SDK counts views this way (`showsPhoto`) for
 * `initialViewIndex`, so the place kept here is the place it opens on.
 */
export function showsPhoto(
	view: Pick<ReturnType<Views['getViews']>[number], 'hasPhoto' | 'standIn'>,
): boolean {
	return view.hasPhoto || view.standIn !== undefined;
}

/** The ids of the views `designer` lists showing a photo, in its order. */
function listed(designer: Views): string[] {
	return designer
		.getViews()
		.filter(showsPhoto)
		.map((view) => view.viewId);
}

/** The view `designer` shows; undefined when it shows none. */
export function shownViewOf(designer: Views): KeptView | undefined {
	const viewId = designer.getView();
	if (viewId === undefined) {
		return undefined;
	}
	return { viewId, index: listed(designer).indexOf(viewId) };
}

/** Whether `designer` lists the very view `kept` names, showing a photo. */
export function listsView(designer: Views, kept: KeptView): boolean {
	return listed(designer).includes(kept.viewId);
}
