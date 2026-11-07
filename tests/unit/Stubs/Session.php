<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Session;

/**
 * Unit-test stand-in for Joomla's Session: a fixed anti-CSRF token name.
 */
abstract class Session
{
	public const TEST_FORM_TOKEN = '0123456789abcdef0123456789abcdef';

	public static function getFormToken($forceNew = false): string
	{
		return self::TEST_FORM_TOKEN;
	}
}
