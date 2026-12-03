/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Image generation (editor and image field) and image editing (image field).
 *
 * Interface: every flow, and a failed request, against the dummy image service (fixtures/flux-ai.php, a free copy of
 * the Flux API which can also edit images). Provider integrations: one generation per provider with image settings in
 * .env (Google and OpenAI). Each test checks the very file its own request created, then deletes it.
 *
 * AITiny caches generated images by prompt, style, size, aspect ratio and reference image, not by service. Every
 * prompt is therefore unique per test and run, so neither a cached image nor a leftover file can stand in for a real
 * call.
 */
import {existsSync, readdirSync, readFileSync, unlinkSync} from 'node:fs';
import {basename, dirname, join} from 'node:path';
import {
	test, expect, PROVIDERS, ARTICLE_ID, SAMPLE_IMAGE, WWW, sql, hasImages, useProvider, useImageDummy, removeDummies,
	openArticle, runAction, untilDoneOrFailed, getEditorContent,
} from '../fixtures.mjs';

test.setTimeout(300_000);

const KNOWN_BUGS = {
};

const knownBug = key => (!process.env.AITINY_RUN_KNOWN_BUGS && KNOWN_BUGS[key]) || null;

const uniquePrompt = (text, provider) => `${text} (${provider}, run ${Date.now()}-${Math.floor(Math.random() * 1e6)})`;

/** Files the current test created; removed after it, pass or fail. */
let created = [];

/**
 * Runs `start` and returns the site-relative path of the image the image AJAX task created for it.
 */
async function createdImage(page, start)
{
	const response = page.waitForResponse(r => r.url().includes('aktask=image') && r.request().method() === 'POST', {timeout: 240_000});

	await start();

	const reply = await (await response).json();

	// Provider error text is not echoed: some providers quote part of the API key back.
	expect(reply.success, 'The image request failed').toBe(true);

	const path = new URL(reply.data[0].url).pathname.replace(/^\//, '');

	created.push(path);

	return path;
}

/**
 * Asserts the file exists and is a real image.
 */
function checkImage(relativePath)
{
	const file = join(WWW, relativePath);

	expect(existsSync(file), `${relativePath} was not written`).toBe(true);

	const bytes = readFileSync(file);
	const isImage = bytes.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))
		|| bytes.subarray(0, 3).equals(Buffer.from([0xff, 0xd8, 0xff]))
		|| (bytes.subarray(0, 4).toString() === 'RIFF' && bytes.subarray(8, 12).toString() === 'WEBP');

	expect(isImage, `${relativePath} is not a PNG, JPEG or WebP image`).toBe(true);
	expect(bytes.length, `${relativePath} is too small to be a picture`).toBeGreaterThan(1000);
}

/**
 * Deletes an image and its responsive variants.
 */
function removeImage(relativePath)
{
	const file = join(WWW, relativePath);
	const stem = basename(file).replace(/\.[a-z]+$/i, '');

	for (const name of existsSync(dirname(file)) ? readdirSync(dirname(file)) : [])
	{
		if (name.startsWith(stem))
		{
			unlinkSync(join(dirname(file), name));
		}
	}
}

async function sendImagePrompt(page, provider)
{
	await page.locator('#plg_system_aitiny_imagemodal_prompt').fill(uniquePrompt('A single red circle on a plain white background', provider));
	await page.locator('#plg_system_aitiny_imagemodal_send').click();
}

async function generateFromEditor(page, provider)
{
	await openArticle(page, 'tinymce');
	await runAction(page, 'tinymce', 'AI Image');

	const image = await createdImage(page, () => sendImagePrompt(page, provider));
	await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
	await page.locator('#plg_system_aitiny_imagemodal_accept').click();

	await expect.poll(() => getEditorContent(page), {message: 'Accepting did not insert the image'}).toContain(basename(image));
	checkImage(image);
}

test.describe.serial('dummy / images', () =>
{
	test.beforeAll(() => useImageDummy());

	test.afterAll(() => removeDummies());

	test.afterEach(() =>
	{
		created.forEach(removeImage);
		created = [];
	});

	test('dummy / tinymce / generate image from editor', ({page}) => generateFromEditor(page, 'dummy'));

	test('dummy / tinymce / generate image from image field', async ({page}) =>
	{
		await openArticle(page, 'tinymce');
		await page.getByRole('tab', {name: 'Images and Links'}).click();
		await page.locator('.aitinybtn-imagegen').first().click();

		const image = await createdImage(page, () => sendImagePrompt(page, 'dummy'));
		await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
		await page.locator('#plg_system_aitiny_imagemodal_accept').click();

		await expect(page.locator('#jform_images_image_intro'), 'Accepting did not set the image field').toHaveValue(new RegExp(basename(image)));
		checkImage(image);
	});

	test('dummy / tinymce / edit image from image field', async ({page}) =>
	{
		sql(`UPDATE #__content SET images = JSON_SET(IF(JSON_VALID(images), images, '{}'),
			'$.image_intro', '${SAMPLE_IMAGE}#joomlaImage://local-images/${SAMPLE_IMAGE.replace(/^images\//, '')}?width=256&height=256')
			WHERE id = ${ARTICLE_ID}`);

		await openArticle(page, 'tinymce');
		await page.getByRole('tab', {name: 'Images and Links'}).click();
		await page.locator('.aitinybtn-imageedit').first().click();

		const image = await createdImage(page, async () =>
		{
			await page.locator('#plg_system_aitiny_imagemodal_prompt').fill(uniquePrompt('Make the background blue', 'dummy'));
			await page.locator('#plg_system_aitiny_imagemodal_send').click();
		});
		await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_imagemodal_accept')).toBeVisible());
		await page.locator('#plg_system_aitiny_imagemodal_accept').click();

		await expect(page.locator('#jform_images_image_intro'), 'Accepting did not replace the image').toHaveValue(new RegExp(basename(image)));
		checkImage(image);
	});

	test('dummy / tinymce / image field reports a failed request', async ({page, problems}) =>
	{
		useImageDummy('fail');

		try
		{
			await openArticle(page, 'tinymce');
			await page.getByRole('tab', {name: 'Images and Links'}).click();

			const field  = page.locator('#jform_images_image_intro');
			const before = await field.inputValue();

			await page.locator('.aitinybtn-imagegen').first().click();
			await sendImagePrompt(page, 'dummy');

			// The image dialog reports a failure as a console error, also when opened from an image field.
			await expect(untilDoneOrFailed(page, new Promise(() => {}))).rejects.toThrow('simulated outage');

			expect(problems.take().filter(problem => !problem.includes('simulated outage')), 'Page problems').toEqual([]);
			await expect(field, 'A failed request changed the image field').toHaveValue(before);
		}
		finally
		{
			useImageDummy();
		}
	});
});

for (const provider of PROVIDERS.filter(hasImages))
{
	test.describe.serial(`${provider} / images`, () =>
	{
		test.beforeAll(() => useProvider(provider));

		test.afterAll(() => removeDummies());

		test.beforeEach(() => test.fixme(!!knownBug(provider), knownBug(provider)));

		test.afterEach(() =>
		{
			created.forEach(removeImage);
			created = [];
		});

		test(`${provider} / tinymce / generate image from editor`, ({page}) => generateFromEditor(page, provider));
	});
}
