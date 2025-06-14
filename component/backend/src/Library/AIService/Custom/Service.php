<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AIService\Custom;

\defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Component\AITiny\Administrator\Library\Config\UseCaseConfigurationInterface;
use Exception;

class Service extends AbstractOpenAICompatService
{
	/** @inheritDoc */
	protected function filterModels(array $model): bool
	{
		if (!isset($model['status']) || ($model['status'] ?? '') === 'downloaded')
		{
			return true;
		}

		return false;
	}

	/** @inheritDoc */
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string|array $prompts, ?array $jsonSchema = null): string
	{
		$this->conditionalStartModel($configuration);

		return parent::getChatCompletion($configuration, $prompts, $jsonSchema);
	}

	/**
	 * Auto-starts the model if necessary.
	 *
	 * @param   UseCaseConfigurationInterface  $configuration
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function conditionalStartModel(UseCaseConfigurationInterface $configuration): void
	{
		if (!$this->config->try_start)
		{
			return;
		}

		try
		{
			$response = $this->request(
				'/models/start',
				'POST',
				json_encode(
					[
						'model' => $configuration->model ?: $this->config->model,
					]
				)
			);
		}
		catch (Exception)
		{
			// Ignore failure at this stage.
		}
	}


}