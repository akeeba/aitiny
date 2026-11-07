<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageConversion;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Akeeba\Plugin\System\AITiny\Library\Request\RequestInterface;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;

defined('_JEXEC') || die;

/**
 * Abstract implementation of an AI image service.
 *
 * @since  2.0.0
 */
abstract class AbstractService implements ImageServiceInterface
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
	final public function textToImage(string $prompt, ?string $referenceImage = null): string
	{
		if (!$this->hasCapability(self::CAP_TXT2IMG))
		{
			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_TXT2IMG'));
		}

		// Convert the reference image to PNG, if one is provided and the service supports it.
		$needsImageProcessing = $referenceImage !== null && $this->hasCapability(self::CAP_IMG_REFERENCE);

		if ($needsImageProcessing && !ImageConversion::hasPhpGd() && !ImageConversion::hasPhpImagick())
		{
			throw new \RuntimeException(Translate::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_EXTENSION', PHP_VERSION));
		}

		$referenceImage = $needsImageProcessing
			? ImageConversion::convertToImageFormat($referenceImage, 'png')
			: null;

		// Apply the image style.
		$style       = $this->config->style ?: '';
		$stylePrompt = ($style ? ImageStyle::getPrompt($style) : null) ?? '';
		$prompt      = $stylePrompt ? sprintf("%s\n\n%s", trim($prompt), $stylePrompt) : $prompt;

		// Process the prompt and return the image
		return $this->imageGeneration($prompt, $referenceImage);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	final public function imageToImage(string $prompt, array $referenceImages): string
	{
		if (!$this->hasCapability(self::CAP_IMG2IMG))
		{
			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_IMG2IMG'));
		}

		if (!ImageConversion::hasPhpGd() && !ImageConversion::hasPhpImagick())
		{
			throw new \RuntimeException(Translate::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_EXTENSION', PHP_VERSION));
		}

		$referenceImages = array_values(array_filter($referenceImages));

		if (empty($referenceImages))
		{
			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_IMAGE_TO_EDIT'));
		}

		// Images which cannot be converted are skipped, before keeping only the first one, so a bad image never hides a good one.
		$referenceImages = array_values(
			array_filter(
				array_map(fn($img) => ImageConversion::convertToImageFormat($img, 'png', false), $referenceImages)
			)
		);

		if (empty($referenceImages))
		{
			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_USABLE_IMAGES'));
		}

		if (!$this->hasCapability(self::CAP_MULTI_IMAGE))
		{
			$referenceImages = [$referenceImages[0]];
		}

		// Apply the image style. This allows image-to-image style transformations with an empty prompt.
		$style       = $this->config->style ?: '';
		$stylePrompt = ($style ? ImageStyle::getPrompt($style) : null) ?? '';
		$prompt      = $stylePrompt ? sprintf("%s\n\n%s", trim($prompt), $stylePrompt) : $prompt;

		return $this->imageEditing($prompt, $referenceImages);
	}

	/**
	 * Creates the HTTP request object used to talk to the image service.
	 *
	 * @param   string  $endpoint  The service endpoint URL.
	 * @param   array   $headers   HTTP headers to send with every request.
	 *
	 * @return  RequestInterface
	 * @since   3.0.0
	 */
	protected function createRequest(string $endpoint, array $headers): RequestInterface
	{
		return new OpenAIRequest($endpoint, $headers);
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
}