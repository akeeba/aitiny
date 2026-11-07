<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\User;

/**
 * Unit-test stand-in for Joomla's User: only the properties the plugin's owner checks read.
 */
class User
{
	public $id = 0;

	public $guest = 1;

	public function __construct(int $id = 0)
	{
		$this->id    = $id;
		$this->guest = $id > 0 ? 0 : 1;
	}
}
