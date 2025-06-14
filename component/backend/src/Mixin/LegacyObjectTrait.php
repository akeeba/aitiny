<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

/** @noinspection PhpDeprecationInspection */
use Joomla\CMS\Object\CMSObject;

trait LegacyObjectTrait
{
	private function normalizePossibleCMSObject($item)
	{
		if (!is_object($item))
		{
			return $item;
		}

		/** @noinspection PhpDeprecationInspection */
		if (class_exists(CMSObject::class) && !$item instanceof CMSObject)
		{
			return $item;
		}

		/** @noinspection PhpDeprecationInspection */
		return (object) $item->getProperties();
	}
}