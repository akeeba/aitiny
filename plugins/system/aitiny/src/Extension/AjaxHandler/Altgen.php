<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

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
		// CSRF token check
		if (!$this->getApplication()->checkToken('post'))
		{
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
		$useCaseAsArray['systemPrompt'] = DefaultConfig::systemPrompt('alt');
		$useCaseConfig                  = new UseCaseConfiguration($useCaseAsArray);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		$jsonSchema = DefaultConfig::jsonSchema('alt');

		$ret = $service->getChatCompletion(
			$useCaseConfig,
			$prompt,
			[
				'name'   => 'altgen',
				'schema' => $jsonSchema,
			]
		);

		if (str_starts_with($ret, '```json'))
		{
			$ret = '```' . substr($ret, 7);
		}

		if (str_starts_with($ret, '`'))
		{
			$ret = trim($ret, '`');
		}

		return json_decode($ret, false, flags: JSON_THROW_ON_ERROR);
	}
}