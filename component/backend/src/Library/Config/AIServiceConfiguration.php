<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\Config;

\defined('_JEXEC') || die;

use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use RangeException;

/**
 * An immutable AI service configuration object.
 *
 * @since  1.0.0
 */
class AIServiceConfiguration implements AIServiceConfigurationInterface
{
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
	private ?string $apiKey;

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
	private ?int $max_completion_tokens;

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

	/** @inheritDoc */
	public function __construct(array $options = [])
	{
		$this->endpoint              = trim($options['endpoint'] ?? '') ?: null;
		$this->apiKey                = trim($options['apiKey'] ?? '') ?: null;
		$this->systemPrompt          = trim($options['systemPrompt'] ?? '')
			?: '# Identity

You are an assistant copy editor. You write new content, and reformat or reply to queries about the content you are given.

# Instructions

* If you are given HTML content, preserve its HTML formatting.
* If you are generating new content, return valid HTML5.';
		$this->model                 = trim($options['model'] ?? '');
		$this->max_completion_tokens = ($options['max_completion_tokens'] ?? 0) ?: null;
		$this->try_start             = boolval($options['try_start'] ?? false);

		if (is_int($this->max_completion_tokens))
		{
			$this->max_completion_tokens = min($this->max_completion_tokens, 50000);
		}

		$this->setTemperature(floatval($options['temperature'] ?? $this->temperature));
		$this->setTopP(floatval($options['top_p'] ?? $this->top_p));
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

	/** @inheritDoc */
	public function toArray(): array
	{
		$ret = [];

		foreach ($this as $key => $value)
		{
			$ret[$key] = $value;
		}

		return $ret;
	}

	/** @inheritDoc */
	public function get(string $key, mixed $default = null): mixed
	{
		return $this->{$key} ?? $default;
	}

	/**
	 * Magic method to access object properties.
	 *
	 * @param   string  $name  Name of the property to access.
	 *
	 * @return  mixed  The value of the property.
	 *
	 * @throws  InvalidArgumentException If the requested property does not exist.
	 * @since   1.0.0
	 */
	public function __get(string $name)
	{
		if (property_exists($this, $name))
		{
			return $this->{$name};
		}

		throw new InvalidArgumentException(sprintf('Unknown property "%s"', $name));
	}

	/**
	 * Sets the temperature value.
	 *
	 * @param   float  $param  The temperature value to set, which must be between 0 and 2.
	 *
	 * @return  void
	 *
	 * @throws  RangeException If the temperature value is not within the range of 0 to 2.
	 * @since   1.0.0
	 */
	private function setTemperature(float $param): void
	{
		if ($param < 0 || $param > 2)
		{
			throw new RangeException('Temperature must be between 0 and 2');
		}

		$this->temperature = $param;
	}

	/**
	 * Sets the top_p value.
	 *
	 * @param   float  $top_p  The top_p value to set, which must be between 0 and 1.
	 *
	 * @return  void
	 *
	 * @throws  RangeException If the top_p value is not within the range of 0 to 1.
	 * @since   1.0.0
	 */
	private function setTopP(float $top_p): void
	{
		if ($top_p < 0 || $top_p > 1)
		{
			throw new RangeException('Top_P must be between 0 and 1');
		}

		$this->top_p = $top_p;
	}
}