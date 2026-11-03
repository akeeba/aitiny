/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * AITiny has no views of its own; its "views" are the places it adds controls to. Each must render cleanly (no PHP
 * error, no JS error, no failed request) and carry AITiny's controls. No AI calls here.
 */
import {test, expect, openArticle, setParams} from '../fixtures.mjs';

// AI Edit is only offered when the image service can edit images; Imagen (the default) cannot. No key is needed to
// show the buttons, and no spec may rely on what an earlier one left configured.
test.beforeAll(() => setParams({image_show: 1, image_service: 'Gemini'}));

for (const editor of ['tinymce', 'jce'])
{
	test(`smoke / ${editor} / article form carries the AITiny controls`, async ({page}) =>
	{
		await openArticle(page, editor);

		await page.getByRole('tab', {name: 'Images and Links'}).click();
		// The intro and full text image fields each get Alt Text, AI Image and AI Edit buttons.
		await expect(page.locator('.aitinybtn-altgen')).toHaveCount(2);
		await expect(page.locator('.aitinybtn-imagegen').first()).toBeVisible();
		await expect(page.locator('.aitinybtn-imageedit').first()).toBeVisible();

		await page.getByRole('tab', {name: 'Publishing'}).click();
		await expect(page.locator('.aitinybtn-metagen')).toBeVisible();
	});
}
