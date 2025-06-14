<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Provider;

defined('_JEXEC') or die;

use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Component Parameters service provider.
 *
 * @since  1.0.0
 */
final class ComponentParameters implements ServiceProviderInterface
{
	/**
	 * The default extension to return parameters for.
	 *
	 * @since  1.0.0
	 */
	private string $defaultExtension;

	/**
	 * Public constructor method.
	 *
	 * @param   string  $defaultExtension  Which extension should I use by default?
	 *
	 * @since   1.0.0
	 */
	public function __construct(string $defaultExtension)
	{
		$this->defaultExtension = $defaultExtension;
	}

	/**
	 * Registers the service with the container.
	 *
	 * @param   Container  $container
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function register(Container $container): void
	{
		$container->set(
			\Akeeba\Component\AITiny\Administrator\Service\ComponentParameters::class,
			function (Container $container) {
				return new \Akeeba\Component\AITiny\Administrator\Service\ComponentParameters(
					$container->get(\Akeeba\Component\AITiny\Administrator\Service\CacheCleaner::class),
					$this->defaultExtension
				);
			}
		);
	}
}