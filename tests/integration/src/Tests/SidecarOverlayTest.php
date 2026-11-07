<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;

/**
 * Backend pages carry the AI overlay, its status bar button and the tabs the user may use; nothing of it when the
 * overlay is off for them. Plain HTML checks: no AI calls. The browser suite (sidecar-*.spec) drives the overlay.
 */
final class SidecarOverlayTest extends SidecarTestCase
{
	private const PAGE = 'administrator/index.php?option=com_content&view=articles';

	public function testBackendPageCarriesTheOverlay(): void
	{
		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar"', $page, 'The AI overlay is not on the page');
		$this->assertStringContainsString('data-aitiny-sidecar-toggle', $page, 'The AI button is not on the page');
		$this->assertStringNotContainsString('PLG_SYSTEM_AITINY_SIDECAR_BUTTON', $page, 'The AI button is not translated');
		$this->assertStringContainsString('plg_system_aitiny/js/sidecar', str_replace('\\/', '/', $page), 'The overlay script is not loaded');

		foreach (['ask', 'image', 'conversations'] as $tab)
		{
			$this->assertStringContainsString("id=\"aitiny-sidecar-tab-$tab\"", $page, "The $tab tab is missing");
		}

		$this->assertMatchesRegularExpression('/"toggle"\s*:\s*"ALT-SHIFT-I"/', $page, 'The default toggle shortcut is not configured');
	}

	public function testNoButtonWhenTheButtonIsOff(): void
	{
		self::docker()->mergePluginParams(['sidecar_button' => 0]);

		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar"', $page, 'The overlay must stay, for the keyboard shortcut');
		$this->assertStringNotContainsString('data-aitiny-sidecar-toggle', $page, 'The AI button is on the page');
	}

	public function testUserCanHideTheButton(): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_button', '0');

		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar"', $page);
		$this->assertStringNotContainsString('data-aitiny-sidecar-toggle', $page, "The user's preference did not hide the button");
	}

	public function testNoOverlayWhenDisabled(): void
	{
		self::docker()->mergePluginParams(['sidecar_enabled' => 0]);

		$this->assertNoOverlay($this->page(), 'with the AI overlay disabled');
	}

	public function testNoOverlayWhenTheUserTurnedItOff(): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_overlay', '0');

		$this->assertNoOverlay($this->page(), "with the user's AI overlay preference off");
	}

	public function testNoOverlayInComponentOnlyPages(): void
	{
		$this->assertNoOverlay($this->page(self::PAGE . '&tmpl=component'), 'on a tmpl=component page');
	}

	public function testNoConversationsTabWithoutSaving(): void
	{
		self::docker()->mergePluginParams(['conversations_save' => 0]);

		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar-tab-ask"', $page);
		$this->assertStringNotContainsString('id="aitiny-sidecar-tab-conversations"', $page);
		$this->assertMatchesRegularExpression('/"save"\s*:\s*false/', $page, 'The overlay was told conversations are saved');
	}

	public function testNoImageTabWithoutTheImageFeature(): void
	{
		self::docker()->mergePluginParams(['image_show' => 0]);

		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar-tab-ask"', $page);
		$this->assertStringNotContainsString('id="aitiny-sidecar-tab-image"', $page);
	}

	public function testOnlyTheImageTabWithoutTheCustomAction(): void
	{
		self::docker()->mergePluginParams(['custom_show' => 0]);

		$page = $this->page();

		$this->assertStringContainsString('id="aitiny-sidecar-tab-image"', $page);
		$this->assertStringNotContainsString('id="aitiny-sidecar-tab-ask"', $page);
		$this->assertStringNotContainsString('id="aitiny-sidecar-tab-conversations"', $page);
	}

	/**
	 * The second backend user gets the overlay too (they are a Super User), with their own current conversation.
	 */
	public function testOtherBackendUserGetsTheOverlay(): void
	{
		$page = self::otherBrowser()->get(self::PAGE);

		$this->assertSame(200, $page['status']);
		$this->assertStringContainsString('id="aitiny-sidecar"', $page['body']);
		$this->assertMatchesRegularExpression('/"currentConversation"\s*:\s*0\b/', $page['body']);
	}

	private function page(string $path = self::PAGE): string
	{
		$page = self::adminBrowser()->get($path);

		$this->assertSame(200, $page['status'], 'The backend page did not load');

		return $page['body'];
	}

	private function assertNoOverlay(string $page, string $when): void
	{
		$this->assertStringNotContainsString('id="aitiny-sidecar"', $page, "The AI overlay is on the page $when");
		$this->assertStringNotContainsString('data-aitiny-sidecar-toggle', $page, "The AI button is on the page $when");
		$this->assertStringNotContainsString('plg_system_aitiny_sidecar', $page, "The overlay's options are on the page $when");
	}
}
