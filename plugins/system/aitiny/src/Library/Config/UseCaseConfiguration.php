<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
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
	use ImmutableConfigTrait;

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
	private ?string $shortcut = null;

	/**
	 * The CSS icon class to use. NULL or empty to disable.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $icon = null;

	/**
	 * The model to use. NULL to inherit from the service definition.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $model = null;

	/**
	 * The system prompt to use.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $systemPrompt = null;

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
	 * Should extension-specific information (extras) be included in the prompt?
	 *
	 * @var   bool
	 * @since 2.2.0
	 */
	private bool $includeExtras = false;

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
		$this->populateFromArray($options);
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

		/**
		 * Built-in actions have a default prompt in defaults.json. They exist even if the options were never saved: the
		 * installer does not store the prompt options, which have no default in the manifest.
		 */
		if (
			$useCase !== 'custom' && $useCase !== 'alt' && $useCase !== 'metagen'
			&& DefaultConfig::systemPrompt($useCase) === null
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
				// Never saved: use the default prompt, which the options form fills in. Saved empty: no prompt.
				'systemPrompt'          => $registry->exists($prefix . 'system_prompt')
					? $registry->get($prefix . 'system_prompt', '')
					: DefaultConfig::systemPrompt($useCase),
				'overrideSystem'        => $registry->get($prefix . 'override_system', false),
				'tonePrompt'            => ToneOfVoice::getPrompt($registry->get($prefix . 'tone', $defaultTone)),
				/**
				 * Up to 2.1.0 the friendly, professional, concise, custom, alt and metagen fields were named
				 * "<action>_completion_tokens". The installer script renames saved values on update; the old
				 * name is still read in case that migration did not run.
				 */
				'max_completion_tokens' => $registry->get(
					$prefix . 'max_completion_tokens',
					$registry->get(
						$prefix . 'completion_tokens',
						$registry->get('max_completion_tokens', null)
					)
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
				'includeExtras'         => (bool) $registry->get($prefix . 'include_extras', false),
			]
		);
	}

	protected function setShow(bool $value): void
	{
		$this->show = $value;
	}

	protected function setShortcut(?string $shortcut): void
	{
		$this->shortcut = trim($shortcut ?? '') ?: null;
	}

	protected function setIcon(?string $icon): void
	{
		$this->icon = trim($icon ?? '') ?: null;
	}

	protected function setModel(?string $model): void
	{
		$this->model = trim($model ?? '') ?: null;
	}

	protected function setSystemPrompt(?string $systemPrompt): void
	{
		$this->systemPrompt = trim($systemPrompt ?? '') ?: null;
	}

	protected function setIncludeExtras(mixed $value): void
	{
		$this->includeExtras = (bool) $value;
	}

	protected function setOverrideSystem(bool $value): void
	{
		$this->overrideSystem = $value;
	}

	protected function setTonePrompt(?string $tonePrompt): void
	{
		$this->tonePrompt = trim($tonePrompt ?? '') ?: null;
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

	protected function setAccessLevel(?string $accessLevel): void
	{
		if ($accessLevel === null)
		{
			$this->accessLevel = null;

			return;
		}

		$this->accessLevel = max(0, intval($accessLevel)) ?: null;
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