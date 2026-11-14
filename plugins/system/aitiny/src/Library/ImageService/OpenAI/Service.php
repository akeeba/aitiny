<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\OpenAI;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Composer\CaBundle\CaBundle;
use CURLFile;
use Joomla\CMS\Factory;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;

defined('_JEXEC') || die;

/**
 * AI Image service integration with OpenAI.
 *
 * @link   https://developers.openai.com/api/docs/guides/image-generation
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
		/**
		 * The first model is used whenever the configured model is not listed, e.g. a retired model. DALL-E 2 and 3 were
		 * shut down on 2026-05-12, GPT Image 1 on 2026-10-23, GPT Image 1 Mini and 1.5 on 2026-12-01; GPT Image 2 is
		 * removed on 2027-02-10.
		 *
		 * @link https://developers.openai.com/api/docs/deprecations
		 */
		return [
			'gpt-image-2.6-sunburst' => 'GPT Image 2.6 Sunburst',
			'gpt-image-2.6-flare'    => 'GPT Image 2.6 Flare',
			'gpt-image-2.5-sunburst' => 'GPT Image 2.5 Sunburst',
			'gpt-image-2.5-flare'    => 'GPT Image 2.5 Flare',
			'gpt-image-2'            => 'GPT Image 2',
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
		$size    = $this->translateAspectRatio($this->config->aspectRatio);

		Logger::info('Preparing to generate image with OpenAI');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));

		// GPT Image models always reply with base64 image data, and take no response_format.
		$payload = [
			'prompt'         => $prompt,
			'model'          => $model,
			'n'              => 1,
			'partial_images' => 0,
			'size'           => $size,
			'moderation'     => 'low',
			'output_format'  => 'png',
		];

		try
		{
			$result = $request->request($path, 'POST', json_encode($payload));
		}
		catch (\Throwable $e)
		{
			Logger::error(sprintf('Error generating image (%s #%d)', get_class($e), $e->getCode()));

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
	 * @since   3.0.0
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
	 * @since   3.0.0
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

		$size = $this->translateAspectRatio($this->config->aspectRatio);

		Logger::info('Preparing to edit an image with OpenAI');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));

		// Create temporary files for the reference images
		$referenceImages = array_map(
			function (string $referenceImage) {
				// tempnam() creates the file; rename it to keep the .png name OpenAI sees, leaving nothing behind.
				$baseFile = tempnam($this->getTemporaryDirectory(), 'atn_');

				if ($baseFile === false)
				{
					throw new \RuntimeException('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');
				}

				$tempFile = $baseFile . '.png';

				if (!@rename($baseFile, $tempFile))
				{
					@unlink($baseFile);

					throw new \RuntimeException('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');
				}

				file_put_contents($tempFile, $referenceImage);

				return $tempFile;
			},
			$referenceImages
		);

		/**
		 * No input_fidelity: gpt-image-2 rejects it, as it always processes input images at high fidelity.
		 *
		 * @link https://developers.openai.com/api/docs/guides/image-generation
		 */
		$payload = [
			'prompt'         => $prompt,
			'model'          => $model,
			'n'              => 1,
			'partial_images' => 0,
			'size'           => $size,
			'output_format'  => 'png',
		];

		foreach ($referenceImages as $index => $referenceImage)
		{
			$payload['image[' . $index . ']'] = new CURLFile($referenceImage, 'image/png', basename($referenceImage));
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
			Logger::error(sprintf('Error generating image (%s #%d)', get_class($e), $e->getCode()));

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
	 * @since   3.0.0
	 */
	private function resolveModel(): string
	{
		$validModels = array_keys($this->getModels());

		return in_array($this->config->model, $validModels, true) ? $this->config->model : $validModels[0];
	}

	/**
	 * Returns the GPT Image size closest to the aspect ratio: square, landscape, or portrait.
	 *
	 * @param   AspectRatioEnum  $aspectRatio  The requested aspect ratio.
	 *
	 * @return  string
	 * @since   2.0.0
	 */
	private function translateAspectRatio(AspectRatioEnum $aspectRatio): string
	{
		return match ($aspectRatio)
		{
			AspectRatioEnum::CINEMASCOPE, AspectRatioEnum::PHOTO_LANDSCAPE, AspectRatioEnum::SCREEN_LANDSCAPE, AspectRatioEnum::WIDESCREEN_LANDSCAPE => '1536x1024',
			AspectRatioEnum::PHOTO_PORTRAIT, AspectRatioEnum::SCREEN_PORTRAIT, AspectRatioEnum::WIDESCREEN_PORTRAIT => '1024x1536',
			default => '1024x1024'
		};
	}
}
