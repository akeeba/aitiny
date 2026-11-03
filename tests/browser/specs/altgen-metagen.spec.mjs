/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Alt text (in the editor and on the article's image fields) and meta description/keywords, against every live
 * provider. Alt text sends the image to the text model, so providers without image input are declared exempt
 * (tests/integration/exemptions.json) and get no alt text tests at all.
 */
import {
	test, expect, PROVIDERS, ARTICLE_ID, SAMPLE_IMAGE, sql, exemption, useProvider, openArticle, setEditorContent,
	getEditorContent, untilDoneOrFailed,
} from '../fixtures.mjs';

const TEXT = '<p>The lighthouse keeper climbed the spiral stairs every evening to light the lamp for the ships that passed the rocky headland. '
	+ 'On stormy nights the beam swept across the waves until dawn.</p>';

/**
 * Failing because of a bug in AITiny: written to pass once it is fixed, marked fixme until then.
 */
const KNOWN_BUGS = {
	'minimax/meta description and keywords': 'New bug: a reasoning model\'s inline <think>…</think> block breaks the JSON reply (MiniMax-M3: "Syntax error")',
	'jce/alt text in editor': 'New bug: right-clicking an image in JCE throws in AITiny\'s context menu handler (edit.js treats the element argument as the editor), so no context menu appears',
};

const knownBug = key => (!process.env.AITINY_RUN_KNOWN_BUGS && KNOWN_BUGS[key]) || null;

const ALT_MENU_ITEM = {
	tinymce: '.tox-menu .tox-collection__item:is([aria-label="Alt Text"], [title="Alt Text"])',
	jce:     '.mceMenuItem[title="Alt Text"]',
};

/**
 * Waits for the alt text modal's suggestion, accepts it and returns it.
 */
async function acceptAltText(page)
{
	const suggestion = page.locator('#plg_system_aitiny_altmodal_results_alt');

	await untilDoneOrFailed(page, expect(suggestion).toHaveValue(/\S/));

	const alt = await suggestion.inputValue();

	await page.locator('#plg_system_aitiny_alt_accept').click();

	return alt;
}

for (const provider of PROVIDERS)
{
	test.describe.serial(`${provider} / alt text and meta`, () =>
	{
		test.beforeAll(() => useProvider(provider));

		if (!exemption(provider, 'altgen'))
		{
			for (const editor of ['tinymce', 'jce'])
			{
				test(`${provider} / ${editor} / alt text in editor`, async ({page}) =>
				{
					test.fixme(!!knownBug(`${editor}/alt text in editor`), knownBug(`${editor}/alt text in editor`));

					await openArticle(page, editor);
					await setEditorContent(page, `${TEXT}<p><img src="${SAMPLE_IMAGE}" alt=""></p>`);

					await page.frameLocator('#jform_articletext_ifr').locator('img').click({button: 'right'});
					await page.locator(ALT_MENU_ITEM[editor]).click();

					const alt = await acceptAltText(page);

					expect(alt.trim(), 'The alt text suggestion is empty').not.toBe('');
					await expect.poll(async () => getEditorContent(page), {message: 'Accepting did not set the image alt text'})
						.toMatch(/<img[^>]+alt="[^"]+"/);
				});
			}

			test(`${provider} / tinymce / alt text in media field`, async ({page}) =>
			{
				sql(`UPDATE #__content SET images = JSON_SET(IF(JSON_VALID(images), images, '{}'),
					'$.image_intro', '${SAMPLE_IMAGE}#joomlaImage://local-images/${SAMPLE_IMAGE.replace(/^images\//, '')}?width=256&height=256',
					'$.image_intro_alt', '') WHERE id = ${ARTICLE_ID}`);

				await openArticle(page, 'tinymce');
				await page.getByRole('tab', {name: 'Images and Links'}).click();
				await page.locator('.aitinybtn-altgen').first().click();

				await acceptAltText(page);

				await expect(page.locator('#jform_images_image_intro_alt'), 'Accepting did not fill the alt field').toHaveValue(/\S/);
			});
		}

		test(`${provider} / tinymce / meta description and keywords`, async ({page}) =>
		{
			test.fixme(!!knownBug(`${provider}/meta description and keywords`), knownBug(`${provider}/meta description and keywords`));

			sql(`UPDATE #__content SET metadesc = '', metakey = '' WHERE id = ${ARTICLE_ID}`);

			await openArticle(page, 'tinymce');
			await setEditorContent(page, TEXT);
			await page.getByRole('tab', {name: 'Publishing'}).click();
			await page.locator('.aitinybtn-metagen').click();

			await untilDoneOrFailed(page, expect(page.locator('#jform_metadesc')).toHaveValue(/\S/));

			const keywords = (await page.locator('#jform_metakey').inputValue()).split(',').map(k => k.trim()).filter(k => k);

			expect(keywords.length, 'No meta keywords were generated').toBeGreaterThan(0);
		});
	});
}
