/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */
import {defineAkeebaConfig} from '../../../buildfiles/playwright/lib/index.mjs';

export default defineAkeebaConfig({
	baseURL: process.env.AKEEBA_E2E_BASE_URL ?? 'http://localhost:8180',
	testDir: 'specs',
	// Live AI calls: a single request can take tens of seconds, an image a few minutes.
	timeout: 180_000,
	expect: {timeout: 120_000},
	projects: [
		{name: 'setup', testMatch: /auth\.setup\.mjs/},
		{
			name: 'backend',
			testIgnore: /auth\.setup\.mjs/,
			dependencies: ['setup'],
			// Joomla 6's Atum view transitions abort at random on fast navigations; reduced motion turns them off.
			use: {storageState: '.auth/superuser.json', reducedMotion: 'reduce'},
		},
	],
});
