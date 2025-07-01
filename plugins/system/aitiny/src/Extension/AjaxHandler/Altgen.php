<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\DefaultConfig;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `altgen` AJAX command used to generate ALT attributes for IMG tags.
 *
 * @since  1.0.0
 */
class Altgen extends AbstractHandler implements AjaxHandlerInterface
{
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: altgen');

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
		$input  = $this->getApplication()->input->post;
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
		);;

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName  = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseAsArray                 = UseCaseConfiguration::fromPlugin('alt', $pluginParams)->toArray();
		$useCaseAsArray['systemPrompt'] = DefaultConfig::systemPrompt('alt') . ' ' . DefaultConfig::jsonSchemaAsEnglishText('alt');
		$useCaseConfig                  = new UseCaseConfiguration($useCaseAsArray);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			if (!$useCaseConfig->show)
			{
				Logger::alert('The ALT text feature has been disabled.');
			}
			else
			{
				Logger::alert(
					sprintf(
						'User ‘%s’ does not have access to this feature.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)'
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		$jsonSchema = DefaultConfig::jsonSchema('alt');

		Logger::info('Sending chat completion request to the AI service');

		try
		{
			$ret = $service->getChatCompletion(
				$useCaseConfig,
				$prompt,
				[
					'name'   => 'altgen',
					'schema' => $jsonSchema,
				]
			);
		}
		catch (\Throwable $e)
		{
			Logger::critical('Chat completion failed: ' . $e->getMessage());
			Logger::debug($e->getFile() . ':' . $e->getLine(), $e->getTrace());

			throw $e;
		}

		Logger::info('Got reply from the AI service');
		Logger::debug($ret);

		if (str_starts_with($ret, '```json'))
		{
			$ret = '```' . substr($ret, 7);
		}

		if (str_starts_with($ret, '`'))
		{
			$ret = trim($ret, '`');
		}

		try
		{
			Logger::info('Returning results to the frontend');

			return json_decode($ret, false, flags: JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $e)
		{
			Logger::critical('Could not decode JSON: ' . $e->getMessage());

			throw $e;
		}
	}
}