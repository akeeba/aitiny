<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Flux;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Joomla\CMS\Language\Text;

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
			'flux-kontext-pro'   => 'Flux Kontext [Pro]',
			'flux-kontext-max'   => 'Flux Kontext [Max]',
			'flux-pro-1.1-ultra' => 'Flux 1.1 [Ultra]',
			'flux-pro-1.1'       => 'Flux 1.1 [Pro]',
			'flux-pro'           => 'Flux [Pro]',
			'flux-dev'           => 'Flux [Dev]',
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

		$request = new OpenAIRequest($endpoint, $headers);

		Logger::info('Preparing to generate image with BlackForestLabs Flux');
		Logger::debug(sprintf('Prompt : %s', $prompt));
		Logger::debug(sprintf('Model  : %s', $model));

		$payload = [
			'prompt'            => $prompt,
			'aspect_ratio'      => $this->config->aspectRatio->value,
			'prompt_upsampling' => true,
			'safety_tolerance'  => 6,
			'output_format'     => 'png',
		];

		if ($referenceImage)
		{
			unset($payload['aspect_ratio']);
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

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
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
					Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED') . ' ' . json_encode($pollingResult)
				);
			}

			if ($pollingStatus !== 'ready')
			{
				Logger::debug('Flux not ready; sleeping for another 0.5 seconds.');

				usleep(500000);

				continue;
			}

			Logger::debug('DEBUG DEBUG DEBUG JSON RESPONSE: ' . json_encode($pollingResult));

			$imageUrl = $pollingResult['result']['sample'];

			Logger::debug('Flux returned a temporary image URL: ' . $imageUrl);

			break;
		}

		$data = @file_get_contents($imageUrl);

		if ($data === false)
		{
			Logger::error('Could not download image data from the temporary image URL.');

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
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
}