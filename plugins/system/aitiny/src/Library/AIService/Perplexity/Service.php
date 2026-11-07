<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Perplexity;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Perplexity\ImageMessage;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * AI service implementation for Perplexity, using its Agent API.
 *
 * Perplexity ended Sonar Chat Completions on 2026-09-27. The Agent API takes an effort level (or a provider/model ID)
 * instead of a Sonar model, an `input` list instead of `messages`, and replies with a typed `output` list.
 *
 * @since  2.0.0
 * @link   https://docs.perplexity.ai/docs/agent-api/migrate-from-sonar/how-to
 * @link   https://docs.perplexity.ai/api-reference/agent-post
 */
class Service extends AbstractOpenAICompatService
{
	/**
	 * The Agent API effort levels, which AITiny offers as the Perplexity models.
	 *
	 * @var   string[]
	 * @since 3.0.0
	 * @link  https://docs.perplexity.ai/docs/agent-api/effort
	 */
	private const EFFORTS = ['fast', 'low', 'medium', 'high', 'xhigh'];

	/**
	 * The Sonar models saved by earlier versions, as Sonar model => the effort level Perplexity maps it to.
	 *
	 * The installer migrates the saved options on update; this mapping covers a skipped migration. sonar-reasoning was
	 * removed on 2025-12-15; it gets the effort level of its replacement, sonar-reasoning-pro.
	 *
	 * @var   array<string, string>
	 * @since 3.0.0
	 * @link  https://docs.perplexity.ai/docs/agent-api/migrate-from-sonar/overview
	 */
	private const SONAR_MODELS = [
		'sonar'               => 'fast',
		'sonar-pro'           => 'fast',
		'sonar-reasoning'     => 'low',
		'sonar-reasoning-pro' => 'low',
		'sonar-deep-research' => 'high',
	];

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint          = 'https://api.perplexity.ai/v1';
		$this->uriPathForChatCompletion = '/agent';
		$this->imageMessageClass        = ImageMessage::class;

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function supportsParameter(string $parameterName): bool
	{
		return in_array(
			strtolower(trim($parameterName)),
			[
				'model',
				'effort',
				'input',
				'instructions',
				'temperature',
				'top_p',
				'max_output_tokens',
				'stream',
				'response_format',
			]
		);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array
	{
		// The Agent API has no models listing endpoint.
		if (!$withMeta)
		{
			return self::EFFORTS;
		}

		return array_map(
			fn(string $effort) => [
				'id'   => $effort,
				'name' => Text::_('PLG_SYSTEM_AITINY_PERPLEXITY_EFFORT_' . strtoupper($effort)),
			],
			self::EFFORTS
		);
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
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

		// System prompts go into the top-level instructions.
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

		// An effort level, a Sonar model saved by an earlier version, or an Agent API model in provider/model form.
		$model = $configuration->model ?: $this->config->model;
		$model = self::SONAR_MODELS[$model ?? ''] ?? ($model ?: self::EFFORTS[0]);

		$payload = [
			(in_array($model, self::EFFORTS, true) ? 'effort' : 'model') => $model,
			'input'                                                      => $this->mapUserPrompt($userPrompt),
			'stream'                                                     => $streaming,
		];

		if (!empty($systemParts))
		{
			$payload['instructions'] = implode("\n\n", $systemParts);
		}

		// Temperature and top_p lower than 0.001 are not sent at all.
		$temperature = $configuration->temperature ?? $this->config->temperature;
		$top_p       = $configuration->top_p ?? $this->config->top_p;

		if ($temperature >= 0.001)
		{
			$payload['temperature'] = $temperature;
		}

		if ($top_p >= 0.001)
		{
			$payload['top_p'] = $top_p;
		}

		$maxOutputTokens = $configuration->max_completion_tokens ?? $this->config->max_completion_tokens;

		if ($maxOutputTokens)
		{
			$payload['max_output_tokens'] = $maxOutputTokens;
		}

		if (!empty($jsonSchema))
		{
			$payload['response_format'] = [
				'type'        => 'json_schema',
				'json_schema' => $jsonSchema,
			];
		}

		return $payload;
	}

	/**
	 * Returns the text of the message items in the Agent API's typed output.
	 *
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function extractContentFromResponse(array $response): string
	{
		if (!empty($response['error']['message']) || ($response['status'] ?? null) === 'failed')
		{
			throw new RuntimeException(
				$response['error']['message'] ?? Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT')
			);
		}

		$texts = [];

		foreach ($response['output'] ?? [] as $item)
		{
			if (($item['type'] ?? null) !== 'message' || !is_array($item['content'] ?? null))
			{
				continue;
			}

			foreach ($item['content'] as $part)
			{
				if (($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null))
				{
					$texts[] = $part['text'];
				}
			}
		}

		if (empty($texts))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT'));
		}

		return implode('', $texts);
	}
}
