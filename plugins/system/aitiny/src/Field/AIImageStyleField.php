<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;

/**
 * A field to select an AI model.
 *
 * @since 2.0.0
 */
class AIImageStyleField extends ListField
{
	private bool $inherit = false;

	public function __get($name)
	{
		if ($name === 'inherit')
		{
			return $this->inherit;
		}

		return parent::__get($name);
	}

	public function __set($name, $value)
	{
		if ($name === 'inherit')
		{
			$value = is_string($value) ? trim($value) : 'false';

			$this->inherit = in_array(strtolower($value), ['true', 'yes', 'on', '1']);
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

		$this->inherit   = in_array(
			strtolower((string) $this->element['inherit'] ?: 'false'), ['true', 'yes', 'on', '1']
		);

		if (empty($this->default))
		{
			$this->default = $this->inherit ? '-1' : '';
		}

		$this->value = $this->value ?: $this->default;

		return true;
	}


	/** @inheritDoc */
	protected function getOptions()
	{
		$options      = parent::getOptions() ?: [];
		$extraOptions = ImageStyle::getStyleLabels();

		if ($this->inherit)
		{
			$options = array_merge(
				[
					'-1' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE_OPT_INHERIT'),
				],
				$options
			);
		}

		$options = array_merge($options, $extraOptions);

		asort($options);

		return $options;
	}
}