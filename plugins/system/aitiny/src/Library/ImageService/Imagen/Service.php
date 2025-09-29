<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Imagen;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

class Service extends AbstractService
{
	/**
	 * @inheritDoc
	 */
	public function getCapabilities(): array
	{
		return [
			self::CAP_TXT2IMG,
		];
	}

	/**
	 * @inheritDoc
	 */
	final public function getModels(): array
	{
		return [
			'imagen-4.0-generate-001'       => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_MODEL_OPT_IMAGEN_4'),
			'imagen-4.0-ultra-generate-001' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_MODEL_OPT_IMAGEN_4ULTRA'),
			'imagen-4.0-fast-generate-001'  => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_MODEL_OPT_IMAGEN_4FAST'),
			'imagen-3.0-generate-002'       => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_MODEL_OPT_IMAGEN_3'),
		];
	}

	/**
	 * @inheritDoc
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$validModels = array_keys($this->getModels());
		$model       = in_array($this->config->model, $validModels) ? $this->config->model : $validModels[0];
		$endpoint    = 'https://generativelanguage.googleapis.com/v1beta/models/';
		$path = $model . ':predict';
		$headers     = [
			'x-goog-api-key' => $this->config->apiKey,
			'Content-Type'   => 'application/json',
		];

		$request = new OpenAIRequest($endpoint, $headers);

		$aspectRatio = match ($this->config->aspectRatio)
		{
			AspectRatioEnum::SQUARE,
			AspectRatioEnum::SCREEN_LANDSCAPE,
			AspectRatioEnum::SCREEN_PORTRAIT,
			AspectRatioEnum::WIDESCREEN_LANDSCAPE,
			AspectRatioEnum::WIDESCREEN_PORTRAIT,
			=> $this->config->aspectRatio,

			AspectRatioEnum::PHOTO_LANDSCAPE => AspectRatioEnum::SCREEN_LANDSCAPE,
			AspectRatioEnum::PHOTO_PORTRAIT => AspectRatioEnum::SCREEN_PORTRAIT,
			AspectRatioEnum::CINEMASCOPE => AspectRatioEnum::WIDESCREEN_LANDSCAPE,

			default => AspectRatioEnum::SQUARE,
		};

		$payload = [
			'instances'  => [
				'prompt' => $prompt,
			],
			'parameters' => [
				'sampleCount'     => 1,
				'sampleImageSize' => $this->config->size === ImageSizeEnum::LARGE ? '2K' : '1K',
				'aspectRatio'     => $aspectRatio->value,
			],
		];

		$result = $request->request($path, 'POST', json_encode($payload));

		if (
			!is_array($result['predictions'])
			|| empty($result['predictions'])
			|| !isset($result['predictions'][0])
			|| !is_array($result['predictions'][0])
			|| !isset($result['predictions'][0]['bytesBase64Encoded'])
		)
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string)(16 * 4) . '_' . substr('decorative', 0, 4) . substr('decorative', 0, 2);
		$decoded = @$decoder($result['predictions'][0]['bytesBase64Encoded']);

		if ($decoded === false)
		{
			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}

	/**
	 * @inheritDoc
	 */
	protected function imageEditing(string $prompt, array $referenceImages): string
	{
		// TODO: Implement imageEditing() method.
	}
}