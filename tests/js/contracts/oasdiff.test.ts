import { once } from 'node:events';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { Worker } from 'node:worker_threads';
import { expect, it } from 'vitest';
import { fetchFile } from '../../../bin/contracts/oasdiff.mjs';

/** The status GitHub's release host refused a download with. */
const REFUSED = 618;

const TARBALL = 'the tarball';

/** A host on a thread of its own, as `fetchFile` blocks this one: it refuses
 *  the first request and answers the next. */
const HOST = `
const { createServer } = require('node:http');
const { parentPort, workerData } = require('node:worker_threads');
let requests = 0;
const server = createServer((_request, response) => {
	requests += 1;
	response.writeHead(requests === 1 ? workerData.refused : 200);
	response.end(requests === 1 ? '' : workerData.tarball);
});
server.listen(0, '127.0.0.1', () => parentPort.postMessage(server.address().port));
`;

it('fetches a file its host refused once', async () => {
	const host = new Worker(HOST, {
		eval: true,
		workerData: { refused: REFUSED, tarball: TARBALL },
	});
	const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'oasdiff-test-'));
	try {
		const [port] = await once(host, 'message');
		const file = path.join(dir, 'oasdiff.tar.gz');

		fetchFile(`http://127.0.0.1:${port}/oasdiff.tar.gz`, file);

		expect(fs.readFileSync(file, 'utf8')).toBe(TARBALL);
	} finally {
		await host.terminate();
		fs.rmSync(dir, { recursive: true, force: true });
	}
});
