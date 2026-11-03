<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS;

/**
 * Unit-test stand-in for Joomla's Factory. Library code reached by unit tests must not need a booted CMS; any call
 * here is a test-design error, so it fails loudly.
 */
abstract class Factory
{
	public static function getApplication()
	{
		throw new \LogicException('Factory::getApplication() used in a unit test');
	}

	public static function getContainer()
	{
		throw new \LogicException('Factory::getContainer() used in a unit test');
	}
}
