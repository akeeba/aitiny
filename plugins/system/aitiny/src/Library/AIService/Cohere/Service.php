<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Cohere;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Throwable;

/**
 * AI service implementation for Cohere.
 *
 * @since  1.0.0
 */
class Service extends AbstractOpenAICompatService
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://api.cohere.ai/compatibility/v1';

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function supportsParameter(string $parameterName): bool
	{
		return match (strtolower(trim($parameterName)))
		{
			/**
			 * Explicitly unsupported parameters.
			 *
			 * @link https://docs.cohere.com/docs/compatibility-api#unsupported-parameters
			 */
			'tool_choice',
			'store',
			'reasoning_effort',
			'metadata',
			'logit_bias',
			'logprobs',
			'top_logprobs',
			'max_completion_tokens',
			'n',
			'modalities',
			'prediction',
			'audio',
			'service_tier',
			'stream_options',
			'parallel_tool_calls',
			'user' => false,
			/**
			 * Explicitly supported parameters.
			 *
			 * @link https://docs.cohere.com/docs/compatibility-api#chat-completions
			 */
			'model',
			'messages',
			'stream',
			'response_format',
			'tools',
			'temperature',
			'max_tokens',
			'stop',
			'seed',
			'top_p',
			'frequency_penalty',
			'presence_penalty' => true,
			// Everything else: let's assume it's not supported...
			default => false,
		};
	}

	/** @inheritDoc */
	protected function getModelsRawData(): array|Throwable
	{
		try
		{
			$data = $this->requestProcessor->request('https://api.cohere.ai/v1/models?page_size=1000', 'GET', 5, 600);
			$data = ['data' => $data['models']];
		}
		catch (Throwable $e)
		{
			return $e;
		}

		return $data;
	}

	protected function filterModels(array $model): bool
	{
		if (empty($model['endpoints'] ?? '') || !is_array($model['endpoints']))
		{
			return false;
		}

		return in_array('generate', $model['endpoints']) || in_array('chat', $model['endpoints']);
	}
}