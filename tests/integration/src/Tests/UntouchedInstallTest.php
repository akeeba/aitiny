<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * AITiny works on a site whose administrator never saved its options (gh-42).
 *
 * The rest of the suite runs with the options as a saved form leaves them (docker/scripts/baseline-params.php). Here
 * they are reset to what Joomla's installer stores: only the fields which have a default in aitiny.xml, so no system
 * prompt at all. Afterwards the suite's usual state is rebuilt: installer options, baseline, MiniMax provider, which
 * is what run.sh sets up.
 */
final class UntouchedInstallTest extends AbstractE2ETestCase
{
	private const WHERE = "type = 'plugin' AND folder = 'system' AND element = 'aitiny'";

	protected function setUp(): void
	{
		parent::setUp();

		$this->resetParams(self::installerParams());
	}

	protected function tearDown(): void
	{
		$this->resetParams(array_replace_recursive(self::installerParams(), self::baselineParams()));
		self::useProvider('minimax');

		parent::tearDown();
	}

	public function testArticleEditLoadsAitiny(): void
	{
		$browser = self::adminBrowser();
		$page    = $browser->get('administrator/index.php?option=com_content&task=article.edit&id=' . self::config()['articleId']);

		try
		{
			$this->assertSame(200, $page['status'], 'The article form failed to load');
			// The editor integration bundle is referenced from the editor's JSON options, where slashes are escaped.
			$this->assertStringContainsString(
				'plg_system_aitiny/js/', str_replace('\\/', '/', $page['body']), "AITiny's editor integration is not on the article form"
			);
		}
		finally
		{
			// Release the checkout, or the next test's edit attempt is refused. A failed page checked nothing out.
			// No return here: on PHP 8.6+ it is deprecated, and it would discard a failed assertion's exception.
			if ($page['status'] === 200)
			{
				$browser->post(
					'administrator/index.php?option=com_content&view=article&layout=edit&id=' . self::config()['articleId'],
					['task' => 'article.cancel', $browser::formToken($page['body']) => '1']
				);
			}
		}
	}

	/**
	 * Only the provider settings are added; every other option is as the installer left it. One short AI request.
	 */
	public function testGenerateWorksWithOnlyProviderSettings(): void
	{
		self::useProvider('minimax');

		$reply = self::ajax(self::adminBrowser(), 'generate', ['useCase' => 'gen', 'prompt' => 'Reply with the single word OK.'], true);

		$this->assertTrue($reply['success'] ?? null, 'A generate request failed: ' . self::redactedMessage($reply));
		$this->assertNotEmpty($reply['data'] ?? null);
	}

	/**
	 * The options Joomla's installer stores on a fresh install: every field directly inside a <fieldset> of the
	 * manifest's <config><fields>, which has a default attribute, set to that default (Installer::getParams()).
	 *
	 * @return  array<string, string>
	 */
	private static function installerParams(): array
	{
		$manifest = simplexml_load_file(__DIR__ . '/../../../../plugins/system/aitiny/aitiny.xml');
		$params   = [];

		foreach ($manifest->config->fields->fieldset as $fieldset)
		{
			foreach ($fieldset as $field)
			{
				$name    = $field->attributes()->name;
				$default = $field->attributes()->default;

				if ($name !== null && $default !== null)
				{
					$params[(string) $name] = (string) $default;
				}
			}
		}

		self::assertArrayNotHasKey('system_prompt', $params, 'aitiny.xml now has a default system prompt; this test needs rethinking');

		return $params;
	}

	/**
	 * The suite's baseline options (docker/scripts/baseline-params.php, which prints them as JSON).
	 */
	private static function baselineParams(): array
	{
		$script = __DIR__ . '/../../docker/scripts/baseline-params.php';
		$json   = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script));

		return json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Replaces all the plugin options. The values travel over STDIN (Docker::mergePluginParams()), never in SQL.
	 */
	private function resetParams(array $params): void
	{
		self::docker()->sql("UPDATE #__extensions SET params = '{}' WHERE " . self::WHERE);
		self::docker()->mergePluginParams($params);
	}
}
