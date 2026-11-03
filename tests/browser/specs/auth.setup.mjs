/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */
import {test as setup, loginToJoomlaAdmin} from '../../../../buildfiles/playwright/lib/index.mjs';

// run.sh already switched the guided tour auto-start off, so no tour covers the page after logging in.
setup('log in as the Super User', async ({page}) =>
{
	await loginToJoomlaAdmin(page, {
		username: process.env.AKEEBA_E2E_ADMIN_USER ?? 'admin',
		password: process.env.AKEEBA_E2E_ADMIN_PASSWORD ?? 'test',
	});

	await page.context().storageState({path: '.auth/superuser.json'});
});
