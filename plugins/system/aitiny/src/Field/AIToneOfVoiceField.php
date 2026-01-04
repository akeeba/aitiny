<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;

/**
 * A field to select an AI model.
 *
 * @since 1.0.0
 */
class AIToneOfVoiceField extends ListField
{
	private ?string $useCase = null;

	private bool $unchanged = false;

	private bool $inherit = false;

	public function __get($name)
	{
		if ($name === 'useCase')
		{
			return $this->useCase;
		}

		if ($name === 'inherit')
		{
			return $this->inherit;
		}

		if ($name === 'unchanged')
		{
			return $this->unchanged;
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

		if ($name === 'inherit')
		{
			$value = is_string($value) ? trim($value) : 'false';

			$this->inherit = in_array(strtolower($value), ['true', 'yes', 'on', '1']);
		}

		if ($name === 'unchanged')
		{
			$value = is_string($value) ? trim($value) : 'false';

			$this->unchanged = in_array(strtolower($value), ['true', 'yes', 'on', '1']);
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

		$this->useCase   = ((string) $this->element['usecase']) ?: null;
		$this->inherit   = in_array(
			strtolower((string) $this->element['inherit'] ?: 'false'), ['true', 'yes', 'on', '1']
		);
		$this->unchanged = ((string) $this->element['unchanged']) ?: 'false';
		$this->unchanged = in_array(
			strtolower((string) $this->element['unchanged'] ?: 'false'), ['true', 'yes', 'on', '1']
		);

		if (empty($this->default))
		{
			$this->default = DefaultConfig::tone($this->useCase) ?: '';
		}

		$this->value = $this->value ?: $this->default;

		return true;
	}


	/** @inheritDoc */
	protected function getOptions()
	{
		$options      = parent::getOptions() ?: [];
		$extraOptions = ToneOfVoice::getVoicesOptions();

		if ($this->inherit)
		{
			$options = array_merge(
				[
					'' => Text::_('PLG_SYSTEM_AITINY_CONFIG_TONE_OPT_INHERIT'),
				],
				$options
			);
		}

		if (!$this->unchanged)
		{
			unset($extraOptions['unchanged']);
		}

		$options = array_merge($options, $extraOptions);

		asort($options);

		return $options;
	}
}