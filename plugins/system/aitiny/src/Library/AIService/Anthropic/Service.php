<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Anthropic;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\OpenAI\Service as OpenAIService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

/**
 * AI service implementation for Anthropic.
 *
 * @since  1.0.0
 */
class Service extends OpenAIService
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://api.anthropic.com/v1';

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function supportsParameter(string $parameterName): bool
	{
		/** @link https://docs.anthropic.com/en/api/openai-sdk#detailed-openai-compatible-api-support */
		return match (strtolower(trim($parameterName)))
		{
			/**
			 * Explicitly unsupported parameters.
			 *
			 * @link https://docs.cohere.com/docs/compatibility-api#unsupported-parameters
			 */
			'n',
			'logprobs',
			'metadata',
			'response_format',
			'prediction',
			'presence_penalty',
			'frequency_penalty',
			'seed',
			'service_tier',
			'audio',
			'logit_bias',
			'store',
			'user',
			'modalities',
			'top_logprobs',
			'Reasoning_effort' => false,
			/**
			 * Explicitly supported parameters.
			 *
			 * @link https://docs.cohere.com/docs/compatibility-api#chat-completions
			 */
			'model',
			'max_tokens',
			'max_completion_tokens',
			'stream',
			'stream_options',
			'top_p',
			'parallel_tool_calls',
			'stop',
			'temperature'
			=> true,
			// Everything else: let's assume it's not supported...
			default => false,
		};
	}
}