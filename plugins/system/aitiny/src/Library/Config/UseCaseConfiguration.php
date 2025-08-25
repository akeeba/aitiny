<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use RangeException;

/**
 * An immutable AI use case configuration object.
 *
 * @since  1.0.0
 */
class UseCaseConfiguration implements UseCaseConfigurationInterface
{
	/**
	 * Determines whether to show the feature in the UI.
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $show = true;

	/**
	 * The keyboard shortcut to use. NULL or empty to disable.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $shortcut;

	/**
	 * The CSS icon class to use. NULL or empty to disable.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $icon;

	/**
	 * The model to use. NULL to inherit from the service definition.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $model;

	/**
	 * The system prompt to use.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $systemPrompt;

	/**
	 * Should the additional prompt provided override the system prompt?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $overrideSystem = false;

	/**
	 * The tone of voice prompt to use.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $tonePrompt;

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
	 * The Joomla Access Level.
	 *
	 * @var   int|null
	 * @since 1.0.0
	 */
	private ?int $accessLevel = null;

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(array $options = [])
	{
		$this->show                  = boolval($options['show'] ?? true);
		$this->shortcut              = trim($options['shortcut'] ?? '') ?: null;
		$this->icon                  = trim($options['icon'] ?? '') ?: null;
		$this->model                 = trim($options['model'] ?? '') ?: null;
		$this->systemPrompt          = trim($options['systemPrompt'] ?? '') ?: null;
		$this->overrideSystem        = (bool) ($options['overrideSystem'] ?? false);
		$this->tonePrompt            = trim($options['tonePrompt'] ?? '') ?: null;
		$this->max_completion_tokens = ($options['max_completion_tokens'] ?? null) ?: null;
		$this->accessLevel           = $options['accessLevel'] ?? null;

		if ($this->accessLevel !== null)
		{
			$this->accessLevel = max(0, intval($this->accessLevel));
			$this->accessLevel = $this->accessLevel ?: null;
		}

		if (is_int($this->max_completion_tokens))
		{
			$this->max_completion_tokens = min($this->max_completion_tokens, 50000);
		}

		$this->setTemperature(floatval($options['temperature'] ?? $this->temperature));
		$this->setTopP(floatval($options['top_p'] ?? $this->top_p));
	}

	/**
	 * Returns a use case configuration based on the plugin parameters.
	 *
	 * @param   string         $useCase
	 * @param   Registry|null  $registry
	 *
	 * @return  self
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public static function fromPlugin(string $useCase, ?Registry $registry): self
	{
		$registry ??= Factory::getApplication()->bootPlugin('aitiny', 'system')->params;

		if (
			$useCase !== 'custom' && $useCase !== 'alt'
			&& !$registry->exists($useCase . '_system_prompt')
			&& !$registry->exists('customactions.' . $useCase . '.system_prompt')
		)
		{
			throw new InvalidArgumentException(
				sprintf('The AI use case "%s" is not defined in this plugin.', $useCase)
			);
		}

		$defaultTone = $registry->get('tone', DefaultConfig::tone());
		$prefix      = $registry->exists('customactions.' . $useCase . '.system_prompt')
			? ('customactions.' . $useCase . '.')
			: ($useCase . '_');

		return new self(
			[
				'show'                  => $registry->get($prefix . 'show', true),
				'shortcut'              => $registry->get($prefix . 'shortcut', null),
				'icon'                  => $registry->get($prefix . 'icon', null),
				'model'                 => $registry->get($prefix . 'model', $registry->get('model', '')),
				'systemPrompt'          => $registry->get($prefix . 'system_prompt', ''),
				'overrideSystem'        => $registry->get($prefix . 'override_system', false),
				'tonePrompt'            => ToneOfVoice::getPrompt($registry->get($prefix . 'tone', $defaultTone)),
				'max_completion_tokens' => $registry->get(
					$prefix . 'max_completion_tokens',
					$registry->get('max_completion_tokens', null)
				),
				'temperature'           => $registry->get(
					$prefix . 'temperature',
					$registry->get('temperature', null)
				),
				'top_p'                 => $registry->get(
					$prefix . 'top_p',
					$registry->get('top_p', null)
				),
				'accessLevel'           => $registry->get($prefix . 'accesslevel', null),
			]
		);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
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
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function toArray(): array
	{
		$ret = [];

		foreach ($this as $key => $value)
		{
			$ret[$key] = $value;
		}

		return $ret;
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
		$this->top_p = $top_p;
	}
}