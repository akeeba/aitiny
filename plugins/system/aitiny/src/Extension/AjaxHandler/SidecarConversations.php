<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarInput;

/**
 * Handles the `sidecarConversations` AJAX task: the Conversations tab of the AI overlay.
 *
 * Ops: `list`, `load`, `delete`, `deleteAll`, `rename`, `setCurrent`. All but `setCurrent` need saved conversations;
 * `setCurrent` with ID 0 (a new conversation) only needs the overlay. Datetimes are ISO-8601 UTC (…Z).
 *
 * @since 3.0.0
 */
class SidecarConversations extends AbstractHandler implements AjaxHandlerInterface
{
	use SidecarHandlerTrait;

	/**
	 * The ops of this task.
	 *
	 * @since 3.0.0
	 */
	private const OPS = ['list', 'load', 'delete', 'deleteAll', 'rename', 'setCurrent'];

	/**
	 * The current user's access decisions.
	 *
	 * @var   SidecarAccess
	 * @since 3.0.0
	 */
	private SidecarAccess $access;

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	public function handle(): mixed
	{
		$this->access = $this->guard(fn(SidecarAccess $access) => $access->canUseOverlay());
		$op           = $this->getOp(self::OPS);

		Logger::info('Handling AJAX method: sidecarConversations, op ' . $op);

		if ($op !== 'setCurrent' && !$this->access->saveConversations())
		{
			$this->forbidden();
		}

		try
		{
			return match ($op)
			{
				'list'       => $this->list(),
				'load'       => $this->load(),
				'delete'     => $this->delete(),
				'deleteAll'  => $this->deleteAll(),
				'rename'     => $this->rename(),
				'setCurrent' => $this->setCurrent(),
			};
		}
		catch (\InvalidArgumentException)
		{
			$this->badRequest();
		}
	}

	/**
	 * Returns a page of the user's conversations.
	 *
	 * @return  array{items: array, total: int, page: int, limit: int}
	 * @since   3.0.0
	 */
	private function list(): array
	{
		$input     = $this->getApplication()->getInput()->post;
		$page      = max(1, $input->getInt('page', 1));
		$limit     = $input->getInt('limit', 0);
		$limit     = $limit > 0 ? $limit : ((int) $this->getApplication()->get('list_limit', 20) ?: 20);
		$limit     = min(ConversationRepository::MAX_LIMIT, max(1, $limit));
		$ordering  = $input->getCmd('ordering', 'modified');
		$direction = strtolower($input->getCmd('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
		$search    = SidecarInput::search($input->getString('search', ''));

		$result = $this->getRepository()->list($this->getUserId(), $page, $limit, $search, $ordering, $direction);

		return [
			'items' => array_map(
				fn(object $item): array => [
					'id'       => (int) $item->id,
					'title'    => (string) $item->title,
					'created'  => SidecarInput::isoDate($item->created),
					'modified' => SidecarInput::isoDate($item->modified),
				],
				$result['items']
			),
			'total' => (int) $result['total'],
			'page'  => $page,
			'limit' => $limit,
		];
	}

	/**
	 * Returns a conversation of the user with its messages.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function load(): array
	{
		$id           = $this->getApplication()->getInput()->post->getInt('id', 0);
		$userId       = $this->getUserId();
		$repository   = $this->getRepository();
		$conversation = $repository->get($id, $userId);

		if (!$conversation)
		{
			$this->notFound();
		}

		return [
			'id'       => (int) $conversation->id,
			'title'    => (string) $conversation->title,
			'options'  => (object) ($conversation->options ?: []),
			'created'  => SidecarInput::isoDate($conversation->created),
			'modified' => SidecarInput::isoDate($conversation->modified),
			'messages' => array_map(
				fn(object $message): array => [
					'id'          => (int) $message->id,
					'role'        => (string) $message->role,
					'content'     => (string) $message->content,
					'attachments' => array_values((array) $message->attachments),
					'created'     => SidecarInput::isoDate($message->created),
				],
				$repository->messages($id, $userId)
			),
		];
	}

	/**
	 * Deletes a conversation of the user. When it was the current one, the current conversation becomes a new one.
	 *
	 * @return  array{hadProcessed: bool}
	 * @since   3.0.0
	 */
	private function delete(): array
	{
		$id     = $this->getApplication()->getInput()->post->getInt('id', 0);
		$result = $this->getRepository()->delete($id, $this->getUserId());

		if (!$result['deleted'])
		{
			$this->notFound();
		}

		if (self::getCurrentConversation($this->getSession()) === $id)
		{
			self::setCurrentConversation($this->getSession(), 0);
		}

		return ['hadProcessed' => (bool) $result['hadProcessed']];
	}

	/**
	 * Deletes all conversations of the user, and makes the current conversation a new one.
	 *
	 * @return  array{deleted: int, hadProcessed: bool}
	 * @since   3.0.0
	 */
	private function deleteAll(): array
	{
		$result = $this->getRepository()->deleteAllForUser($this->getUserId());

		self::setCurrentConversation($this->getSession(), 0);

		return ['deleted' => (int) $result['deleted'], 'hadProcessed' => (bool) $result['hadProcessed']];
	}

	/**
	 * Renames a conversation of the user.
	 *
	 * @return  array{title: string}
	 * @since   3.0.0
	 */
	private function rename(): array
	{
		$input      = $this->getApplication()->getInput()->post;
		$id         = $input->getInt('id', 0);
		$title      = SidecarInput::userTitle($input->getString('title', ''));
		$userId     = $this->getUserId();
		$repository = $this->getRepository();

		if (!$repository->rename($id, $userId, $title))
		{
			$this->notFound();
		}

		return ['title' => (string) ($repository->get($id, $userId)?->title ?? $title)];
	}

	/**
	 * Sets the current conversation; 0 for a new one.
	 *
	 * @return  object  An empty object.
	 * @since   3.0.0
	 */
	private function setCurrent(): object
	{
		$id = max(0, $this->getApplication()->getInput()->post->getInt('id', 0));

		if ($id > 0)
		{
			if (!$this->access->saveConversations())
			{
				$this->forbidden();
			}

			if (!$this->getRepository()->get($id, $this->getUserId()))
			{
				$this->notFound();
			}
		}

		self::setCurrentConversation($this->getSession(), $id);

		return new \stdClass();
	}

	/**
	 * Returns the conversation store.
	 *
	 * @return  ConversationRepository
	 * @since   3.0.0
	 */
	private function getRepository(): ConversationRepository
	{
		return $this->getSidecarPlugin()->getConversationRepository();
	}
}
