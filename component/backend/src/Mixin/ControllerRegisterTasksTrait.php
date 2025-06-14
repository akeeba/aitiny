<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

use ReflectionMethod;
use ReflectionObject;

/**
 * A trait to automatically register tasks in the controller.
 *
 * This is a simpler, better, and faster approach than what Joomla does.
 *
 * @since   1.0.0
 */
trait ControllerRegisterTasksTrait
{
	/**
	 * Automatically register controller tasks.
	 *
	 * Only public, user defined methods whose names do not start with 'onBefore', 'onAfter' or '_' are registered as
	 * controller tasks.
	 *
	 * @param   string|null  $defaultTask  The default task. NULL to use 'main' or 'default', whichever exists.
	 *
	 * @since   1.0.0
	 */
	protected function registerControllerTasks(?string $defaultTask = null): void
	{
		$defaultTask = $defaultTask ?? (method_exists($this, 'main') ? 'main' : 'display');

		$this->registerDefaultTask($defaultTask);

		$refObj = new ReflectionObject($this);

		foreach ($refObj->getMethods(ReflectionMethod::IS_PUBLIC) as $refMethod)
		{
			if (
				!$refMethod->isUserDefined() || $refMethod->isStatic() || $refMethod->isAbstract() ||
				$refMethod->isClosure() || $refMethod->isConstructor() || $refMethod->isDestructor()
			)
			{
				continue;
			}

			$method = $refMethod->getName();

			if (
				str_starts_with($method, '_')
				|| str_starts_with($method, 'onBefore')
				|| str_starts_with($method, 'onAfter'))
			{
				continue;
			}

			$this->registerTask($method, $method);
		}
	}
}