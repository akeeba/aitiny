<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Component\Media\Administrator\Exception\FileNotFoundException;
use Joomla\Registry\Registry;

defined('_JEXEC') || die;

/**
 * Helper class to manage image files.
 *
 * @since  2.0.0
 */
abstract class ImageOperations
{
	private static MediaProviderHelper $mediaProviderHelper;

	/**
	 * Returns a Joomla media URI to the configured adapter and subdirectory for the given filename.
	 *
	 * @param   string|null  $fileName  The filename to get the Joomla media URI for.
	 *
	 * @return  string
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public static function makeMediaURI(?string $fileName = null): string
	{
		$params   = new Registry(PluginHelper::getPlugin('system', 'aitiny')->params ?? '{}');
		$adapter  = $params->get('image_adapter', self::getMediaProviderHelper()->getDefaultAdapterName());
		$basePath = '/' . trim($params->get('image_subdirectory', ''), '/');
		$basePath .= '/';

		return $adapter . ':' . $basePath . $fileName;
	}

	public static function ensureDirectory(string $mediaUri): void
	{
		$mpHelper  = self::getMediaProviderHelper();
		$uriInfo   = $mpHelper->splitMediaPath($mediaUri);
		$adapter   = $mpHelper->getAdapter($uriInfo['adapter']);
		$directory = trim(dirname($uriInfo['path']), '/');

		if (empty($directory))
		{
			return;
		}

		$pathParts = explode('/', $uriInfo['path']);
		$curDir    = '';

		while (!empty($pathParts)) {
			$name   = array_shift($pathParts);

			try
			{
				$adapter->createFolder($name, $curDir);
			}
			catch (\Exception)
			{
				// This will throw if the folder exists.
			}

			$curDir = ltrim($curDir . '/' . $name, '/');
		}
	}

	/**
	 * Create or update an image file.
	 *
	 * The image data is ALWAYS converted to PNG.
	 *
	 * @param   string       $imageBlob  The image data to write. It is converted to PNG.
	 * @param   string|null  $mediaURI   The Joomla media URI to save to. NULL for a random filename.
	 *
	 * @return  string  The actual media URI used (the adapter may have changed the filename).
	 * @throws  \Random\RandomException
	 * @since   2.0.0
	 */
	public static function saveImage(string $imageBlob, ?string $mediaURI = null): string
	{
		if (empty($mediaURI))
		{
			$pParams  = new Registry(PluginHelper::getPlugin('system', 'aitiny')?->params ?? '{}');
			$format   = $pParams->get('image_format', 'png') ?: 'png';
			$format   = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
			$mediaURI = self::makeMediaURI(md5(random_bytes(32)) . '.' . $format);
		}

		[$importantPart,] = explode('?', $mediaURI);
		[$importantPart,] = explode('#', $importantPart);
		$parts  = explode('.', $importantPart);
		$format = array_pop($parts);
		$format = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';

		self::ensureDirectory(dirname($mediaURI));

		$mpHelper = self::getMediaProviderHelper();
		$uriInfo  = $mpHelper->splitMediaPath($mediaURI);
		$adapter  = $mpHelper->getAdapter($uriInfo['adapter']);

		$fullPath  = $uriInfo['path'];
		$directory = dirname($fullPath);
		$fileName  = basename($fullPath);

		$imageBlob = ImageConversion::convertToImageFormat($imageBlob, $format);

		$exists = true;

		try
		{
			$adapter->getFile($uriInfo['path']);
		}
		catch (FileNotFoundException)
		{
			$exists = false;
		}

		if ($exists)
		{
			$adapter->updateFile($fileName, $directory, $imageBlob);
		}
		else
		{
			$fileName = $adapter->createFile($fileName, $directory, $imageBlob);
		}

		return $uriInfo['adapter'] . ':' . $directory . (!empty($directory) ? '/' : '') . $fileName;
	}

	/**
	 * Read the content of an image from a given media URI.
	 *
	 * If the media URI starts with 'http://' or 'https://', the function will fetch the image using file_get_contents.
	 * Otherwise, it uses the Media Provider Helper to retrieve the image from the specified media path.
	 *
	 * @param   string|null  $mediaUri  The Joomla media URI to read the image from. NULL to return an empty string.
	 *
	 * @return  string  The content of the image as a binary string.
	 * @throws \Exception
	 * @since   2.0.0
	 */
	public static function readImage(?string $mediaUri): string
	{
		// Special case: accessing files over HTTP
		if (str_starts_with($mediaUri, 'http://') || str_starts_with($mediaUri, 'https://'))
		{
			return file_get_contents($mediaUri);
		}

		$mpHelper = self::getMediaProviderHelper();
		$uriInfo  = $mpHelper->splitMediaPath($mediaUri);
		$adapter  = $mpHelper->getAdapter($uriInfo['adapter']);

		$resource = $adapter->getResource($uriInfo['path']);
		$content  = stream_get_contents($resource);
		try
		{
			@fclose($resource);
		}
		catch (\Throwable)
		{
			// Not my monkey, not my circus.
		}

		return $content;
	}

	/**
	 * Returns the value of MediaProviderHelper.
	 *
	 * @return  MediaProviderHelper
	 * @since   2.0.0
	 */
	public static function getMediaProviderHelper(): MediaProviderHelper
	{
		return self::$mediaProviderHelper ??= new MediaProviderHelper();
	}
}