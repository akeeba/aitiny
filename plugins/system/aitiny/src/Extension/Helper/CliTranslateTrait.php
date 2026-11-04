<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\Helper;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;

/**
 * Translation for the CLI commands.
 *
 * Text::_() reads the language through the deprecated Factory::getLanguage(). In the console application nothing
 * else has done so when the plugin registers its commands, for every cli/joomla.php command, so the commands'
 * configure() created the global language object and took the blame for three deprecation notices (Joomla 6.2):
 * Factory::getLanguage(), Factory::createLanguage() and Factory::getConfig().
 *
 * @since  2.2.0
 */
trait CliTranslateTrait
{
	/**
	 * Translates a language key with the application's language object.
	 *
	 * @param   string  $key  The language key.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function translate(string $key): string
	{
		return Factory::getApplication()->getLanguage()->_($key);
	}
}
