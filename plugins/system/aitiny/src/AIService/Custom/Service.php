<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService\Custom;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Exception;use function PHPUnit\Framework\assertJsonFileEqualsJsonFile;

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
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string $userPrompt): string
	{
		$this->conditionalStartModel();

		return parent::getChatCompletion($configuration, $userPrompt);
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

		// TODO
		$url      = $this->getEndpoint() . '/chat/completions';
		try
		{
			$response = $this->request(
				$url,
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