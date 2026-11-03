<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Plugin;

/**
 * Unit-test stand-in for Joomla's PluginHelper: no plugins are installed.
 */
abstract class PluginHelper
{
	public static function getPlugin($type, $plugin = null)
	{
		return null;
	}

	public static function importPlugin($type, $plugin = null, $autocreate = true, $dispatcher = null): bool
	{
		return true;
	}
}
