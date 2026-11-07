<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Dream's Scheduled Task routines, forms, language strings and fixed prompts are consistent.
 *
 * The plugin class needs Joomla to load, so its TASKS_MAP is read from the source.
 */
final class DreamSourceTest extends TestCase
{
	private const PLUGIN_ROOT = __DIR__ . '/../../../plugins/system/aitiny';

	public function testEveryRoutineHasItsFormItsMethodAndItsLanguageStrings(): void
	{
		$plugin  = file_get_contents(self::PLUGIN_ROOT . '/src/Extension/AITiny.php');
		$trait   = file_get_contents(self::PLUGIN_ROOT . '/src/Extension/PluginTrait/SchedulerTrait.php');
		$strings = $this->strings();

		$this->assertSame(
			2,
			preg_match_all(
				"/'langConstPrefix' => '([A-Z_]+)',\s*'form'\s*=> '([a-z_]+)',\s*'method'\s*=> '([A-Za-z]+)'/",
				$plugin,
				$routines,
				PREG_SET_ORDER
			)
		);

		foreach ($routines as [, $prefix, $form, $method])
		{
			$this->assertArrayHasKey($prefix . '_TITLE', $strings);
			$this->assertArrayHasKey($prefix . '_DESC', $strings);
			$this->assertMatchesRegularExpression(
				'/protected function ' . $method . '\(ExecuteTaskEvent \$event\): int/', $trait,
				'TaskPluginTrait only calls routine methods with this signature'
			);

			$xml = new SimpleXMLElement(file_get_contents(self::PLUGIN_ROOT . '/forms/' . $form . '.xml'));
			$this->assertCount(1, $xml->xpath('/form/fields[@name="params"]/fieldset[@name="task_params"]'));

			foreach ($xml->xpath('//@label | //@description') as $key)
			{
				$this->assertArrayHasKey((string) $key, $strings);
			}
		}
	}

	public function testEveryDreamLanguageKeyUsedInPhpExists(): void
	{
		$strings = $this->strings();
		$sources = file_get_contents(self::PLUGIN_ROOT . '/src/Extension/PluginTrait/SchedulerTrait.php');

		preg_match_all('/\b(PLG_SYSTEM_AITINY_TASK_[A-Z_]+)/', $sources, $matches);

		$this->assertNotEmpty($matches[1]);

		foreach (array_unique($matches[1]) as $key)
		{
			$this->assertArrayHasKey($key, $strings);
		}
	}

	public function testThePromptsAreFixedAndExcludeSpecialCategoryData(): void
	{
		$prompts = json_decode(file_get_contents(self::PLUGIN_ROOT . '/src/dream.json'), true, flags: JSON_THROW_ON_ERROR);
		$system  = implode("\n", $prompts['system']);
		$user    = implode("\n", $prompts['user']);

		foreach (
			[
				'political opinions', 'health', 'religious or philosophical beliefs', 'trade-union membership',
				'sex life or sexual orientation', 'racial or ethnic origin',
			] as $category
		)
		{
			$this->assertStringContainsString($category, $system);
		}

		$this->assertStringContainsString('{{MONTH}}', $system);
		$this->assertStringContainsString('(context only, never a source)', $system);

		foreach (['{{MONTH}}', '{{MEMORY}}', '{{CONVERSATIONS}}'] as $placeholder)
		{
			$this->assertStringContainsString($placeholder, $user);
		}
	}

	private function strings(): array
	{
		$strings = parse_ini_file(self::PLUGIN_ROOT . '/language/en-GB/plg_system_aitiny.ini', false, INI_SCANNER_RAW);

		$this->assertIsArray($strings);

		return $strings;
	}
}
