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
use Joomla\CMS\Uri\Uri;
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
	/**
	 * Maximum allowed size for reference images (50 MB).
	 *
	 * @since  2.2.0
	 */
	private const REFERENCE_IMAGE_MAX_SIZE = 50 * 1024 * 1024;

	/**
	 * MIME types accepted as reference images for AI processing.
	 *
	 * @since  2.2.0
	 */
	private const ALLOWED_REFERENCE_IMAGE_MIME_TYPES = [
		'image/png',
		'image/jpeg',
		'image/webp',
		'image/gif',
		'image/bmp',
	];

	/**
	 * Timeout (in seconds) for fetching a reference image over HTTP(S).
	 *
	 * @since  2.2.0
	 */
	private const REFERENCE_IMAGE_FETCH_TIMEOUT = 10;

	/**
	 * Maximum number of HTTP redirects to follow when fetching a reference image.
	 *
	 * @since  2.2.0
	 */
	private const REFERENCE_IMAGE_FETCH_MAX_REDIRECTS = 3;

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

		$pathParts = explode('/', trim($uriInfo['path'], '/'));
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

		// Callers use this to probe for a file which may not exist yet (e.g. the generated image cache). Ask the adapter
		// first: it throws a FileNotFoundException, whereas getResource() raises a PHP warning from fopen().
		try
		{
			$adapter->getFile($uriInfo['path']);
		}
		catch (FileNotFoundException)
		{
			throw new \RuntimeException('Image not found in media provider: ' . $mediaUri);
		}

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
	 * Validate a base64-encoded data URI submitted as a reference image.
	 *
	 * The data URI must:
	 *
	 * - start with `data:`
	 * - use base64 encoding
	 * - declare a MIME type in the allow-list (PNG, JPEG, WebP, GIF, BMP)
	 * - decode to binary content whose magic bytes match a supported image format
	 * - decode to a payload not exceeding REFERENCE_IMAGE_MAX_SIZE bytes
	 *
	 * @param   string  $dataUri  The data URI submitted by the client.
	 *
	 * @return  string  The raw, decoded image bytes.
	 * @throws  \RuntimeException  When the data URI is malformed, unsupported, or oversized.
	 * @since   2.2.0
	 */
	public static function validateDataUriImage(string $dataUri): string
	{
		if (!str_starts_with($dataUri, 'data:'))
		{
			throw new \RuntimeException('Invalid reference image: not a data URI.');
		}

		if (!str_contains($dataUri, ';base64,'))
		{
			throw new \RuntimeException('Invalid reference image: only base64-encoded data URIs are accepted.');
		}

		[$meta, $payload] = explode(',', $dataUri, 2);

		if (!str_starts_with($meta, 'data:'))
		{
			throw new \RuntimeException('Invalid reference image: malformed data URI metadata.');
		}

		$metaParts   = explode(';', substr($meta, 5));
		$mediaType   = strtolower(trim($metaParts[0] ?? ''));

		if (!in_array($mediaType, self::ALLOWED_REFERENCE_IMAGE_MIME_TYPES, true))
		{
			throw new \RuntimeException(sprintf(
				'Unsupported reference image type "%s"; expected one of %s.',
				$mediaType,
				implode(', ', self::ALLOWED_REFERENCE_IMAGE_MIME_TYPES)
			));
		}

		$decoded = base64_decode($payload, true);

		if ($decoded === false || $decoded === '')
		{
			throw new \RuntimeException('Invalid reference image: malformed base64 payload.');
		}

		if (strlen($decoded) > self::REFERENCE_IMAGE_MAX_SIZE)
		{
			throw new \RuntimeException(sprintf(
				'Reference image exceeds the maximum size of %d bytes.',
				self::REFERENCE_IMAGE_MAX_SIZE
			));
		}

		if (!self::isValidImage($decoded))
		{
			throw new \RuntimeException(
				'Reference image bytes do not match a supported image format (PNG, JPEG, WebP, GIF, BMP).'
			);
		}

		return $decoded;
	}

	/**
	 * Read and validate a reference image submitted as a path, Joomla Media URI, or HTTP(S) URL.
	 *
	 * The value is first normalised to a URL. If the URL resolves to the current site the
	 * implementation tries to read the corresponding local file directly; otherwise, or when no
	 * matching local file exists (the URL might be served by a plugin), it falls back to an
	 * HTTP(S) fetch. In every case the returned payload must contain a supported image format
	 * and not exceed REFERENCE_IMAGE_MAX_SIZE bytes.
	 *
	 * This method is the safe counterpart of readImage() for user-supplied input: it validates
	 * that what gets handed to the AI image service is actually a supported image, which
	 * thwarts the authenticated SSRF class of attacks against arbitrary internal hosts.
	 *
	 * @param   string  $value  The path, Media URI, or URL submitted by the client.
	 *
	 * @return  string  The raw image bytes.
	 * @throws  \RuntimeException  When the value cannot be resolved to a supported image.
	 * @since   2.2.0
	 */
	public static function readReferenceImage(string $value): string
	{
		if ($value === '')
		{
			throw new \RuntimeException('Empty reference image path.');
		}

		$url = self::normaliseToUrl($value);

		Logger::info(sprintf('Attempting to read reference image from URL: %s', $url));

		$siteHost = Uri::getInstance()->getHost();
		$urlHost  = parse_url($url, PHP_URL_HOST);

		if (!empty($urlHost) && self::isHostUnderSite($urlHost, $siteHost))
		{
			$urlPath      = parse_url($url, PHP_URL_PATH) ?: '';
			$absolutePath = JPATH_ROOT . $urlPath;

			if (is_file($absolutePath))
			{
				$content = @file_get_contents($absolutePath);

				if ($content === false)
				{
					throw new \RuntimeException(sprintf(
						'Failed to read the reference image from the local file %s.',
						$absolutePath
					));
				}

				if (strlen($content) > self::REFERENCE_IMAGE_MAX_SIZE)
				{
					throw new \RuntimeException(sprintf(
						'Reference image exceeds the maximum size of %d bytes.',
						self::REFERENCE_IMAGE_MAX_SIZE
					));
				}

				if (!self::isValidImage($content))
				{
					throw new \RuntimeException(
						'The local file is not a supported image format (PNG, JPEG, WebP, GIF, BMP).'
					);
				}

				return $content;
			}
		}

		return self::fetchAndValidateImage($url);
	}

	/**
	 * Returns true when the supplied binary content starts with the magic bytes of a supported
	 * image format (PNG, JPEG, WebP, GIF, BMP).
	 *
	 * @param   string  $content  The binary content to inspect.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function isValidImage(string $content): bool
	{
		// The shortest signature we look at (WebP) requires 12 bytes.
		if (strlen($content) < 12)
		{
			return false;
		}

		// PNG: 89 50 4E 47 0D 0A 1A 0A
		if (str_starts_with($content, "\x89PNG\r\n\x1a\n"))
		{
			return true;
		}

		// JPEG: FF D8 FF
		if (str_starts_with($content, "\xFF\xD8\xFF"))
		{
			return true;
		}

		// WebP: "RIFF" .... "WEBP"
		if (str_starts_with($content, 'RIFF') && substr($content, 8, 4) === 'WEBP')
		{
			return true;
		}

		// GIF87a / GIF89a
		if (str_starts_with($content, 'GIF8'))
		{
			return true;
		}

		// BMP
		if (str_starts_with($content, 'BM'))
		{
			return true;
		}

		return false;
	}

	/**
	 * Fetch a URL and validate that the response body is a supported image.
	 *
	 * @param   string  $url  The URL to fetch.
	 *
	 * @return  string  The raw image bytes.
	 * @throws  \RuntimeException  When the URL cannot be fetched or the response is not an image.
	 * @since   2.2.0
	 */
	private static function fetchAndValidateImage(string $url): string
	{
		$context = stream_context_create([
			'http' => [
				'method'          => 'GET',
				'timeout'         => self::REFERENCE_IMAGE_FETCH_TIMEOUT,
				'max_redirects'   => self::REFERENCE_IMAGE_FETCH_MAX_REDIRECTS,
				'follow_location' => 1,
				'protocol_version'=> '1.1',
				'header'          => "User-Agent: AITiny/3.0\r\n",
			],
		]);

		$content = @file_get_contents($url, false, $context);

		if ($content === false)
		{
			throw new \RuntimeException(sprintf(
				'Failed to fetch the reference image from URL %s.',
				$url
			));
		}

		if (strlen($content) > self::REFERENCE_IMAGE_MAX_SIZE)
		{
			throw new \RuntimeException(sprintf(
				'Reference image fetched from URL exceeds the maximum size of %d bytes.',
				self::REFERENCE_IMAGE_MAX_SIZE
			));
		}

		if (!self::isValidImage($content))
		{
			throw new \RuntimeException(sprintf(
				'The URL %s does not point to a supported image format (PNG, JPEG, WebP, GIF, BMP).',
				$url
			));
		}

		return $content;
	}

	/**
	 * Normalise a reference image value (HTTP(S) URL, Joomla Media URI, or path) to a URL.
	 *
	 * @param   string  $value  The value to normalise.
	 *
	 * @return  string  A fully-qualified URL.
	 * @throws  \RuntimeException  When the value cannot be normalised.
	 * @since   2.2.0
	 */
	private static function normaliseToUrl(string $value): string
	{
		// 1. HTTP(S) URLs pass through unchanged.
		if (preg_match('#^https?://#i', $value))
		{
			return $value;
		}

		// 2. Convert Media Field URI (which may carry a #joomlaImage:// fragment) to a Media URI,
		//    then resolve through the corresponding media adapter to a URL.
		$mpHelper = self::getMediaProviderHelper();
		$mediaUri = $mpHelper->mediaFieldUriToMediaUri($value);

		try
		{
			$uriInfo = $mpHelper->splitMediaPath($mediaUri);
			$adapter = $mpHelper->getAdapter($uriInfo['adapter']);
			$url     = $adapter->getUrl($uriInfo['path']);

			if (!empty($url))
			{
				return $url;
			}
		}
		catch (\Throwable)
		{
			// Fall through to relative-path handling.
		}

		// 3. Treat the value as a path relative to the site's root and build a URL from it.
		return rtrim(Uri::root(), '/') . '/' . ltrim($value, '/');
	}

	/**
	 * Returns true when the URL host equals the site host or is a subdomain of the site host.
	 *
	 * @param   string  $urlHost   The host extracted from the candidate URL.
	 * @param   string  $siteHost  The host of the current site.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private static function isHostUnderSite(string $urlHost, string $siteHost): bool
	{
		if ($siteHost === '')
		{
			return false;
		}

		$urlHost  = strtolower($urlHost);
		$siteHost = strtolower($siteHost);

		if ($urlHost === $siteHost)
		{
			return true;
		}

		return str_ends_with($urlHost, '.' . $siteHost);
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
		$source = $target;

		ob_start();
		imagepng($source);
		$result = ob_get_clean();
		$source = null;
		$target = null;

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