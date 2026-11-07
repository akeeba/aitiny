<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;
use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Browser;

/**
 * AITiny's own plugin Access must be Public. With any other Access, backend pages warn users who can use AITiny or edit
 * plugins, and a plugin editor's warning carries a button which sets it back to Public; AITiny's options page shows the
 * warning as a field instead. Frontend users never see or trigger any of it. No AI calls.
 *
 * Every test starts with the Access at Special (3) and ends with it back at Public (1).
 */
final class AccessWarningTest extends AbstractE2ETestCase
{
	private const PAGE = 'administrator/index.php?option=com_content&view=articles';

	private const AITINY_ROW = "type = 'plugin' AND folder = 'system' AND element = 'aitiny'";

	/** The backend warning (PLG_SYSTEM_AITINY_ACCESSCHECK_NOTICE, en-GB), with the level title in <strong>. */
	private const WARNING = 'The Access of the System - AITiny plugin is <strong>Special</strong>, but it must be Public.';

	/** The fix button's label (PLG_SYSTEM_AITINY_ACCESSCHECK_BTN_FIX, en-GB). */
	private const BUTTON = 'Set the Access to Public';

	/** The success message (PLG_SYSTEM_AITINY_ACCESSCHECK_FIXED, en-GB). */
	private const FIXED = 'The Access of the System - AITiny plugin is now Public.';

	/** Joomla's refusal of a link without a valid token (JINVALID_TOKEN_NOTICE, en-GB). */
	private const BAD_TOKEN = 'The security token did not match. The request was cancelled to prevent any security breach. Please try again.';

	/** The options page field (PLG_SYSTEM_AITINY_ACCESSCHECK_FIELD, en-GB). */
	private const FIELD = 'The Access of this plugin (in the sidebar) is currently <strong>Special</strong>. It must be Public.';

	protected function setUp(): void
	{
		self::setAccess(3);
	}

	protected function tearDown(): void
	{
		self::setAccess(1);
	}

	public function testSuperUserIsWarnedAndCanFixTheAccess(): void
	{
		$browser = self::adminBrowser();
		$page    = $browser->get(self::PAGE);

		$this->assertSame(200, $page['status']);
		$this->assertStringContainsString(self::WARNING, $page['body'], 'No Access warning on a backend page');
		$this->assertStringContainsString(self::BUTTON, $page['body'], 'The warning has no fix button');

		$fixed = $browser->get('administrator/' . self::fixLink($page['body']));

		$this->assertSame('1', self::storedAccess(), 'The fix link did not set the Access to Public');
		$this->assertStringContainsString('option=com_content', $fixed['url'], 'The fix link did not go back to the page');
		$this->assertStringContainsString(self::FIXED, $fixed['body'], 'No success message');
		$this->assertStringNotContainsString(self::WARNING, $fixed['body'], 'The warning is still shown');
	}

	public function testNoWarningWhileTheAccessIsPublic(): void
	{
		self::setAccess(1);

		$page = self::adminBrowser()->get(self::PAGE);

		$this->assertSame(200, $page['status']);
		$this->assertStringNotContainsString('must be Public', $page['body']);
		$this->assertStringNotContainsString('aktask=fixAccess', $page['body']);
	}

	public function testNoWarningOnComponentOnlyPages(): void
	{
		$page = self::adminBrowser()->get(self::PAGE . '&tmpl=component');

		$this->assertStringNotContainsString(self::WARNING, $page['body']);
	}

	public function testFixLinkWithoutTokenIsRefused(): void
	{
		$browser = self::adminBrowser();
		$link    = self::fixLink($browser->get(self::PAGE)['body']);
		$link    = preg_replace('/&[a-f0-9]{32}=1/', '', $link);

		$this->assertStringNotContainsString('=1&return', $link, 'Could not remove the token from the fix link');

		$page = $browser->get('administrator/' . $link);

		$this->assertSame('3', self::storedAccess(), 'A fix link without a token changed the Access');
		$this->assertStringContainsString(self::BAD_TOKEN, $page['body'], 'No refusal message');
	}

