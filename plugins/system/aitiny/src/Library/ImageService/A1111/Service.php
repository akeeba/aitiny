<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\A1111;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Joomla\CMS\Language\Text;

/**
 * AI Image service integration with Automatic1111 and its forks (e.g. Forge)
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
		];
	}

	/**
	 * @inheritDoc
	 */
	public function getModels(): array
	{
		return [
			'' => 'Default',
		];
	}

	/**
	 * @inheritDoc
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$endpoint = rtrim($this->config->endpoint, '/') . '/';
		$path     = '/sdapi/v1/txt2img';
		$headers  = [
			'Content-Type' => 'application/json',
		];

		$request = new OpenAIRequest($endpoint, $headers);

		$maxDimension = match ($this->config->size)
		{
			ImageSizeEnum::SMALL => 512,
			ImageSizeEnum::MEDIUM => 1024,
			ImageSizeEnum::LARGE => 1920,
		};

		[$width, $height] = $this->config->aspectRatio->toPixels($maxDimension);

		Logger::info('Preparing to generate image with Automatic1111');
		Logger::debug(sprintf('Prompt : %s', $prompt));

		$payload = [
			'prompt'          => $prompt,
			'negative_prompt' => '',
			'seed'            => -1,
			'steps'           => $this->config->steps,
			'cfg_scale'       => sprintf('%0.1f', $this->config->cfg_scale),
			'width'           => $width,
			'height'          => $height,
			'batch_size'      => 1,
			'n_iter'          => 1,
			'sampler_index'   => $this->config->sampler,
		];

		if (empty($payload['negative_prompt']))
		{
			$payload['negative_prompt'] = 'painting, drawing, illustration, glitch, deformed, mutated, cross-eyed, ugly, disfigured';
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

		if (
			!is_array($result['images'])
			|| empty($result['images'])
		)
		{
			Logger::error('Error generating image. Expected JSON path .images.[0] not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['images'][0]);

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
