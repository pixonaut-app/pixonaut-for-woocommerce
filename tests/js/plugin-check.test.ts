// How `bin/plugin-check.mjs` runs Plugin Check. wp-env is a stub that logs
// every call, so nothing here touches a real container.
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { BIN, runScript, stub, tempDir, writeFiles } from './support/scripts';

/** The checkout the script checks: the one this test file is in. */
const CHECKOUT = join(BIN, '..');

/** A wp-env project directory, as wp-env names it in its home. */
const PROJECT = 'wp-env-checkout-0123abcd';

/** Plugin Check's JSON output for one file without findings. */
const NO_FINDINGS = 'FILE: pixonaut-for-woocommerce.php\n[]\n';

/** The PHP that turns the update checker's checks off, as WP-CLI gets it. */
const NO_UPDATE_CHECK =
	"--exec=WP_CLI::add_wp_hook( 'puc_check_now-pixonaut-for-woocommerce', '__return_false' );";

/** Runs `bin/plugin-check.mjs` on an unpacked release, against a stub wp-env. */
function pluginCheck() {
	const dir = tempDir('plugin-check');
	const home = join(dir, 'home');
	writeFiles(join(home, PROJECT), {
		'docker-compose.yml': `services:\n  tests-cli:\n    volumes:\n      - ${CHECKOUT}:/var/www/html/wp-content/plugins/checkout\n`,
		'plugin-check/drop-ins/object-cache.copy.php': '<?php\n',
		'tests-WordPress/wp-content/plugins/.keep': '',
	});
	const release = join(dir, 'release');
	writeFiles(release, { 'pixonaut-for-woocommerce.php': '<?php\n' });
	const log = join(dir, 'calls.log');
	const result = runScript('plugin-check.mjs', ['--dir', release], {
		cwd: dir,
		env: {
			WP_ENV_HOME: home,
			ENV_WP_ENV: stub(dir, 'wp-env', log, {
				answers: { 'run tests-cli': { stdout: NO_FINDINGS } },
			}),
		},
	});
	const calls = existsSync(log)
		? readFileSync(log, 'utf8').trim().split('\n')
		: [];
	return { calls, result };
}

describe('plugin-check', () => {
	it('runs Plugin Check with the update checker turned off', () => {
		const { calls, result } = pluginCheck();

		expect(result.status, result.stderr).toBe(0);
		expect(calls).toHaveLength(1);
		expect(calls[0]).toContain(
			`wp-env run tests-cli wp ${NO_UPDATE_CHECK} plugin check pixonaut-for-woocommerce-release `,
		);
		expect(result.stdout).toContain('Plugin Check: 0 errors, 0 warnings.');
	});
});
