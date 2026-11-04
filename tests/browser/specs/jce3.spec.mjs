/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * JCE 3's editor ("Ibis") is JCE 2's TinyMCE 3 fork, renamed and still exposed as window.tinymce, and JCE 3 only
 * renamed its render event (onWfEditorBeforeRender). AITiny's JCE integration therefore serves both lines unchanged.
 * This spec runs only against a JCE 3 site (run.sh --jce=3) and guards that; every other JCE spec runs there too.
 */
import {test, expect, JCE_MAJOR, useEditor, articleEditUrl} from '../fixtures.mjs';

test('jce3 / article form carries the AITiny control', async ({page}) =>
{
	test.skip(JCE_MAJOR !== '3', 'Needs a JCE 3 site: run.sh --jce=3');

	useEditor('jce');
	await page.goto(articleEditUrl());

	// The editor really is JCE 3's, and AITiny registered with it as a plugin.
	await page.waitForFunction(() => window.ibis && window.tinymce === window.ibis && window.tinymce.activeEditor?.initialized);
	expect(await page.evaluate(() => Boolean(window.tinymce.activeEditor.plugins.aitiny))).toBe(true);

	await expect(page.locator('#jform_articletext_aitiny_generate_open')).toBeVisible();
});
