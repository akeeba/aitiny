/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The AI overlay's Image tab: generate an image, save it in the Media Manager, and get its Media URI and URL. LIVE:
 * one image provider only, the first of the providers with image settings in .env (images.spec covers every one of
 * them). The prompt is unique per run, so a cached image cannot stand in for a real provider call. The test deletes
 * the file it saved, pass or fail.
 */
import {existsSync, readdirSync, readFileSync, unlinkSync} from 'node:fs';
import {basename, dirname, join} from 'node:path';
import {
	test, expect, PROVIDERS, WWW, hasImages, useProvider, setParams, resetSidecar, openSidecar, SIDECAR_PAGE, redact,
} from '../fixtures.mjs';

test.setTimeout(300_000);

/**
 * Failing because of a bug in AITiny: written to pass once it is fixed, marked fixme until then.
 */
const KNOWN_BUGS = {};

const knownBug = key => (!process.env.AITINY_RUN_KNOWN_BUGS && KNOWN_BUGS[key]) || null;

/** Files the current test created; removed after it, pass or fail. */
let created = [];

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

/**
 * Asserts the file exists and is a real image.
 */
function checkImage(relativePath)
{
	const file = join(WWW, relativePath);

	expect(existsSync(file), `${relativePath} was not written`).toBe(true);

	const bytes   = readFileSync(file);
	const isImage = bytes.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))
		|| bytes.subarray(0, 3).equals(Buffer.from([0xff, 0xd8, 0xff]))
		|| (bytes.subarray(0, 4).toString() === 'RIFF' && bytes.subarray(8, 12).toString() === 'WEBP');

	expect(isImage, `${relativePath} is not a PNG, JPEG or WebP image`).toBe(true);
	expect(bytes.length, `${relativePath} is too small to be a picture`).toBeGreaterThan(1000);
}

/**
 * Waits until `done` is visible, unless the Image tab shows an error first; then fails with it (redacted: provider
 * errors can quote the API key).
 */
async function untilImageStep(page, done)
{
	const error = page.locator('#aitiny-sidecar [data-image-error]');

	// Both are always in the page, hidden, so filter by visibility before taking one: unfiltered, .or() matches two
	// elements (strict mode violation), and .first() alone would always pick the error, which comes first.
	await expect(done.or(error).filter({visible: true}).first()).toBeVisible({timeout: 240_000});

	if (await error.isVisible())
	{
		throw new Error(`The Image tab reported an error: ${redact(await error.innerText())}`);
	}
}

for (const provider of PROVIDERS.filter(hasImages).slice(0, 1))
{
	test.describe.serial(`${provider} / sidecar / image`, () =>
	{
		test.beforeAll(() =>
		{
			resetSidecar();
			useProvider(provider);
			setParams({image_show: 1, image_adapter: 'local-images', image_subdirectory: 'aitiny'});
		});

		test.afterAll(() => useProvider('minimax'));

		test.beforeEach(() => test.fixme(!!knownBug(provider), knownBug(provider)));

		test.afterEach(() =>
		{
			created.forEach(removeImage);
			created = [];
		});

		test(`${provider} / sidecar / image / generate and save`, async ({page}) =>
		{
			const prompt   = `A single red circle on a plain white background (${provider}, run ${Date.now()}-${Math.floor(Math.random() * 1e6)})`;
			const filename = `aitiny-e2e-sidecar-${Date.now()}`;

			await page.goto(SIDECAR_PAGE);
			await openSidecar(page, 'image');

			const tab = page.locator('#aitiny-sidecar-panel-image');

			await tab.locator('#aitiny-sidecar-image-prompt').fill(prompt);
			await tab.locator('[data-image-generate]').click();

			// The preview is the generated image, held on the server until it is saved.
			const preview = tab.locator('[data-image-preview]');

			await untilImageStep(page, tab.locator('[data-image-result]'));
			await expect(preview).toHaveAttribute('src', /^data:image\/(png|jpeg|webp);base64,/);

			await tab.locator('#aitiny-sidecar-image-filename').fill(filename);
			await tab.locator('[data-image-save]').click();

			await untilImageStep(page, tab.locator('[data-image-saved]'));

			const media = tab.locator('#aitiny-sidecar-image-media');
			const url   = tab.locator('#aitiny-sidecar-image-url');

			await expect(media).toHaveValue(new RegExp(`^local-images:/aitiny/${filename}\\.(png|jpe?g|webp)$`));
			await expect(url).toHaveValue(new RegExp(`/images/aitiny/${filename}\\.(png|jpe?g|webp)$`));

			const path = decodeURIComponent(new URL(await url.inputValue(), page.url()).pathname).replace(/^\//, '');

			created.push(path);
			checkImage(path);
		});
	});
}
