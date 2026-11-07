/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Extension-specific information (extras, gh-30), in TinyMCE and in JCE.
 *
 * The extras come from the plg_system_aitinye2eextras fixture plugin (run.sh installs it), which publishes the contents
 * of aitiny-e2e-extras.json from the site's root, as a third-party extension would. AITiny's Custom service points at
 * tests/integration/docker/fixtures/echo-ai.php in its "all" mode, which replies with every user message it received:
 * the reply shows exactly what reached the AI service. No AI provider is called.
 */
import {copyFileSync, mkdirSync, rmSync, writeFileSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';
import {test, expect, WWW, setParams, useProvider, openArticle, setEditorContent, runAction, waitForReply} from '../fixtures.mjs';

const here     = dirname(fileURLToPath(import.meta.url));
const STUB     = 'echo-ai.php';
const DIR      = 'aitiny-e2e-extras';
const EXTRAS   = 'aitiny-e2e-extras.json';
const CONTENT  = 'Lighthouse fact sheet: the lamp is lit at dusk.';
const MARKER   = `MARKER-${Date.now().toString(36)}`;
const PROMPT   = 'Summarise the information you were given.';
const UNSAFE_NOTICE = '“archive.zip” is a file type this AI service does not accept.';

const checkbox   = page => page.locator('#plg_system_aitiny_include_extras');
const notices    = page => page.locator('#plg_system_aitiny_notices');

/**
 * Publishes extras on the backend pages: a title and content, a text file (inlined into the prompt, the Custom service
 * does not accept it as an attachment) and a ZIP file (no AI service accepts it: skipped with a notice).
 */
function publishExtras()
{
	writeFileSync(
		join(WWW, EXTRAS),
		JSON.stringify({
			com_e2e: {
				title:       'E2E product data',
				content:     CONTENT,
				attachments: [`${DIR}/notes.txt`, `${DIR}/archive.zip`],
			},
		})
	);
}

function unpublishExtras()
{
	rmSync(join(WWW, EXTRAS), {force: true});
}

/**
 * Opens Custom…, optionally ticks the extras checkbox, sends the prompt, and returns the reply.
 */
async function runCustom(page, editor, tickExtras)
{
	await runAction(page, editor, 'Custom…');
	await expect(page.locator('#plg_system_aitiny_prompt')).toBeVisible();

	if (tickExtras)
	{
		await checkbox(page).check();
	}

	await page.locator('#plg_system_aitiny_prompt').fill(PROMPT);
	await page.locator('#plg_system_aitiny_send').click();

	return waitForReply(page);
}

test.describe.serial('extras', () =>
{
	test.beforeAll(() =>
	{
		mkdirSync(join(WWW, DIR), {recursive: true});
		writeFileSync(join(WWW, DIR, 'notes.txt'), `Keeper's notes: ${MARKER}\n`);
		writeFileSync(join(WWW, DIR, 'archive.zip'), Buffer.concat([Buffer.from('PK\x03\x04'), Buffer.alloc(60)]));
		copyFileSync(join(here, '..', '..', 'integration', 'docker', 'fixtures', STUB), join(WWW, STUB));

		// The web container serves the site to the php container, which runs AITiny, as http://web/.
		setParams({
			service: 'Custom', endpoint: `http://web/${STUB}/all/`, apikey: 'not-a-real-key', model: 'echo', stream: 0,
			try_start: 0, proofread_include_extras: 0,
		});
	});

	test.afterAll(() =>
	{
		unpublishExtras();
		rmSync(join(WWW, DIR), {recursive: true, force: true});
		rmSync(join(WWW, STUB), {force: true});
		setParams({proofread_include_extras: 0});
		useProvider('minimax');
	});

	test.afterEach(() => unpublishExtras());

	for (const editor of ['tinymce', 'jce'])
	{
		test(`extras / ${editor} / page carries tokens, not paths`, async ({page}) =>
		{
			publishExtras();
			await openArticle(page, editor);

			const extras = await page.evaluate(() => Joomla.getOptions('plg_system_aitiny_extras'));

			expect(extras?.com_e2e?.content, 'The extras did not reach the page').toBe(CONTENT);
			expect(extras.com_e2e.attachments.map(a => a.name)).toEqual(['notes.txt', 'archive.zip']);
			expect(extras.com_e2e.attachments.every(a => /^v1\.[A-Za-z0-9_-]+$/.test(a.token)), 'Attachments are not tokens').toBe(true);
			expect(await page.content(), 'The page reveals where the attached files are').not.toContain(`${DIR}/`);
		});

		test(`extras / ${editor} / Custom… without extras on the page has no checkbox`, async ({page}) =>
		{
			await openArticle(page, editor);
			await runAction(page, editor, 'Custom…');
			await expect(page.locator('#plg_system_aitiny_prompt')).toBeVisible();

			await expect(page.locator('#plg_system_aitiny_card_extras')).toBeHidden();
		});

		test(`extras / ${editor} / Custom… sends extras only when ticked`, async ({page}) =>
		{
			publishExtras();
			await openArticle(page, editor);
			await setEditorContent(page, '<p>The keeper climbed the stairs.</p>');

			let reply = await runCustom(page, editor, false);

			expect(reply, 'Control: the prompt did not reach the AI service').toContain(PROMPT);
			expect(reply, 'Extras were sent although the checkbox was not ticked').not.toContain(CONTENT);
			await expect(notices(page)).toBeHidden();

			await page.locator('#plg_system_aitiny_close').click();
			await runAction(page, editor, 'Custom…');
			await expect(checkbox(page), 'The extras checkbox must start unticked').not.toBeChecked();
			await page.locator('#plg_system_aitiny_close').click();

			reply = await runCustom(page, editor, true);

			expect(reply, 'The extras content did not reach the AI service').toContain(CONTENT);
			expect(reply, 'The text file was not inlined into the prompt').toContain(MARKER);
			expect(reply.indexOf(CONTENT), 'The extras must come before the prompt').toBeLessThan(reply.indexOf(PROMPT));
			await expect(notices(page), 'The user was not told the ZIP file was left out').toBeVisible();
			await expect(notices(page).locator('li')).toHaveText([UNSAFE_NOTICE]);
		});

		for (const enabled of [false, true])
		{
			test(`extras / ${editor} / a preset with the option ${enabled ? 'on' : 'off'}`, async ({page}) =>
			{
				publishExtras();
				// The option is read when the page loads (whether the browser sends extras) and on every request.
				setParams({proofread_include_extras: enabled ? 1 : 0});

				await openArticle(page, editor);
				await setEditorContent(page, '<p>The keeper climb the stares.</p>');
				await runAction(page, editor, 'Proofread');

				const reply = await waitForReply(page);

				expect(reply, 'Control: the text did not reach the AI service').toContain('The keeper climb the stares.');

				if (!enabled)
				{
					expect(reply, 'Extras were sent although the option is off').not.toContain(CONTENT);
					await expect(notices(page)).toBeHidden();

					return;
				}

				expect(reply, 'Extras were not sent although the option is on').toContain(CONTENT);
				expect(reply, 'The text file was not inlined into the prompt').toContain(MARKER);
				await expect(notices(page).locator('li')).toHaveText([UNSAFE_NOTICE]);
			});
		}
	}
});
