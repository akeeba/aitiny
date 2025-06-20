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
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `proxy` AJAX command which is used to generate streaming AI responses.
 *
 * @since  1.0.0
 */
class Proxy extends AbstractHandler implements AjaxHandlerInterface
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
		$input   = $this->getApplication()->input->post;
		$useCase = $input->getString('useCase');
		$prompt  = $input->getRaw('prompt');

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseConfig = UseCaseConfiguration::fromPlugin($useCase, $pluginParams);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		// This never returns; it will close the application
		$service->proxyChatCompletion($useCaseConfig, $prompt);
	}
}