<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\CMS\Cache\Controller;

/**
 * Unit-test stand-in for Joomla's callback cache controller. Keeps entries in memory and records the IDs passed to
 * remove(). Like the real controller, remove() of an ID which is not cached is an error (a PHP warning from the
 * file storage), which tests detect through $removed.
 */
class CallbackController
{
	/** @var array<string, mixed> */
	public array $items = [];

	/** @var string[] */
	public array $removed = [];

	public function contains($id, $group = null): bool
	{
		return array_key_exists($id, $this->items);
	}

	public function remove($id, $group = null): bool
	{
		$this->removed[] = $id;
		unset($this->items[$id]);

		return true;
	}

	public function get($callback, $args = [], $id = false, $wrkarounds = false, $woptions = [])
	{
		return $this->items[$id] ??= $callback(...$args);
	}
}
