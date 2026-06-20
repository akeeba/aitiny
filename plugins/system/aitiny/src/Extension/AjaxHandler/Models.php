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
			Logger::warning('Fetching models failed: ' . $e->getMessage());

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