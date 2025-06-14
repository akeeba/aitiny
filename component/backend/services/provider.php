<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Extension\AITinyComponent;
use Akeeba\Component\AITiny\Administrator\Provider\CacheCleaner as CacheCleanerProvider;
use Akeeba\Component\AITiny\Administrator\Provider\ComponentParameters as ComponentParametersProvider;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\HTML\Registry;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class implements ServiceProviderInterface {
	/**
	 * Registers the service provider with a DI container.
	 *
	 * @param   Container  $container  The DI container.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function register(Container $container)
	{
		// Get Joomla services
		$container->registerServiceProvider(new MVCFactory('Akeeba\\Component\\AITiny'));
		$container->registerServiceProvider(new ComponentDispatcherFactory('Akeeba\\Component\\AITiny'));
		$container->registerServiceProvider(new CacheCleanerProvider());
		$container->registerServiceProvider(new ComponentParametersProvider('com_aitiny'));

		$container->set(
			ComponentInterface::class,
			function (Container $container) {
				$component = new AITinyComponent($container->get(ComponentDispatcherFactoryInterface::class));

				$component->setRegistry($container->get(Registry::class));
				$component->setMVCFactory($container->get(MVCFactoryInterface::class));

				return $component;
			}
		);
	}
};
