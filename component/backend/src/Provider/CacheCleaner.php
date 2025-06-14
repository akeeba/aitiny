<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Provider;

defined('_JEXEC') or die;

use Akeeba\Component\AITiny\Administrator\Service\CacheCleaner as CacheCleanerService;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Cache Cleaner service provider
 *
 * @since  1.0.0
 */
final class CacheCleaner implements ServiceProviderInterface
{
	/**
	 * Registers the service with Joomla's DI container.
	 *
	 * @param   Container  $container
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function register(Container $container): void
	{
		$container->set(
			CacheCleanerService::class,
			function (Container $container) {
				$app = Factory::getApplication();

				return new CacheCleanerService(
					$app,
					$container->get(CacheControllerFactoryInterface::class)
				);
			}
		);
	}
}