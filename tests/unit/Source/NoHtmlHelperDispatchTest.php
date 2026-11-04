<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use PHPUnit\Framework\TestCase;

/**
 * On Joomla 6.2, the first HTMLHelper::_() call of a key in a request calls HTMLHelper's own deprecated register(),
 * raising two deprecation notices with AITiny in the stack. The plugin calls Joomla's helper classes directly instead
 * (Joomla\CMS\HTML\Helpers\Select, …\Bootstrap).
 */
final class NoHtmlHelperDispatchTest extends TestCase
{
	public function testPluginDoesNotCallHtmlHelperDispatcher(): void
	{
		$root     = realpath(__DIR__ . '/../../../plugins/system/aitiny');
		$files    = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		$offences = [];

		foreach ($files as $file)
		{
			if ($file->getExtension() !== 'php')
			{
				continue;
			}

			foreach (file($file->getPathname()) as $i => $line)
			{
				// Code only: comments may name the method.
				if (preg_match('#^\s*(\*|//|/\*)#', $line) || str_contains($line, '<?php //'))
				{
					continue;
				}

				if (preg_match('/HTMLHelper::_\s*\(/', $line))
				{
					$offences[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($i + 1);
				}
			}
		}

		$this->assertSame([], $offences, 'Call Joomla\'s helper class directly instead of HTMLHelper::_()');
	}
}
