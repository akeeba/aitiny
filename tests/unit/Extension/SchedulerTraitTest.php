<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Extension;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\SchedulerTrait;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use PHPUnit\Framework\TestCase;

/**
 * Joomla's Task::run() only catches \Exception, so a PHP \Error leaving onExecuteTask would keep the task locked and
 * unrecorded (gh-61).
 */
final class SchedulerTraitTest extends TestCase
{
	public function testAPhpErrorInARoutineBecomesAnException(): void
	{
		$error = new \TypeError('Boom');

		try
		{
			$this->plugin($error)->onExecuteTask(new ExecuteTaskEvent('onExecuteTask'));
		}
		catch (\Throwable $e)
		{
			$this->assertInstanceOf(\RuntimeException::class, $e);
			$this->assertSame('Boom', $e->getMessage());
			$this->assertSame($error, $e->getPrevious());

			return;
		}

		$this->fail('Nothing was thrown');
	}

	public function testAnExceptionInARoutineIsLeftAlone(): void
	{
		$exception = new \LogicException('Boom');

		try
		{
			$this->plugin($exception)->onExecuteTask(new ExecuteTaskEvent('onExecuteTask'));
		}
		catch (\Throwable $e)
		{
			$this->assertSame($exception, $e);

			return;
		}

		$this->fail('Nothing was thrown');
	}

	/**
	 * A plugin whose routine handler throws $throwable.
	 */
	private function plugin(\Throwable $throwable): object
	{
		return new class($throwable) {
			use SchedulerTrait;

			public function __construct(private \Throwable $throwable) {}

			public function standardRoutineHandler(ExecuteTaskEvent $event): void
			{
				throw $this->throwable;
			}
		};
	}
}
