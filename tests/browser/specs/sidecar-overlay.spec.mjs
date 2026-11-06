/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * The AI overlay ("sidecar") shell on a backend page: the status bar button and the ALT-SHIFT-I shortcut open and
 * close it, Escape closes it, it remembers the last tab across page loads, and its other shortcuts only act while the
 * focus is inside it. No AI calls here.
 */
import {test, expect, SIDECAR_PAGE, setParams, resetSidecar, deleteSidecarData, openSidecar, sidecarToggle} from '../fixtures.mjs';

test.describe.serial('sidecar / overlay', () =>
{
	test.beforeAll(() =>
	{
		resetSidecar();
		deleteSidecarData();
	});

	test.afterAll(() => resetSidecar());

	test('sidecar / overlay / the AI button opens and closes it', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);

		const overlay = page.locator('#aitiny-sidecar');
		const toggle  = sidecarToggle(page);

		await expect(overlay).toBeHidden();
		await expect(toggle).toHaveAttribute('aria-expanded', 'false');
		// The shortcut is advertised on the button.
		await expect(toggle).toHaveAttribute('aria-keyshortcuts', /Alt\+Shift\+I/i);

		await toggle.click();
		await expect(overlay).toBeVisible();
		await expect(toggle).toHaveAttribute('aria-expanded', 'true');
		// The first tab (Ask) is shown, with the focus in its message box.
		await expect(page.locator('#aitiny-sidecar-tab-ask')).toHaveAttribute('aria-selected', 'true');
		await expect(page.locator('#aitiny-sidecar-ask-input')).toBeFocused();

		await toggle.click();
		await expect(overlay).toBeHidden();
		await expect(toggle).toHaveAttribute('aria-expanded', 'false');
	});

	test('sidecar / overlay / Escape closes it and returns the focus', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		await openSidecar(page);

		await page.keyboard.press('Escape');

		await expect(page.locator('#aitiny-sidecar')).toBeHidden();
		await expect(sidecarToggle(page)).toBeFocused();
	});

	test('sidecar / overlay / ALT-SHIFT-I opens and closes it', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		await page.waitForFunction(() => !!window.AITinySidecar);

		const overlay = page.locator('#aitiny-sidecar');

		// KeyI: the shortcut matches the physical key, whatever character Alt+Shift+I types on this keyboard layout.
		await page.keyboard.press('Alt+Shift+KeyI');
		await expect(overlay).toBeVisible();

		await page.keyboard.press('Alt+Shift+KeyI');
		await expect(overlay).toBeHidden();
	});

	test('sidecar / overlay / remembers the last tab across page loads', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		await openSidecar(page, 'image');
		await expect(page.locator('#aitiny-sidecar-panel-image')).toBeVisible();
		await expect(page.locator('#aitiny-sidecar-panel-ask')).toBeHidden();

		// The Ask tab may still be loading the session's conversation; a reload would abort that request.
		await page.waitForLoadState('networkidle');
		await page.reload();
		await openSidecar(page);

		await expect(page.locator('#aitiny-sidecar-tab-image')).toHaveAttribute('aria-selected', 'true');
		await expect(page.locator('#aitiny-sidecar-panel-image')).toBeVisible();
		await expect(page.locator('#aitiny-sidecar-image-prompt')).toBeFocused();
	});

	test('sidecar / overlay / tab and action shortcuts only work with the focus inside it', async ({page}) =>
	{
		await page.goto(SIDECAR_PAGE);
		await openSidecar(page, 'ask');

		// Focus inside the overlay: CTRL-SHIFT-2 shows the Image tab.
		await page.keyboard.press('Control+Shift+Digit2');
		await expect(page.locator('#aitiny-sidecar-tab-image')).toHaveAttribute('aria-selected', 'true');

		// Focus in the page, with the overlay still open: the page keeps the key, the overlay ignores it.
		await page.locator('#filter_search').focus();
		await page.keyboard.press('Control+Shift+Digit1');
		// Give a wrongly bound shortcut the time to act.
		await page.waitForTimeout(500);
		await expect(page.locator('#aitiny-sidecar')).toBeVisible();
		await expect(page.locator('#aitiny-sidecar-tab-image')).toHaveAttribute('aria-selected', 'true');

		// The toggle shortcut works from anywhere.
		await page.keyboard.press('Alt+Shift+KeyI');
		await expect(page.locator('#aitiny-sidecar')).toBeHidden();
	});

	test('sidecar / overlay / without the AI button the shortcut still works', async ({page}) =>
	{
		setParams({sidecar_button: 0});

		try
		{
			await page.goto(SIDECAR_PAGE);
			await page.waitForFunction(() => !!window.AITinySidecar);

			await expect(page.locator('[data-aitiny-sidecar-toggle]')).toHaveCount(0);

			await page.keyboard.press('Alt+Shift+KeyI');
			await expect(page.locator('#aitiny-sidecar')).toBeVisible();
		}
		finally
		{
			setParams({sidecar_button: 1});
		}
	});

	test('sidecar / overlay / an emptied shortcut is disabled', async ({page}) =>
	{
		setParams({sidecar_shortcut_toggle: ''});

		try
		{
			await page.goto(SIDECAR_PAGE);
			await page.waitForFunction(() => !!window.AITinySidecar);

			await page.keyboard.press('Alt+Shift+KeyI');
			// Give a wrongly bound shortcut the time to act.
			await page.waitForTimeout(500);
			await expect(page.locator('#aitiny-sidecar')).toBeHidden();

			// The button still works.
			await sidecarToggle(page).click();
			await expect(page.locator('#aitiny-sidecar')).toBeVisible();
		}
		finally
		{
			setParams({sidecar_shortcut_toggle: 'ALT-SHIFT-I'});
		}
	});
});
