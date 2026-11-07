<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\JoomlaMedia;

use Joomla\Application\ApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Media\Administrator\Adapter\AdapterInterface;
use Joomla\Component\Media\Administrator\Event\MediaProviderEvent;
use Joomla\Component\Media\Administrator\Exception\FileNotFoundException;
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
			'path'    => '/' . ltrim(implode('/', $parts), '/'),
		];
	}

	/**
	 * Converts a Joomla! Media Manager image URI to something we can insert into a media field.
	 *
	 * Basically, it takes this:
	 * local-images:/some/thing/or/another.jpg
	 * and converts it to this:
	 * images/some/thing/or/another.jpg#joomlaImage://local-images/some/thing/or/another.jpg
	 *
	 * It's an image URL relative to the site's root with a fragment which has YET ANOTHER Media Manager image URI
	 * format. Joomla. Consistency. Pick one. We have three (four with the nominal absolute URL) different ways to
	 * express and image, and we have to use the CORRECT one for each use case. Because screw the 3PDs trying to make
	 * their extensions work with this mess, that's why.
	 *
	 * @param   string  $mediaUri
	 *
	 * @return  string
	 * @throws  FileNotFoundException
	 * @since   3.0.0
	 */
	public function mediaUriToMediaFieldURI(string $mediaUri): string
	{
		// I have local-images:/some/thing/or/another.jpg
		// I want images/some/thing/or/another.jpg#joomlaImage://local-images/some/thing/or/another.jpg?width=1234&height=567

		$mediaInfo   = $this->splitMediaPath($mediaUri);
		$adapter     = $this->getAdapter($mediaInfo['adapter']);
		$path        = $mediaInfo['path'];
		$absoluteUrl = $adapter->getUrl($path);
		$rootUrl     = Uri::root(false);

		$provider = null;

		foreach ($this->getProviderManager()->getProviders() as $p)
		{
			$possibleAdapters = array_map(fn(AdapterInterface $a) => $a->getAdapterName(), $p->getAdapters());

			if (in_array($adapter->getAdapterName(), $possibleAdapters))
			{
				$provider = $p;
				break;
			}
		}

		$adapterPrefix = $provider === null ? '' : ($provider->getID() . '-');
		$url           = str_starts_with($absoluteUrl, $rootUrl) ? substr($absoluteUrl, strlen($rootUrl))
			: $absoluteUrl;
		$suffix        = '#joomlaImage://' . $adapterPrefix . $adapter->getAdapterName() . '/' . ltrim($path, '/');

		if (!str_contains($url, '#'))
		{
			$url .= $suffix;
		}

		$queryParams = [];

		try
		{
			$fileInfo = $adapter->getFile($path);

			if (is_numeric($fileInfo->width) && $fileInfo->width > 0)
			{
				$queryParams['width'] = (int) $fileInfo->width;
			}

			if (is_numeric($fileInfo->height) && $fileInfo->height > 0)
			{
				$queryParams['height'] = (int) $fileInfo->height;
			}

			$query = '';

			if (!empty($queryParams))
			{
				$query = http_build_query($queryParams);
			}

			if (!empty($query))
			{
				$glue = str_contains($url, '?') ? '&' : '?';
				$url  .= $glue . $query;
			}
		}
		catch (\Exception $e)
		{
			// Nothing
		}

		return $url;
	}


	/**
	 * Converts a Joomla! Media Manager field URI back to a standard Media URI.
	 *
	 * Media URIs are returned as they are, absolute URLs untouched, and other values are treated as site-relative paths.
	 *
	 * @param   string  $fieldUri
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public function mediaFieldUriToMediaUri(string $fieldUri): string
	{
		// Try to find #joomlaImage://
		$fragment = parse_url($fieldUri, PHP_URL_FRAGMENT);

		if (!empty($fragment) && str_contains($fragment, 'joomlaImage://'))
		{
			$mediaUri = substr($fragment, strpos($fragment, 'joomlaImage://') + 14); // Remove joomlaImage://

			// The query string may be at the end of the fragment
			$mediaUri = explode('?', $mediaUri)[0];

			// It's in the format adapter-name/path/to/file.jpg
			// We need adapter-name:path/to/file.jpg
			$parts = explode('/', $mediaUri, 2);

			if (count($parts) === 2)
			{
				return $parts[0] . ':/' . ltrim($parts[1], '/');
			}
		}

		// Already a Media URI, e.g. local-images:/some/thing.jpg. Only make sure there is a slash after the adapter name.
		// The hyphen keeps out URL schemes (http:) and drive letters (C:); a slash before the colon means it's a path.
		if (preg_match('#^([a-z0-9_]+-[a-z0-9_.-]+):(.*)$#i', $fieldUri, $matches))
		{
			return $matches[1] . ':/' . ltrim($matches[2], '/');
		}

		// Fallback: if there's no fragment, it might be a relative path.
		// Remove query string and fragment if present
		$path = explode('#', $fieldUri)[0];

		if (!str_starts_with($path, 'http://') && !str_starts_with($path, 'https://'))
		{
			$path = explode('?', $path)[0];
		}

		// Absolute URLs are returned as they are.
		if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
		{
			return $path;
		}

		$path = ltrim($path, '/');

		// If it's a relative path, we need to handle the default adapter.
		// Most common case: images/something.jpg
		// Default adapter local-images points to the 'images' folder.
		// So we should strip 'images/' from the beginning.
		$defaultAdapter = $this->getDefaultAdapterName();

		if ($defaultAdapter && str_contains($defaultAdapter, '-'))
		{
			[$provider, $adapterName] = explode('-', $defaultAdapter, 2);

			if ($provider === 'local' && str_starts_with($path, $adapterName . '/'))
			{
				$path = substr($path, strlen($adapterName) + 1);
			}
		}

		// Media URI paths always start with a slash, e.g. local-images:/some/thing.jpg
		return '/' . $path;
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