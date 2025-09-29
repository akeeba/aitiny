<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * An immutable AI service configuration object.
 *
 * @since  1.0.0
 */
class AIServiceConfiguration implements AIServiceConfigurationInterface
{
	use ImmutableConfigTrait;

	/**
	 * Custom endpoint URL.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $endpoint;

	/**
	 * The API key to use.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $apiKey = null;

	/**
	 * The model to use.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	private string $model;

	/**
	 * The system prompt to use.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	private string $systemPrompt;

	/**
	 * The maximum completion tokens.
	 *
	 * @var   int|null
	 * @since 1.0.0
	 */
	private ?int $max_completion_tokens = null;

	/**
	 * The temperature to use (0 to 2)
	 *
	 * @var   float
	 * @since 1.0.0
	 */
	private float $temperature = 0.7;

	/**
	 * The top_p to use (0 to 1)
	 *
	 * @var   float
	 * @since 1.0.0
	 */
	private float $top_p = 0.95;

	/**
	 * Should I try to start the model?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $try_start = false;

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(array $options = [])
	{
		$this->populateFromArray($options);
	}

	/**
	 * Get the AI service configuration instance from the plugin configuration.
	 *
	 * @param   Registry|null  $registry  The plugin parameters store. NULL to fetch it automatically.
	 *
	 * @return  self
	 * @throws  \Exception
	 * @since   1.0.0
	 */
	public static function fromPlugin(?Registry $registry = null): self
	{
		$registry ??= Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
		$isCustom = strtolower($registry->get('service', '') ?: '') === 'custom';

		return new self(
			[
				'endpoint'              => $isCustom ? $registry->get('endpoint', '') : null,
				'apiKey'                => $registry->get('apikey', ''),
				'systemPrompt'          => $registry->get('system_prompt', ''),
				'model'                 => $registry->get('model', ''),
				'max_completion_tokens' => $registry->get('max_completion_tokens', ''),
				'temperature'           => $registry->get('temperature', null),
				'top_p'                 => $registry->get('top_p', null),
				'try_start'             => $registry->get('try_start', false),
			]
		);
	}


	protected function setEndpoint(?string $value): void
	{
		$this->endpoint = trim($value ?? '') ?: null;
	}

	protected function setApiKey(?string $value): void
	{
		$this->apiKey = trim($value ?? '') ?: null;
	}

	protected function setSystemPrompt(?string $value): void
	{
		$this->systemPrompt = trim($value ?? '') ?: null;
		$this->systemPrompt ??= DefaultConfig::systemPrompt();
	}

	protected function setMaxCompletionTokens(?int $value): void
	{
		$value = ($value ?? 0) ?: null;

		if ($value === null || $value < 0)
		{
			$this->max_completion_tokens = $value;

			return;
		}

		$this->max_completion_tokens = min($value, 50000);
	}

	protected function setTryStart(bool $tryStart): void
	{
		$this->try_start = $tryStart;
	}

	protected function setTemperature(?float $value): void
	{
		$this->temperature = max(0.0, min($value ?? 0, 2.0));
	}

	protected function setTopP(?float $value): void
	{
		$this->top_p = max(0.0, min($value ?? 0, 1.0));
	}
}