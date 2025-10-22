<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

use InvalidArgumentException;

defined('_JEXEC') || die;

trait ImmutableConfigTrait
{
	/**
	 * Returns the configuration options as an associative array.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public function toArray(): array
	{
		$ret = [];

		foreach ($this as $key => $value)
		{
			$ret[$key] = $this->get($key);
		}

		return $ret;
	}

	/**
	 * Retrieves the configuration value associated with the given key.
	 *
	 * First, we try to use a getter method. If the method does not exist, we return the property of that name. If the
	 * property does not exist, is unset (typed properties without a default value), or is null we return the default.
	 *
	 * NOTE: For config keys in snake_case we use method names in camelCase. For example, if the config key is `foo_bar`
	 * then the method name we use is `getFooBar`.
	 *
	 * @param   string  $key      The key to retrieve the associated value for.
	 * @param   mixed   $default  The default value to return if the key does not exist.
	 *
	 * @return  mixed  The value associated with the key, or default value if it does not exist.
	 * @since   2.0.0
	 */
	public function get(string $key, mixed $default = null): mixed
	{
		$methodName = 'get' . $this->propertyNameToMethodName($key);

		if (method_exists($this, $methodName))
		{
			return $this->{$methodName}() ?? $default;
		}

		return $this->{$key} ?? $default;
	}

	/**
	 * Magic method to access the configuration object's properties.
	 *
	 * @param   string  $name  Name of the property to access.
	 *
	 * @return  mixed  The value of the property.
	 *
	 * @throws  InvalidArgumentException If the requested property does not exist.
	 * @since   2.0.0
	 */
	public function __get(string $name)
	{
		if (property_exists($this, $name))
		{
			return $this->get($name);
		}

		throw new InvalidArgumentException(sprintf('Unknown property "%s"', $name));
	}

	/**
	 * Populates the configuration object from an array of values.
	 *
	 * If the key does not correspond to a known object property, it is ignored.
	 *
	 * For any given `keyName` of the array we first try to call a `setKeyName` method if it exists, otherwise we fall
	 * back to setting the property value directly.
	 *
	 * NOTE: For config keys in snake_case we use method names in camelCase. For example, if the config key is `foo_bar`
	 * then the method name we use is `setFooBar`.
	 *
	 * @param   array  $options  The array of values.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	private function populateFromArray(array $options): void
	{
		foreach ($options as $key => $value)
		{
			if (!property_exists($this, $key))
			{
				continue;
			}

			$methodName = 'set' . $this->propertyNameToMethodName($key);

			if (method_exists($this, $methodName))
			{
				$this->{$methodName}($value);

				continue;
			}

			$this->{$key} = $value;
		}
	}

	private function propertyNameToMethodName(string $name): string
	{
		return implode('', array_map('ucfirst', explode('_', $name)));
	}
}