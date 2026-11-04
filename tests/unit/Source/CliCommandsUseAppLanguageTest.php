<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;

/**
 * The CLI commands are built for every cli/joomla.php command. Text::_() in them created the global language object
 * through deprecated Factory methods, raising three deprecation notices on Joomla 6.2. They translate with
 * CliTranslateTrait (the application's language object) instead.
 */
final class CliCommandsUseAppLanguageTest extends TestCase
{
	public function testCliCommandsDoNotUseText(): void
	{
		$offences = [];

		foreach (glob(__DIR__ . '/../../../plugins/system/aitiny/src/Extension/CliCommand/*.php') as $file)
		{
			foreach (file($file) as $i => $line)
			{
				if (preg_match('/\bText::|Language\\\\Text\b/', $line))
				{
					$offences[] = basename($file) . ':' . ($i + 1);
				}
			}
		}

		$this->assertNotEmpty(glob(__DIR__ . '/../../../plugins/system/aitiny/src/Extension/CliCommand/*.php'));
		$this->assertSame([], $offences, 'Translate with CliTranslateTrait::translate() instead of Text::_()');
	}
}
