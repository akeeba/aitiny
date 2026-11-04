<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Media\Administrator\Adapter\AdapterInterface;
use RuntimeException;

/**
 * Handles the `image` AJAX command which is used to generate non-streaming AI responses.
 *
 * @since  2.0.0
 */
class Image extends AbstractHandler implements AjaxHandlerInterface
{
	private bool $checkToken = true;

	private string $requestSource = 'post';

	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: image');

		// CSRF token check
		if ($this->checkToken && !$this->getApplication()->checkToken('post'))
		{
			Logger::critical('Anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		// Feature and access level check, as for every other AI feature. Hiding the button is not enough.
		$imageParams = $this->getPluginParams();

		if (!$imageParams->get('image_show', 1) || !$this->isAllowedAccessLevel((int) $imageParams->get('image_accesslevel', 6)))
		{
			if (!$imageParams->get('image_show', 1))
			{
				Logger::alert('The image generation feature has been disabled.');
			}
			else
			{
				Logger::alert(
					sprintf(
						'User ‘%s’ does not have access to the image generation feature.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)'
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}

		// Get the input
		$input       = $this->getApplication()->getInput()->{$this->requestSource};
		$prompt      = $input->getRaw('prompt', '');
		$style       = $input->getCmd('style', null);
		$size        = $input->getCmd('size', null);
		$aspectRatio        = $input->getString('aspect_ratio', null);
		$referenceImage     = $input->getRaw('reference_image', '');
		$referenceImagePath = $input->getRaw('reference_image_path', '');

		// Validate the reference image submitted as a base64 data URI. This closes the
		// authenticated-SSRF / parser-bomb vector (issue H2) by ensuring the AI image
		// service only ever receives a properly typed, size-capped image payload.
		if (!empty($referenceImage))
		{
			if (str_starts_with($referenceImage, 'data:'))
			{
				$referenceImage = ImageOperations::validateDataUriImage($referenceImage);
			}
			elseif (!ImageOperations::isValidImage($referenceImage))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_REFERENCE_IMAGE'));
			}
		}

		// Read the reference image from the supplied path / Media URI / URL.
		// Uses the safe counterpart of readImage(): URL normalisation, host check,
		// local-file fast path when the URL is under the site domain, HTTP fetch
		// otherwise, and an unconditional magic-byte validation on the payload.
		if (empty($referenceImage) && !empty($referenceImagePath))
		{
			$referenceImage = ImageOperations::readReferenceImage($referenceImagePath);
		}

		// Get plugin parameters
		$pluginParams  = $this->getPluginParams();
		$serviceName   = $pluginParams->get('image_service', 'Gemini');
		$factory       = new ImageServiceFactory();
		$serviceConfig = AIImageConfig::fromPlugin($pluginParams)
			->withStyle($style ?: null)
			->withSize($size ?: null)
			->withAspectRatio($aspectRatio ?: null);

		// Get the service object
		$service = $factory->get($serviceName, $serviceConfig);

		Logger::info('Sending image generation request to the AI service and returning the final results');

		try
		{
			$format   = strtolower($pluginParams->get('image_format') ?: 'png');
			$format   = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
			$cacheKey = hash('sha256', $prompt . $style . $size . $aspectRatio . $referenceImage);
			$filename = $cacheKey . '.' . $format;
			$mediaUri = ImageOperations::makeMediaURI($filename);

			try
			{
				$imageData       = ImageOperations::readImage($mediaUri);
				$actualMediaPath = $mediaUri;
				Logger::info('Returning cached image');
			}
			catch (\Throwable)
			{
				if (!empty($referenceImage))
				{
					if (!$service->hasCapability(ImageServiceInterface::CAP_IMG2IMG))
					{
						throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_FE_ERR_NO_IMG2IMG_CAPABILITY'));
					}

					$imageData = $service->imageToImage($prompt, [$referenceImage]);
				}
				else
				{
					$imageData = $service->textToImage($prompt);
				}

				$actualMediaPath = ImageOperations::saveImage($imageData, $mediaUri);
			}
			$attribs         = $this->getResponsiveMediaAttributes($imageData, $actualMediaPath);
			$mph             = new MediaProviderHelper(Factory::getApplication());
			$pathInfo        = $mph->splitMediaPath($actualMediaPath);
			$adapter         = $mph->getAdapter($pathInfo['adapter']);
			$url             = $adapter->getUrl($pathInfo['path']);
			$mediaFieldUri   = $mph->mediaUriToMediaFieldURI($actualMediaPath);

			return [
				'media'         => $actualMediaPath,
				'url'           => $url,
				'attribs'       => $attribs,
				'mediaFieldUri' => $mediaFieldUri,
			];
		}
		catch (\Throwable $e)
		{
			Logger::critical('Image generation failed: ' . $e->getMessage());
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
	}

	/**
	 * Set the value of CheckToken and returns the Image instance for chaining.
	 *
	 * @param   bool  $checkToken
	 *
	 * @return  Image
	 * @since   2.0.0
	 */
	public function setCheckToken(bool $checkToken): Image
	{
		$this->checkToken = $checkToken;

		return $this;
}

	/**
	 * Set the value of RequestSource and returns the Image instance for chaining.
	 *
	 * @param   string  $requestSource
	 *
	 * @return  Image
	 * @since   2.0.0
	 */
	public function setRequestSource(string $requestSource): Image
	{
		$this->requestSource = $requestSource;

		return $this;
}

	/**
	 * Returns the attributes for a responsive `img` tag.
	 *
	 * Currently only returns a `srcset` attribute which indicates each image's intrinsic width in pixels.
	 *
	 * @param   string  $imageData  The raw, presumably very wide, image data.
	 * @param   string  $mediaUri   The media URI the image is saved into.
	 *
	 * @return  array
	 * @throws  \Joomla\Component\Media\Administrator\Exception\FileNotFoundException
	 * @throws  \Random\RandomException
	 * @since   2.0.0
	 */
	private function getResponsiveMediaAttributes(string $imageData, string $mediaUri): array
	{
		// Are responsive images enabled?
		$pluginParams = $this->getPluginParams();
		$resizeImages = $pluginParams->get('image_responsive', 1) == 1;

		if (!$resizeImages)
		{
			return [];
		}

		// Try to resize to 512, 256, and 128 pixel widths.
		$responsiveImages = array_filter(
			[
				512 => ImageOperations::resizeImage($imageData, 512),
				256 => ImageOperations::resizeImage($imageData, 256),
				128 => ImageOperations::resizeImage($imageData, 128),
			]
		);

		// If all resizing failed, we don't have responsive images to return attributes for!
		if (empty($responsiveImages))
		{
			return [];
		}

		// Save the resized images using filename suffixes like `-123px` before the extension.
		$mph              = new MediaProviderHelper(Factory::getApplication());
		$pathInfo         = $mph->splitMediaPath($mediaUri);
		$adapter          = $pathInfo['adapter'];
		$path             = $pathInfo['path'];
		$parts            = explode('.', $path);
		$extension        = array_pop($parts);
		$baseName         = substr($path, 0, -(strlen($extension) + 1));
		$responsiveImages = array_combine(
			array_keys($responsiveImages),
			array_map(
				function ($resizedImage, $width) use ($adapter, $baseName, $extension, $mph) {
					$mediaUri = ImageOperations::saveImage(
						$resizedImage,
						$adapter . ':' . $baseName . '-' . $width . 'px' . '.' . $extension
					);

					$pathInfo = $mph->splitMediaPath($mediaUri);
					$adapter  = $mph->getAdapter($pathInfo['adapter']);

					return $adapter->getUrl($pathInfo['path']);
					//return $this->getRelativeURLFromAdapter($adapter, $pathInfo['path']);
				},
				$responsiveImages,
				array_keys($responsiveImages)
			)
		);

		return [
			'srcset' => implode(
				', ',
				array_map(
					fn($width, $url) => sprintf('%s %dw', $url, $width),
					array_keys($responsiveImages), $responsiveImages
				)
			),
		];
	}

	private function getRelativeURLFromAdapter(?AdapterInterface $adapter, string $path): ?string
	{
		$absoluteUrl = $adapter?->getUrl($path);

		if (empty($absoluteUrl))
		{
			return null;
		}

		$baseUrl = Uri::root();

		if (!str_starts_with($absoluteUrl, $baseUrl))
		{
			return $absoluteUrl;
		}

		return ltrim(substr($absoluteUrl, strlen($baseUrl)), '/');
	}
}