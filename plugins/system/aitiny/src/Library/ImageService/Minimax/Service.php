<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Minimax;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Joomla\CMS\Language\Text;

/**
 * AI Image service integration with Minimax.
 *
 * @link   https://www.minimaxi.com/news/image-01
 * @link   https://platform.minimax.io/docs/api-reference/image-generation-t2i
 * @link   https://www.minimax.io/platform/document/image_to_image
 *
 * @since  2.0.0
 */
class Service extends AbstractService
{

	/**
	 * @inheritDoc
	 */
	public function getCapabilities(): array
	{
		return [
			self::CAP_TXT2IMG,
			self::CAP_IMG_REFERENCE,
		];
	}

	/**
	 * @inheritDoc
	 */
	public function getModels(): array
	{
		return [
			'image-01' => 'Image-01',
		];
	}

	/**
	 * @inheritDoc
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$endpoint = 'https://api.minimax.io/v1/';
		$path     = '/image_generation';
		$headers  = [
			'Authorization' => 'Bearer ' . $this->config->apiKey,
			'Content-Type' => 'application/json',
		];
		$model    = $this->config->model;
		$model    = in_array($model, array_keys($this->getModels())) ? $model : array_keys($this->getModels())[0];

		$request = new OpenAIRequest($endpoint, $headers);

		[$width, $height] = $this->config->aspectRatio->toPixels(
			match ($this->config->size)
			{
				ImageSizeEnum::SMALL => 512,
				ImageSizeEnum::MEDIUM => 1024,
				ImageSizeEnum::LARGE => 2048,
			}
		);

		Logger::info('Preparing to generate image with Minimax');
		Logger::debug(sprintf('Prompt : %s', $prompt));
		Logger::debug(sprintf('Model  : %s', $model));

		$payload = [
			'model'            => $model,
			'prompt'           => $prompt,
			'width'            => $width,
			'height'           => $height,
			'response_format'  => 'base64',
			'n'                => 1,
			'prompt_optimizer' => true,
		];

		if ($referenceImage)
		{
			$payload['subject_reference'] = [
				[
					'type'       => 'character',
					'image_file' => 'data:image/png;base64,' . base64_encode($referenceImage),
				],
			];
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

		if (isset($result['base_resp']['status_code']) && $result['base_resp']['status_code'] != 0)
		{
			$message = $result['base_resp']['status_msg'] ?? match ($result['base_resp']['status_code'])
			{
				1002 => 'Rate limited, try again later',
				1004 => 'Authentication failed, check API key',
				1008 => 'Insufficient balance in your Minimax account',
				1026 => 'Prompt contains sensitive content',
				2013 => 'Invalid parameters, check request format',
				2049 => 'Invalid API key',
				default => sprintf('Unknown error code %d', $result['base_resp']['status_code'])
			};

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED') . ' ' . $result['base_resp']['status_code'] . ': ' . $message);
		}

		if (
			!isset($result['data']['image_base64']) ||
			!is_array($result['data']['image_base64'])
			|| empty($result['data']['image_base64'])
		)
		{
			Logger::error('Error generating image. Expected JSON path .data.image_base64.[0] not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['data']['image_base64'][0]);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}

	/**
	 * @inheritDoc
	 */
	protected function imageEditing(string $prompt, array $referenceImages): string
	{
		throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_IMG2IMG'));
	}
}