<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use RuntimeException;

/**
 * The request-to-image-service steps shared by the `image` and `sidecarImage` AJAX handlers.
 *
 * @since  3.0.0
 */
trait ImageGenerationTrait
{
	/**
	 * Lifts the time limit and silences PHP errors, which would otherwise corrupt the JSON response.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function prepareForImageGeneration(): void
	{
		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}
	}

	/**
	 * Validates and returns the reference image of an image generation request.
	 *
	 * A reference image submitted as a base64 data URI is validated. This closes the authenticated-SSRF / parser-bomb
	 * vector (issue H2) by ensuring the AI image service only ever receives a properly typed, size-capped image
	 * payload. Otherwise, the reference image is read from the supplied path / Media URI / URL with the safe
	 * counterpart of readImage(): URL normalisation, host check, local-file fast path when the URL is under the site
	 * domain, HTTP fetch otherwise, and an unconditional magic-byte validation on the payload.
	 *
	 * The parameters are untyped on purpose: they are raw request values, handled exactly as the `image` task always
	 * has.
	 *
	 * @param   mixed  $referenceImage      The `reference_image` request value: a data URI, or raw image data.
	 * @param   mixed  $referenceImagePath  The `reference_image_path` request value: a path, Media URI or URL.
	 *
	 * @return  mixed  The raw image data; empty when there is no reference image.
	 * @throws  RuntimeException  When the reference image is invalid or cannot be read.
	 * @since   3.0.0
	 */
	private function resolveReferenceImage(mixed $referenceImage, mixed $referenceImagePath): mixed
	{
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

		if (empty($referenceImage) && !empty($referenceImagePath))
		{
			$referenceImage = ImageOperations::readReferenceImage($referenceImagePath);
		}

		return $referenceImage;
	}

	/**
	 * Creates the configured image service, with the style, size and aspect ratio of the request.
	 *
	 * @param   Registry     $pluginParams  The plugin's parameters.
	 * @param   string|null  $style         The image style; empty for the configured one.
	 * @param   string|null  $size          The image size; empty for the configured one.
	 * @param   string|null  $aspectRatio   The aspect ratio; empty for the configured one.
	 *
	 * @return  ImageServiceInterface
	 * @since   3.0.0
	 */
	private function createImageService(
		Registry $pluginParams, ?string $style, ?string $size, ?string $aspectRatio
	): ImageServiceInterface
	{
		$serviceName   = $pluginParams->get('image_service', 'Gemini');
		$factory       = new ImageServiceFactory();
		$serviceConfig = AIImageConfig::fromPlugin($pluginParams)
			->withStyle($style ?: null)
			->withSize($size ?: null)
			->withAspectRatio($aspectRatio ?: null);

		return $factory->get($serviceName, $serviceConfig);
	}

	/**
	 * Returns the configured image file format: png, jpg or webp.
	 *
	 * @param   Registry  $pluginParams  The plugin's parameters.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function getImageFormat(Registry $pluginParams): string
	{
		$format = strtolower($pluginParams->get('image_format') ?: 'png');

		return in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
	}

	/**
	 * Asks the image service for an image: image-to-image when there is a reference image, else text-to-image.
	 *
	 * @param   ImageServiceInterface  $service         The image service.
	 * @param   mixed                  $prompt          The prompt.
	 * @param   mixed                  $referenceImage  The raw reference image data; empty for none.
	 *
	 * @return  string  The generated image data.
	 * @throws  RuntimeException  When there is a reference image, but the service cannot edit images.
	 * @since   3.0.0
	 */
	private function generateImageData(ImageServiceInterface $service, mixed $prompt, mixed $referenceImage): string
	{
		if (!empty($referenceImage))
		{
			if (!$service->hasCapability(ImageServiceInterface::CAP_IMG2IMG))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_FE_ERR_NO_IMG2IMG_CAPABILITY'));
			}

			return $service->imageToImage($prompt, [$referenceImage]);
		}

		return $service->textToImage($prompt);
	}

	/**
	 * Returns the URL and the Media field URI of an image saved in the Media Manager.
	 *
	 * @param   string  $mediaUri  The image's Media URI, e.g. `local-images:/foo/bar.png`.
	 *
	 * @return  array{url: string|null, mediaFieldUri: string}
	 * @throws  \Exception
	 * @since   3.0.0
	 */
	private function getMediaLinks(string $mediaUri): array
	{
		$mph      = new MediaProviderHelper(Factory::getApplication());
		$pathInfo = $mph->splitMediaPath($mediaUri);
		$adapter  = $mph->getAdapter($pathInfo['adapter']);

		return [
			'url'           => $adapter->getUrl($pathInfo['path']),
			'mediaFieldUri' => $mph->mediaUriToMediaFieldURI($mediaUri),
		];
	}
}
