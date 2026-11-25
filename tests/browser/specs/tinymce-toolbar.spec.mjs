/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * AITiny's button in TinyMCE toolbars which core builds differently from the suite's default install. Set 0 is the
 * Super User's toolbar set. No AI calls here.
 */
import {test, expect, openArticle, sql} from '../fixtures.mjs';

const WHERE    = "WHERE type = 'plugin' AND folder = 'editors' AND element = 'tinymce'";
const TOOLBAR1 = '$.configuration.toolbars."0".toolbar1';
const AITINY   = '.tox-tbtn[aria-label="AITiny"]';

/**
 * Sets the toolbar buttons of set 0; null removes the setting, as a never-saved set has none.
 */
function setToolbar1(buttons)
{
	sql(buttons === null
		? `UPDATE #__extensions SET params = JSON_REMOVE(params, '${TOOLBAR1}') ${WHERE}`
		: `UPDATE #__extensions SET params = JSON_SET(params, '${TOOLBAR1}', CAST('${JSON.stringify(buttons)}' AS JSON)) ${WHERE}`);
}

test.describe.serial('tinymce toolbar', () =>
{
	let original;

	test.beforeAll(() =>
	{
		const value = sql(`SELECT JSON_EXTRACT(params, '${TOOLBAR1}') FROM #__extensions ${WHERE}`)[0][0];
		original    = value === 'NULL' ? null : JSON.parse(value);
	});

	test.afterAll(() => setToolbar1(original));

	// Joomla 6.2.1's installation SQL lists the CMS Content button in every set, and core prepends another one (#52).
	test('tinymce toolbar / CMS Content in the set: one AITiny button', async ({page}) =>
	{
		setToolbar1(['bold', 'italic', '|', 'undo', 'redo', '|', 'jxtdbuttons']);
		await openArticle(page, 'tinymce');

		await expect(page.locator(AITINY)).toHaveCount(1);
	});

	// With a menu but no toolbar buttons core sends no toolbar, and TinyMCE shows its default toolbar.
	test('tinymce toolbar / no toolbar buttons: TinyMCE defaults and the AITiny button', async ({page}) =>
	{
		setToolbar1([]);
		await openArticle(page, 'tinymce');

		await expect(page.locator(AITINY)).toHaveCount(1);

		for (const label of ['Undo', 'Bold', 'Align left'])
		{
			await expect(page.locator(`.tox-tbtn[aria-label="${label}"]`), `TinyMCE's ${label} button`).toHaveCount(1);
		}
	});
});
