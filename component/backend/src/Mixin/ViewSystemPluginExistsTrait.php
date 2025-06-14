<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') or die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny as AITinyPluginClass;
use Joomla\CMS\Plugin\PluginHelper;

/**
 * Trait to determine the existence, status, and load state of the AITiny system plugin.
 *
 * @since  1.0.0
 */
trait ViewSystemPluginExistsTrait
{
	/**
	 * Does the system plugin exist?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	public bool $pluginExists = false;

	/**
	 * Is the system plugin enabled?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	public bool $pluginActive = false;

	/**
	 * Is the plugin currently loaded?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	public bool $pluginLoaded = false;

	/**
	 * The numeric extension ID of the system plugin. NULL if it does not exist.
	 *
	 * @var   int|null
	 * @since 1.0.0
	 */
	public ?int $pluginId = null;

	/**
	 * Checks the existence and status of the system plugin 'aitiny' in the filesystem, database, and runtime environment.
	 *
	 * This method populates the properties defined in this here trait.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	protected function populateSystemPluginExists(): void
	{
		// Does the plugin exist in the filesystem?
		$this->pluginExists = @is_dir(JPATH_ROOT . '/plugins/system/aitiny');

		if (!$this->pluginExists)
		{
			return;
		}

		// Get the numeric plugin ID.
		$this->pluginId = PluginHelper::getPlugin('system', 'aitiny')?->id ?: null;

		// Is the plugin enabled in the database?
		$this->pluginActive = PluginHelper::isEnabled('system', 'aitiny');

		if (!$this->pluginActive)
		{
			return;
		}

		// Is the plugin currently loaded?
		$this->pluginLoaded = class_exists(AITinyPluginClass::class, false);

		if ($this->pluginLoaded)
		{
			return;
		}
	}

}