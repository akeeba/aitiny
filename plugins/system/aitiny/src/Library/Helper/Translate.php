<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;

/**
 * Translation with the application's language object, for code which runs in the CLI.
 *
 * Joomla's Text reads the language through the deprecated Factory::getLanguage(), which in the console application
 * also creates the global language object through the deprecated Factory::createLanguage() and Factory::getConfig().
 * When AITiny made the first Text call of a CLI command, those three deprecation notices (Joomla 6.2) carried AITiny
 * in the stack. The application's language object is the same one: Joomla's language factory caches it.
 *
 * @since  3.0.0
 */
final class Translate
{
	/**
	 * Replaces the application's language object, for the unit tests: fn(string $key, array $args): string
	 *
	 * @var   \Closure|null
	 * @since 3.0.0
	 */
	private static ?\Closure $translator = null;

	/**
	 * Translates a language key, like Text::_().
	 *
	 * @param   string  $key  The language key.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public static function _(string $key): string
	{
		if (self::$translator !== null)
		{
			return (self::$translator)($key, []);
		}

		return Factory::getApplication()->getLanguage()->_($key);
	}

	/**
	 * Translates a language key and formats it with sprintf(), like Text::sprintf() (including its [[%1:name]]
	 * placeholders).
	 *
	 * @param   string  $key   The language key.
	 * @param   mixed   $args  The values for the placeholders.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public static function sprintf(string $key, mixed ...$args): string
	{
		if (self::$translator !== null)
		{
			return (self::$translator)($key, $args);
		}

		$format = Factory::getApplication()->getLanguage()->_($key);
		$format = preg_replace('/\[\[%([0-9]+):[^\]]*\]\]/', '%\1$s', $format);

		return sprintf($format, ...$args);
	}

	/**
	 * Sets (or, with NULL, removes) a replacement for the application's language object. For the unit tests only.
	 *
	 * @param   \Closure|null  $translator  fn(string $key, array $args): string
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public static function setTranslator(?\Closure $translator): void
	{
		self::$translator = $translator;
	}
}
