<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Plugin\PluginHelper;

/**
 * The plugin information header shown in the plugin's configuration page.
 *
 * @since 1.0.0
 */
class AIHeaderField extends FormField
{
	protected function getLabel()
	{
		return '';
	}

	protected function getInput()
	{
		$lang = Factory::getApplication()->getLanguage();
		$lang->load('plg_system_aitiny', JPATH_ADMINISTRATOR);

		$path = PluginHelper::getLayoutPath('system', 'aitiny', 'logo');

		@ob_start();
		require $path;
		return ob_get_clean();
	}
}