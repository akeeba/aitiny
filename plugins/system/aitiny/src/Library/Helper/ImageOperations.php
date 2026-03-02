<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Imagick;
use ImagickException;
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

	/**
	 * Ensures that the directory structure for a given media URI exists.
	 *
	 * This method creates all necessary directories in the specified media URI path
	 * if they do not already exist.
	 *
	 * @param   string  $mediaUri  The Joomla media URI for which the directory structure should be ensured.
	 *
	 * @return  void
	 * @throws  \Exception  If there is an error creating a directory.
	 * @since   1.0.0
	 */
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

		while (!empty($pathParts))
		{
			$name = array_shift($pathParts);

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
		$mpHelper = self::getMediaProviderHelper();
		$mediaUri = $mpHelper->mediaFieldUriToMediaUri($mediaUri);

		Logger::info('Attempting to read image from: ' . $mediaUri);

		// Special case: accessing files over HTTP
		if (str_starts_with($mediaUri, 'http://') || str_starts_with($mediaUri, 'https://'))
		{
			$content = file_get_contents($mediaUri);

			if ($content === false)
			{
				throw new \RuntimeException('Failed to read image from URL: ' . $mediaUri);
			}

			return $content;
		}

		$uriInfo  = $mpHelper->splitMediaPath($mediaUri);
		$adapter  = $mpHelper->getAdapter($uriInfo['adapter']);

		$resource = $adapter->getResource($uriInfo['path']);

		if ($resource === false)
		{
			throw new \RuntimeException('Failed to read image from media provider: ' . $mediaUri);
		}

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

	/**
	 * Resizes an image to a maximum width while maintaining the aspect ratio.
	 *
	 * @param   string  $imageBlob  The binary content of the image file
	 * @param   int     $maxWidth   The maximum width in pixels
	 *
	 * @return  string|null  The binary content of the resized PNG image, null if image is smaller.
	 * @since   2.0.0
	 */
	public static function resizeImage(string $imageBlob, int $maxWidth): ?string
	{
		if (class_exists('Imagick'))
		{
			return self::resizeWithImagick($imageBlob, $maxWidth);
		}

		if (function_exists('imagecreatefromstring'))
		{
			return self::resizeWithGD($imageBlob, $maxWidth);
		}

		return null;
	}

	/**
	 * Resizes an image to a maximum width while maintaining the aspect ratio using the GD library.
	 *
	 * @param   string  $imageBlob  The binary content of the image file
	 * @param   int     $maxWidth   The maximum width in pixels
	 *
	 * @return  string|null  The binary content of the resized PNG image, null if image is smaller.
	 * @since   2.0.0
	 */
	private static function resizeWithGD(string $imageBlob, int $maxWidth): ?string
	{
		$source = imagecreatefromstring($imageBlob);
		$width  = (int) imagesx($source);
		$height = (int) imagesy($source);

		if ($width <= $maxWidth)
		{
			return null;
		}

		$newHeight = intval($height * ($maxWidth / $width));
		$target    = imagecreatetruecolor($maxWidth, $newHeight);

		imagealphablending($target, false);
		imagesavealpha($target, true);
		imagecopyresampled($target, $source, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
		imagedestroy($source);

		$source = $target;

		ob_start();
		imagepng($source);
		$result = ob_get_clean();
		imagedestroy($source);

		return $result;
	}

	/**
	 * Resizes an image to a maximum width while maintaining the aspect ratio using the Imagick library.
	 *
	 * @param   string  $imageBlob  The binary content of the image file
	 * @param   int     $maxWidth   The maximum width in pixels
	 *
	 * @return  string|null  The binary content of the resized PNG image, null if image is smaller.
	 * @since   2.0.0
	 */
	private static function resizeWithImagick(string $imageBlob, int $maxWidth): ?string
	{
		try
		{
			$image = new Imagick();

			$image->readImageBlob($imageBlob);

			$width = $image->getImageWidth();
		}
		catch (ImagickException)
		{
			return null;
		}

		if ($width <= $maxWidth)
		{
			return null;
		}

		try
		{
			$image->resizeImage($maxWidth, 0, Imagick::FILTER_LANCZOS, 1);
			$image->setImageFormat('png');
			$result = $image->getImageBlob();
		}
		catch (ImagickException)
		{
			return null;
		}

		$image->clear();

		return $result;
	}
}