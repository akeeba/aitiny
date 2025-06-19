<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Anthropic;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\ImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\DefaultConfig;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * AI service implementation for Anthropic.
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
		$this->defaultEndpoint          = 'https://api.anthropic.com/v1';
		$this->uriPathForChatCompletion = '/messages';
		$this->defaultSystemPromptRole  = RoleEnum::USER;
		$this->textMessageClass         = TextMessage::class;
		$this->imageMessageClass        = ImageMessage::class;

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

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function requestHTTPHeaders(): array
	{
		$apiKey = trim($this->config->apiKey) ?: null;

		return array_filter(
			[
				'Content-Type'      => 'application/json',
				'x-api-key'         => $apiKey ?: null,
				'Anthropic-Version' => '2023-06-01',
			]
		);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function extractContentFromResponse(array $response): string
	{
		$content = $response['content'][0]['text'] ?? null;

		if ($content === null)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT'));
		}

		return $content;
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function prepareChatCompletionPayload(
		UseCaseConfigurationInterface $configuration, string|array $userPrompt, ?array $jsonSchema = null,
		bool $streaming = false
	): ?array
	{
		if (!$this->isConfigured())
		{
			return null;
		}

		// Create the messages for the payload
		$messages = [
			TextMessage::fromString($this->config->systemPrompt)->role($this->defaultSystemPromptRole),
		];

		if ($configuration->systemPrompt)
		{
			$messages[] = TextMessage::fromString($configuration->systemPrompt)->role($this->defaultSystemPromptRole);
		}

		// The "JSON schema" is just another instruction in this use case.
		if (!empty($jsonSchema))
		{
			/**
			 * HACK: Replace the JSON schema we got from AjaxHandler\Altgen with its description in English.
			 *
			 * This is necessary because Anthropic does not allow passing a JSON schema. It expects us to describe in
			 * words what the schema looks like. Good grief...
			 */
			if (($jsonSchema['name'] ?? null) === 'altgen')
			{
				$jsonSchema = [DefaultConfig::jsonSchemaAsEnglishText('alt')];
			}

			foreach ($jsonSchema as $instruction)
			{
				$messages[] = TextMessage::fromString($instruction)->role($this->defaultSystemPromptRole);
			}
		}

		$messages = array_merge($messages, $this->mapUserPrompt($userPrompt));

		$max_completion_tokens = $configuration->max_completion_tokens ?? $this->config->max_completion_tokens ?? 8192;

		if ($max_completion_tokens <= 0)
		{
			$max_completion_tokens = 8192;
		}

		// Construct the payload
		$payload = [
			'model'       => $configuration->model ?: $this->config->model,
			'messages'    => $messages,
			'stream'      => $streaming,
			'temperature' => $configuration->temperature ?? $this->config->temperature,
			'top_p'       => $configuration->top_p ?? $this->config->top_p,
			'max_tokens'  => $max_completion_tokens,
		];

		if ($payload['temperature'] < 0)
		{
			unset($payload['temperature']);
		}

		if ($payload['top_p'] < 0)
		{
			unset($payload['top_p']);
		}

		// Filter out unsupported parameters
		if (!$this->supportsParameter('n'))
		{
			unset($payload['n']);
		}

		if (!$this->supportsParameter('stream'))
		{
			unset($payload['stream']);
		}

		if (!$this->supportsParameter('temperature'))
		{
			unset($payload['temperature']);
		}

		if (!$this->supportsParameter('top_p'))
		{
			unset($payload['top_p']);
		}

		if (!$this->supportsParameter('max_completion_tokens'))
		{
			unset($payload['max_completion_tokens']);
		}

		return $payload;
	}
}