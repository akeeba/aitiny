<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

/**
 * A Joomla MVC View trait to call plugin events automatically.
 *
 * @since  1.0.0
 */
trait ViewTaskBasedEventsTrait
{
	use TriggerEventTrait;

	public function display($tpl = null)
	{
		$task = $this->getModel()->getState('task');

		$eventName = 'onBefore' . ucfirst($task);
		$this->triggerEvent($eventName, [&$tpl]);

		parent::display($tpl);

		$eventName = 'onAfter' . ucfirst($task);
		$this->triggerEvent($eventName, [&$tpl]);
	}
}