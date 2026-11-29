// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { drawAttributeSwatches } from './attribute-swatches';
import { balancedColumns, PICTURES_CLASS } from './picture-swatches';
import type { SwatchLooks } from './swatch-looks';

/** The motifs of a family calendar, each with its picture. */
const MOTIFS = [
	['sengangare', 'Sengångare'],
	['dinosaurier', 'Dinosaurier'],
	['rymden', 'Rymden'],
	['safari', 'Safari'],
	['skogens-djur', 'Skogens djur'],
	['nordisk-skog', 'Nordisk skog'],
] as const;

function calendarForm(): HTMLFormElement {
	const options = MOTIFS.map(
		([value, label]) => `<option value="${value}">${label}</option>`,
	).join('');
	document.body.innerHTML = `
		<form class="variations_form cart">
			<table class="variations"><tbody>
				<tr><th class="label"><label for="pa_format">Format</label></th><td class="value">
					<select id="pa_format" name="attribute_pa_format">
						<option value="">Choose an option</option>
						<option value="a4">A4</option>
						<option value="a3">A3</option>
					</select>
				</td></tr>
				<tr><th class="label"><label for="pa_motiv">Motiv</label></th><td class="value">
					<select id="pa_motiv" name="attribute_pa_motiv">
						<option value="">Choose an option</option>${options}
					</select>
				</td></tr>
			</tbody></table>
		</form>`;
	return document.querySelector('form') as HTMLFormElement;
}

const PICTURED: SwatchLooks = {
	attribute_pa_motiv: {
		names: false,
		looks: Object.fromEntries(
			MOTIFS.map(([value]) => [
				value,
				{ kind: 'image', url: `https://shop.example/${value}.png` },
			]),
		),
	},
};

describe('an attribute whose values have pictures', () => {
	it('draws them as picture tiles, each with its name under it', () => {
		const form = calendarForm();

		drawAttributeSwatches(form, PICTURED);

		const [format, motiv] = Array.from(
			form.querySelectorAll('.pixonaut-swatches'),
		);
		expect(format?.classList).not.toContain(PICTURES_CLASS);
		expect(motiv?.classList).toContain(PICTURES_CLASS);
		const names = Array.from(
			motiv?.querySelectorAll('.pixonaut-swatches__name') ?? [],
		).map((name) => name.textContent);
		expect(names).toEqual(MOTIFS.map(([, label]) => label));
		expect(motiv?.querySelectorAll('img')).toHaveLength(MOTIFS.length);
	});

	it('lays the tiles out in rows the count balances', () => {
		const form = calendarForm();

		drawAttributeSwatches(form, PICTURED);

		const motiv = form.querySelector<HTMLElement>(`.${PICTURES_CLASS}`);
		expect(motiv?.style.getPropertyValue('--pixonaut-swatches-columns')).toBe(
			'3',
		);
	});

	it('balances the rows as the designer does', () => {
		const PHONE_FORM_PX = 326;
		const DESKTOP_FORM_PX = 380;
		expect(balancedColumns(6, PHONE_FORM_PX)).toBe(3);
		expect(balancedColumns(10, DESKTOP_FORM_PX)).toBe(5);
		expect(balancedColumns(10, PHONE_FORM_PX)).toBe(4);
		expect(balancedColumns(7, DESKTOP_FORM_PX)).toBe(4);
	});

	it('keeps an attribute some of whose values have no picture as chips', () => {
		const form = calendarForm();
		const some: SwatchLooks = {
			attribute_pa_motiv: {
				names: true,
				looks: {
					rymden: { kind: 'image', url: 'https://shop.example/rymden.png' },
				},
			},
		};

		drawAttributeSwatches(form, some);

		expect(form.querySelector(`.${PICTURES_CLASS}`)).toBeNull();
	});
});
