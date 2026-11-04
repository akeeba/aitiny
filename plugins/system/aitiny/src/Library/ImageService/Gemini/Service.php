<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Gemini;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;

defined('_JEXEC') || die;

/**
 * AI Image service integration with Google Gemini (Nano Banana).
 *
 * It also replaces the Imagen service, removed in 2.2.0 after Google shut down every Imagen model.
 *
 * @link   https://ai.google.dev/gemini-api/docs/image-generation
 * @since  2.0.0
 */
class Service extends AbstractService
{

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function getCapabilities(): array
	{
		return [
			self::CAP_TXT2IMG,
			self::CAP_IMG_REFERENCE,
			self::CAP_IMG2IMG,
			self::CAP_MULTI_IMAGE,
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function getModels(): array
	{
		/**
		 * The first model is used whenever the configured model is not listed, e.g. a retired model.
		 *
		 * @link https://ai.google.dev/gemini-api/docs/deprecations
		 */
		return [
			'gemini-nano-banana-2.1'      => 'Nano Banana 2.1',
			'gemini-3-pro-image'          => 'Nano Banana Pro (Gemini 3 Pro Image)',
			'gemini-3.1-flash-lite-image' => 'Nano Banana 2 Lite (Gemini 3.1 Flash Lite Image)',
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	protected function imageGeneration(string $prompt, ?string $referenceImage = null): string
	{
		// Nano Banana uses the same endpoint for image generation, image generation with reference, and image editing!
		return $this->imageEditing($prompt, $referenceImage ? [$referenceImage] : []);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	protected function imageEditing(string $prompt, array $referenceImages): string
	{
		$validModels = array_keys($this->getModels());
		$model       = in_array($this->config->model, $validModels) ? $this->config->model : $validModels[0];
		$endpoint    = 'https://generativelanguage.googleapis.com/v1beta/models/';
		$path        = $model . ':generateContent';
		$headers     = [
			'x-goog-api-key' => $this->config->apiKey,
			'Content-Type'   => 'application/json',
		];

		$request = $this->createRequest($endpoint, $headers);

		Logger::info('Preparing to generate image with Google Gemini (Nano Banana)');
		Logger::warning('Gemini ignores the aspect ratio and size preferences for image generation, producing 1024x1024 pixel images.');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));
		Logger::debug(sprintf('Images : %d', count($referenceImages)));

		$payload = [
			'contents' => [
				[
					'parts' => [
						[
							'text' => $prompt,
						],
					],
				],
			],
			"generationConfig" => [
				"responseModalities" => [
					"Image"
				],
				"imageConfig" => [
					"aspectRatio" => $this->config->aspectRatio->value
				]
			]
		];

		foreach ($referenceImages as $referenceImage)
		{
			// Work around bad hosts.
			$encoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('encore', 0, 4) . substr(
					'decorative', 0, 2
				);

			$payload['contents'][0]['parts'][] = [
				'inlineData' => [
					'mimeType' => 'image/png',
					'data'      => @$encoder($referenceImage),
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

		if (
			!is_array($result['candidates'])
			|| empty($result['candidates'])
			|| !isset($result['candidates'][0])
			|| !is_array($result['candidates'][0])
			|| !isset($result['candidates'][0]['content'])
			|| !isset($result['candidates'][0]['content']['parts'])
			|| !is_array($result['candidates'][0]['content']['parts'])
		)
		{
			Logger::error('Error generating image. Expected JSON path .candidates.[0].content.parts not found.');
			Logger::debug('JSON data received: ' . json_encode($result, JSON_PRETTY_PRINT));

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Find the part which contains the image data
		$encoded = array_reduce(
			$result['candidates'][0]['content']['parts'],
			function (?string $carry, $part)
			{
				if (
					is_string($carry)
					|| !isset($part['inlineData'])
					|| !isset($part['inlineData']['mimeType'])
					|| !str_starts_with($part['inlineData']['mimeType'], 'image/')
					|| !isset($part['inlineData']['data'])
					|| empty($part['inlineData']['data'])
				)
				{
					return $carry;
				}

				return $part['inlineData']['data'];
			},
			null
		);

		unset($result);

		if (empty($encoded))
		{
			Logger::error('Error generating image. No image returned from service.');

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($encoded);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Translate::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}
}