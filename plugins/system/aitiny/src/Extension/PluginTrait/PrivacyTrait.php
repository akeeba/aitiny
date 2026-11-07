<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\PrivacyData;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Component\Privacy\Administrator\Export\Domain;
use Joomla\Component\Privacy\Administrator\Export\Field;
use Joomla\Component\Privacy\Administrator\Export\Item;
use Joomla\Component\Privacy\Administrator\Removal\Status;
use Joomla\Event\Event;
use Throwable;

/**
 * Integrates the AI overlay's stored data with Joomla's Privacy component (com_privacy).
 *
 * There is no PrivacyPlugin base class here (AITiny is a system plugin, see #49): the results are Export\Domain /
 * Removal\Status objects added with the events' addResult(). Export and removal act on any stored data the user has,
 * whatever their current access; only the capability notices depend on the plugin options.
 *
 * Requires SidecarAccessTrait and HousekeepingTrait (getSidecarTemporaryDirectory()).
 *
 * @since 3.0.0
 */
trait PrivacyTrait
{
	/**
	 * Reports what the AI overlay does with personal data, for the Privacy component's Capabilities page.
	 *
	 * @param   Event  $event  The onPrivacyCollectAdminCapabilities event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onPrivacyCollectAdminCapabilities(Event $event): void
	{
		$params        = $this->params;
		$overlay       = (int) $params->get('sidecar_enabled', 1) === 1;
		$conversations = $overlay && (int) $params->get('conversations_save', 1) === 1;
		$memory        = $overlay && (int) $params->get('memory_enabled', 1) === 1;
		$dream         = $conversations && $memory && (int) $params->get('dream_enabled', 0) === 1;

		if (!$conversations && !$memory)
		{
			return;
		}

		$this->loadLanguage();

		$capabilities = [];

		if ($conversations)
		{
			$capabilities[] = Text::_('PLG_SYSTEM_AITINY_SIDECAR_PRIVACY_CAPABILITY_CONVERSATIONS');
		}

		if ($memory)
		{
			$capabilities[] = Text::_('PLG_SYSTEM_AITINY_SIDECAR_PRIVACY_CAPABILITY_MEMORY');
		}

		if ($dream)
		{
			$capabilities[] = Text::_('PLG_SYSTEM_AITINY_SIDECAR_PRIVACY_CAPABILITY_DREAM');
		}

		$this->addPrivacyEventResult($event, ['AITiny' => $capabilities]);
	}

	/**
	 * Tells the Privacy component that the AI overlay's data can always be removed.
	 *
	 * @param   Event  $event  The onPrivacyCanRemoveData event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onPrivacyCanRemoveData(Event $event): void
	{
		if (!class_exists(Status::class))
		{
			return;
		}

		$status            = new Status();
		$status->canRemove = true;

		$this->addPrivacyEventResult($event, $status);
	}

	/**
	 * Deletes the AI overlay's data of the user of a privacy removal request.
	 *
	 * @param   Event  $event  The onPrivacyRemoveData event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onPrivacyRemoveData(Event $event): void
	{
		$user = $event->getArgument('user');

		// Only requests of registered user accounts have data here.
		if (!$user instanceof User || (int) $user->id <= 0)
		{
			return;
		}

		try
		{
			$this->getSidecarPrivacyData()->remove((int) $user->id);

			Logger::info(sprintf('Privacy removal request: deleted the AI overlay data of user #%d', (int) $user->id));
		}
		catch (Throwable $e)
		{
			Logger::error(
				sprintf('Privacy removal request: cannot delete the AI overlay data of user #%d: %s', (int) $user->id, get_class($e))
			);

			$this->loadLanguage();
			$this->getApplication()->enqueueMessage(Text::_('PLG_SYSTEM_AITINY_SIDECAR_PRIVACY_ERR_REMOVE'), 'warning');
		}
	}

	/**
	 * Exports the AI overlay's data of the user of a privacy export request.
	 *
	 * Domains: `aitiny_conversations` (one item per message, with its conversation's ID and title) and `aitiny_memory`
	 * (one item per stored version of the memory file).
	 *
	 * @param   Event  $event  The onPrivacyExportRequest event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onPrivacyExportRequest(Event $event): void
	{
		$user = $event->getArgument('user');

		if (!$user instanceof User || (int) $user->id <= 0 || !class_exists(Domain::class))
		{
			return;
		}

		$descriptions = [
			PrivacyData::DOMAIN_CONVERSATIONS => 'aitiny_conversations_data',
			PrivacyData::DOMAIN_MEMORY        => 'aitiny_memory_data',
		];
		$domains      = [];

		foreach ($this->getSidecarPrivacyData()->export((int) $user->id) as $name => $items)
		{
			$domain              = new Domain();
			$domain->name        = $name;
			$domain->description = $descriptions[$name] ?? $name;

			foreach ($items as $itemData)
			{
				$item     = new Item();
				$item->id = $itemData['id'] ?: null;

				foreach ($itemData['fields'] as $fieldName => $value)
				{
					$field        = new Field();
					$field->name  = $fieldName;
					$field->value = $value;

					$item->addField($field);
				}

				$domain->addItem($item);
			}

			$domains[] = $domain;
		}

		$this->addPrivacyEventResult($event, $domains);
	}

	/**
	 * Returns the privacy helper of the AI overlay's stored data.
	 *
	 * @return  PrivacyData
	 * @since   3.0.0
	 */
	private function getSidecarPrivacyData(): PrivacyData
	{
		return new PrivacyData(
			$this->getConversationRepository(),
			$this->getMemoryRepository(),
			$this->getDreamStateRepository(),
			$this->getSidecarTemporaryDirectory()
		);
	}

	/**
	 * Adds a result to a privacy event.
	 *
	 * @param   Event  $event   The event.
	 * @param   mixed  $result  The result.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function addPrivacyEventResult(Event $event, mixed $result): void
	{
		if (method_exists($event, 'addResult'))
		{
			$event->addResult($result);
		}
	}
}
