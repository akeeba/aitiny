<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;

/**
 * The AI overlay's assets are wired up, and its language strings exist and reach the browser.
 */
final class SidecarShellTest extends TestCase
{
	private const ROOT = __DIR__ . '/../../..';

	private const PLUGIN_ROOT = self::ROOT . '/plugins/system/aitiny';

	/**
	 * The Web Asset Manager knows the overlay's script and style, and webpack builds the script.
	 */
	public function testAssetsAreRegisteredAndBuilt(): void
	{
		$registry = json_decode(file_get_contents(self::PLUGIN_ROOT . '/media/joomla.asset.json'), true);

		$this->assertIsArray($registry);

		$assets = [];

		foreach ($registry['assets'] as $asset)
		{
			$assets[$asset['type'] . ':' . $asset['name']] = $asset;
		}

		$this->assertArrayHasKey('script:plg_system_aitiny.sidecar', $assets);
		$this->assertSame('plg_system_aitiny/sidecar.bundle.js', $assets['script:plg_system_aitiny.sidecar']['uri']);
		$this->assertSame('module', $assets['script:plg_system_aitiny.sidecar']['attributes']['type'] ?? null);
		$this->assertContains('core', $assets['script:plg_system_aitiny.sidecar']['dependencies'] ?? []);

		$this->assertArrayHasKey('style:plg_system_aitiny.sidecar', $assets);
		$this->assertSame('plg_system_aitiny/sidecar.css', $assets['style:plg_system_aitiny.sidecar']['uri']);

		$webpack = file_get_contents(self::ROOT . '/webpack.config.js');

		$this->assertMatchesRegularExpression('#\bsidecar:\s*path\.resolve\([^)]*media/src/sidecar\.js#', $webpack);

		$package = json_decode(file_get_contents(self::ROOT . '/package.json'), true);

		$this->assertStringContainsString(
			'media/scss/sidecar.scss', $package['scripts']['build:css'] ?? '', 'build:css compiles the overlay CSS'
		);
		$this->assertStringContainsString('build:css', $package['scripts']['build'] ?? '', 'build runs build:css');
	}

	/**
	 * Every language string the overlay's templates use exists in en-GB.
	 */
	public function testTemplateLanguageKeysExist(): void
	{
		$strings = $this->strings();
		$files   = glob(self::PLUGIN_ROOT . '/tmpl/sidecar*.php');

		$this->assertNotEmpty($files);

		foreach ($files as $file)
		{
			preg_match_all("/'(PLG_SYSTEM_AITINY_[A-Z0-9_]+)'/", file_get_contents($file), $matches);

			foreach ($matches[1] as $key)
			{
				$this->assertArrayHasKey($key, $strings, basename($file) . ': ' . $key);
			}
		}
	}

	/**
	 * Every language string the overlay's JavaScript uses exists in en-GB and is pushed to the browser.
	 *
	 * Pushed: the PLG_SYSTEM_AITINY_SIDECAR_JS_* keys (LanguageTrait::pushSidecarTranslations()), and the general keys
	 * of LanguageTrait::pushTranslations(), which the overlay also calls.
	 */
	public function testJavaScriptLanguageKeysExistAndArePushed(): void
	{
		$strings = $this->strings();

		preg_match_all(
			"/Text::script\('(PLG_SYSTEM_AITINY_[A-Z0-9_]+)'\)/",
			file_get_contents(self::PLUGIN_ROOT . '/src/Extension/PluginTrait/LanguageTrait.php'),
			$pushed
		);

		$files = array_merge(
			[self::PLUGIN_ROOT . '/media/src/sidecar.js'],
			glob(self::PLUGIN_ROOT . '/media/src/sidecar/*.js')
		);

		foreach ($files as $file)
		{
			preg_match_all('/Joomla\.Text\._\(\s*["\'](PLG_SYSTEM_AITINY_[A-Z0-9_]+)["\']/', file_get_contents($file), $matches);

			foreach ($matches[1] as $key)
			{
				$where = basename($file) . ': ' . $key;

				$this->assertArrayHasKey($key, $strings, $where);
				$this->assertTrue(
					str_starts_with($key, 'PLG_SYSTEM_AITINY_SIDECAR_JS_') || in_array($key, $pushed[1], true),
					$where . ' is not pushed to JavaScript'
				);
			}
		}
	}

	/**
	 * @return array<string, string>  The en-GB language strings.
	 */
	private function strings(): array
	{
		$strings = parse_ini_file(self::PLUGIN_ROOT . '/language/en-GB/plg_system_aitiny.ini', false, INI_SCANNER_RAW);

		$this->assertIsArray($strings);

		return $strings;
	}
}
