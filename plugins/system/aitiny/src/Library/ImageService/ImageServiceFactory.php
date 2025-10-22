<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfigurationInterface;
use Joomla\Filesystem\Folder;

\defined('_JEXEC') || die;

/**
 * Factory class for AI image service instances.
 *
 * @since  2.0.0
 */
class ImageServiceFactory
{
	/**
	 * Gets an AI image service object.
	 *
	 * @param   string                         $serviceName
	 * @param   AIImageConfigurationInterface  $config
	 *
	 * @return  ImageServiceInterface
	 * @since   2.0.0
	 */
	public function get(string $serviceName, AIImageConfigurationInterface $config): ImageServiceInterface
	{
		$className = __NAMESPACE__ . '\\' . ucfirst($serviceName) . '\\Service';

		if (!class_exists($className) || !is_subclass_of($className, ImageServiceInterface::class))
		{
			throw new \RuntimeException(sprintf('AI image service "%s" not found', $serviceName));
		}

		return new $className($config);
	}

	/**
	 * List the AI image services known to this factory.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public function list(): array
	{
		$services = [];
		$folders  = Folder::folders(__DIR__);

		foreach ($folders as $folder)
		{
			$className = __NAMESPACE__ . '\\' . $folder . '\\Service';

			if (!class_exists($className) || !is_subclass_of($className, ImageServiceInterface::class))
			{
				continue;
			}

			$services[] = $folder;
		}

		return $services ?? [];
	}
}