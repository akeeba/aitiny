<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Field;

use Akeeba\Component\AITiny\Administrator\Library\ServiceType;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Form\Field\TextField;

defined('_JEXEC') || die;

class ServiceTypeField extends ListField
{
	protected $type = 'ServiceType';

	protected function getOptions()
	{
		$options = parent::getOptions() ?: [];

		foreach (ServiceType::cases() as $serviceType)
		{
			$options[] = (object) [
				'value' => $serviceType->value,
				'text' => $serviceType->getHumanReadableName(),
			];
		}

		return $options;
	}
}