/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * AITiny integrates with JCE 2.x (TinyMCE-based). JCE 3 replaced TinyMCE with its own editor and renamed the
 * onBeforeWfEditorRender event, so AITiny's control never appears there. This spec runs only against a JCE 3 site
 * (run.sh --jce=3); remove the fixme once AITiny supports JCE 3, and it becomes the regression test.
 */
import {test, expect, JCE_MAJOR, useEditor, articleEditUrl} from '../fixtures.mjs';

test('jce3 / article form carries the AITiny control', async ({page}) =>
{
	test.skip(JCE_MAJOR !== '3', 'Needs a JCE 3 site: run.sh --jce=3');
	test.fixme(true, 'New bug: AITiny does not integrate with JCE 3 (renamed render event, non-TinyMCE editor)');

	useEditor('jce');
	await page.goto(articleEditUrl());

	await expect(page.locator('[title="AITiny"]').first()).toBeVisible();
});
