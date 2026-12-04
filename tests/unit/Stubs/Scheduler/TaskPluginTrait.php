<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Joomla\Component\Scheduler\Administrator\Traits;

use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;

/**
 * Unit-test stand-in for com_scheduler's TaskPluginTrait. Tests override standardRoutineHandler() to play a routine.
 */
trait TaskPluginTrait
{
	public function standardRoutineHandler(ExecuteTaskEvent $event): void
	{
		throw new \LogicException('Override standardRoutineHandler() in the test');
	}
}
