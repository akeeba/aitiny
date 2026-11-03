<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

final class PluginInstalledTest extends AbstractE2ETestCase
{
	public function testPluginEnabled(): void
	{
		$rows = self::docker()->sql("SELECT enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'aitiny'");

		$this->assertSame([['1']], $rows);
	}

	public function testJceInstalled(): void
	{
		$rows = self::docker()->sql("SELECT enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'editors' AND element = 'jce'");

		$this->assertSame([['1']], $rows);
	}

	public function testArticleEditLoadsAitinyInTinyMce(): void
	{
		$this->assertAitinyOnArticleEdit('tinymce');
	}

	public function testArticleEditLoadsAitinyInJce(): void
	{
		$this->assertAitinyOnArticleEdit('jce');
	}

	private function assertAitinyOnArticleEdit(string $editor): void
	{
		$docker = self::docker();
		$docker->sql("UPDATE #__users SET params = JSON_SET(COALESCE(NULLIF(params, ''), '{}'), '$.editor', '$editor') WHERE id = 1234");

		try
		{
			$browser = self::adminBrowser();
			$page    = $browser->get('administrator/index.php?option=com_content&task=article.edit&id=' . self::config()['articleId']);

			$this->assertSame(200, $page['status']);
			// The editor integration bundle is referenced from the editor's JSON options, where slashes are escaped.
			$body   = str_replace('\\/', '/', $page['body']);
			$bundle = $editor === 'jce' ? 'plg_system_aitiny/js/jce.bundle.js' : 'plg_system_aitiny/js/main.bundle.js';

			$this->assertStringContainsString($editor === 'jce' ? 'media/com_jce' : 'media/vendor/tinymce', $body, "The $editor editor did not load");
			$this->assertStringContainsString($bundle, $body, "AITiny's $editor integration is not on the article form");

			// Release the checkout, or the next test's edit attempt is refused.
			$browser->post(
				'administrator/index.php?option=com_content&view=article&layout=edit&id=' . self::config()['articleId'],
				['task' => 'article.cancel', $browser::formToken($page['body']) => '1']
			);
		}
		finally
		{
			$docker->sql("UPDATE #__users SET params = JSON_REMOVE(params, '$.editor') WHERE id = 1234");
		}
	}
}
