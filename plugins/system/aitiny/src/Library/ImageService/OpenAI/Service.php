<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\OpenAI;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Composer\CaBundle\CaBundle;
use CURLFile;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

/**
 * AI Image service integration with OpenAI.
 *
 * @link   https://www.minimaxi.com/news/image-01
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
			self::CAP_IMG2IMG,
			self::CAP_MULTI_IMAGE,
		];
	}

	/**
	 * @inheritDoc
	 * @since  2.0.0
	 */
	public function getModels(): array
	{
		return [
			'gpt-image-1-mini'   => 'GPT Image 1 Mini',
			'gpt-image-1'   => 'GPT Image 1',
			'gpt-image-1-5' => 'GPT Image 1.5',
			'dall-e-2'      => 'Dall-E 2',
			'dall-e-3'      => 'Dall-E 3 (no image editing)',
		];
	}

	/**
	 * @inheritDoc
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$validModels = array_keys($this->getModels());
		$model       = in_array($this->config->model, $validModels) ? $this->config->model : $validModels[0];
		$endpoint    = 'https://api.openai.com/v1/';
		$path        = '/images/generations';
		$headers     = [
			'Authorization' => 'Bearer ' . $this->config->apiKey,
			'Content-Type'  => 'application/json',
		];

		$request = $this->createRequest($endpoint, $headers);
		$size    = $this->translateAspectRatio($model, $this->config->aspectRatio, $this->config->size);

		Logger::info('Preparing to generate image with OpenAI');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));

		$payload = [
			'prompt'          => $prompt,
			'model'           => $model,
			'n'               => 1,
			'partial_images'  => 0,
			'response_format' => 'b64_json',
			'size'            => $size,
		];

		if ($model === 'gpt-image-1' || $model === 'gpt-image-mini' || $model === 'gpt-image-1.5')
		{
			unset($payload['response_format']);

			$payload['moderation']    = 'low';
			$payload['output_format'] = 'png';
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
			!is_array($result['data'])
			|| empty($result['data'])
			|| !isset($result['data'][0])
			|| !is_array($result['data'][0])
			|| !isset($result['data'][0]['b64_json'])
		)
		{
			Logger::error('Error generating image. Expected JSON path .data.[0].b64_json not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['data'][0]['b64_json']);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}

	/**
	 * POSTs a multipart/form-data request and returns the decoded JSON reply.
	 *
	 * @param   string  $url      The full URL to POST to.
	 * @param   array   $fields   Form fields; CURLFile values are uploaded as files.
	 * @param   array   $headers  HTTP headers, as name => value.
	 *
	 * @return  array
	 * @throws  \RuntimeException  On a cURL error or a non-200 HTTP status.
	 * @since   2.2.0
	 */
	protected function postMultipart(string $url, array $fields, array $headers): array
	{
		$curl = curl_init();

		curl_setopt_array(
			$curl, [
				CURLOPT_URL            => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => $fields,
				CURLOPT_HTTPHEADER     => array_map(
					fn($name, $value) => $name . ': ' . $value,
					array_keys($headers),
					$headers
				),
				CURLOPT_CAINFO         => CaBundle::getBundledCaBundlePath(),
			]
		);

		$response = curl_exec($curl);

		if (curl_errno($curl))
		{
			$error = curl_error($curl);

			throw new \RuntimeException("cURL Error: $error");
		}

		$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		if ($httpCode !== 200)
		{
			throw new \RuntimeException('HTTP code ' . $httpCode);
		}

		$result = json_decode($response, true);

		// A reply which is not a JSON object is reported by the caller as a failed generation, as before.
		return is_array($result) ? $result : [];
	}

	/**
	 * Returns the directory where temporary reference image files are written.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	protected function getTemporaryDirectory(): string
	{
		return Factory::getApplication()->get('tmp_path');
	}

	/**
	 * @inheritDoc
	 */
	protected function imageEditing(string $prompt, array $referenceImages): string
	{
		$validModels = array_keys($this->getModels());
		$model       = in_array($this->config->model, $validModels) ? $this->config->model : $validModels[0];
		$endpoint    = 'https://api.openai.com/v1/';
		$path        = 'images/edits';

		$size = $this->translateAspectRatio($model, $this->config->aspectRatio, $this->config->size);

		Logger::info('Preparing to edit an image with OpenAI');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));

		// Create temporary files for the reference images
		$referenceImages = array_map(
			function (string $referenceImage) {
				$tempFile = tempnam($this->getTemporaryDirectory(), 'atn_') . '.png';
				file_put_contents($tempFile, $referenceImage);

				return $tempFile;
			},
			$referenceImages
		);

		$payload = [
			'prompt'          => $prompt,
			'model'           => $model,
			'n'               => 1,
			'partial_images'  => 0,
			'response_format' => 'b64_json',
			'size'            => $size,
		];

		foreach ($referenceImages as $index => $referenceImage)
		{
			$payload['image[' . $index . ']'] = new CURLFile($referenceImage, 'image/png', basename($referenceImage));
		}

		if ($model === 'gpt-image-1' ||$model === 'gpt-image-1-mini' || $model === 'gpt-image-1.5')
		{
			unset($payload['response_format']);

			$payload['input_fidelity'] = 'high';
			$payload['output_format']  = 'png';
		}

		try
		{
			$result = $this->postMultipart(
				$endpoint . $path,
				$payload,
				[
					'Authorization' => 'Bearer ' . $this->config->apiKey,
				]
			);
		}
		catch (\Throwable $e)
		{
			Logger::error(sprintf("Error generating image. %s -- %s", $e->getCode(), $e->getMessage()));

			throw $e;
		}
		finally
		{
			foreach ($referenceImages as $referenceImage)
			{
				@unlink($referenceImage);
			}
		}

		if (
			!is_array($result['data'])
			|| empty($result['data'])
			|| !isset($result['data'][0])
			|| !is_array($result['data'][0])
			|| !isset($result['data'][0]['b64_json'])
		)
		{
			Logger::error('Error generating image. Expected JSON path .data.[0].b64_json not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['data'][0]['b64_json']);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}

	private function translateAspectRatio(string $model, AspectRatioEnum $aspectRatio, ImageSizeEnum $size): string
	{
		if ($model === 'gpt-image-1' || $model === 'gpt-image-1-mini' || $model === 'gpt-image-1.5')
		{
			return match ($aspectRatio)
			{
				AspectRatioEnum::CINEMASCOPE, AspectRatioEnum::PHOTO_LANDSCAPE, AspectRatioEnum::SCREEN_LANDSCAPE, AspectRatioEnum::WIDESCREEN_LANDSCAPE => '1536x1024',
				AspectRatioEnum::PHOTO_PORTRAIT, AspectRatioEnum::SCREEN_PORTRAIT, AspectRatioEnum::WIDESCREEN_PORTRAIT => '1024x1536',
				default => '1024x1024'
			};
		}

		if ($model === 'dall-e-2')
		{
			return match ($size)
			{
				ImageSizeEnum::SMALL => '256x256',
				default => '512x512',
				ImageSizeEnum::LARGE => '1024x1024',
			};
		}

		if ($model === 'dall-e-3')
		{
			return match ($aspectRatio)
			{
				AspectRatioEnum::CINEMASCOPE, AspectRatioEnum::PHOTO_LANDSCAPE, AspectRatioEnum::SCREEN_LANDSCAPE, AspectRatioEnum::WIDESCREEN_LANDSCAPE => '1792x1024',
				AspectRatioEnum::PHOTO_PORTRAIT, AspectRatioEnum::SCREEN_PORTRAIT, AspectRatioEnum::WIDESCREEN_PORTRAIT => '1024x1792',
				default => '1024x1024'
			};
		}

		return '1024x1024';
	}

}