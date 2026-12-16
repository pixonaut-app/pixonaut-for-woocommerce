import { oasdiffBinary } from '../../../bin/contracts/oasdiff.mjs';

/** The pinned oasdiff in its cache before any test runs, so that a test
 *  comparing specs never waits on GitHub for it. */
export default function setup(): void {
	oasdiffBinary();
}
