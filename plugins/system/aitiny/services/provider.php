<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny;
use Akeeba\Plugin\System\AITiny\Library\CommandFactory\CommandFactoryInterface;
use Akeeba\Plugin\System\AITiny\Library\CommandFactory\CommandFactoryProvider;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->registerServiceProvider(new CommandFactoryProvider());

		$container->set(
			PluginInterface::class,
			function (Container $container) {
				$config = (array) PluginHelper::getPlugin('system', 'aitiny');

				$plugin  = new AITiny(
					$config,
					$container->get(CommandFactoryInterface::class)
				);

				$plugin->setApplication(Factory::getApplication());

				return $plugin;
			}
		);
	}
};

