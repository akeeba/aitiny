/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The AI Preferences tab of the backend user edit page, and the memory file controls on it: the memory file and the
 * preferences about the user's own data (Save conversations, Memory, site details, Dream) only on the user's own
 * profile, and another administrator cannot change them even by tampering with the form; Reset fills the editor with a
 * fresh memory file without saving; saving the editor, restoring an earlier version and deleting the memory file. The
 * memory files are written with SQL or through the form: no AI calls.
 */
import {
	test, expect, ADMIN_ID, sql, resetSidecar, deleteSidecarData, ensureOtherSuperUser, answerConfirm, confirmsAsked,
} from '../fixtures.mjs';

const EDITOR_ID = 'jform_aitiny_memory_file_content';

const editUrl = id => `/administrator/index.php?option=com_users&task=user.edit&id=${id}`;

/**
 * The Super User's memory file versions, oldest first: [id, content, source]. `mysql -N` escapes line breaks.
 */
const memoryVersions = () => sql(`SELECT id, content, source FROM #__aitiny_memory WHERE user_id = ${ADMIN_ID} ORDER BY id`)
	.map(([id, content, source]) => ({id: parseInt(id, 10), content: content.replace(/\\n/g, '\n'), source}));

/**
 * Saves a memory file version for the Super User, `minutesAgo` minutes old. Plain text without quotes only.
 */
