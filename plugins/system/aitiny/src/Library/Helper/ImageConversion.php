<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

/**
 * Helper class to convert any image blob to a PNG image blob.
 *
 * @since  2.0.0
 */
abstract class ImageConversion
{
	/**
	 * Converts an image to PNG format using either GD or Imagick.
	 *
	 * @param   string  $imageData  Binary image data.
	 * @param   bool    $throw      Throw exceptions?
	 *
	 * @return  string  Binary PNG data. NULL if $throw is false and the conversion fails.
	 * @throws  \RuntimeException  If the image is invalid, conversion fails, or no converter is available.
	 * @since   2.0.0
	 */
	public static function convertToPng(string $imageData, bool $throw = true): ?string
	{
		// Check if we have any supported image libraries
		$hasGd      = self::hasPhpGd();
		$hasImagick = self::hasPhpImagick();

		if (!$hasGd && !$hasImagick)
		{
			if (!$throw)
			{
				return null;
			}

			throw new \RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_EXTENSION', PHP_VERSION));
		}

		// Try Imagick first
		if ($hasImagick)
		{
			try
			{
				$imagick = new \Imagick();
				$imagick->readImageBlob($imageData);

				if (!in_array($imagick->getImageFormat(), ['WEBP', 'PNG', 'JPEG', 'GIF', 'BMP']))
				{
					throw new \RuntimeException('Invalid image format');
				}

				$imagick->setImageFormat('PNG');
				$pngData = $imagick->getImageBlob();
				$imagick->clear();
				$imagick->destroy();

				return $pngData;
			}
			catch (\Throwable)
			{
				// Fall through to try GD
			}
		}

		// Try GD
		if ($hasGd)
		{
			$image = @imagecreatefromstring($imageData);

			if ($image === false)
			{
				throw new \RuntimeException('Invalid image data');
			}

			ob_start();
			imagepng($image);
			$pngData = ob_get_clean();
			imagedestroy($image);

			return $pngData;
		}

		if (!$throw)
		{
			return null;
		}

		throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_CANNOT_CONVERT_IMAGE'));
	}

	/**
	 * Checks if the PHP GD library is available.
	 *
	 * @return  bool  Returns true if the PHP GD library is installed, and the required functions exist.
	 * @since   2.0.0
	 */
	public static function hasPhpGd(): bool
	{
		return function_exists('imagecreatefromstring')
		       && function_exists('imagepng')
		       && function_exists('imagedestroy');
	}

	/**
	 * Checks if the PHP Imagick extension is available.
	 *
	 * @return  bool  Returns true if the PHP Imagick extension is installed, and the Imagick class exists.
	 * @since   2.0.0
	 */
	public static function hasPhpImagick(): bool
	{
		return class_exists('Imagick');
	}

}