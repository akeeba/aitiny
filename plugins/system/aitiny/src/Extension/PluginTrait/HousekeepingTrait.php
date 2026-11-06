<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\Event\Event;
use Joomla\Registry\Registry;
use Throwable;

/**
 * Deletes the stored data of AI overlay features which were switched off.
 *
 * Requires SidecarAccessTrait.
 *
 * @since 2.2.0
 */
trait HousekeepingTrait
{
	/**
	 * Empties the tables of disabled features.
	 *
	 * Save conversations off: all conversations and messages are deleted. Memory off: all memory files, their history
	 * and the Dream state are deleted. Each check is one cheap query, and only runs while its feature is off. Never
	 * throws: a failure (e.g. tables not created yet) is logged and ignored.
	 *
	 * @param   Registry|null  $params  The plugin options to check; NULL for the plugin's current options.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	public function purgeDisabledFeatures(?Registry $params = null): void
	{
		$params ??= $this->params instanceof Registry ? $this->params : new Registry();

		if ((int) $params->get('conversations_save', 1) !== 1)
		{
			try
			{
				$conversations = $this->getConversationRepository();

				if ($conversations->hasAny())
				{
					$conversations->truncate();
					Logger::info('Sidecar housekeeping: saving conversations is off; deleted all conversations');
				}
			}
			catch (Throwable $e)
			{
				Logger::warning('Sidecar housekeeping: cannot delete the conversations: ' . get_class($e));
			}
		}

		if ((int) $params->get('memory_enabled', 1) !== 1)
		{
			try
			{
				$memory     = $this->getMemoryRepository();
				$dreamState = $this->getDreamStateRepository();

				if ($memory->hasAny() || $dreamState->hasAny())
				{
					$memory->truncate();
					$dreamState->truncate();
					Logger::info('Sidecar housekeeping: memory is off; deleted all memory files and Dream state');
				}
			}
			catch (Throwable $e)
			{
				Logger::warning('Sidecar housekeeping: cannot delete the memory files: ' . get_class($e));
			}
		}
	}

	/**
	 * Runs the housekeeping right away when AITiny's options are saved.
	 *
	 * @param   Event  $event  The onExtensionAfterSave event.
	 *
	 * @return  void
	 * @since   2.2.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onExtensionAfterSave(Event $event): void
	{
		try
		{
			if ($event instanceof AfterSaveEvent)
			{
				$context = $event->getContext();
				$table   = $event->getItem();
			}
			else
			{
				$context = $event->getArgument('context') ?? $event->getArgument(0);
				$table   = $event->getArgument('subject') ?? $event->getArgument(1);
			}

			if (
				$context !== 'com_plugins.plugin'
				|| !is_object($table)
				|| ($table->type ?? '') !== 'plugin'
				|| ($table->folder ?? '') !== 'system'
				|| ($table->element ?? '') !== 'aitiny'
			)
			{
				return;
			}

			// The plugin's own options were loaded before the save; use the ones just saved.
			$params = $table->params ?? '';
			$params = $params instanceof Registry ? $params : new Registry(is_string($params) ? $params : '{}');

			$this->purgeDisabledFeatures($params);
		}
		catch (Throwable $e)
		{
			Logger::warning('Sidecar housekeeping after saving the plugin options failed: ' . get_class($e));
		}
	}
}
