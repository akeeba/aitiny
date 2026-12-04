<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Dream\DreamProcessor;
use Akeeba\Plugin\System\AITiny\Library\Dream\DreamResult;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Registry\Registry;
use Throwable;

/**
 * Dream's Scheduled Tasks (com_scheduler task routines), and the Dream processor for the rest of the plugin.
 *
 * Joomla's TaskPluginTrait works unchanged in a system plugin: it finds the routine forms in
 * `JPATH_PLUGINS/system/aitiny/forms/`. The plugin class declares the TASKS_MAP constant the trait reads (PHP 8.1
 * does not allow constants in traits).
 *
 * Routines:
 *
 * - `aitiny.dream` (resumable, any scheduling method, including the Lazy Scheduler): runs Dream steps for
 *   successive users while less than 80 % of the task's time budget has passed, at least one. Returns WILL_RESUME
 *   when work remains (Joomla then runs it again as soon as possible), else OK. Nothing is kept between invocations:
 *   the conversations' watermarks are the state.
 * - `aitiny.dream.cli` (CLI only): runs Dream steps until no work remains.
 *
 * Both do nothing, and return OK, while Dream is disabled.
 *
 * Requires SidecarAccessTrait and LanguageTrait.
 *
 * @since 3.0.0
 */
trait SchedulerTrait
{
	use TaskPluginTrait;

	/**
	 * Advertises Dream's task routines.
	 *
	 * Handled in every context, also during a task run: Joomla looks the routine up there too, and a routine which is
	 * not advertised ends with NO_ROUTINE. They are advertised even while Dream is disabled, so existing tasks do not
	 * fail; they do nothing instead.
	 *
	 * @param   Event  $event  The onTaskOptionsList event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onTaskOptionsList(Event $event): void
	{
		// The routines' titles and descriptions are translated when they are advertised.
		$this->loadLanguage();
		$this->advertiseRoutines($event);
	}

	/**
	 * Runs Dream's task routines.
	 *
	 * Joomla's Task::run() only catches \Exception: a PHP \Error would leave the task locked and the failed run
	 * unrecorded, so it is rethrown as a RuntimeException.
	 *
	 * @param   Event  $event  The onExecuteTask event.
	 *
	 * @return  void
	 * @throws  \RuntimeException  When a routine throws a PHP \Error.
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onExecuteTask(Event $event): void
	{
		if (!$event instanceof ExecuteTaskEvent)
		{
			return;
		}

		try
		{
			$this->standardRoutineHandler($event);
		}
		catch (\Error $e)
		{
			throw new \RuntimeException($e->getMessage(), (int) $e->getCode(), $e);
		}
	}

	/**
	 * Makes a Scheduled Task of the CLI-only Dream routine CLI exclusive, before it is saved.
	 *
	 * See markDreamCliTaskExclusive().
	 *
	 * @param   Event  $event  The onContentBeforeSave event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onContentBeforeSave(Event $event): void
	{
		try
		{
			$table = $this->getDreamCliTaskTable($event);

			// Every column of the table is a property of the Table object; no property, no such column.
			if ($table !== null && property_exists($table, 'cli_exclusive'))
			{
				$table->cli_exclusive = 1;
			}
		}
		catch (Throwable)
		{
			// Never stop a save. onContentAfterSave() and the routine itself try again.
		}
	}

	/**
	 * Makes a Scheduled Task of the CLI-only Dream routine CLI exclusive, after it is saved.
	 *
	 * See markDreamCliTaskExclusive().
	 *
	 * @param   Event  $event  The onContentAfterSave event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onContentAfterSave(Event $event): void
	{
		try
		{
			$table = $this->getDreamCliTaskTable($event);

			if ($table !== null)
			{
				$this->markDreamCliTaskExclusive((int) ($table->id ?? 0));
			}
		}
		catch (Throwable)
		{
			// Never break a save.
		}
	}

	/**
	 * Returns the Dream processor, with the Dream AI service of the plugin options.
	 *
	 * @return  DreamProcessor
	 * @since   3.0.0
	 */
	public function getDreamProcessor(): DreamProcessor
	{
		$params  = $this->params instanceof Registry ? $this->params : new Registry();
		$service = (new AIServiceFactory())->get(
			DreamProcessor::serviceName($params), DreamProcessor::serviceConfiguration($params)
		);

		return new DreamProcessor(
			$this->getConversationRepository(),
			$this->getMemoryRepository(),
			$this->getDreamStateRepository(),
			$service,
			DreamProcessor::useCaseConfiguration($params),
			$params,
			fn(int $userId): bool => $this->canUserDream($userId)
		);
	}