	public function testFixLinkIgnoresAnExternalReturnUrl(): void
	{
		$browser = self::adminBrowser();
		$link    = self::fixLink($browser->get(self::PAGE)['body']);
		$link    = preg_replace('/&return=[^&]*/', '&return=' . rawurlencode(base64_encode('http://127.0.0.1:9/elsewhere')), $link);

		$page = $browser->get('administrator/' . $link);

		$this->assertSame('1', self::storedAccess());
		$this->assertStringStartsWith(rtrim(self::config()['site']['url'], '/') . '/administrator/', $page['url'], 'Redirected outside the site');
		$this->assertStringContainsString(self::FIXED, $page['body']);
	}

	public function testOptionsPageShowsTheFieldInsteadOfTheNotice(): void
	{
		$browser = self::adminBrowser();
		$page    = self::openOptions($browser);

		try
		{
			$this->assertSame(200, $page['status']);
			$this->assertStringContainsString('aitiny-access-check', $page['body'], 'No Access field on the options page');
			$this->assertStringContainsString(self::FIELD, $page['body']);
			$this->assertStringNotContainsString(self::WARNING, $page['body'], 'The backend notice is shown on the options page too');
			$this->assertStringNotContainsString('aktask=fixAccess', $page['body']);
		}
		finally
		{
			self::closeOptions($browser, $page['body']);
		}

		self::setAccess(1);

		$page = self::openOptions($browser);

		try
		{
			$this->assertSame(200, $page['status']);
			$this->assertStringContainsString('jform_params_service', $page['body'], 'Not the options page');
			$this->assertStringNotContainsString('aitiny-access-check', $page['body'], 'The Access field shows while the Access is Public');
		}
		finally
		{
			self::closeOptions($browser, $page['body']);
		}
	}

	public function testFrontendUserNeverTriggersAnything(): void
	{
		$browser = self::frontendBrowser();
		$page    = $browser->get('index.php');

		$this->assertStringNotContainsString('must be Public', $page['body']);
		$this->assertStringNotContainsString('aktask=fixAccess', $page['body']);

		$token = Browser::formToken($page['body']);
		$browser->get(
			'index.php?option=com_ajax&plugin=aitiny&group=system&format=raw&aktask=fixAccess&' . $token . '=1'
			. '&return=' . rawurlencode(base64_encode('index.php'))
		);

		$this->assertSame('3', self::storedAccess(), 'A frontend user changed the Access');
	}

	/**
	 * The fix link (relative to administrator/) on a backend page, HTML entities decoded.
	 */
	private static function fixLink(string $html): string
	{
		self::assertSame(
			1, preg_match('#<a class="btn btn-primary btn-sm" href="([^"]*aktask=fixAccess[^"]*)"#', $html, $match),
			'No fix link on the page'
		);

		return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	/**
	 * Opens AITiny's plugin edit page, which checks the plugin out.
	 */
	private static function openOptions(Browser $browser): array
	{
		return $browser->get('administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=' . self::pluginId());
	}

	/**
	 * Leaves the plugin edit page with Cancel, which checks the plugin back in.
	 */
	private static function closeOptions(Browser $browser, string $html): void
	{
		try
		{
			$browser->post(
				'administrator/index.php?option=com_plugins&task=plugin.cancel&extension_id=' . self::pluginId(),
				[Browser::formToken($html) => '1']
			);
		}
		finally
		{
			self::docker()->sql('UPDATE #__extensions SET checked_out = NULL, checked_out_time = NULL WHERE ' . self::AITINY_ROW);
		}
	}

	private static function pluginId(): int
	{
		return (int) self::docker()->sql('SELECT extension_id FROM #__extensions WHERE ' . self::AITINY_ROW)[0][0];
	}

	private static function storedAccess(): string
	{
		return self::docker()->sql('SELECT access FROM #__extensions WHERE ' . self::AITINY_ROW)[0][0];
	}

	private static function setAccess(int $level): void
	{
		self::docker()->sql('UPDATE #__extensions SET access = ' . $level . ' WHERE ' . self::AITINY_ROW);
	}
}
