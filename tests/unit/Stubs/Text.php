<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Language;

/**
 * Unit-test stand-in for Joomla's Text class: returns the language key, so tests assert on keys, not translations.
 */
abstract class Text
{
	public static function _($string, ...$ignored): string
	{
		return (string) $string;
	}

	public static function sprintf($string, ...$args): string
	{
		return $string . ':' . implode('|', array_map('strval', $args));
	}

	public static function plural($string, $n, ...$args): string
	{
		return $string . ':' . $n;
	}

	public static function script($string = null, ...$ignored): array
	{
		return [];
	}
}