	/**
	 * May Dream process a user's conversations? SidecarAccess::useDream() of that user; blocked users never.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public function canUserDream(int $userId): bool
	{
		if ($userId <= 0)
		{
			return false;
		}

		try
		{
			$user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId);
		}
		catch (Throwable)
		{
			return false;
		}

		if (!$user || (int) $user->id !== $userId || $user->block)
		{
			return false;
		}

		return $this->getSidecarAccess($user)->useDream();
	}

	/**
	 * Adds the fields of Dream's routines to the Scheduled Task edit form.
	 *
	 * Called from onPreprocessForm, before its HtmlDocument check (forms are also prepared outside HTML pages). Never
	 * throws.
	 *
	 * @param   Event  $event  The onContentPrepareForm event.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function addSchedulerTaskForm(Event $event): void
	{
		try
		{
			$form = $event instanceof PrepareFormEvent ? $event->getForm() : $event->getArgument('subject');

			if (!$form instanceof Form || $form->getName() !== 'com_scheduler.task')
			{
				return;
			}

			// The routines' fields are labelled with this plugin's language strings.
			$this->loadLanguage();

			$event instanceof PrepareFormEvent
				? $this->enhanceTaskItemForm($event)
				: $this->enhanceTaskItemForm($form, $event->getArgument('data'));
		}
		catch (Throwable $e)
		{
			Logger::warning('Dream: cannot add the fields to the Scheduled Task form: ' . get_class($e));
		}
	}

	/**
	 * The `aitiny.dream` routine: resumable, within a time budget.
	 *
	 * @param   ExecuteTaskEvent  $event  The onExecuteTask event.
	 *
	 * @return  int  A Status constant.
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	protected function dreamRoutine(ExecuteTaskEvent $event): int
	{
		$this->loadLanguage();

		if (!$this->params->get('dream_enabled', 0))
		{
			$this->logTask(Translate::_('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_DISABLED'));

			return Status::OK;
		}

		if (!DreamProcessor::isConfigured($this->params))
		{
			$this->logTask(Translate::_('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_NOT_CONFIGURED'), 'warning');

			return Status::OK;
		}

		$taskParams = new Registry($event->getArgument('params') ?? []);
		$budget     = min(3600, max(1, (int) $taskParams->get('time_budget', 10)));

		// Start no step after 80 % of the budget: a step may take as long as one AI call.
		$moreWork = $this->runDreamSteps(microtime(true) + 0.8 * $budget);

		return $moreWork ? Status::WILL_RESUME : Status::OK;
	}

	/**
	 * The `aitiny.dream.cli` routine: processes everything, CLI only.
	 *
	 * Outside the CLI (e.g. "Run Test", or a task saved before AITiny made it CLI exclusive) it returns NO_RUN, and
	 * makes the task CLI exclusive so that web-triggered scheduling stops picking it.
	 *
	 * @param   ExecuteTaskEvent  $event  The onExecuteTask event.
	 *
	 * @return  int  A Status constant.
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	protected function dreamCliRoutine(ExecuteTaskEvent $event): int
	{
		$this->loadLanguage();

		if (!$this->getApplication()->isClient('cli'))
		{
			$this->logTask(Translate::_('PLG_SYSTEM_AITINY_TASK_DREAM_CLI_LOG_NOT_CLI'), 'warning');

			try
			{
				$this->markDreamCliTaskExclusive($event->getTaskId());
			}
			catch (Throwable)
			{
				// The save handlers do this too.
			}

			return Status::NO_RUN;
		}

		if (!$this->params->get('dream_enabled', 0))
		{
			$this->logTask(Translate::_('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_DISABLED'));

			return Status::OK;
		}

		if (!DreamProcessor::isConfigured($this->params))
		{
			$this->logTask(Translate::_('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_NOT_CONFIGURED'), 'warning');

			return Status::OK;
		}

		$this->runDreamSteps(null);

		return Status::OK;
	}

	/**
	 * Runs Dream steps for successive users.
	 *
	 * A user for whom a step makes no progress (locked by another process, or failed before picking messages) is
	 * passed over for the rest of this invocation.
	 *
	 * @param   float|null  $deadline  Start no step after this time (microtime); NULL until no work remains. At least
	 *                                 one step runs.
	 *
	 * @return  bool  Does work remain?
	 * @since   3.0.0
	 */
	private function runDreamSteps(?float $deadline): bool
	{
		$processor = $this->getDreamProcessor();
		$skip      = [];
		$steps     = 0;

		while (true)
		{
			if ($deadline !== null && $steps > 0 && microtime(true) >= $deadline)
			{
				$moreWork = $processor->nextUser($skip) !== null;

				$this->logTask(Translate::sprintf('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_PAUSED', $steps));

				return $moreWork;
			}

			$userId = $processor->nextUser($skip);

			if ($userId === null)
			{
				$this->logTask(Translate::sprintf('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_DONE', $steps));

				return false;
			}

			$steps++;

			try
			{
				$result = $processor->step($userId);
			}
			catch (Throwable $e)
			{
				// No message: it could quote the database query, i.e. memory or conversation content.
				$result = new DreamResult(DreamResult::FAILED, 0, get_class($e) . ' #' . $e->getCode());
			}

			Logger::info(sprintf('Dream (Scheduled Task): user #%d: %s', $userId, $result));
			$this->logTask(
				Translate::sprintf('PLG_SYSTEM_AITINY_TASK_DREAM_LOG_STEP', $userId, $result->status, $result->messages),
				$result->status === DreamResult::FAILED ? 'warning' : 'info'
			);

			if (!$result->madeProgress())
			{
				$skip[] = $userId;
			}
		}
	}

