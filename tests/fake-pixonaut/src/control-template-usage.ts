// `GET /__fake/template-usage`: the template usage each connected store last
// reported for its products (`PUT /v1/connect/template-usage`), as it sent
// each, so a test can see what the store told Pixonaut. A store that reports
// none is left out; the next reset empties it.
import type { Hono } from 'hono';
import type { Fake } from './app';
import { PREFIX } from './control';

export function registerTemplateUsageControl(app: Hono, fake: Fake): void {
	app.get(`${PREFIX}/template-usage`, (c) =>
		c.json({
			reports: [...fake.state.stores.values()]
				.filter((store) => store.templateUsage.size > 0)
				.map((store) => ({
					siteUrl: store.siteUrl,
					products: [...store.templateUsage.values()],
				})),
		}),
	);
}
