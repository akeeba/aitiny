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
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use RuntimeException;

class Models extends AbstractHandler implements AjaxHandlerInterface
{
	/**
	 * @inheritDoc
	 */
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: models');

		// CSRF token check
		if (!$this->getApplication()->checkToken('post'))
		{
			Logger::critical('Anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		// Authorisation check: only users who can edit the plugin's configuration may use this endpoint.
		//
		// This AJAX task accepts caller-supplied endpoint URLs and API keys and reflects the upstream response back
		// to the caller. Without this gate, any logged-in Joomla user (including a frontend Subscriber) could use the
		// server as an authenticated proxy / SSRF vector. By requiring the same permission needed to edit the
		// plugin's own configuration, the endpoint's capabilities collapse to those of a user already authorised to
		// reconfigure the plugin at will, which is a tautology rather than a privilege escalation.
		$user = $this->getApplication()->getIdentity();

		if (!$user instanceof User || !$user->authorise('core.edit', 'com_plugins'))
		{
			Logger::alert(
				sprintf(
					'User ‘%s’ attempted to use the Models endpoint without permission to edit the plugin configuration.',
					$user?->name ?? '(Guest)'
				)
			);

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
		$input    = $this->getApplication()->getInput()->post;
		$service  = $input->getString('service');
		$endpoint = $input->getRaw('endpoint');
		$apikey   = $input->getRaw('apikey');

		$serviceConfig = new AIServiceConfiguration(
			[
				'endpoint' => $endpoint,
				'apiKey'   => $apikey,
			]
		);
		$service       = (new AIServiceFactory())->get($service, $serviceConfig);

		try
		{
			$modelData = $service->getModels(true, true);
		}
		catch (\Exception $e)
		{
			Logger::warning(sprintf('Fetching models failed (%s #%d)', get_class($e), $e->getCode()));

			return [];
		}

		$modelOptions = [];

		foreach ($modelData as $model)
		{
			$name   = $model['name'] ?? $model['id'];
			$id     = $model['id'] ?? $model['name'];
			$engine = $model['engine'] ?? '';
			$status = $model['status'] ?? '';

			if ($engine)
			{
				$name .= ' (' . $engine . ')';
			}

			if (in_array($status, ['downloaded', 'downloadable']))
			{
				$name .= ' [' . $status . ']';
			}

			$modelOptions[$id] = $name;
		}

		return $modelOptions;
	}
}