	/**
	 * Returns the Scheduled Task being saved, when it is a task of the CLI-only Dream routine.
	 *
	 * @param   Event  $event  An onContentBeforeSave / onContentAfterSave event.
	 *
	 * @return  object|null  The task's Table object; NULL for anything else.
	 * @since   3.0.0
	 */
	private function getDreamCliTaskTable(Event $event): ?object
	{
		$context = method_exists($event, 'getContext') ? $event->getContext() : $event->getArgument('context');

		if ($context !== 'com_scheduler.task')
		{
			return null;
		}

		$table = method_exists($event, 'getItem') ? $event->getItem() : $event->getArgument('subject');

		if (!is_object($table) || ($table->type ?? null) !== self::DREAM_CLI_ROUTINE)
		{
			return null;
		}

		return $table;
	}

	/**
	 * Makes a Scheduled Task of the CLI-only Dream routine CLI exclusive.
	 *
	 * Joomla's web-triggered scheduling (Lazy Scheduler, web cron) skips tasks with `cli_exclusive = 1`, but its task
	 * form has no field for that column, so AITiny sets it. Three places do it, because each can be bypassed:
	 *
	 * 1. onContentBeforeSave sets the column on the Table object that TaskModel (AdminModel::save()) is about to store,
	 *    for new and edited tasks alike (TaskModel keeps the routine of an edited task, so `type` is reliable there);
	 * 2. onContentAfterSave writes it to the database here, in case another plugin or a future Joomla version
	 *    rebuilds the row in between;
	 * 3. the routine writes it here when it runs outside the CLI, for tasks created any other way (e.g. imported).
	 *
	 * Only the row of that task, of that routine, is changed. Task::releaseLock() does not write this column, so a
	 * running task does not overwrite it. "Run Test" ignores the column; that is what the routine's own CLI check is
	 * for.
	 *
	 * @param   int  $taskId  The task's ID.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function markDreamCliTaskExclusive(int $taskId): void
	{
		if ($taskId <= 0)
		{
			return;
		}

		$db    = $this->getDatabase();
		$type  = self::DREAM_CLI_ROUTINE;
		$query = $db->createQuery()
			->update($db->quoteName('#__scheduler_tasks'))
			->set($db->quoteName('cli_exclusive') . ' = 1')
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('type') . ' = :type')
			->where($db->quoteName('cli_exclusive') . ' = 0')
			->bind(':id', $taskId, ParameterType::INTEGER)
			->bind(':type', $type);

		$db->setQuery($query)->execute();
	}
}
