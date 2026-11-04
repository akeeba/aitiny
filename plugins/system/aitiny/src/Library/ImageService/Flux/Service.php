<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Flux;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;

/**
 * AI Image service integration with BlackForestLabs Flux.
 *
 * @link   https://bfl.ai/
 * @link   https://docs.bfl.ai/kontext/kontext_text_to_image
 *
 * @since  2.0.0
 */
class Service extends AbstractService
{
	/**
	 * @inheritDoc
	 * @since  2.0.0
	 */
	public function getCapabilities(): array
	{
		return [
			self::CAP_TXT2IMG,
			self::CAP_IMG_REFERENCE,
			self::CAP_IMG2IMG,
		];
	}

	/**
	 * @inheritDoc
	 * @since  2.0.0
	 */
	public function getModels(): array
	{
		return [
			'flux-2-max'         => 'FLUX.2 [max]',
			'flux-2-pro'         => 'FLUX.2 [pro]',
			'flux-2-flex'        => 'FLUX.2 [flex]',
			'flux-2-klein-4b'    => 'FLUX.2 [klein] (4b)',
			'flux-2-klein-9b'    => 'FLUX.2 [klein] (9b)',
			'flux-kontext-max'   => 'FLUX.1 Kontext [max]',
			'flux-kontext-pro'   => 'FLUX.1 Kontext [pro]',
			'flux-pro-1.1-ultra' => 'FLUX1.1 [pro] Ultra',
			'flux-pro-1.1'       => 'FLUX1.1 [Pro]',
			'flux-pro'           => 'FLUX.1 [Pro]',
			'flux-dev'           => 'FLUX.1 [Dev]',
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$endpoint = $this->config->endpoint;
		$model    = $this->config->model;
		$model    = in_array($model, array_keys($this->getModels())) ? $model : array_keys($this->getModels())[0];
		$path     = '/' . $model;
		$headers  = [
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
			'x-key'        => $this->config->apiKey,
		];

		$request = $this->createRequest($endpoint, $headers);

		Logger::info('Preparing to generate image with BlackForestLabs Flux');
		Logger::debug(sprintf('Prompt : %s', $prompt));
		Logger::debug(sprintf('Model  : %s', $model));

		$payload = [
			'prompt'            => $prompt,
			'prompt_upsampling' => true,
			'safety_tolerance'  => 6,
			'output_format'     => 'png',
		];

		switch ($model)
		{
			/**
			 * These models have a fixed maximum frame size. They take an aspect ratio to modify the image dimensions.
			 *
			 * @link https://docs.bfl.ml/api-reference/tasks/edit-or-create-an-image-with-flux-kontext-pro
			 * @link https://docs.bfl.ml/api-reference/tasks/edit-or-create-an-image-with-flux-kontext-max
			 * @link https://docs.bfl.ml/api-reference/tasks/generate-an-image-with-flux-11-[pro]-with-ultra-mode-and-optional-raw-mode
			 */
			case "flux-kontext-pro":
			case "flux-kontext-max":
			case "flux-pro-1.1-ultra":
				// The aspect ratio must be between 21:9 and 9:21 which is always true in AspectRatioEnum.
				$payload['aspect_ratio'] = $this->config->aspectRatio->value;
				break;

			/**
			 * These models require the use of image dimensions between 256 and 1440, as a multiple of 32.
			 *
			 * @link https://docs.bfl.ml/api-reference/tasks/generate-an-image-with-flux1-[dev]
			 * @link https://docs.bfl.ml/api-reference/tasks/generate-an-image-with-flux-11-[pro]
			 */
			case "flux-pro-1.1":
			case "flux-pro":
			case "flux-dev":
				/**
				 * The longest side size is selected so that even 21:9 fits into the 256 <= side <= 1440 size limit
				 * imposed by the Flux API.
				 *
				 * @llink https://docs.bfl.ml/api-reference/tasks/generate-an-image-with-flux-11-[pro]
				 */
				$longestSide = match ($this->config->size)
				{
					ImageSizeEnum::SMALL => 608,
					ImageSizeEnum::MEDIUM => 1024,
					ImageSizeEnum::LARGE => 1440,
				};

				// We have to quantise the dimensions to a multiple of 32 as per the API docs.
				[$width, $height] = $this->config->aspectRatio->toPixels($longestSide);
				$payload['width']  = $this->quantize($width);
				$payload['height'] = $this->quantize($height);
				break;

			/**
			 * These models require the use of image dimensions between 64 and 2048, as a multiple of 16.
			 *
			 * @link https://docs.bfl.ai/flux_2/flux2_text_to_image#configuration
			 */
			case "flux-2-max":
			case "flux-2-pro":
			case "flux-2-flex":
			case "flux-2-klein-4b":
			case "flux-2-klein-9b":
				/**
				 * The longest side size is selected so that even 21:9 fits into the 64 <= side <= 2048 size limit
				 * imposed by the Flux API.
				 */
				$longestSide = match ($this->config->size)
				{
					ImageSizeEnum::SMALL => 512,
					ImageSizeEnum::MEDIUM => 1024,
					ImageSizeEnum::LARGE => 2048,
				};

				// We have to quantise the dimensions to a multiple of 32 as per the API docs.
				[$width, $height] = $this->config->aspectRatio->toPixels($longestSide);
				$payload['width']  = $this->quantize($width, 16);
				$payload['height'] = $this->quantize($height, 16);
				break;
		}

		// When we have a source image we do not send a size / aspect ratio; Flux will use the source image's.
		if ($referenceImage)
		{
			if (isset($payload['aspect_ratio']))
			{
				unset($payload['aspect_ratio']);
			}
			else
			{
				unset($payload['width']);
				unset($payload['height']);
			}

			$payload['input_image'] = base64_encode($referenceImage);
		}

		try
		{
			$result = $request->request($path, 'POST', json_encode($payload));
		}
		catch (\Throwable $e)
		{
			Logger::error(sprintf("Error generating image. %s -- %s", $e->getCode(), $e->getMessage()));

			throw $e;
		}

		/**
		 * Flux sends us a polling URL. We need to check on it every 0.5 seconds until its status is Ready, Error, or
		 * Failed.
		 */
		if (
			empty($result['id'] ?? '')
			|| empty($result['polling_url'] ?? '')
		)
		{
			Logger::error('Error generating image. Expected JSON path .polling_url not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		$pollingUrl = $result['polling_url'];

		Logger::debug('Received polling URL: ' . $pollingUrl);

		while (true)
		{
			$pollingResult = $request->request($pollingUrl, 'GET');
			$pollingStatus = strtolower($pollingResult['status']);

			if ($pollingStatus === 'error' || $pollingStatus === 'failed')
			{
				Logger::error('Flux image generation failed. Polling result: ' . json_encode($pollingResult));

				throw new \RuntimeException(
					Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED') . ' ' . json_encode($pollingResult)
				);
			}

			if ($pollingStatus !== 'ready')
			{
				Logger::debug('Flux not ready; sleeping for another 0.5 seconds.');

				$this->pause(500000);

				continue;
			}

			$imageUrl = $pollingResult['result']['sample'];

			Logger::debug('Flux returned a temporary image URL: ' . $imageUrl);

			break;
		}

		$data = $this->downloadImage($imageUrl);

		if ($data === false)
		{
			Logger::error('Could not download image data from the temporary image URL.');

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $data;
	}

	/**
	 * @inheritDoc
	 */
	protected function imageEditing(string $prompt, array $referenceImages): string
	{
		return $this->imageGeneration($prompt, $referenceImages[0]);
	}

	/**
	 * Downloads the generated image from the temporary URL Flux returned.
	 *
	 * @param   string  $url  The image URL.
	 *
	 * @return  string|false  The image data; false on failure.
	 * @since   2.2.0
	 */
	protected function downloadImage(string $url): string|false
	{
		return @file_get_contents($url);
	}

	/**
	 * Waits between two polling requests.
	 *
	 * @param   int  $microseconds  How long to wait.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	protected function pause(int $microseconds): void
	{
		usleep($microseconds);
	}

	/**
	 * Quantise an integer, scaling it up if necessary.
	 *
	 * @param   int  $value
	 *
	 * @return  int
	 * @since   2.0.0
	 */
	private function quantize(int $value, int $quantum = 32): int
	{
		if ($value % $quantum === 0)
		{
			return $value;
		}

		return $quantum * ((int) ceil($value / $quantum));
	}
}