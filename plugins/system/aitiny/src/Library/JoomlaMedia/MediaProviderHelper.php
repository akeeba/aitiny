<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\JoomlaMedia;

use Joomla\Application\ApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Component\Media\Administrator\Adapter\AdapterInterface;
use Joomla\Component\Media\Administrator\Event\MediaProviderEvent;
use Joomla\Component\Media\Administrator\Exception\ProviderAccountNotFoundException;
use Joomla\Component\Media\Administrator\Provider\ProviderInterface;
use Joomla\Component\Media\Administrator\Provider\ProviderManager;

defined('_JEXEC') || die;

/**
 * Integration with Joomla's Media Manager storage providers and adapters.
 *
 * @since  2.0.0
 */
final class MediaProviderHelper
{
	/**
	 * The manager object for media file adapters.
	 *
	 * @var   ProviderManager
	 * @since 2.0.0
	 */
	private ProviderManager $providerManager;

	/**
	 * The default adapter name.
	 *
	 * @var    string|null
	 * @since  2.0.0
	 */
	private ?string $defaultAdapterName;

	/**
	 * Constructor.
	 *
	 * @param   ApplicationInterface|null  $app  The Joomla! application object.
	 *
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public function __construct(?ApplicationInterface $app = null)
	{
		$this->providerManager = $this->createProviderManager($app);
	}

	/**
	 * Returns all filesystem providers known to Joomla!.
	 *
	 * @return  array<ProviderInterface>
	 * @since   2.0.0
	 */
	public function getProviders(): array
	{
		return $this->getProviderManager()->getProviders();
	}

	/**
	 * Returns all adapter. If a $providerID is specified, it returns all adapters for this provider only.
	 *
	 * @param   string|null  $providerID
	 *
	 * @return  array<AdapterInterface>
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public function getAdapters(?string $providerID = null): array
	{
		$providers = $providerID === null
			? $this->getProviderManager()->getProviders()
			: [$this->getProvider($providerID)];

		$ret = [];

		foreach ($providers as $provider)
		{
			$ret = array_merge($ret, $provider->getAdapters());
		}

		return $ret;
	}

	/**
	 * Returns a provider object. Providers correspond to enabled `filesystem` plugins.
	 *
	 * @param   string  $id
	 *
	 * @return  ProviderInterface
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public function getProvider(string $id): ProviderInterface
	{
		return $this->getProviderManager()->getProvider($id);
	}

	/**
	 * Returns an adapter object. Adapters correspond to configuration sets of each enabled `filesystem` plugin.
	 *
	 * @param   string  $name
	 *
	 * @return  AdapterInterface
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public function getAdapter(string $name): AdapterInterface
	{
		return $this->getProviderManager()->getAdapter($name);
	}

	/**
	 * Returns the default adapter name.
	 *
	 * @return  string|null
	 * @throws  \Exception
	 * @since   2.0.0
	 */
	public function getDefaultAdapterName(): ?string
	{
		if (isset($this->defaultAdapterName))
		{
			return $this->defaultAdapterName;
		}

		try
		{
			$configuredFilePath = ComponentHelper::getParams('com_media')->get('file_path', 'files');
			$adapter            = $this->getAdapter('local-' . $configuredFilePath);
		}
		catch (ProviderAccountNotFoundException)
		{
			$localFilesystemAdapters = array_values($this->getProviderManager()->getProvider('local')->getAdapters());
			$adapter                 = $localFilesystemAdapters[0] ?? null;
		}

		if ($adapter === null)
		{
			return null;
		}

		return $this->defaultAdapterName = 'local-' . $adapter->getAdapterName();
	}

	/**
	 * Splits a media file path to an adapter name and relative path into this adapter.
	 *
	 * @param   string  $path
	 *
	 * @return  array{adapter: string, path: string}
	 *
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public function splitMediaPath(string $path): array
	{
		$defaultAdapter = $this->getDefaultAdapterName();

		if ($defaultAdapter === null)
		{
			throw new \RuntimeException('No media adapters found. Your Joomla! Media Manager is broken.');
		}

		$parts = explode(':', $path, 2);

		if (count($parts) < 2)
		{
			array_unshift($parts, $defaultAdapter);
		}

		$adapterName = array_shift($parts);

		return [
			'adapter' => $adapterName,
			'path'    => implode('/', $parts),
		];
	}

	/**
	 * Return a provider manager.
	 *
	 * @return  ProviderManager
	 * @since   2.0.0
	 */
	private function getProviderManager(): ProviderManager
	{
		return $this->providerManager;
	}

	/**
	 * Creates a new instance of com_media's ProviderManager object.
	 *
	 * @param   ApplicationInterface|null  $app  The Joomla! application object.
	 *
	 * @return  ProviderManager
	 * @throws \Exception
	 * @since   2.0.0
	 */
	private function createProviderManager(?ApplicationInterface $app = null): ProviderManager
	{
		PluginHelper::importPlugin('filesystem');
		$app   ??= Factory::getApplication();
		$event = new MediaProviderEvent(
			'onSetupProviders',
			[
				'context'         => 'AdapterManager',
				'providerManager' => new ProviderManager(),
			]
		);

		$app->getDispatcher()->dispatch($event->getName(), $event);

		return $event->getProviderManager();
	}
}