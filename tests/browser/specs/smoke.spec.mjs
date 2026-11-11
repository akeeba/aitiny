/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * AITiny has no views of its own; its "views" are the places it adds controls to. Each must render cleanly (no PHP
 * error, no JS error, no failed request) and carry AITiny's controls. No AI calls here.
 */
import {test, expect, openArticle, setParams} from '../fixtures.mjs';

// AI Edit is only offered when the image service can edit images, as Gemini (the default) can. No key is needed to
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

/**
 * The image dialog offers an image size only for models which take one, as the plugin options do. The dialog is part
 * of the article form (hidden until opened), so no AI call is needed.
 */
const sizeControl = [
	{service: 'Flux', model: 'flux-3-image', shown: true},
	{service: 'Flux', model: 'flux-pro-1.1', shown: true},
	{service: 'Flux', model: 'flux-kontext-pro', shown: false},
	{service: 'Flux', model: 'flux-kontext-max', shown: false},
	{service: 'Gemini', model: 'gemini-nano-banana-2.1', shown: false},
	{service: 'OpenAI', model: 'gpt-image-2.6-sunburst', shown: false},
	{service: 'OpenAI', model: 'gpt-image-2.6-flare', shown: false},
	{service: 'OpenAI', model: 'gpt-image-2.5-sunburst', shown: false},
	{service: 'OpenAI', model: 'gpt-image-2', shown: false},
];

test.describe.serial('smoke / image dialog size', () =>
{
	test.afterAll(() => setParams({image_service: 'Gemini', image_model: ''}));

	for (const {service, model, shown} of sizeControl)
	{
		test(`smoke / image dialog / ${model} ${shown ? 'offers' : 'does not offer'} an image size`, async ({page}) =>
		{
			setParams({image_show: 1, image_service: service, image_model: model});

			await openArticle(page, 'tinymce');

			await expect(page.locator('#plg_system_aitiny_imagemodal')).toHaveCount(1);
			await expect(page.locator('#plg_system_aitiny_imagemodal_size')).toHaveCount(shown ? 1 : 0);
		});
	}
});
