<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Log;

/**
 * Unit-test stand-in for Joomla's Log class. Same level constants, no output.
 */
class Log
{
	public const ALL       = 30719;
	public const EMERGENCY = 1;
	public const ALERT     = 2;
	public const CRITICAL  = 4;
	public const ERROR     = 8;
	public const WARNING   = 16;
	public const NOTICE    = 32;
	public const INFO      = 64;
	public const DEBUG     = 128;

	public static function add($entry, $priority = self::INFO, $category = '', $date = null, array $context = []): void
	{
	}

	public static function addLogger(array $options, $priorities = self::ALL, $categories = [], $exclude = false): void
	{
	}
}
