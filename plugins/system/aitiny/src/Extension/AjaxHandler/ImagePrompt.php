<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `imagePrompt` AJAX command which generates a prompt for AI image generation.
 *
 * @since  2.0.0
 */
class ImagePrompt extends AbstractHandler implements AjaxHandlerInterface
{
	/**
	 * @inheritDoc
	 */
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: imagePrompt');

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
		$input       = $this->getApplication()->getInput()->post;
		$title       = $input->getRaw('title', '');
		$articleText = $input->getRaw('article', '');

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName  = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseConfig = UseCaseConfiguration::fromPlugin('custom', $pluginParams);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			if (!$useCaseConfig->show)
			{
				Logger::alert(sprintf('The ‘%s’ feature has been disabled.', 'custom'));
			}
			else
			{
				Logger::alert(
					sprintf(
						'User ‘%s’ does not have access to feature ‘%s’.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)',
						'custom'
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		$tempConfigSource               = $useCaseConfig->toArray();
		$tempConfigSource['tonePrompt'] = '';
		$useCaseConfig                  = new UseCaseConfiguration($tempConfigSource);

		Logger::info('Sending chat completion request to the AI service and returning the final results');

		$promptGeneratingPrompt = DefaultConfig::imagePrompt();

		if (empty(trim($promptGeneratingPrompt ?? '')))
		{
			return 'The file plugins/system/aitiny/src/defaults.json is corrupt. I cannot help you.';
		}

		$prompt      = [
			str_replace(
				[
					'{{ title }}',
					'{{ text }}',
				],
				[
					$title,
					$articleText,
				],
				$promptGeneratingPrompt
			),
		];

		try
		{
			return $service->getChatCompletion($useCaseConfig, $prompt);
		}
		catch (\Throwable $e)
		{
			Logger::critical(sprintf('Chat completion failed (%s #%d)', get_class($e), $e->getCode()));
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
	}
}