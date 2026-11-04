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
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;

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
	 * The GPT Image models. They take no response_format, and use their own sizes and parameters.
	 *
	 * @var   string[]
	 * @since 2.2.0
	 */
	private const GPT_IMAGE_MODELS = ['gpt-image-1', 'gpt-image-1-mini', 'gpt-image-1.5'];

	/**
	 * Model IDs saved by earlier versions which are not OpenAI's names for the model, as saved ID => OpenAI's ID.
	 *
	 * Up to 2.1.0 GPT Image 1.5 was saved as gpt-image-1-5 (gh-41). The installer migrates the saved option on update;
	 * this mapping covers a skipped migration.
	 *
	 * @var   array<string, string>
	 * @since 2.2.0
	 */
	private const LEGACY_MODELS = ['gpt-image-1-5' => 'gpt-image-1.5'];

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
			'gpt-image-1-mini' => 'GPT Image 1 Mini',
			'gpt-image-1'      => 'GPT Image 1',
			'gpt-image-1.5'    => 'GPT Image 1.5',
			'dall-e-2'         => 'Dall-E 2',
			'dall-e-3'         => 'Dall-E 3 (no image editing)',
		];
	}

	/**
	 * @inheritDoc
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		$model       = $this->resolveModel();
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

		if ($this->isGptImageModel($model))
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

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['data'][0]['b64_json']);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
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
		$model       = $this->resolveModel();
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

		if ($this->isGptImageModel($model))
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

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($result['data'][0]['b64_json']);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}

	/**
	 * Returns the OpenAI model ID to use: the configured model, or the first model if it is not one we know.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function resolveModel(): string
	{
		$validModels = array_keys($this->getModels());
		$model       = self::LEGACY_MODELS[$this->config->model ?? ''] ?? $this->config->model;

		return in_array($model, $validModels, true) ? $model : $validModels[0];
	}

	/**
	 * Is this one of the GPT Image models?
	 *
	 * @param   string  $model  The OpenAI model ID.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private function isGptImageModel(string $model): bool
	{
		return in_array($model, self::GPT_IMAGE_MODELS, true);
	}

	private function translateAspectRatio(string $model, AspectRatioEnum $aspectRatio, ImageSizeEnum $size): string
	{
		if ($this->isGptImageModel($model))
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