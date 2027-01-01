// `POST /__fake/templates/:id/looks`: gives a template version layouts,
// themes and pairs whose fitting is not checked, `{layouts?, themes?,
// uncheckedPairs?}`, each replacing the version's own when given, so a test
// can start from a template that has them. Publishing a version with other
// ones goes through `POST /__fake/templates/publish`, which emits the event.
// The next reset forgets them.
import type { Hono } from 'hono';
import type { Fake } from './app';
import { jsonBody, PREFIX, refused } from './control';
import { readLooksBody } from './looks';

const NOT_FOUND_STATUS = 404;

export function registerTemplateLooksControl(app: Hono, fake: Fake): void {
	app.post(`${PREFIX}/templates/:id/looks`, async (c) => {
		const template = fake.state.templates.get(c.req.param('id'));
		if (template === undefined) {
			return c.json({ error: 'there is no such template' }, NOT_FOUND_STATUS);
		}
		const body = await jsonBody(c.req.raw);
		if (!body.ok) {
			return body.response;
		}
		const looks = readLooksBody(body.value);
		if (!looks.ok) {
			return looks.response;
		}
		Object.assign(template, looks.value);
		if (template.themes?.some((theme) => theme.key === '')) {
			return refused('a theme names a theme key').response;
		}
		return c.json({
			layouts: template.layouts ?? [],
			themes: template.themes ?? [],
			uncheckedPairs: template.uncheckedPairs ?? [],
		});
	});
}
