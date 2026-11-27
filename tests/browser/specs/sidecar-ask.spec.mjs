/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The AI overlay's Ask tab, with conversations saved and not saved. The Custom service points at the echo stub
 * (tests/integration/docker/fixtures/echo-ai.php), which replies with the message it received: the replies are known
 * exactly, and no AI provider is called. Runs once, not per provider.
 */
import {readFileSync} from 'node:fs';
import {
	test, expect, ADMIN_ID, SIDECAR_PAGE, sql, setParams, useEchoStub, removeEchoStub, resetSidecar, deleteSidecarData,
	openSidecar, waitForAskReply,
} from '../fixtures.mjs';

const NEW_CONVERSATION = 'New conversation';

const unique = text => `${text} ${Date.now()}${Math.floor(Math.random() * 1e6)}`;

/**
 * The Super User's saved conversations: [id, title], newest first.
 */
const savedConversations = () => sql(`SELECT id, title FROM #__aitiny_conversations WHERE user_id = ${ADMIN_ID} ORDER BY id DESC`);

test.describe.serial('sidecar / ask', () =>
{
	test.beforeAll(() =>
	{
		resetSidecar();
		useEchoStub();
	});

	test.beforeEach(() => deleteSidecarData());

	test.afterAll(() =>
	{
		removeEchoStub();
		resetSidecar();
		deleteSidecarData();
	});

	test('sidecar / ask / echo / saved conversation', async ({page}) =>
	{
		const message = unique('Echo check');

		await page.goto(SIDECAR_PAGE);
		await openSidecar(page, 'ask');

		const ask     = page.locator('#aitiny-sidecar-panel-ask');
		const warning = ask.locator('[data-ask-warning]');
		const title   = ask.locator('[data-ask-title]');

		// Start afresh: the session may still point at a conversation of an earlier test. New tells the server in the
		// background; let that finish first, or it could overwrite the session's current conversation set by Send.
		await ask.locator('[data-action="new"]').click();
		await page.waitForLoadState('networkidle');

		// Before the first message: the full warning, including the one about saved conversations.
		await expect(warning).toBeVisible();
		await expect(warning).toContainText('unencrypted');
		await expect(ask.locator('[data-action="export"]')).toBeDisabled();

		await ask.locator('#aitiny-sidecar-ask-input').fill(message);
		await ask.locator('[data-ask-send]').click();

		expect(await waitForAskReply(page), 'The echo stub did not get the message as typed').toContain(message);
		await expect(ask.locator('article.aitiny-sidecar-msg-user .aitiny-sidecar-msg-body')).toHaveText(message);
		await expect(warning, 'The warning is still there after the first message').toBeHidden();
		await expect(ask.locator('[data-ask-input]')).toHaveValue('');

		// The AI names the conversation after the first reply (here: the echo of the title request).
		await expect(title).not.toHaveText(NEW_CONVERSATION);

		// Saved: the conversation and both messages are in the database.
		await expect.poll(() => savedConversations().length, {message: 'The conversation was not saved'}).toBe(1);
		const [[id]] = savedConversations();
		expect(sql(`SELECT role FROM #__aitiny_messages WHERE conversation_id = ${id} ORDER BY id`).map(row => row[0]))
			.toEqual(['user', 'assistant']);

		// Rename.
		const newTitle = unique('Lighthouse talk');

		await ask.locator('[data-ask-rename]').click();
		await ask.locator('#aitiny-sidecar-ask-title-input').fill(newTitle);
		await ask.locator('#aitiny-sidecar-ask-title-input').press('Enter');

		await expect(title).toHaveText(newTitle);
		await expect.poll(() => savedConversations()[0]?.[1], {message: 'The new title was not saved'}).toBe(newTitle);

		// Export: a Markdown file with the title and the conversation.
		const download = page.waitForEvent('download');
		await ask.locator('[data-action="export"]').click();
		const file = await download;

		expect(file.suggestedFilename()).toMatch(/\.md$/);
		const markdown = readFileSync(await file.path(), 'utf8');
		expect(markdown).toContain(newTitle);
		expect(markdown).toContain(message);

		// Copy menu: four formats.
		const reply = ask.locator('article.aitiny-sidecar-msg-assistant').first();

		await reply.locator('.aitiny-sidecar-copy-toggle').click();
		const items = reply.locator('.aitiny-sidecar-copy-menu [data-format]');
		await expect(items).toHaveCount(4);
		await expect(items.first()).toBeVisible();
		expect(await items.evaluateAll(buttons => buttons.map(button => button.dataset.format)))
			.toEqual(['plain', 'markdown', 'html', 'rich']);

		// The arrow keys move in the menu.
		await expect(items.first()).toBeFocused();
		await page.keyboard.press('ArrowDown');
		await expect(items.nth(1)).toBeFocused();
		await page.keyboard.press('ArrowUp');
		await expect(items.first()).toBeFocused();

		// Escape closes the menu, not the overlay.
		await page.keyboard.press('Escape');
		await expect(items.first()).toBeHidden();
		await expect(page.locator('#aitiny-sidecar')).toBeVisible();

		// The conversation is still there after a page load: it is the session's current conversation.
		await page.waitForLoadState('networkidle');
		await page.reload();
		await openSidecar(page, 'ask');

		await expect(title).toHaveText(newTitle);
		await expect(ask.locator('article.aitiny-sidecar-msg')).toHaveCount(2);
		await expect(warning).toBeHidden();

		// Delete: gone from the database; the tab starts a new conversation.
		await ask.locator('[data-action="delete"]').click();

		await expect(title).toHaveText(NEW_CONVERSATION);
		await expect(ask.locator('article.aitiny-sidecar-msg')).toHaveCount(0);
		await expect(warning).toBeVisible();
		await expect.poll(() => savedConversations().length, {message: 'The conversation was not deleted'}).toBe(0);
		await page.waitForLoadState('networkidle');
	});

	test('sidecar / ask / echo / conversation not saved', async ({page}) =>
	{
		setParams({conversations_save: 0});

		try
		{
			const first  = unique('First unsaved question');
			const second = unique('Second unsaved question');

			await page.goto(SIDECAR_PAGE);
			await openSidecar(page, 'ask');

			const ask     = page.locator('#aitiny-sidecar-panel-ask');
			const warning = ask.locator('[data-ask-warning]');

			// No Conversations tab, and no warning about saving.
			await expect(page.locator('#aitiny-sidecar-tab-conversations')).toHaveCount(0);
			await expect(warning).toBeVisible();
			await expect(warning).not.toContainText('unencrypted');

			await ask.locator('#aitiny-sidecar-ask-input').fill(first);
			await ask.locator('[data-ask-send]').click();
			expect(await waitForAskReply(page, 1)).toContain(first);
			await expect(warning).toBeHidden();

			// The title request of the first reply; wait for it, so it is not cut short by the end of the test.
			await expect(ask.locator('[data-ask-title]')).not.toHaveText(NEW_CONVERSATION);

			// The page keeps the history; the echo stub answers the newest message.
			await ask.locator('#aitiny-sidecar-ask-input').fill(second);
			await ask.locator('#aitiny-sidecar-ask-input').press('Enter');
			expect(await waitForAskReply(page, 2)).toContain(second);
			await expect(ask.locator('article.aitiny-sidecar-msg')).toHaveCount(4);

			expect(savedConversations(), 'An unsaved conversation is in the database').toEqual([]);

			// Delete only clears the page.
			await ask.locator('[data-action="delete"]').click();
			await expect(ask.locator('article.aitiny-sidecar-msg')).toHaveCount(0);
			await expect(warning).toBeVisible();
		}
		finally
		{
			setParams({conversations_save: 1});
		}
	});

	test('sidecar / ask / an empty message is not sent', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		await openSidecar(page, 'ask');

		const ask = page.locator('#aitiny-sidecar-panel-ask');

		await ask.locator('[data-action="new"]').click();
		await page.waitForLoadState('networkidle');
		await ask.locator('#aitiny-sidecar-ask-input').fill('   ');
		await ask.locator('[data-ask-send]').click();

		await expect(ask.locator('[data-ask-errors]')).toContainText('Please type a message.');
		await expect(ask.locator('article.aitiny-sidecar-msg')).toHaveCount(0);
		expect(savedConversations()).toEqual([]);
	});
});
