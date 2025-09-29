<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfigurationInterface;
use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

abstract class AbstractServices implements ImageServiceInterface
{
	/**
	 * Constructor.
	 *
	 * @param   AIImageConfigurationInterface  $config  Configuration object for AI image processing.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function __construct(protected AIImageConfigurationInterface $config) {}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	final public function hasCapability(int $capability): bool
	{
		return in_array($capability, $this->getCapabilities());
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	final public function textToImage(string $prompt, ?string $referenceImage): string
	{
		if (!$this->hasCapability(self::CAP_TXT2IMG))
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_TXT2IMG'));
		}

		// Convert the reference image to PNG, if one is provided and the service supports it.
		$needsImageProcessing = $referenceImage !== null && $this->hasCapability(self::CAP_IMG_REFERENCE);

		if ($needsImageProcessing && !$this->hasPhpGd() && !$this->hasPhpImagick())
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_EXTENSION'));
		}

		$referenceImage   = $needsImageProcessing
			? $this->convertToPng($referenceImage)
			: null;

		// Process the prompt and return the image
		return $this->imageGeneration(
			str_replace('{PROMPT}', $prompt, $this->config->promptTemplate ?: '{PROMPT}'),
			$referenceImage
		);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	final public function imageToImage(string $prompt, array $referenceImages): string
	{
		if (!$this->hasCapability(self::CAP_IMG2IMG))
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_IMG2IMG'));
		}

		if (!$this->hasPhpGd() && !$this->hasPhpImagick())
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_EXTENSION'));
		}

		$referenceImages = array_values(array_filter($referenceImages));

		if (empty($referenceImages))
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_TO_EDIT'));
		}

		if (!$this->hasCapability(self::CAP_MULTI_IMAGE))
		{
			$referenceImages = [$referenceImages[0]];
		}

		$referenceImages = array_map(fn($img) => $this->convertToPng($img, false), $referenceImages);

		if (empty($referenceImages))
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_USABLE_IMAGES'));
		}

		// IMPORTANT! We do NOT apply the style (promptTemplate) when editing images!
		return $this->imageEditing($prompt, $referenceImages);
	}

	/**
	 * Used internally to generate an image from text.
	 *
	 * @param   string       $prompt          The text prompt.
	 * @param   string|null  $referenceImage  The optional reference image.
	 *
	 * @return  string
	 * @since   2.0.0
	 */
	abstract protected function imageGeneration(string $prompt, ?string $referenceImage = null): string;

	/**
	 * Used internally to edit images.
	 *
	 * @param   string  $prompt           The text prompt.
	 * @param   array   $referenceImages  The reference image(s) being edited.
	 *
	 * @return  string
	 * @since   2.0.0
	 */
	abstract protected function imageEditing(string $prompt, array $referenceImages): string;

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
	protected function convertToPng(string $imageData, bool $throw = true): ?string
	{
		// Check if we have any supported image libraries
		$hasGd      = $this->hasPhpGd();
		$hasImagick = $this->hasPhpImagick();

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
	private function hasPhpGd(): bool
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
	private function hasPhpImagick(): bool
	{
		return class_exists('Imagick');
	}
}