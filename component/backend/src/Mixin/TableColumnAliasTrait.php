<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') or die;

/**
 * A Joomla MVC Table trait to get and set columns by their alias, instead of their real name.
 *
 * @since   1.0.0
 */
trait TableColumnAliasTrait
{
	/**
	 * Magic method to retrieve the value of a property, aware of column aliases.
	 *
	 * @param   string  $name  The name or alias of the column to retrieve.
	 *
	 * @return  mixed  The value of the volumn if it exists, or null if it does not.
	 * @since   1.0.0
	 */
	public function __get(string $name): mixed
	{
		if ($this->hasField($name))
		{
			$realColumn = $this->getColumnAlias($name);

			return $this->{$realColumn};
		}

		return $this->{$name} ?? null;
	}

	/**
	 * Magic setter, is aware of column aliases.
	 *
	 * This is required for using Joomla's batch processing to copy / move records of tables which do not
	 * have a catid column.
	 *
	 * @param   string  $name
	 * @param   mixed   $value
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __set(string $name, mixed $value): void
	{
		if ($this->hasField($name))
		{
			$realColumn          = $this->getColumnAlias($name);
			$this->{$realColumn} = $value;

			return;
		}

		$this->{$name} = $value;
	}
}