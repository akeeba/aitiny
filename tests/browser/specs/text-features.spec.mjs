/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Every text action, in TinyMCE and in JCE, against every live provider. The checks are deliberately loose: the
 * reply exists, it is not the input handed back, and accepting it changes the article. Exact wording is the model's
 * business, not ours.
 */
import {
	test, expect, PROVIDERS, useProvider, setParams, openArticle, setEditorContent, getEditorContent, runAction,
	waitForReply, plainText, rawReplies,
} from '../fixtures.mjs';

// Each input needs the rewrite its action performs, so "returned unchanged" is a real failure, not a fair verdict.
const FORMAL  = '<p>Pursuant to established maritime regulations, the designated custodian of the lighthouse shall ascend the stairway each evening in order to activate the illumination apparatus.</p>';
const CASUAL  = '<p>hey so the lighthouse guy basically just goes up the stairs every night lol and turns the big lamp on so the ships dont crash or whatever</p>';
const WORDY   = '<p>Every single evening, without fail, as the sun slowly and gradually sinks down below the distant horizon line, the lighthouse keeper, who is the person in charge of looking after the lighthouse, climbs up all of the many steps of the long spiral staircase in order to be able to light the lamp at the very top.</p>';
const ARTICLE = '<p>The lighthouse keeper climbed the spiral stairs every evening to light the lamp for the ships that passed the rocky headland.</p>';

/**
 * Provider/feature pairs failing because of a bug in AITiny: written to pass once it is fixed, marked fixme until then.
 */
const THINK_BUG = 'New bug: a reasoning model\'s inline <think>…</think> block reaches the article (MiniMax-M3)';

const KNOWN_BUGS = {
	'anthropic/friendly': 'New bug: Friendly fails with Anthropic; its default temperature (1.3) is outside Anthropic\'s 0..1 range',
	...Object.fromEntries(['gen', 'proofread', 'friendly', 'professional', 'concise', 'translate-greek', 'streaming gen'].map(f => [`minimax/${f}`, THINK_BUG])),
};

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
	{feature: 'translate-greek', label: 'Translate To Greek', input: ARTICLE, greek: true},
];

for (const provider of PROVIDERS)
{
	for (const editor of ['tinymce', 'jce'])
	{
		test.describe.serial(`${provider} / ${editor}`, () =>
		{
			// Every group sets its own provider and mode: an earlier group failing half-way must not leave this one on
			// another provider, or streaming.
			test.beforeAll(() =>
			{
				useProvider(provider);
				setParams({stream: 0});
			});

			for (const {feature, label, input, greek} of ACTIONS)
			{
				test(`${provider} / ${editor} / ${feature}`, async ({page}) =>
				{
					test.fixme(!!knownBug(`${provider}/${feature}`), knownBug(`${provider}/${feature}`));

					await openArticle(page, editor);
					await setEditorContent(page, input);

					await runAction(page, editor, label);
					const reply = await waitForReply(page);

					expect(reply, 'The AI reply is empty').not.toBe('');
					expect(plainText(reply), 'The AI handed the input back unchanged').not.toBe(plainText(input));
					await expectNoReasoning(page);

					if (greek)
					{
						expect(reply, 'The translation has no Greek in it').toMatch(/[Ͱ-Ͽ]/);
					}

					await page.locator('#plg_system_aitiny_accept').click();
					await expect.poll(async () => plainText(await getEditorContent(page)), {message: 'Accepting the reply did not change the article'})
						.not.toBe(plainText(input));
				});
			}
		});
	}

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
