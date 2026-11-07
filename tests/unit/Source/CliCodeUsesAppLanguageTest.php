<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;

/**
 * The CLI commands are built for every cli/joomla.php command, and the image commands run the image services. When
 * AITiny made the first Text call of a CLI command, Text created the global language object through deprecated
 * Factory methods, raising three deprecation notices on Joomla 6.2. Code which runs in the CLI translates with
 * Library\Helper\Translate (the application's language object) instead.
 */
final class CliCodeUsesAppLanguageTest extends TestCase
{
	private const SRC = __DIR__ . '/../../../plugins/system/aitiny/src/';

	public function testCliCodeDoesNotUseText(): void
	{
		$files = array_merge(
			glob(self::SRC . 'Extension/CliCommand/*.php'),
			glob(self::SRC . 'Library/ImageService/*.php'),
			glob(self::SRC . 'Library/ImageService/*/*.php'),
			glob(self::SRC . 'Library/Request/*.php'),
			// Dream's Scheduled Tasks run in the CLI too.
			glob(self::SRC . 'Library/Dream/*.php'),
			glob(self::SRC . 'Library/Memory/*.php'),
			[
				self::SRC . 'Library/Helper/ImageStyle.php',
				self::SRC . 'Library/Helper/ImageConversion.php',
				self::SRC . 'Extension/PluginTrait/SchedulerTrait.php',
			]
		);

		$this->assertGreaterThan(10, count($files));

		$offences = [];

		foreach ($files as $file)
		{
			foreach (file($file) as $i => $line)
			{
				if (preg_match('/\bText::|Language\\\\Text\b/', $line))
				{
					$offences[] = substr($file, strlen(self::SRC)) . ':' . ($i + 1);
				}
			}
		}

		$this->assertSame([], $offences, 'Translate with Library\Helper\Translate instead of Text');
	}
}
