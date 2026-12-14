import { expect, restUrl, test } from '../fixtures';
import { runJobs } from '../orders';

/** The probe jobs' hook, as the tests site names it. */
const PROBE_HOOK = 'pixonaut_e2e_order_probe';

/** The tests site's probe of the order it runs jobs in. */
const PROBE_ROUTE = '/pixonaut-e2e/v1/jobs/order-probe';

test('the tests site runs jobs in the order Action Scheduler claims them', async ({
	request,
}) => {
	const queued = await request.post(restUrl(PROBE_ROUTE));
	expect(queued.ok()).toBe(true);

	await runJobs(request, { hook: PROBE_HOOK });

	const ran = await request.get(restUrl(PROBE_ROUTE));
	expect(ran.ok()).toBe(true);
	// By priority, then due date, then the order they were queued in.
	expect(await ran.json()).toEqual([
		'tie-1',
		'tie-2',
		'tie-3',
		'sooner',
		'first-queued',
	]);
});
