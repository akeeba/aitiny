/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Image generation (editor and image field) and image editing (image field), against the providers with image
 * settings in .env (Google and OpenAI). Each test checks the very file its own request created, then deletes it, so
 * leftovers from an earlier run can never satisfy an assertion.
 */
import {existsSync, readdirSync, readFileSync, unlinkSync} from 'node:fs';
import {basename, dirname, join} from 'node:path';
import {
	test, expect, PROVIDERS, ARTICLE_ID, SAMPLE_IMAGE, WWW, sql, hasImages, useProvider, openArticle, runAction,
	untilDoneOrFailed, getEditorContent,
} from '../fixtures.mjs';

test.setTimeout(300_000);

const KNOWN_BUGS = {
	openai: 'Bug #41: AITiny sends response_format to the GPT Image models (rejected), and its GPT Image 1.5 model key is not the API\'s name',
	edit:   'New bug: AI Edit on an image field builds the reference image URL without the slash after images/ (mediaFieldUriToMediaUri drops the leading slash), so the image cannot be fetched',
};

const knownBug = key => (!process.env.AITINY_RUN_KNOWN_BUGS && KNOWN_BUGS[key]) || null;

const PROMPT = 'A single red circle on a plain white background';

/**
 * Runs `start` and returns the site-relative path of the image the image AJAX task created for it.
 */
async function createdImage(page, start)
{
	const response = page.waitForResponse(r => r.url().includes('aktask=image') && r.request().method() === 'POST', {timeout: 240_000});

	await start();

	const reply = await (await response).json();

	expect(reply.success, `The image request failed: ${reply.message}`).toBe(true);

	return new URL(reply.data[0].url).pathname.replace(/^\//, '');
}

/**
 * Asserts the file exists and is a real image, then deletes it and its responsive variants.
 */
function checkAndRemove(relativePath)
{
	const file = join(WWW, relativePath);

	try
	{
		expect(existsSync(file), `${relativePath} was not written`).toBe(true);

		const bytes = readFileSync(file);
		const isImage = bytes.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))
			|| bytes.subarray(0, 3).equals(Buffer.from([0xff, 0xd8, 0xff]))
			|| (bytes.subarray(0, 4).toString() === 'RIFF' && bytes.subarray(8, 12).toString() === 'WEBP');

		expect(isImage, `${relativePath} is not a PNG, JPEG or WebP image`).toBe(true);
		expect(bytes.length, `${relativePath} is too small to be a picture`).toBeGreaterThan(1000);
	}
	finally
	{
		const stem = basename(file).replace(/\.[a-z]+$/i, '');

		for (const name of existsSync(dirname(file)) ? readdirSync(dirname(file)) : [])
		{
			if (name.startsWith(stem))
			{
				unlinkSync(join(dirname(file), name));
			}
		}
	}
}

async function sendImagePrompt(page)
{
	await page.locator('#plg_system_aitiny_imagemodal_prompt').fill(PROMPT);
	await page.locator('#plg_system_aitiny_imagemodal_send').click();
}

for (const provider of PROVIDERS.filter(hasImages))
{
	test.describe.serial(`${provider} / images`, () =>
	{
		test.beforeAll(() => useProvider(provider));

		test.beforeEach(() => test.fixme(!!knownBug(provider), knownBug(provider)));

		test(`${provider} / tinymce / generate image from editor`, async ({page}) =>
		{
			await openArticle(page, 'tinymce');
			await runAction(page, 'tinymce', 'AI Image');

			const image = await createdImage(page, () => sendImagePrompt(page));
			await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
			await page.locator('#plg_system_aitiny_imagemodal_accept').click();

			await expect.poll(() => getEditorContent(page), {message: 'Accepting did not insert the image'}).toContain(basename(image));
			checkAndRemove(image);
		});

		test(`${provider} / tinymce / generate image from image field`, async ({page}) =>
		{
			await openArticle(page, 'tinymce');
			await page.getByRole('tab', {name: 'Images and Links'}).click();
			await page.locator('.aitinybtn-imagegen').first().click();

			const image = await createdImage(page, () => sendImagePrompt(page));
			await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
			await page.locator('#plg_system_aitiny_imagemodal_accept').click();

			await expect(page.locator('#jform_images_image_intro'), 'Accepting did not set the image field').toHaveValue(new RegExp(basename(image)));
			checkAndRemove(image);
		});

		test(`${provider} / tinymce / edit image from image field`, async ({page}) =>
		{
			test.fixme(!!knownBug('edit'), knownBug('edit'));

			sql(`UPDATE #__content SET images = JSON_SET(IF(JSON_VALID(images), images, '{}'),
				'$.image_intro', '${SAMPLE_IMAGE}#joomlaImage://local-images/${SAMPLE_IMAGE.replace(/^images\//, '')}?width=256&height=256')
				WHERE id = ${ARTICLE_ID}`);

			await openArticle(page, 'tinymce');
			await page.getByRole('tab', {name: 'Images and Links'}).click();
			await page.locator('.aitinybtn-imageedit').first().click();

			const image = await createdImage(page, async () =>
			{
				await page.locator('#plg_system_aitiny_imagemodal_prompt').fill('Make the background blue');
				await page.locator('#plg_system_aitiny_imagemodal_send').click();
			});
			await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
			await page.locator('#plg_system_aitiny_imagemodal_accept').click();

			await expect(page.locator('#jform_images_image_intro'), 'Accepting did not replace the image').toHaveValue(new RegExp(basename(image)));
			checkAndRemove(image);
		});
	});
}