function addMemoryVersion(content, minutesAgo)
{
	expect(content).not.toMatch(/['\\]/);

	sql(`INSERT INTO #__aitiny_memory (user_id, content, source, created)
		VALUES (${ADMIN_ID}, '${content.replace(/\n/g, '\\n')}', 'user', UTC_TIMESTAMP() - INTERVAL ${minutesAgo} MINUTE)`);
}

/**
 * Reads or writes the memory file editor (CodeMirror, or a plain textarea) through Joomla's editor API.
 */
async function editorValue(page, value = null)
{
	return page.evaluate(async ([id, text]) =>
	{
		let editor = null;

		try
		{
			// The page's import map resolves editor-api.
			editor = (await import('editor-api')).JoomlaEditor.get(id) ?? null;
		}
		catch (e)
		{
			// Not resolvable from here: try the deprecated global below.
		}

		// Joomla 5's deprecated access to the same registry (it logs a deprecation warning, not an error).
		editor ??= window.Joomla?.editors?.instances?.[id] ?? null;

		// No editor registered: a plain textarea.
		const textarea = document.getElementById(id);

		if (text !== null)
		{
			editor ? editor.setValue(text) : (textarea.value = text);
		}

		return editor ? editor.getValue() : textarea?.value ?? null;
	}, [EDITOR_ID, value]);
}

/**
 * Opens a user's edit page on the AI Preferences tab.
 */
async function openAiPreferences(page, userId)
{
	await page.goto(editUrl(userId));
	await page.getByRole('tab', {name: 'AI Preferences'}).click();
}

/**
 * Saves the user edit form (Save, not Save & Close) and waits for Joomla's confirmation.
 */
async function saveProfile(page)
{
	await Promise.all([
		page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('option=com_users')),
		page.locator('#toolbar-apply button, button.button-apply').first().click(),
	]);
	await page.waitForLoadState('load');
	await expect(page.locator('joomla-alert[type="success"], .alert-success').first()).toBeVisible();
}

test.describe.serial('sidecar / profile', () =>
{
	let otherId = 0;

	test.beforeAll(() =>
	{
		resetSidecar();
		deleteSidecarData();
		otherId = ensureOtherSuperUser();
	});

	test.afterAll(() =>
	{
		resetSidecar();
		deleteSidecarData();
	});

	test.beforeEach(() => deleteSidecarData());

	test('sidecar / profile / own profile has the AI Preferences and the memory file', async ({page}) =>
	{
		await openAiPreferences(page, ADMIN_ID);

		await expect(page.locator('[name="jform[params][aitiny_overlay]"]').first()).toBeAttached();
		await expect(page.locator('[name="jform[params][aitiny_save]"]')).toBeVisible();
		await expect(page.locator(`#${EDITOR_ID}`)).toHaveCount(1);
		await expect(page.locator('.aitiny-memory-reset-button')).toBeVisible();
		await expect(page.locator('[name="jform[aitiny_memory_file][delete]"]').first()).toBeAttached();
	});

	test('sidecar / profile / another user\'s profile has their overlay preferences only', async ({page}) =>
	{
		await openAiPreferences(page, otherId);

		await expect(page.locator('[name="jform[params][aitiny_overlay]"]').first()).toBeAttached();
		await expect(page.locator('[name="jform[params][aitiny_button]"]')).toBeAttached();

		// The preferences about the user's own data, and the memory file, are the owner's alone.
		for (const name of ['aitiny_save', 'aitiny_memory', 'aitiny_siteinfo', 'aitiny_dream'])
		{
			await expect(page.locator(`[name="jform[params][${name}]"]`), name).toHaveCount(0);
		}

		await expect(page.locator(`#${EDITOR_ID}`)).toHaveCount(0);
		await expect(page.locator('.aitiny-memory-reset-button')).toHaveCount(0);
		await expect(page.locator('[name^="jform[aitiny_memory_file]"]')).toHaveCount(0);
	});

	test('sidecar / profile / saving another user\'s profile keeps their data and their own-data preferences', async ({page}) =>
	{
		deleteSidecarData(otherId);
		sql(`INSERT INTO #__aitiny_conversations (user_id, title, options, created, modified, dream_watermark)
			VALUES (${otherId}, 'Not yours', '{}', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 0)`);
		sql(`INSERT INTO #__aitiny_memory (user_id, content, source, created)
			VALUES (${otherId}, '# Memory', 'user', UTC_TIMESTAMP())`);

		const ownDataPreferences = () => sql(`SELECT JSON_EXTRACT(params, '$.aitiny_save'), JSON_EXTRACT(params, '$.aitiny_memory')
			FROM #__users WHERE id = ${otherId}`)[0];
		const before             = ownDataPreferences();

		try
		{
			await openAiPreferences(page, otherId);

			// A tampered form: the fields are not there, so post them anyway.
			await page.evaluate(() =>
			{
				const form = document.getElementById('user-form');

				for (const name of ['aitiny_save', 'aitiny_memory'])
				{
					const input = document.createElement('input');
					input.type  = 'hidden';
					input.name  = `jform[params][${name}]`;
					input.value = '0';
					form.append(input);
				}
			});

			await saveProfile(page);

			expect(ownDataPreferences(), 'Another administrator changed the user\'s own-data preferences').toEqual(before);
			expect(sql(`SELECT COUNT(*) FROM #__aitiny_conversations WHERE user_id = ${otherId}`)[0][0]).toBe('1');
			expect(sql(`SELECT COUNT(*) FROM #__aitiny_memory WHERE user_id = ${otherId}`)[0][0]).toBe('1');
		}
		finally
		{
			deleteSidecarData(otherId);
			sql(`UPDATE #__users SET params = JSON_REMOVE(params, '$.aitiny_save', '$.aitiny_memory')
				WHERE id = ${otherId} AND JSON_VALID(params)`);
		}
	});

	test('sidecar / profile / a Registered user\'s profile has no AI Preferences', async ({page}) =>
	{
		const username = process.env.AKEEBA_E2E_FRONTEND_USER ?? 'reader';
		const [[readerId]] = sql(`SELECT id FROM #__users WHERE username = '${username}'`);

		await page.goto(editUrl(readerId));

		await expect(page.locator('#jform_username')).toBeVisible();
		await expect(page.getByRole('tab', {name: 'AI Preferences'})).toHaveCount(0);
		await expect(page.locator('[name^="jform[params][aitiny_"]')).toHaveCount(0);
	});

	test('sidecar / profile / the editor shows the memory file, and Reset replaces it without saving', async ({page}) =>
	{
		addMemoryVersion('# Memory\n\n- Likes lighthouses', 5);

		await openAiPreferences(page, ADMIN_ID);
		await expect.poll(() => editorValue(page)).toContain('Likes lighthouses');

		await answerConfirm(page, true);
		await page.locator('.aitiny-memory-reset-button').click();

		await expect(page.locator('#jform_aitiny_memory_file_reset-status')).toHaveText('Done. Save to keep it.');
		expect(await confirmsAsked(page)).toHaveLength(1);

		const seed = await editorValue(page);

		expect(seed).toMatch(/^# Memory\n/);
		expect(seed).not.toContain('Likes lighthouses');
		// Nothing is saved until the form is.
		expect(memoryVersions().map(version => version.content)).toEqual(['# Memory\n\n- Likes lighthouses']);
	});

	test('sidecar / profile / saving the editor saves a new version', async ({page}) =>
	{
		const content = `# Memory\n\n- Edited in the profile ${Date.now()}`;

		await openAiPreferences(page, ADMIN_ID);
		await editorValue(page, content);
		await saveProfile(page);

		const versions = memoryVersions();

		expect(versions.map(({content, source}) => ({content, source}))).toEqual([{content, source: 'user'}]);

		// The editor shows it after saving.
		await page.getByRole('tab', {name: 'AI Preferences'}).click();
		await expect.poll(() => editorValue(page)).toBe(content);
	});

	test('sidecar / profile / restoring an earlier version', async ({page}) =>
	{
		addMemoryVersion('# Memory\n\n- The first version', 10);
		addMemoryVersion('# Memory\n\n- The second version', 5);

		const [first] = memoryVersions();

		await openAiPreferences(page, ADMIN_ID);
		await page.locator(`input[name="jform[aitiny_memory_file][restore]"][value="${first.id}"]`).check();
		await saveProfile(page);

		const versions = memoryVersions();
		const current  = versions[versions.length - 1];

		expect(versions).toHaveLength(3);
		expect(current.content).toBe('# Memory\n\n- The first version');
		expect(current.source).toBe('rollback');
	});

	test('sidecar / profile / deleting the memory file', async ({page}) =>
	{
		addMemoryVersion('# Memory\n\n- Soon forgotten', 10);
		addMemoryVersion('# Memory\n\n- Also soon forgotten', 5);

		await openAiPreferences(page, ADMIN_ID);
		await page.locator('input[name="jform[aitiny_memory_file][delete]"][value="1"]').check();
		await saveProfile(page);

		expect(memoryVersions(), 'The memory file or its history is still in the database').toEqual([]);
	});
});
