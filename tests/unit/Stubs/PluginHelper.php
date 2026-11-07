<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Plugin;

/**
 * Unit-test stand-in for Joomla's PluginHelper: no plugins are installed, unless a test puts some in $plugins.
 */
abstract class PluginHelper
{
	/**
	 * Installed plugins, as $plugins[type][name] = (object) ['id' => …, …]. Tests which set it must reset it.
	 */
	public static array $plugins = [];

	public static function getPlugin($type, $plugin = null)
	{
		return static::$plugins[$type][$plugin] ?? null;
	}

	public static function importPlugin($type, $plugin = null, $autocreate = true, $dispatcher = null): bool
	{
		return true;
	}
}
