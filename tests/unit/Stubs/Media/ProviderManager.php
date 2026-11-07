<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\Component\Media\Administrator\Provider;

use Joomla\Component\Media\Administrator\Adapter\AdapterInterface;

/**
 * Unit-test stand-in for com_media's ProviderManager, holding adapters by their full name (e.g. local-images).
 *
 * Like the real one, asking for an adapter it does not know throws.
 */
class ProviderManager
{
	/** @var array<string, AdapterInterface> */
	private array $adapters = [];

	public function addAdapter(string $name, AdapterInterface $adapter): void
	{
		$this->adapters[$name] = $adapter;
	}

	public function getAdapter($name)
	{
		if (!isset($this->adapters[$name]))
		{
			throw new \InvalidArgumentException(sprintf('Unknown media adapter "%s".', $name));
		}

		return $this->adapters[$name];
	}

	public function getProviders(): array
	{
		return [];
	}
}
