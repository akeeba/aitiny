<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\AIReply;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `metagen` AJAX command used to generate meta descriptions and keywords for articles.
 *
 * @since  2.1.0
 */
class Metagen extends AbstractHandler implements AjaxHandlerInterface
{
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: metagen');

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
		$input  = $this->getApplication()->getInput()->post;
		$prompt = $input->getRaw('prompt', '');

		// Make sure the prompt is an array of strings
		if (is_string($prompt))
		{
			$prompt = [trim($prompt)];
		}
		elseif (!is_array($prompt))
		{
			Logger::error('The prompt is neither a string, nor an array');
			Logger::debug('Problematic prompt: ' . print_r($prompt, true));

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_PROMPT'), 500);
		}

		// Trim any excessive whitespace.
		$prompt = array_map(
			fn($p) => preg_replace('/\s+/', ' ', trim($p)),
			$prompt
		);

		// Obey maximum context length
		$charLimit = $this->getPluginParams()->get('metagen_truncate_text', 10000);

		if ($charLimit > 0)
		{
			$prompt = AIReply::limitStrings($prompt, $charLimit);
		}

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName  = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseAsArray                 = UseCaseConfiguration::fromPlugin('metagen', $pluginParams)->toArray();
		$useCaseAsArray['systemPrompt'] = DefaultConfig::systemPrompt('metagen') . ' ' . DefaultConfig::jsonSchemaAsEnglishText('metagen');
		$useCaseConfig                  = new UseCaseConfiguration($useCaseAsArray);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			if (!$useCaseConfig->show)
			{
				Logger::alert('The meta generator feature has been disabled.');
			}
			else
			{
				Logger::alert(
					sprintf(
						'User “%s” does not have access to this feature.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)'
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		$jsonSchema = DefaultConfig::jsonSchema('metagen');

		Logger::info('Sending chat completion request to the AI service');

		try
		{
			$ret = $service->getChatCompletion(
				$useCaseConfig,
				$prompt,
				[
					'name'   => 'metagen',
					'schema' => $jsonSchema,
				]
			);
		}
		catch (\Throwable $e)
		{
			Logger::critical(sprintf('Chat completion failed (%s #%d)', get_class($e), $e->getCode()));
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}

		Logger::info('Got reply from the AI service');
		Logger::debug($ret);

		try
		{
			Logger::info('Returning results to the frontend');

			return AIReply::decodeJson($ret);
		}
		catch (\JsonException $e)
		{
			Logger::critical(sprintf('Could not decode JSON (%s #%d)', get_class($e), $e->getCode()));

			throw $e;
		}
	}
}
