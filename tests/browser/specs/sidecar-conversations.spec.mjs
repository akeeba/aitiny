/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The AI overlay's Conversations tab: list, search (with the search button), open in the Ask tab, delete one, delete
 * all after confirming. The conversations are saved through the overlay's own `send` op, which stores a message
 * without asking the AI: no AI calls here.
 */
import {
	test, expect, ADMIN_ID, SIDECAR_PAGE, sql, resetSidecar, deleteSidecarData, openSidecar, answerConfirm, confirmsAsked,
} from '../fixtures.mjs';

const run = `${Date.now()}${Math.floor(Math.random() * 1e6)}`;

/** Title, and a word only its message contains. */
const CONVERSATIONS = [
	{title: `Lighthouses ${run}`, word: `beacon${run}`},
	{title: `Harbours ${run}`, word: `quay${run}`},
	{title: `Ships ${run}`, word: `hull${run}`},
];

const savedIds = () => sql(`SELECT id FROM #__aitiny_conversations WHERE user_id = ${ADMIN_ID} ORDER BY id`).map(row => parseInt(row[0], 10));

/**
 * Saves the conversations through the overlay's API, as the Ask tab does, and names them. Returns their IDs.
 */
async function seedConversations(page)
{
	await page.waitForFunction(() => !!window.AITinySidecar);

	return page.evaluate(async conversations =>
	{
		const api = window.AITinySidecar.api;
		const ids = [];

		for (const {title, word} of conversations)
		{
			const sent = await api.call('sidecarAsk', 'send', {conversation_id: 0, message: `A question about the ${word}.`});

			await api.call('sidecarConversations', 'rename', {id: sent.conversation_id, title});
			ids.push(sent.conversation_id);
		}

		return ids;
	}, CONVERSATIONS);
}

test.describe.serial('sidecar / conversations', () =>
{
	test.beforeAll(() =>
	{
		resetSidecar();
		deleteSidecarData();
	});

	test.afterAll(() =>
	{
		resetSidecar();
		deleteSidecarData();
	});

	test('sidecar / conversations / list, search, open, delete, delete all', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		const ids = await seedConversations(page);

		expect(savedIds()).toEqual([...ids].sort((a, b) => a - b));

		await openSidecar(page, 'conversations');

		const tab  = page.locator('#aitiny-sidecar-panel-conversations');
		const rows = tab.locator('li.aitiny-sidecar-conversation');
		const row  = id => tab.locator(`li.aitiny-sidecar-conversation[data-id="${id}"]`);

		// The list: newest message first.
		await expect(rows).toHaveCount(3);
		expect(await rows.evaluateAll(items => items.map(item => parseInt(item.dataset.id, 10)))).toEqual([...ids].reverse());
		await expect(row(ids[0]).locator('.aitiny-sidecar-conversation-title')).toHaveText(CONVERSATIONS[0].title);

		// Search, with the search button: matches the messages, not only the titles.
		const search = tab.locator('#aitiny-sidecar-conv-search');
		const button = tab.locator('[data-conv-search-form] button[type="submit"]');

		await search.fill(CONVERSATIONS[1].word);
		await button.click();
		await expect(rows).toHaveCount(1);
		await expect(row(ids[1])).toHaveCount(1);

		await search.fill(`nothing${run}`);
		await button.click();
		await expect(rows).toHaveCount(0);
		await expect(tab.locator('[data-conv-status]')).toContainText('No conversations match your search.');

		await search.fill('');
		await button.click();
		await expect(rows).toHaveCount(3);

		// Open: the conversation shows in the Ask tab.
		await row(ids[2]).locator('.aitiny-sidecar-conversation-open').click();

		const ask = page.locator('#aitiny-sidecar-panel-ask');

		await expect(page.locator('#aitiny-sidecar-tab-ask')).toHaveAttribute('aria-selected', 'true');
		await expect(ask.locator('[data-ask-title]')).toHaveText(CONVERSATIONS[2].title);
		await expect(ask.locator('article.aitiny-sidecar-msg-user .aitiny-sidecar-msg-body')).toHaveText(`A question about the ${CONVERSATIONS[2].word}.`);

		// Delete one row: gone from the list and the database. It was open in Ask, which starts afresh.
		await page.locator('#aitiny-sidecar-tab-conversations').click();
		await expect(rows).toHaveCount(3);
		await row(ids[2]).locator('.aitiny-sidecar-conversation-delete').click();

		await expect(rows).toHaveCount(2);
		await expect(row(ids[2])).toHaveCount(0);
		await expect.poll(savedIds, {message: 'The conversation is still in the database'}).toEqual([ids[0], ids[1]]);
		await expect(ask.locator('[data-ask-title]')).toHaveText('New conversation');

		// Delete all asks first; saying no keeps everything.
		const deleteAll = tab.locator('[data-conv-delete-all]');

		await answerConfirm(page, false);
		await deleteAll.click();
		expect(await confirmsAsked(page)).toEqual(['Delete ALL your saved conversations? This cannot be undone.']);
		await expect(rows).toHaveCount(2);
		expect(savedIds()).toEqual([ids[0], ids[1]]);

		// Saying yes deletes them all.
		await answerConfirm(page, true);
		await deleteAll.click();

		await expect(rows).toHaveCount(0);
		await expect(tab.locator('[data-conv-status]')).toContainText('You have no saved conversations yet.');
		await expect.poll(savedIds, {message: 'Delete all left conversations in the database'}).toEqual([]);
		expect(sql(`SELECT COUNT(*) FROM #__aitiny_messages WHERE conversation_id IN (${ids.join(',')})`)).toEqual([['0']]);

		await page.waitForLoadState('networkidle');
	});
});
