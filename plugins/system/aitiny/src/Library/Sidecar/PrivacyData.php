<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Joomla\Registry\Registry;

/**
 * A user's stored AI overlay data, for privacy requests and user deletion.
 *
 * Export and removal act on any stored data the user has, whatever their current access: a user who lost access can
 * still have stored data, and they are entitled to it.
 *
 * @since 3.0.0
 */
final class PrivacyData
{
	/**
	 * The export domain of the conversations: one item per message.
	 *
	 * @since 3.0.0
	 */
	public const DOMAIN_CONVERSATIONS = 'aitiny_conversations';

	/**
	 * The export domain of the memory file: one item per stored version.
	 *
	 * @since 3.0.0
	 */
	public const DOMAIN_MEMORY = 'aitiny_memory';

	/**
	 * Constructor.
	 *
	 * @param   ConversationRepository  $conversations       The conversations store.
	 * @param   MemoryRepository        $memory              The memory file store.
	 * @param   DreamStateRepository    $dreamState          The Dream state store.
	 * @param   string|null             $temporaryDirectory  The base directory of the Image tab's temporary images
	 *                                                       (the site's `tmp_path`, see TempImageStore); NULL to
	 *                                                       leave them alone.
	 *
	 * @since   3.0.0
	 */
	public function __construct(
		private ConversationRepository $conversations,
		private MemoryRepository $memory,
		private DreamStateRepository $dreamState,
		private ?string $temporaryDirectory = null
	)
	{
	}

	/**
	 * Returns all the stored AI overlay data of a user.
	 *
	 * Each domain is a list of items; each item is ['id' => int, 'fields' => [name => string value]]. Datetimes are
	 * UTC, in SQL format.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  array<string, array<array{id: int, fields: array<string, string>}>>
	 * @since   3.0.0
	 */
	public function export(int $userId): array
	{
		return [
			self::DOMAIN_CONVERSATIONS => $this->conversationItems($userId),
			self::DOMAIN_MEMORY        => $this->memoryItems($userId),
		];
	}

	/**
	 * Deletes all the stored AI overlay data of a user: conversations, messages, memory file and its history, Dream
	 * state, and the temporary images of the Image tab.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  int  How many conversations were deleted.
	 * @since   3.0.0
	 */
	public function remove(int $userId): int
	{
		if ($userId <= 0)
		{
			return 0;
		}

		$deleted = $this->conversations->deleteAllForUser($userId)['deleted'];

		$this->memory->deleteForUser($userId);
		$this->dreamState->deleteForUser($userId);

		if ($this->temporaryDirectory !== null)
		{
			TempImageStore::deleteUserFolder($this->temporaryDirectory, $userId);
		}

		return $deleted;
	}

	/**
	 * Deletes the data of the features the user opted out of in their AI Preferences.
	 *
	 * "Save conversations" resolving to No deletes the user's conversations. "Memory" resolving to No deletes their
	 * memory file, its history and their Dream state. "Use Global" follows the plugin option.
	 *
	 * @param   int       $userId        The user.
	 * @param   Registry  $userParams    The user's parameters, as just saved.
	 * @param   Registry  $pluginParams  The plugin options.
	 *
	 * @return  array{conversations: bool, memory: bool}  Which data was deleted.
	 * @since   3.0.0
	 */
	public function removeOptedOut(int $userId, Registry $userParams, Registry $pluginParams): array
	{
		$result = ['conversations' => false, 'memory' => false];

		if ($userId <= 0)
		{
			return $result;
		}

		// Only the user's own preferences matter here, so a context without groups or view levels is enough.
		$access = new SidecarAccess(
			$pluginParams,
			new UserContext($userId, '', [], false, $userParams, fn(int $level): bool => false)
		);

		if (!$access->preference('aitiny_save', (int) $pluginParams->get('conversations_save', 1) === 1))
		{
			$this->conversations->deleteAllForUser($userId);
			$result['conversations'] = true;
		}

		if (!$access->preference('aitiny_memory', (int) $pluginParams->get('memory_enabled', 1) === 1))
		{
			$this->memory->deleteForUser($userId);
			$this->dreamState->deleteForUser($userId);
			$result['memory'] = true;
		}

		return $result;
	}

	/**
	 * Returns the export items of the user's conversations: one per message.
	 *
	 * A conversation without messages becomes one item with empty message fields, so that it is not left out.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  array<array{id: int, fields: array<string, string>}>
	 * @since   3.0.0
	 */
	private function conversationItems(int $userId): array
	{
		$items = [];

		foreach ($this->conversations->exportForUser($userId) as $conversation)
		{
			$common = [
				'conversation_id'       => (string) $conversation->id,
				'conversation_title'    => (string) $conversation->title,
				'conversation_options'  => $this->json($conversation->options ?? []),
				'conversation_created'  => (string) $conversation->created,
				'conversation_modified' => (string) $conversation->modified,
			];

			$messages = $conversation->messages ?? [];

			if ($messages === [])
			{
				$items[] = [
					'id'     => 0,
					'fields' => $common + [
						'message_id'  => '',
						'role'        => '',
						'content'     => '',
						'attachments' => '',
						'created'     => '',
					],
				];

				continue;
			}

			foreach ($messages as $message)
			{
				$items[] = [
					'id'     => (int) $message->id,
					'fields' => $common + [
						'message_id'  => (string) $message->id,
						'role'        => (string) $message->role,
						'content'     => (string) $message->content,
						'attachments' => $this->json($message->attachments ?? []),
						'created'     => (string) $message->created,
					],
				];
			}
		}

		return $items;
	}

	/**
	 * Returns the export items of the user's memory file: one per stored version, oldest first.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  array<array{id: int, fields: array<string, string>}>
	 * @since   3.0.0
	 */
	private function memoryItems(int $userId): array
	{
		$items = [];

		foreach (array_reverse($this->memory->history($userId, MemoryRepository::HISTORY)) as $version)
		{
			$items[] = [
				'id'     => (int) $version->id,
				'fields' => [
					'version_id' => (string) $version->id,
					'source'     => (string) $version->source,
					'created'    => (string) $version->created,
					'content'    => (string) $version->content,
				],
			];
		}

		return $items;
	}

	/**
	 * Encodes a list or map as JSON for an export field; empty string for an empty one.
	 *
	 * @param   mixed  $value  The value.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function json(mixed $value): string
	{
		if (empty($value))
		{
			return '';
		}

		return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
	}
}
