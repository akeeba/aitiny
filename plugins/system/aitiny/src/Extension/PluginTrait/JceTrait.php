<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;

defined('_JEXEC') || die;

trait JceTrait
{
	public function onBeforeWfEditorRender(Event $event)
	{
		[$profileConfig,] = array_values($event->getArguments());
		[$key,] = array_keys($event->getArguments());

		$profileConfig = $this->applyJCEProfileOptions($profileConfig);
		$this->loadAllRequirements();

		$event->setArgument($key, $profileConfig);
	}

	private function applyJCEProfileOptions(array $profile): array
	{
		$profile['external_plugins']['aitiny'] =
			Uri::root(true) . '/media/plg_system_aitiny/js/jce.bundle.js?' . $this->getMediaVersionNumber();

		$foundKey = false;

		for ($i = 1; $i < 10; $i++)
		{
			$rowKey = sprintf('theme_buttons%u', $i);

			if (!isset($profile[$rowKey])) continue;

			$buttons = array_map('trim', explode(',', $profile[$rowKey]));

			if (!in_array('joomla', $buttons))
			{
				continue;
			}

			$foundKey = true;
			$buttons[] = 'aitiny_generate';
			$profile[$rowKey]= implode(',', $buttons);

			break;
		}

		if (!$foundKey)
		{
			$profile['theme_buttons1'] .= ',aitiny_generate';
		}

		return $profile;
		// TODO

		$showAlt = $this->params->get('alt_show', 1) == 1;

		if ($showAlt)
		{
			/**
			 * Joomla sets `contextmenu` to `null`, i.e. "use default configuration". We need to expand this to a string
			 * before we add our own toolbar items.
			 */
			$profile['contextmenu'] ??= 'link linkchecker image editimage permanentpen table tinymcespellchecker';

			/**
			 * If, however, it was set to false, or an empty string, the context menu was disabled. In this case, we will
			 * set the context menu to just our own plugin, so let's start with an empty string.
			 */
			$profile['contextmenu'] = $profile['contextmenu'] ?: '';

			// And add our plugin
			$profile['contextmenu'] = ltrim($profile['contextmenu'] . ' aiimagealt');
		}

		return $profile;
	}

}