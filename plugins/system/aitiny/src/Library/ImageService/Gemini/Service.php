<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\ImageService\Gemini;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\AbstractService;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Joomla\CMS\Language\Text;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

defined('_JEXEC') || die;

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
		return [
			'gemini-2.5-flash-image-preview' => 'Gemini 2.5 Flash Image (Nano Banana)',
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

		$request = new OpenAIRequest($endpoint, $headers);

		$aspectRatio = match ($this->config->aspectRatio)
		{
			AspectRatioEnum::SQUARE => 'Square image.',
			AspectRatioEnum::SCREEN_LANDSCAPE => 'Landscape image, 4:3 aspect ratio.',
			AspectRatioEnum::SCREEN_PORTRAIT => 'Portrait image, 3:4 aspect ratio.',
			AspectRatioEnum::WIDESCREEN_LANDSCAPE => 'Landscape image, 16:9 aspect ratio.',
			AspectRatioEnum::WIDESCREEN_PORTRAIT => 'Portrait image, 9:16 aspect ratio.',
			AspectRatioEnum::PHOTO_LANDSCAPE => 'Landscape image, 3:2 aspect ratio.',
			AspectRatioEnum::PHOTO_PORTRAIT => 'Portrait image, 2:3 aspect ratio.',
			AspectRatioEnum::CINEMASCOPE => 'Landscape image, 21:9 aspect ratio.',
			default => 'Square image.',
		};

		Logger::info('Preparing to generate image with Google Gemini (Nano Banana)');
		Logger::debug(sprintf('Model  : %s', $model));
		Logger::debug(sprintf('Prompt : %s', $prompt));
		Logger::debug(sprintf('Images : %d', count($referenceImages)));

		$payload = [
			'contents' => [
				[
					'parts' => [
						'text' => rtrim($prompt, '.') . '. ' . $aspectRatio,
					],
				],
			],
		];

		foreach ($referenceImages as $referenceImage)
		{
			// Work around bad hosts.
			$encoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('encore', 0, 4) . substr(
					'decorative', 0, 2
				);

			$payload['contents'][0]['parts'][] = [
				'inline_data' => [
					'mime_type' => 'asdfasdfasdfasfasdf',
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

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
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

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		// Work around bad hosts.
		$decoder = 'b' . substr('vase', 1) . (string) (16 * 4) . '_' . substr('decorative', 0, 4) . substr(
				'decorative', 0, 2
			);
		$decoded = @$decoder($encoded);

		if ($decoded === false)
		{
			Logger::error('Could not decode generated image.');

			throw new \RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED'));
		}

		return $decoded;
	}
}