/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * JCE Pro turns Joomla's media fields into its own `mediajce` fields. AITiny swaps those for a subclass carrying its
 * buttons, and falls back to Joomla's media field when it cannot load JCE's field class. The fields once silently
 * became Joomla media fields (#47): on JCE 3 because AITiny looked for JCE 2's field class only, and on either line
 * whenever AITiny prepared the form before JCE Pro converted its fields. Runs only on a JCE Pro site
 * (run.sh --jce-pro, with --jce=2 or 3). No AI calls.
 */
import {test, expect, JCE_PRO, openArticle, articleEditUrl} from '../fixtures.mjs';

test('jce-pro / article image fields stay JCE fields and carry the AITiny buttons', async ({page}) =>
{
	test.skip(JCE_PRO !== '1', 'Needs a JCE Pro site: run.sh --jce-pro');

	await openArticle(page, 'jce');

	// The HTML as Joomla sent it, not the live DOM: JCE Pro's JavaScript also dresses up a Joomla media field which
	// JCE Pro had marked for conversion (data-wf-converted), adding the same wf-media-input classes in the browser.
	// Only JCE's own field class renders them on the server.
	const html = await (await page.request.get(articleEditUrl())).text();

	for (const id of ['jform_images_image_intro', 'jform_images_image_fulltext'])
	{
		const input = html.match(new RegExp(`<input[^>]*\\bid="${id}"[^>]*>`))?.[0] ?? '';

		expect(input, `the ${id} input`).not.toBe('');
		expect(input, `the ${id} input as rendered by Joomla`).toMatch(/class="[^"]*\bwf-media-input\b/);
	}

	await page.getByRole('tab', {name: 'Images and Links'}).click();
	await expect(page.locator('.aitinybtn-altgen')).toHaveCount(2);
});
