<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Extension;

use Akeeba\Component\AITiny\Administrator\Service\CacheCleaner;
use Akeeba\Component\AITiny\Administrator\Service\ComponentParameters;
use Akeeba\Component\AITiny\Administrator\Service\Html\AITiny as AITinyHtmlHelperService;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Psr\Container\ContainerInterface;

defined('_JEXEC') || die;

/**
 * AITiny component extension class.
 *
 * @since  1.0.0
 */
final class AITinyComponent extends MVCComponent implements BootableExtensionInterface
{
	use HTMLRegistryAwareTrait;

	/**
	 * The container we were created with
	 *
	 * @since 1.0.0
	 * @var   Container
	 */
	private $container;

	/** @inheritdoc */
	public function boot(ContainerInterface $container)
	{
		$this->container = $container;
		$db              = $container->get(DatabaseInterface::class);
		$this->getRegistry()->register('aitiny', new AITinyHtmlHelperService($db));
	}

	/**
	 * Get the Cache Cleaner service
	 *
	 * @return  CacheCleaner
	 *
	 * @since   1.0.0
	 */
	public function getCacheCleanerService(): CacheCleaner
	{
		return $this->container->get(CacheCleaner::class);
	}

	/**
	 * Get the Component Parameters service
	 *
	 * @return  ComponentParameters
	 *
	 * @since   1.0.0
	 */
	public function getComponentParametersService(): ComponentParameters
	{
		return $this->container->get(ComponentParameters::class);
	}

}