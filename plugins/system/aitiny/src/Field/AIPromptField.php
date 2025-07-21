<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Joomla\CMS\Form\Field\TextareaField;

/**
 * A field to enter an AI system prompt.
 *
 * Unlike a regular textbox, it will revert to a default prompt when emptied completely.
 *
 * @since  1.0.0
 */
class AIPromptField extends TextareaField
{
	private ?string $useCase = null;

	public function __get($name)
	{
		if ($name === 'useCase')
		{
			return $this->useCase;
		}

		return parent::__get($name);
	}

	public function __set($name, $value)
	{
		if ($name === 'useCase')
		{
			$value = is_string($value) ? trim($value) : null;

			$this->useCase = $value;
		}

		parent::__set($name, $value);
	}

	public function setup(\SimpleXMLElement $element, $value, $group = null)
	{
		$result = parent::setup($element, $value, $group);

		if (!$result)
		{
			return $result;
		}

		$this->useCase = ((string) $this->element['usecase']) ?: null;

		if (empty($this->default))
		{
			$this->default = DefaultConfig::systemPrompt($this->useCase) ?: '';
		}

		$this->value = $this->value ?: $this->default;

		return true;
	}
}