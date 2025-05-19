<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService\Cohere;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\AIService\OpenAI\Service as OpenAIService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

class Service extends OpenAIService
{
	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://api.cohere.ai/compatibility/v1';

		parent::__construct($config);
	}

	/** @inheritDoc */
	protected function getModelsRawData(): array
	{
		$data = $this->request('https://api.cohere.ai/v1/models?page_size=1000', 'GET');

		return ['data' => $data['models']];
	}

	protected function filterModels(array $model): bool
	{
		if (empty($model['endpoints'] ?? '') || !is_array($model['endpoints']))
		{
			return false;
		}

		return in_array('generate', $model['endpoints']);

	}


}