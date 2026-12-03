/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The text actions in the editors.
 *
 * Interface: every action, in TinyMCE and in JCE, streaming and not, against the dummy text service
 * (fixtures/echo-ai.php), which replies with "[echo] " and the text it was sent. Free, and the reply is known: it
 * carries the article text, so the text demonstrably reached the AI service and came back into the editor.
 *
 * Provider integrations: one call, and one streamed call, per live provider. The checks are deliberately loose: the
 * reply exists, it is not the input handed back, and accepting it changes the article. Exact wording is the model's
 * business, not ours.
 */
import {
	test, expect, PROVIDERS, useProvider, useTextDummy, removeDummies, setParams, openArticle, setEditorContent,
	getEditorContent, runAction, waitForReply, plainText, rawReplies,
} from '../fixtures.mjs';

// Each input needs the rewrite its action performs, so "returned unchanged" is a real failure, not a fair verdict.
const FORMAL  = '<p>Pursuant to established maritime regulations, the designated custodian of the lighthouse shall ascend the stairway each evening in order to activate the illumination apparatus.</p>';
const CASUAL  = '<p>hey so the lighthouse guy basically just goes up the stairs every night lol and turns the big lamp on so the ships dont crash or whatever</p>';
const WORDY   = '<p>Every single evening, without fail, as the sun slowly and gradually sinks down below the distant horizon line, the lighthouse keeper, who is the person in charge of looking after the lighthouse, climbs up all of the many steps of the long spiral staircase in order to be able to light the lamp at the very top.</p>';
const ARTICLE = '<p>The lighthouse keeper climbed the spiral stairs every evening to light the lamp for the ships that passed the rocky headland.</p>';

/**
 * Provider/feature pairs failing because of a bug in AITiny: written to pass once it is fixed, marked fixme until then.
 */
const KNOWN_BUGS = {};

const knownBug = key => (!process.env.AITINY_RUN_KNOWN_BUGS && KNOWN_BUGS[key]) || null;

/**
 * Reasoning models may put their reasoning in the reply as <think>…</think>; it must never reach the user.
 */
async function expectNoReasoning(page)
{
	expect(await rawReplies(page), 'The AI reply carries the model\'s reasoning (<think>)').not.toMatch(/<\/?think>/i);
}

const ACTIONS = [
	{feature: 'gen', label: 'AI Generate', input: '<p>Write one short sentence about lighthouses.</p>'},
	{feature: 'proofread', label: 'Proofread', input: '<p>The lighthose keeper climb the stares every evning to lite the lamp.</p>'},
	{feature: 'friendly', label: 'Friendly', input: FORMAL},
	{feature: 'professional', label: 'Professional', input: CASUAL},
	{feature: 'concise', label: 'Concise', input: WORDY},
	{feature: 'translate-greek', label: 'Translate To Greek', input: ARTICLE},
];

for (const editor of ['tinymce', 'jce'])
{
	for (const stream of [0, 1])
	{
		const mode = stream ? 'streaming' : 'json';

		test.describe.serial(`dummy / ${editor} / ${mode}`, () =>
		{
			test.beforeAll(() =>
			{
				useTextDummy('tag');
				setParams({stream});
			});

			test.afterAll(() => removeDummies());

			for (const {feature, label, input} of ACTIONS)
			{
				test(`dummy / ${editor} / ${mode} / ${feature}`, async ({page}) =>
				{
					await openArticle(page, editor);
					await setEditorContent(page, input);

					const tasks = [];

					page.on('request', r => tasks.push(new URL(r.url()).searchParams.get('aktask')));

					await runAction(page, editor, label);
					const reply = await waitForReply(page);

					expect(tasks, 'The AI task does not match the Stream option').toContain(stream ? 'proxy' : 'generate');
					expect(plainText(reply), 'The reply is not the dummy\'s').toMatch(/^\[echo\] /);
					expect(plainText(reply), 'The reply does not carry the article text').toContain(plainText(input));

					await page.locator('#plg_system_aitiny_accept').click();
					await expect.poll(async () => plainText(await getEditorContent(page)), {message: 'Accepting did not put the reply in the article'})
						.toContain('[echo]');
				});
			}
		});
	}
}

for (const provider of PROVIDERS)
{
	test.describe.serial(`${provider} / tinymce`, () =>
	{
		// Every group sets its own provider and mode: an earlier group failing half-way must not leave this one on
		// another provider, or streaming.
		test.beforeAll(() =>
		{
			useProvider(provider);
			setParams({stream: 0});
		});

		test(`${provider} / tinymce / gen`, async ({page}) =>
		{
			test.fixme(!!knownBug(`${provider}/gen`), knownBug(`${provider}/gen`));

			const input = '<p>Write one short sentence about lighthouses.</p>';

			await openArticle(page, 'tinymce');
			await setEditorContent(page, input);

			await runAction(page, 'tinymce', 'AI Generate');
			const reply = await waitForReply(page);

			expect(reply, 'The AI reply is empty').not.toBe('');
			expect(plainText(reply), 'The AI handed the input back unchanged').not.toBe(plainText(input));
			await expectNoReasoning(page);

			await page.locator('#plg_system_aitiny_accept').click();
			await expect.poll(async () => plainText(await getEditorContent(page)), {message: 'Accepting the reply did not change the article'})
				.not.toBe(plainText(input));
		});
	});

	test.describe.serial(`${provider} / tinymce / streaming`, () =>
	{
		test.beforeAll(() =>
		{
			useProvider(provider);
			setParams({stream: 1});
		});

		test.afterAll(() => setParams({stream: 0}));

		test(`${provider} / tinymce / streaming gen`, async ({page}) =>
		{
			test.fixme(!!knownBug(`${provider}/streaming gen`), knownBug(`${provider}/streaming gen`));

			await openArticle(page, 'tinymce');
			await setEditorContent(page, '<p>Write one short sentence about lighthouses.</p>');

			const viaProxy = page.waitForRequest(r => r.url().includes('aktask=proxy'), {timeout: 30_000});

			await runAction(page, 'tinymce', 'AI Generate');
			await viaProxy;
			const reply = await waitForReply(page);

			expect(reply, 'The streamed AI reply is empty').not.toBe('');
			await expectNoReasoning(page);
		});
	});
}
