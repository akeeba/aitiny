/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * State helpers for the browser specs. Everything is set up programmatically, never by clicking through the plugin
 * options: AI provider settings carry API keys, and Playwright keeps traces and screenshots of failed tests.
 */
import {test as base, expect, collectPageProblems, PHP_ERROR_PATTERN} from '../../../buildfiles/playwright/lib/index.mjs';
import {execFileSync} from 'node:child_process';
import {copyFileSync, readFileSync, rmSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here      = dirname(fileURLToPath(import.meta.url));
const dockerDir = process.env.AITINY_E2E_DOCKER_DIR ?? join(here, '..', 'integration', 'docker');

export const PROVIDERS   = ['minimax', 'openai', 'google', 'anthropic'];
export const ARTICLE_ID  = process.env.AITINY_E2E_ARTICLE_ID ?? '1';
export const SAMPLE_IMAGE = process.env.AITINY_E2E_IMAGE ?? 'images/aitiny-e2e/sample.png';
export const WWW         = process.env.AKEEBA_E2E_WWW ?? join(dockerDir, 'www');
export const JCE_MAJOR   = process.env.AITINY_E2E_JCE_MAJOR ?? '2';
export const JCE_PRO     = process.env.AITINY_E2E_JCE_PRO ?? '0';

/**
 * Runs `docker compose exec -T <service> <command…>` with `input` on STDIN. Errors never include the input: it may
 * hold an API key.
 */
function compose(service, command, input = '')
{
	try
	{
		return execFileSync('docker', ['compose', 'exec', '-T', service, ...command], {cwd: dockerDir, input, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe']});
	}
	catch (e)
	{
		throw new Error(`docker compose exec ${service} ${command[0]} failed (exit ${e.status})`);
	}
}

/**
 * Runs SQL in the db container ("#__" is the table prefix) and returns the rows as arrays of strings.
 */
export function sql(statement)
{
	const prefix = process.env.AITINY_E2E_DB_PREFIX ?? 'test_';
	const output = compose(
		'db',
		['mysql', '-N', '-uroot', `-p${process.env.AITINY_E2E_DB_ROOT_PASSWORD ?? 'root'}`, process.env.AITINY_E2E_DB_NAME ?? 'integration'],
		statement.replaceAll('#__', prefix)
	);

	// `mysql -N` prints each row on its own line, values tab-separated (tabs and newlines inside a value are escaped).
	// A row of one empty value is an empty line, so only the newline ending the last row may be dropped.
	return output === '' ? [] : output.replace(/\n$/, '').split('\n').map(line => line.split('\t'));
}

/**
 * Merges settings into the AITiny plugin parameters (tests/integration/docker/scripts/merge-params.php).
 */
export function setParams(params)
{
	compose('php', ['php', '/opt/e2e/merge-params.php'], JSON.stringify(params));
}

/**
 * Points AITiny at one of the live providers, using the settings run.sh exported.
 */
export function useProvider(provider)
{
	const value = key => process.env[`AITINY_${provider.toUpperCase()}_${key}`] ?? '';

	if (!value('SERVICE') || !value('APIKEY') || !value('MODEL'))
	{
		throw new Error(`Provider ${provider} is not configured: run the suite through tests/integration/docker/run.sh`);
	}

	const params = {service: value('SERVICE'), endpoint: value('ENDPOINT'), apikey: value('APIKEY'), model: value('MODEL')};

	if (value('IMAGE_SERVICE'))
	{
		Object.assign(params, {image_service: value('IMAGE_SERVICE'), image_apikey: value('IMAGE_APIKEY'), image_model: value('IMAGE_MODEL')});
	}

	setParams(params);
}

/** The providers whose image features are tested (they have image settings in .env; see run.sh). */
export const IMAGE_PROVIDERS = ['openai', 'google'];

/**
 * Whether the provider offers images in this suite. A provider which should have image settings but does not (the
 * environment run.sh prepares is missing, e.g. Playwright was started directly) is an error: silently dropping it
 * would make its image tests vanish from a green run.
 */
export function hasImages(provider)
{
	if (!IMAGE_PROVIDERS.includes(provider))
	{
		return false;
	}

	const prefix  = `AITINY_${provider.toUpperCase()}_IMAGE_`;
	const missing = ['SERVICE', 'APIKEY', 'MODEL'].map(key => prefix + key).filter(name => !process.env[name]);

	if (missing.length)
	{
		throw new Error(
			`The ${provider} image tests cannot run: ${missing.join(', ')} ${missing.length > 1 ? 'are' : 'is'} not set. ` +
			'Run the suite through tests/integration/docker/run.sh, which resolves them from .env (see tests/integration/README.md).'
		);
	}

	return true;
}

const ECHO_STUB  = 'echo-ai.php';
const FLUX_DUMMY = 'flux-ai.php';

/**
 * Copies one of the dummy AI services from tests/integration/docker/fixtures into the site's web root.
 */
function installDummy(file)
{
	copyFileSync(join(dockerDir, 'fixtures', file), join(WWW, file));
}

/**
 * Points the Custom text service at the dummy tests/integration/docker/fixtures/echo-ai.php, an OpenAI-compatible
 * endpoint which replies with the last user message it was sent, as JSON or streamed (the plugin's Stream option):
 * replies are known exactly, and nothing is paid for. `mode` is one of its modes ('all', 'fail'), or '' for the plain
 * echo. Undo with removeDummies().
 */
export function useTextDummy(mode = '')
{
	installDummy(ECHO_STUB);

	// The web container serves the site to the php container, which runs AITiny, as http://web/.
	setParams({service: 'Custom', endpoint: `http://web/${ECHO_STUB}/${mode ? `${mode}/` : ''}`, apikey: 'not-a-real-key', model: 'echo', try_start: 0});
}

/**
 * Points the image service at the dummy tests/integration/docker/fixtures/flux-ai.php, a free copy of the Flux API
 * which generates and edits images, always returning the same picture. `mode` is '' or 'fail'. Undo with
 * removeDummies().
 */
export function useImageDummy(mode = '')
{
	installDummy(FLUX_DUMMY);

	// AITiny calls https://<image_flux_endpoint>/v1/<model>; flux-dummy.test is the web container over HTTPS.
	setParams({image_service: 'Flux', image_flux_endpoint: `flux-dummy.test/${FLUX_DUMMY}${mode ? `/${mode}` : ''}`, image_apikey: 'not-a-real-key', image_model: 'flux-3-image'});
}

/**
 * Removes the dummy AI services and puts the suite's baseline providers back: MiniMax for text, no image service.
 */
export function removeDummies()
{
	rmSync(join(WWW, ECHO_STUB), {force: true});
	rmSync(join(WWW, FLUX_DUMMY), {force: true});
	useProvider('minimax');
	setParams({image_service: 'Gemini', image_flux_endpoint: 'api.bfl.ai', image_apikey: '', image_model: ''});
}

/**
 * The text dummy, not streaming. Undo with removeEchoStub().
 */
export function useEchoStub()
{
	useTextDummy();
	setParams({stream: 0});
}

/**
 * Removes the dummy AI services and puts the suite's baseline providers back.
 */
export function removeEchoStub()
{
	removeDummies();
}

/**
 * Runs a Joomla console command in the php container. Arguments are visible in process listings: never a provider
 * setting or anything else secret.
 */
export function joomlaCli(...args)
{
	return compose('php', ['php', 'cli/joomla.php', ...args]);
}

/**
 * The ID of a backend Super User for the tests, created on first use (tests/integration/src/SidecarTestCase.php
 * creates the same account). Its password is not a secret: the account only lives on the throwaway site.
 */
export function ensureOtherSuperUser()
{
	const username = 'aitiny-e2e-other';
	const find     = () => sql(`SELECT id FROM #__users WHERE username = '${username}'`);

	if (!find().length)
	{
		joomlaCli('user:add', `--username=${username}`, '--name=AITiny E2E Other Admin', '--password=Other-Passw0rd-E2E-Admin',
			'--email=aitiny-e2e-other@example.com', '--usergroup=Super Users');
	}

	return parseInt(find()[0][0], 10);
}

/**
 * Selects the editor for the Super User, both as their own preference and as the site default.
 */
export function useEditor(editor)
{
	sql(`UPDATE #__users SET params = JSON_SET(IF(JSON_VALID(params), params, '{}'), '$.editor', '${editor}') WHERE id = 1234`);
	compose('php', ['php', 'cli/joomla.php', 'config:set', `editor=${editor}`]);
}

const rawReplyBodies = new WeakMap();
const aitinyFailures = new WeakMap();

const isAitinyFailure = text => text.includes('Error executing the AI command');

/**
 * Watches the page for AITiny reporting a failure, as console.error() or alert(). The returned promise only ever
 * rejects, with the first failure. It must be set up before the page does anything: a reply can fail before the click
 * which asked for it returns, and a listener added after that never hears of it (gh-57).
 *
 * It also closes every dialog. Playwright only does so by itself while a page has no dialog listener, and an open
 * dialog blocks the page, down to the click which opened it.
 */
function watchAitinyFailures(page)
{
	const failure = new Promise((resolve, reject) =>
	{
		const check = text =>
		{
			if (isAitinyFailure(text))
			{
				reject(new Error(`AITiny reported an error: ${redact(text)}`));
			}
		};

		page.on('console', message => message.type() === 'error' && check(message.text()));
		page.on('dialog', dialog =>
		{
			check(dialog.message());

			// As Playwright would: dismissing "beforeunload" would cancel the navigation. The page may be gone by now.
			(dialog.type() === 'beforeunload' ? dialog.accept() : dialog.dismiss()).catch(() => {});
		});
	});

	// Not every test waits for an AI result.
	failure.catch(() => {});

	return failure;
}

/**
 * Everything AITiny's AJAX endpoints sent this page so far, verbatim (JSON, or the event stream when streaming).
 * The rendered reply hides markup such as <think>; this does not.
 */
export async function rawReplies(page)
{
	return (await Promise.all(rawReplyBodies.get(page) ?? [])).join('\n');
}

let exemptions = null;

/**
 * The declared reason a provider/feature pair does not run (tests/integration/exemptions.json), or null.
 */
export function exemption(provider, feature)
{
	exemptions ??= JSON.parse(readFileSync(join(here, '..', 'integration', 'exemptions.json'), 'utf8'));

	return exemptions[provider]?.[feature] ?? null;
}

export const articleEditUrl = () => `/administrator/index.php?option=com_content&task=article.edit&id=${ARTICLE_ID}`;

/**
 * `test` with page problem collection: every test fails on an uncaught JS exception, a console error, a failed
 * request or a PHP error on the page, and on any dialog. Specs which expect a console error must take() it themselves,
 * and those which expect a dialog, takeDialogs().
 */
export const test = base.extend({
	problems: [async ({page}, use) =>
	{
		const problems = collectPageProblems(page);
		const dialogs  = [];

		rawReplyBodies.set(page, []);
		aitinyFailures.set(page, watchAitinyFailures(page));
		page.on('response', response =>
		{
			if (response.url().includes('plugin=aitiny'))
			{
				rawReplyBodies.get(page).push(response.text().catch(() => ''));
			}
		});

		// An AITiny alert() is a failure report, so record every dialog; watchAitinyFailures() closes it.
		page.on('dialog', dialog => dialogs.push(`${dialog.type()}: ${redact(dialog.message())}`));

		await use({take: () => problems.take(), takeDialogs: () => dialogs.splice(0)});

		expect(problems.take(), 'Page problems').toEqual([]);
		expect(dialogs, 'Unexpected dialogs').toEqual([]);
		// The visible text only: Joomla's script options carry language strings such as "An error has occurred".
		expect(await page.locator('body').innerText().catch(() => ''), 'PHP error on the page').not.toMatch(PHP_ERROR_PATTERN);
	}, {auto: true}],
});

export {expect};

/**
 * The AITiny toolbar control in each editor. JCE 2.x still uses TinyMCE 3's split button.
 */
const AITINY_BUTTON = {
	tinymce: '.tox-tbtn[aria-label="AITiny"]',
	jce:     '#jform_articletext_aitiny_generate_open',
};

const MENU_ITEM = {
	// TinyMCE 7 (Joomla 6) labels menu items with aria-label, TinyMCE 6 (Joomla 5.4) with title.
	tinymce: label => `.tox-menu .tox-collection__item:is([aria-label="${label}"], [title="${label}"])`,
	jce:     label => `.mceMenuItem[title="${label}"]`,
};

/**
 * Opens the seeded article in the given editor and waits until AITiny's toolbar control is there.
 */
export async function openArticle(page, editor)
{
	useEditor(editor);
	await page.goto(articleEditUrl());
	await page.locator(AITINY_BUTTON[editor]).waitFor();
}

export async function setEditorContent(page, html)
{
	await page.evaluate(content => window.tinymce.get('jform_articletext').setContent(content), html);
}

export async function getEditorContent(page)
{
	return page.evaluate(() => window.tinymce.get('jform_articletext').getContent());
}

/**
 * Runs an AITiny action from the editor's AITiny menu.
 */
export async function runAction(page, editor, label)
{
	await page.locator(AITINY_BUTTON[editor]).click();
	await page.locator(MENU_ITEM[editor](label)).click();
}

/**
 * Waits for the AITiny modal to show a finished reply and returns its text. Fails on the AITiny error notification,
 * so a provider error is reported as itself instead of as a timeout.
 */
export async function waitForReply(page)
{
	await untilDoneOrFailed(page, expect(page.locator('#plg_system_aitiny_accept')).toBeVisible());

	return (await page.frameLocator('#plg_system_aitiny_response').locator('body').innerText({timeout: 10_000})).trim();
}

/**
 * Makes text from the page safe to put in a failure message: a provider's error text can echo an API key, and
 * Playwright prints (and keeps) failure messages. Anything shaped like a key or a long token is masked, then the
 * text is cut to 120 characters.
 */
export function redact(text)
{
	return String(text ?? '')
		.replace(/sk-[A-Za-z0-9_-]{4,}|AIza[A-Za-z0-9_-]{4,}|[A-Za-z0-9+/_=-]{20,}/g, '[redacted]')
		.slice(0, 120);
}

/**
 * Waits for `done` (a promise, usually an expect()) unless AITiny reports a failure first. AITiny reports failures
 * as console.error() plus an editor notification, or as an alert() outside the editor (meta, media fields). A failure
 * reported at any time since the test started counts, also one which came before this call.
 */
export async function untilDoneOrFailed(page, done)
{
	// A page the `problems` fixture did not set up is only watched from here on. Without a watcher the race would end
	// at once, not waiting for `done`.
	if (!aitinyFailures.has(page))
	{
		aitinyFailures.set(page, watchAitinyFailures(page));
	}

	await Promise.race([aitinyFailures.get(page), done]);
}

/**
 * Plain text of an HTML fragment, whitespace collapsed: what a reader would see.
 */
export function plainText(html)
{
	return html.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
}

// --- AI overlay ("sidecar") ------------------------------------------------------------------------------------------

/** The Super User run.sh creates. */
export const ADMIN_ID = 1234;

/** A backend page without an editor, where the overlay's keyboard shortcuts reach the page. */
export const SIDECAR_PAGE = '/administrator/index.php?option=com_content&view=articles';

/**
 * The overlay options every sidecar spec starts from: everything on, as the installer leaves them, Dream off, not
 * streaming. Group lists are emptied with '' (merge-params.php cannot shrink a saved list to an empty one).
 */
export const SIDECAR_PARAMS = {
	sidecar_enabled: 1, sidecar_button: 1, sidecar_groups_allow: '', sidecar_groups_deny: '',
	sidecar_shortcut_toggle: 'ALT-SHIFT-I',
	conversations_save: 1, conversations_groups_allow: '', conversations_groups_deny: '', conversations_max_per_user: 100,
	conversations_max_total: 0,
	memory_enabled: 1, memory_groups_allow: '', memory_groups_deny: '',
	dream_enabled: 0,
	custom_show: 1, custom_accesslevel: 6, image_show: 1, image_accesslevel: 6,
	stream: 0,
};

const AI_PREFERENCES = ['aitiny_overlay', 'aitiny_button', 'aitiny_save', 'aitiny_memory', 'aitiny_siteinfo', 'aitiny_dream'];

/**
 * Puts the overlay options and the Super User's AI Preferences ("Use Global") back to the defaults.
 */
export function resetSidecar()
{
	setParams(SIDECAR_PARAMS);
	sql(`UPDATE #__users SET params = JSON_REMOVE(IF(JSON_VALID(params), params, '{}'), ${AI_PREFERENCES.map(name => `'$.${name}'`).join(', ')}) WHERE id = ${ADMIN_ID}`);
}

/**
 * Deletes a user's saved conversations (with their messages) and memory file.
 */
export function deleteSidecarData(userId = ADMIN_ID)
{
	sql(`DELETE m FROM #__aitiny_messages m JOIN #__aitiny_conversations c ON c.id = m.conversation_id WHERE c.user_id = ${userId};
DELETE FROM #__aitiny_conversations WHERE user_id = ${userId};
DELETE FROM #__aitiny_memory WHERE user_id = ${userId};`);
}

/**
 * The overlay's visible toggle button. Atum repeats status bar modules in a "more" dropdown on narrow screens.
 */
export const sidecarToggle = page => page.locator('[data-aitiny-sidecar-toggle]:visible').first();

/**
 * Opens the overlay with its button and, optionally, shows a tab.
 */
export async function openSidecar(page, tab = null)
{
	await page.waitForFunction(() => !!window.AITinySidecar);

	const overlay = page.locator('#aitiny-sidecar');

	if (!await overlay.isVisible())
	{
		await sidecarToggle(page).click();
		await expect(overlay).toBeVisible();
	}

	if (tab)
	{
		await page.locator(`#aitiny-sidecar-tab-${tab}`).click();
		await expect(page.locator(`#aitiny-sidecar-tab-${tab}`)).toHaveAttribute('aria-selected', 'true');
	}

	return overlay;
}

/**
 * Waits for the Ask tab's reply number `count` (1 = the first) and returns its text. Fails with the tab's error
 * message (redacted) instead of timing out when the request fails.
 */
export async function waitForAskReply(page, count = 1)
{
	const replies = page.locator('#aitiny-sidecar article.aitiny-sidecar-msg-assistant:not(.aitiny-sidecar-msg-pending)');
	const error   = page.locator('#aitiny-sidecar [data-ask-errors] > *').first();

	// Both can be on the page: a streamed reply which could not be saved is shown along with the error. Unfiltered,
	// .or() would then fail on two matches (strict mode violation) and hide the error's message.
	await expect(replies.nth(count - 1).or(error).filter({visible: true}).first()).toBeVisible();

	if (await error.isVisible())
	{
		throw new Error(`The Ask tab reported an error: ${redact(await error.innerText())}`);
	}

	return (await replies.nth(count - 1).locator('.aitiny-sidecar-msg-body').innerText()).trim();
}

/**
 * Makes window.confirm() answer `answer` without a dialog, and records the questions asked in
 * window.__aitinyConfirms. A real dialog would count as unexpected (see the `problems` fixture).
 */
export async function answerConfirm(page, answer)
{
	await page.evaluate(value =>
	{
		window.__aitinyConfirms = window.__aitinyConfirms ?? [];
		window.confirm          = message =>
		{
			window.__aitinyConfirms.push(String(message));

			return value;
		};
	}, answer);
}

/**
 * The questions window.confirm() was asked since answerConfirm().
 */
export const confirmsAsked = page => page.evaluate(() => window.__aitinyConfirms ?? []);
