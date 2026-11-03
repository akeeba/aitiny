<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Uri;

/**
 * Unit-test stand-in for Joomla's CMS Uri: the framework Uri plus the static site helpers, pinned to localhost.
 */
class Uri extends \Joomla\Uri\Uri
{
	public static function root($pathonly = false, $path = null): string
	{
		return $pathonly ? '' : 'http://localhost/';
	}

	public static function base($pathonly = false): string
	{
		return $pathonly ? '' : 'http://localhost/';
	}

	public static function getInstance($uri = 'SERVER'): static
	{
		return new static($uri === 'SERVER' ? 'http://localhost/' : $uri);
	}
}
