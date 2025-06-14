<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AIService;

\defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Library\Config\AIServiceConfigurationInterface;
use Joomla\Filesystem\Folder;

/**
 * Factory class for AI service instances.
 *
 * @since  1.0.0
 */
class AIServiceFactory
{
	/**
	 * Gets an AI service object.
	 *
	 * @param   string                           $serviceName
	 * @param   AIServiceConfigurationInterface  $config
	 *
	 * @return  AIServiceInterface
	 * @since   1.0.0
	 */
	public function get(string $serviceName, AIServiceConfigurationInterface $config): AIServiceInterface
	{
		$className = __NAMESPACE__ . '\\' . ucfirst($serviceName) . '\\Service';

		if (!class_exists($className) || !is_subclass_of($className, AIServiceInterface::class))
		{
			throw new \RuntimeException(sprintf('AI service "%s" not found', $serviceName));
		}

		return new $className($config);
	}

	/**
	 * List the AI services known to this factory.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public function list(): array
	{
		$services = [];
		$folders  = Folder::folders(__DIR__);

		foreach ($folders as $folder)
		{
			$className = __NAMESPACE__ . '\\' . $folder . '\\Service';

			if (!class_exists($className) || !is_subclass_of($className, AIServiceInterface::class))
			{
				continue;
			}

			$services[] = $folder;
		}

		return $services ?? [];
	}
}