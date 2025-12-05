<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Perplexity;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

/**
 * AI service implementation for Perplexity.
 *
 * @since  2.0.0
 */
class Service extends AbstractOpenAICompatService
{
	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://api.perplexity.ai';

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 * @link  https://docs.perplexity.ai/guides/chat-completions-guide#api-compatibility
	 */
	public function supportsParameter(string $parameterName): bool
	{
		return in_array(
			strtolower(trim($parameterName)),
			[
				'model',
				'messages',
				'temperature',
				'max_tokens',
				'top_p',
				'frequency_penalty',
				'presence_penalty',
				'stream',
				// Perplexity-specific parameters (unused in TinyAI)
				'search_domain_filter',
				'search_recency_filter',
				'return_images',
				'return_related_questions',
				'search_mode',
			]
		);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 * @link  https://docs.perplexity.ai/getting-started/models
	 */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array
	{
		/**
		 * The list of models for Perplexity is hard-coded, as it does not provide a `models` API endpoint.
		 */
		$modelsWithMeta = [
			[
				'id'   => 'sonar',
				'name' => 'Sonar',
			],
			[
				'id'   => 'sonar-pro',
				'name' => 'Sonar Pro',
			],
			[
				'id'   => 'sonar-reasoning',
				'name' => 'Sonar Reasoning',
			],
			[
				'id'   => 'sonar-reasoning-pro',
				'name' => 'Sonar Reasoning Pro',
			],
			[
				'id'   => 'sonar-deep-research',
				'name' => 'Sonar Deep Research',
			],
		];

		if ($withMeta)
		{
			return $modelsWithMeta;
		}

		return array_map(fn($model) => $model['id'] ?? $model['name'], $modelsWithMeta);

	}
}