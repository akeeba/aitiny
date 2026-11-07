<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Anthropic;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\DocumentMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\ImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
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
			'reasoning_effort' => false,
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
	 * @since 2.2.0
	 */
	public function getSupportedAttachmentMimeTypes(): array
	{
		return [
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
			'application/pdf',
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function createAttachmentMessage(EmbeddedAttachment $attachment): MessageInterface
	{
		return match ($attachment->getMimeType())
		{
			'image/jpeg', 'image/png', 'image/gif', 'image/webp' => new ImageMessage($attachment->getDataUri()),
			'application/pdf'                                    => new DocumentMessage($attachment->getDataUri()),
			default                                              => throw new RuntimeException(
				Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED')
			),
		};
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 * @link  https://docs.anthropic.com/en/docs/build-with-claude/vision
	 * @link  https://docs.anthropic.com/en/docs/build-with-claude/pdf-support
	 */
	public function getSupportedAttachmentUrlMimeTypes(): array
	{
		return $this->getSupportedAttachmentMimeTypes();
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function createRemoteAttachmentMessage(RemoteAttachment $attachment): MessageInterface
	{
		return match ($attachment->getMimeType())
		{
			'image/jpeg', 'image/png', 'image/gif', 'image/webp' => new ImageMessage($attachment->getUrl()),
			'application/pdf'                                    => new DocumentMessage($attachment->getUrl()),
			default                                              => throw new RuntimeException(
				Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED')
			),
		};
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function requestHTTPHeaders(): array
	{
		$apiKey = trim($this->config->apiKey ?? '') ?: null;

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

		// Collect system instructions for the top-level 'system' field (Anthropic native API requirement).
		$systemParts = [];

		if ($this->config->systemPrompt)
		{
			$systemParts[] = $this->config->systemPrompt;
		}

		if ($configuration->systemPrompt)
		{
			if ($configuration->overrideSystem)
			{
				$systemParts = [];
			}

			$systemParts[] = $configuration->systemPrompt;
		}

		if ($configuration->tonePrompt)
		{
			$systemParts[] = $configuration->tonePrompt;
		}

		// The "JSON schema" is just another instruction in this use case.
		if (!empty($jsonSchema))
		{
			/**
			 * HACK: Replace the JSON schema we got from AjaxHandler\Altgen or AjaxHandler\Metagen with its description in
			 * English.
			 *
			 * This is necessary because Anthropic does not allow passing a JSON schema. It expects us to describe in
			 * words what the schema looks like. Good grief...
			 */
			$useCase = match ($jsonSchema['name'] ?? null)
			{
				'altgen' => 'alt',
				'metagen' => 'metagen',
				default => null,
			};
			$english = $useCase === null ? null : DefaultConfig::jsonSchemaAsEnglishText($useCase);

			$jsonSchema = is_string($english) ? [$english] : $jsonSchema;

			foreach ($jsonSchema as $instruction)
			{
				// Only strings can be instructions; never let an array reach implode().
				if (is_string($instruction))
				{
					$systemParts[] = $instruction;
				}
			}
		}

		$max_completion_tokens = $configuration->max_completion_tokens ?? $this->config->max_completion_tokens ?? 8192;

		if ($max_completion_tokens <= 0)
		{
			$max_completion_tokens = 8192;
		}

		// Construct the payload
		$payload = [
			'model'      => $configuration->model ?: $this->config->model,
			'messages'   => $this->mapUserPrompt($userPrompt),
			'stream'     => $streaming,
			'max_tokens' => $max_completion_tokens,
		];

		if (!empty($systemParts))
		{
			$payload['system'] = implode("\n\n", $systemParts);
		}

		// Anthropic does not allow both temperature and top_p in the same request; prefer temperature.
		// Values lower than 0.001 mean "do not send this parameter".
		// Anthropic only accepts temperature and top_p in the range 0 to 1, unlike OpenAI-compatible services (0 to 2).
		$temperature = $configuration->temperature ?? $this->config->temperature;
		$top_p       = $configuration->top_p ?? $this->config->top_p;

		if ($temperature >= 0.001)
		{
			$payload['temperature'] = min(1.0, (float) $temperature);
		}
		elseif ($top_p >= 0.001)
		{
			$payload['top_p'] = min(1.0, (float) $top_p);
		}

		return $payload;
	}
}