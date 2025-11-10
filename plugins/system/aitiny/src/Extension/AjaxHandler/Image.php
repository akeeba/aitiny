<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `image` AJAX command which is used to generate non-streaming AI responses.
 *
 * @since  2.0.0
 */
class Image extends AbstractHandler implements AjaxHandlerInterface
{
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: image');

		// CSRF token check
		if (!$this->getApplication()->checkToken('post'))
		{
			Logger::critical('Anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}

		// Get the input
		$input       = $this->getApplication()->input->post;
		$prompt      = $input->getRaw('prompt', '');
		$style       = $input->getCmd('style', null);
		$size        = $input->getCmd('size', null);
		$aspectRatio = $input->getString('aspect_ratio', null);

		// Get plugin parameters
		$pluginParams  = $this->getPluginParams();
		$serviceName   = $pluginParams->get('image_service', 'Imagen');
		$factory       = new ImageServiceFactory();
		$serviceConfig = AIImageConfig::fromPlugin($pluginParams)
			->withStyle($style ?: null)
			->withSize($size ?: null)
			->withAspectRatio($aspectRatio ?: null);

		// Get the service object
		$service = $factory->get($serviceName, $serviceConfig);

		Logger::info('Sending image generation request to the AI service and returning the final results');

		try
		{
			$imageData       = $service->textToImage($prompt);
			$format          = strtolower($pluginParams->get('image_format') ?: 'png');
			$format          = in_array($format, ['png', 'jpg', 'webp']) ? $format : 'png';
			$filename        = hash('sha256', $prompt) . '.' . $format;
			$mediaUri        = ImageOperations::makeMediaURI($filename);
			$actualMediaPath = ImageOperations::saveImage($imageData, $mediaUri);
			$mph             = new MediaProviderHelper(Factory::getApplication());
			$pathInfo        = $mph->splitMediaPath($actualMediaPath);
			$adapter         = $mph->getAdapter($pathInfo['adapter']);
			$url             = $adapter->getUrl($pathInfo['path']);

			return [
				'media' => $actualMediaPath,
				'url'   => $url,
			];
		}
		catch (\Throwable $e)
		{
			Logger::critical('Image generation failed: ' . $e->getMessage());
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
	}
}