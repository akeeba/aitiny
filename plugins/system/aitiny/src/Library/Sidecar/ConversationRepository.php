<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

/**
 * Stores the AI overlay's conversations and their messages.
 *
 * Every method taking a user ID only reads or writes that user's conversations; a conversation of another user is
 * treated as missing. The Dream support methods, which take no user ID, are for the Dream processor only, which picks
 * its conversations through dirtyConversations().
 *
 * Datetimes are stored and returned in UTC, in SQL format (Y-m-d H:i:s).
 *
 * @since 3.0.0
 */
final class ConversationRepository
{
	/**
	 * The roles a message can have.
	 *
	 * @since 3.0.0
	 */
	public const ROLES = ['user', 'assistant'];

	/**
	 * The columns conversations can be ordered by.
	 *
	 * @since 3.0.0
	 */
	public const ORDERINGS = ['modified', 'created', 'title'];

	/**
	 * The maximum number of conversations in one page of list().
	 *
	 * @since 3.0.0
	 */
	public const MAX_LIMIT = 100;

	/**
	 * The conversations table.
	 *
	 * @since 3.0.0
	 */
	private const CONVERSATIONS = '#__aitiny_conversations';

	/**
	 * The messages table.
	 *
	 * @since 3.0.0
	 */
	private const MESSAGES = '#__aitiny_messages';

	/**
	 * The escape character for LIKE patterns. Not the backslash, whose quoting differs between MySQL and others.
	 *
	 * @since 3.0.0
	 */
	private const LIKE_ESCAPE = '!';

	/**
	 * Returns the current time as a UTC \DateTimeImmutable.
	 *
	 * @var   \Closure
	 * @since 3.0.0
	 */
	private \Closure $clock;

	/**
	 * Constructor.
	 *
	 * @param   DatabaseInterface  $db     The database driver.
	 * @param   \Closure|null      $clock  Returns the current time as a \DateTimeImmutable; default: now, in UTC.
	 *
	 * @since   3.0.0
	 */
	public function __construct(private DatabaseInterface $db, ?\Closure $clock = null)
	{
		$this->clock = $clock ?? fn() => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}

	/**
	 * Creates a conversation.
	 *
	 * @param   int     $userId   The owner.
	 * @param   string  $title    The title.
	 * @param   array   $options  The conversation options (model, tone).
	 *
	 * @return  int  The new conversation's ID.
	 * @since   3.0.0
	 */
	public function create(int $userId, string $title, array $options = []): int
	{
		$db      = $this->db;
		$now     = $this->now();
		$options = $this->encode($options, '{}');
		$title   = $this->truncateTitle($title);
		$zero    = 0;

		$query = $db->createQuery()
			->insert($db->quoteName(self::CONVERSATIONS))
			->columns(
				$db->quoteName(['user_id', 'title', 'options', 'created', 'modified', 'dream_watermark'])
			)
			->values(':user_id, :title, :options, :created, :modified, :watermark')
			->bind(':user_id', $userId, ParameterType::INTEGER)
			->bind(':title', $title)
			->bind(':options', $options)
			->bind(':created', $now)
			->bind(':modified', $now)
			->bind(':watermark', $zero, ParameterType::INTEGER);

		$db->setQuery($query)->execute();

		return (int) $db->insertid();
	}

	/**
	 * Returns a conversation of the user.
	 *
	 * The object has the properties id, user_id, title, options (decoded array), created, modified, dream_watermark.
	 *
	 * @param   int  $id      The conversation ID.
	 * @param   int  $userId  The user who must own it.
	 *
	 * @return  object|null  NULL when it does not exist or belongs to someone else.
	 * @since   3.0.0
	 */
	public function get(int $id, int $userId): ?object
	{
		if ($id <= 0 || $userId <= 0)
		{
			return null;
		}

		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::CONVERSATIONS))
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':id', $id, ParameterType::INTEGER)
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadObject();

		return $row ? $this->mapConversation($row) : null;
	}

	/**
	 * Returns one page of the user's conversations.
	 *
	 * The search matches the title or the content of any message, case-insensitively.
	 *
	 * @param   int     $userId     The owner.
	 * @param   int     $page       The page, 1-based.
	 * @param   int     $limit      Conversations per page, 1 to MAX_LIMIT.
	 * @param   string  $search     Text to look for; empty for all.
	 * @param   string  $ordering   One of ORDERINGS; anything else means modified.
	 * @param   string  $direction  asc or desc; anything else means desc.
	 *
	 * @return  array{items: object[], total: int}  Items have id, title, created, modified.
	 * @since   3.0.0
	 */
	public function list(
		int $userId, int $page, int $limit, string $search = '', string $ordering = 'modified',
		string $direction = 'desc'
	): array
	{
		$db        = $this->db;
		$page      = max(1, $page);
		$limit     = min(self::MAX_LIMIT, max(1, $limit));
		$ordering  = in_array($ordering, self::ORDERINGS, true) ? $ordering : 'modified';
		$direction = strtolower($direction) === 'asc' ? 'ASC' : 'DESC';

		$countQuery = $db->createQuery()
			->select('COUNT(*)')
			->from($db->quoteName(self::CONVERSATIONS, 'c'));
		$this->applyListFilters($countQuery, $userId, $search);

		$total = (int) $db->setQuery($countQuery)->loadResult();

		$query = $db->createQuery()
			->select($db->quoteName(['c.id', 'c.title', 'c.created', 'c.modified']))
			->from($db->quoteName(self::CONVERSATIONS, 'c'))
			->order($db->quoteName('c.' . $ordering) . ' ' . $direction)
			->order($db->quoteName('c.id') . ' ' . $direction)
			->setLimit($limit, ($page - 1) * $limit);
		$this->applyListFilters($query, $userId, $search);

		$items = array_map(
			function (object $row): object {
				$row->id = (int) $row->id;

				return $row;
			},
			$db->setQuery($query)->loadObjectList() ?: []
		);

		return ['items' => $items, 'total' => $total];
	}

	/**
	 * Renames a conversation of the user.
	 *
	 * @param   int     $id      The conversation ID.
	 * @param   int     $userId  The owner.
	 * @param   string  $title   The new title.
	 *
	 * @return  bool  False when the conversation does not exist or belongs to someone else.
	 * @since   3.0.0
	 */
	public function rename(int $id, int $userId, string $title): bool
	{
		if (!$this->get($id, $userId))
		{
			return false;
		}

		$db    = $this->db;
		$title = $this->truncateTitle($title);
		$query = $db->createQuery()
			->update($db->quoteName(self::CONVERSATIONS))
			->set($db->quoteName('title') . ' = :title')
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':title', $title)
			->bind(':id', $id, ParameterType::INTEGER)
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();

		return true;
	}

	/**
	 * Replaces the options (model, tone) of a conversation of the user.
	 *
	 * @param   int    $id       The conversation ID.
	 * @param   int    $userId   The owner.
	 * @param   array  $options  The new options.
	 *
	 * @return  bool  False when the conversation does not exist or belongs to someone else.
	 * @since   3.0.0
	 */
	public function setOptions(int $id, int $userId, array $options): bool
	{
		if (!$this->get($id, $userId))
		{
			return false;
		}

		$db      = $this->db;
		$options = $this->encode($options, '{}');
		$query   = $db->createQuery()
			->update($db->quoteName(self::CONVERSATIONS))
			->set($db->quoteName('options') . ' = :options')
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':options', $options)
			->bind(':id', $id, ParameterType::INTEGER)
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();

		return true;
	}

	/**
	 * Adds a message to a conversation of the user, and sets the conversation's modified time to now.
	 *
	 * Only the name and MIME type of each attachment are stored, never its data.
	 *
	 * @param   int     $conversationId  The conversation ID.
	 * @param   int     $userId          The owner.
	 * @param   string  $role            One of ROLES.
	 * @param   string  $content         The message, in Markdown.
	 * @param   array   $attachments     The attachments, each an array or object with name and mime.
	 *
	 * @return  int  The new message's ID.
	 * @throws  \InvalidArgumentException  When the role is invalid.
	 * @throws  \RuntimeException          When the conversation does not exist or belongs to someone else (code 404).
	 * @since   3.0.0
	 */
	public function addMessage(
		int $conversationId, int $userId, string $role, string $content, array $attachments = []
	): int
	{
		if (!in_array($role, self::ROLES, true))
		{
			throw new \InvalidArgumentException('Invalid message role.');
		}

		if (!$this->get($conversationId, $userId))
		{
			throw new \RuntimeException('Conversation not found.', 404);
		}

		$db          = $this->db;
		$now         = $this->now();
		$attachments = $this->encode($this->attachmentMetadata($attachments), '[]');

		$query = $db->createQuery()
			->insert($db->quoteName(self::MESSAGES))
			->columns($db->quoteName(['conversation_id', 'role', 'content', 'attachments', 'created']))
			->values(':conversation_id, :role, :content, :attachments, :created')
			->bind(':conversation_id', $conversationId, ParameterType::INTEGER)
			->bind(':role', $role)
			->bind(':content', $content)
			->bind(':attachments', $attachments)
			->bind(':created', $now);

		$db->setQuery($query)->execute();

		$messageId = (int) $db->insertid();

		$query = $db->createQuery()
			->update($db->quoteName(self::CONVERSATIONS))
			->set($db->quoteName('modified') . ' = :modified')
			->where($db->quoteName('id') . ' = :id')
			->bind(':modified', $now)
			->bind(':id', $conversationId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();

		return $messageId;
	}

	/**
	 * Returns the messages of a conversation of the user, oldest first.
	 *
	 * Each message has id, conversation_id, role, content, attachments (decoded list of {name, mime}), created.
	 *
	 * @param   int  $conversationId  The conversation ID.
	 * @param   int  $userId          The owner.
	 *
	 * @return  object[]  Empty when the conversation does not exist or belongs to someone else.
	 * @since   3.0.0
	 */
	public function messages(int $conversationId, int $userId): array
	{
		if (!$this->get($conversationId, $userId))
		{
			return [];
		}

		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::MESSAGES))
			->where($db->quoteName('conversation_id') . ' = :conversation_id')
			->order($db->quoteName('id') . ' ASC')
			->bind(':conversation_id', $conversationId, ParameterType::INTEGER);

		return array_map([$this, 'mapMessage'], $db->setQuery($query)->loadObjectList() ?: []);
	}

	/**
	 * Returns the newest message of a conversation of the user.
	 *
	 * @param   int  $conversationId  The conversation ID.
	 * @param   int  $userId          The owner.
	 *
	 * @return  object|null  NULL when there are no messages, or the conversation does not exist or isn't the user's.
	 * @since   3.0.0
	 */
	public function lastMessage(int $conversationId, int $userId): ?object
	{
		if (!$this->get($conversationId, $userId))
		{
			return null;
		}

		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::MESSAGES))
			->where($db->quoteName('conversation_id') . ' = :conversation_id')
			->order($db->quoteName('id') . ' DESC')
			->setLimit(1)
			->bind(':conversation_id', $conversationId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadObject();

		return $row ? $this->mapMessage($row) : null;
	}

	/**
	 * Deletes a conversation of the user, with its messages.
	 *
	 * @param   int  $id      The conversation ID.
	 * @param   int  $userId  The owner.
	 *
	 * @return  array{deleted: bool, hadProcessed: bool}  hadProcessed: Dream had read messages of this conversation.
	 * @since   3.0.0
	 */
	public function delete(int $id, int $userId): array
	{
		$conversation = $this->get($id, $userId);

		if (!$conversation)
		{
			return ['deleted' => false, 'hadProcessed' => false];
		}

		$this->deleteByIds([$id]);

		return ['deleted' => true, 'hadProcessed' => $conversation->dream_watermark > 0];
	}

	/**
	 * Deletes all conversations of the user, with their messages.
	 *
	 * @param   int  $userId  The owner.
	 *
	 * @return  array{deleted: int, hadProcessed: bool}  hadProcessed: Dream had read messages of any of them.
	 * @since   3.0.0
	 */
	public function deleteAllForUser(int $userId): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName(['id', 'dream_watermark']))
			->from($db->quoteName(self::CONVERSATIONS))
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$rows         = $db->setQuery($query)->loadObjectList() ?: [];
		$ids          = array_map(fn(object $row) => (int) $row->id, $rows);
		$hadProcessed = array_reduce($rows, fn(bool $carry, object $row) => $carry || $row->dream_watermark > 0, false);

		$this->deleteByIds($ids);

		return ['deleted' => count($ids), 'hadProcessed' => $hadProcessed];
	}

	/**
	 * Deletes the oldest conversations (by last message) beyond the per-user and the site-wide limits.
	 *
	 * First the user's oldest conversations beyond $maxPerUser, then the site's oldest beyond $maxTotal.
	 *
	 * @param   int  $userId      The user who just created a conversation.
	 * @param   int  $maxPerUser  The most conversations a user may have; 0 for no limit.
	 * @param   int  $maxTotal    The most conversations the site may have; 0 for no limit.
	 *
	 * @return  int  How many conversations were deleted.
	 * @since   3.0.0
	 */
	public function enforceRetention(int $userId, int $maxPerUser, int $maxTotal): int
	{
		$deleted = 0;

		if ($maxPerUser > 0)
		{
			$deleted += $this->deleteOldestBeyond($maxPerUser, $userId);
		}

		if ($maxTotal > 0)
		{
			$deleted += $this->deleteOldestBeyond($maxTotal, null);
		}

		return $deleted;
	}

	/**
	 * Deletes all conversations and messages of all users.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public function truncate(): void
	{
		$this->db->truncateTable(self::MESSAGES);
		$this->db->truncateTable(self::CONVERSATIONS);
	}

	/**
	 * Is there any conversation or message stored?
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public function hasAny(): bool
	{
		return $this->tableHasRows(self::CONVERSATIONS) || $this->tableHasRows(self::MESSAGES);
	}

	/**
	 * Records that Dream processed a conversation up to, and including, a message.
	 *
	 * The watermark only moves forward.
	 *
	 * @param   int  $conversationId  The conversation ID.
	 * @param   int  $messageId       The ID of the newest message processed.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public function setWatermark(int $conversationId, int $messageId): void
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->update($db->quoteName(self::CONVERSATIONS))
			->set($db->quoteName('dream_watermark') . ' = :watermark')
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('dream_watermark') . ' < :watermark2')
			->bind(':watermark', $messageId, ParameterType::INTEGER)
			->bind(':id', $conversationId, ParameterType::INTEGER)
			->bind(':watermark2', $messageId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * Returns the user's conversations with messages Dream has not processed, idle since before a point in time.
	 *
	 * Oldest (by last message) first. Each item has id, user_id, title, options, created, modified, dream_watermark.
	 *
	 * @param   int                 $userId      The owner.
	 * @param   \DateTimeInterface  $idleBefore  The conversation's last message must be older than this.
	 * @param   int                 $limit       The most conversations to return.
	 *
	 * @return  object[]
	 * @since   3.0.0
	 */
	public function dirtyConversations(int $userId, \DateTimeInterface $idleBefore, int $limit): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('c.*')
			->from($db->quoteName(self::CONVERSATIONS, 'c'))
			->where($db->quoteName('c.user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER)
			->order($db->quoteName('c.modified') . ' ASC')
			->order($db->quoteName('c.id') . ' ASC')
			->setLimit(max(1, $limit));
		$this->applyDirtyFilters($query, $idleBefore);

		return array_map([$this, 'mapConversation'], $db->setQuery($query)->loadObjectList() ?: []);
	}

	/**
	 * Returns the users who have conversations with messages Dream has not processed, idle since before a time.
	 *
	 * The user with the oldest such conversation comes first.
	 *
	 * @param   \DateTimeInterface  $idleBefore  The conversation's last message must be older than this.
	 * @param   int                 $limit       The most users to return.
	 *
	 * @return  int[]
	 * @since   3.0.0
	 */
	public function usersWithDirtyConversations(\DateTimeInterface $idleBefore, int $limit): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('c.user_id'))
			->select('MIN(' . $db->quoteName('c.modified') . ') AS ' . $db->quoteName('oldest'))
			->from($db->quoteName(self::CONVERSATIONS, 'c'))
			->group($db->quoteName('c.user_id'))
			->order($db->quoteName('oldest') . ' ASC')
			->order($db->quoteName('c.user_id') . ' ASC')
			->setLimit(max(1, $limit));
		$this->applyDirtyFilters($query, $idleBefore);

		return array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
	}

	/**
	 * Returns the messages of a conversation after a message ID, oldest first.
	 *
	 * @param   int  $conversationId  The conversation ID.
	 * @param   int  $afterId         Only messages with a greater ID.
	 * @param   int  $limit           The most messages to return.
	 *
	 * @return  object[]
	 * @since   3.0.0
	 */
	public function messagesAfter(int $conversationId, int $afterId, int $limit): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::MESSAGES))
			->where($db->quoteName('conversation_id') . ' = :conversation_id')
			->where($db->quoteName('id') . ' > :after_id')
			->order($db->quoteName('id') . ' ASC')
			->setLimit(max(1, $limit))
			->bind(':conversation_id', $conversationId, ParameterType::INTEGER)
			->bind(':after_id', $afterId, ParameterType::INTEGER);

		return array_map([$this, 'mapMessage'], $db->setQuery($query)->loadObjectList() ?: []);
	}

	/**
	 * Returns the last messages of a conversation before a message ID, oldest first.
	 *
	 * @param   int  $conversationId  The conversation ID.
	 * @param   int  $beforeId        Only messages with a smaller ID.
	 * @param   int  $limit           The most messages to return; the ones right before $beforeId.
	 *
	 * @return  object[]
	 * @since   3.0.0
	 */
	public function messagesBefore(int $conversationId, int $beforeId, int $limit): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::MESSAGES))
			->where($db->quoteName('conversation_id') . ' = :conversation_id')
			->where($db->quoteName('id') . ' < :before_id')
			->order($db->quoteName('id') . ' DESC')
			->setLimit(max(1, $limit))
			->bind(':conversation_id', $conversationId, ParameterType::INTEGER)
			->bind(':before_id', $beforeId, ParameterType::INTEGER);

		return array_reverse(array_map([$this, 'mapMessage'], $db->setQuery($query)->loadObjectList() ?: []));
	}

	/**
	 * Returns all conversations of the user with their messages, for a privacy export.
	 *
	 * Oldest conversation first. Each conversation is as returned by get(), plus `messages`, as returned by messages().
	 *
	 * @param   int  $userId  The owner.
	 *
	 * @return  object[]
	 * @since   3.0.0
	 */
	public function exportForUser(int $userId): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName(self::CONVERSATIONS))
			->where($db->quoteName('user_id') . ' = :user_id')
			->order($db->quoteName('created') . ' ASC')
			->order($db->quoteName('id') . ' ASC')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$conversations = array_map([$this, 'mapConversation'], $db->setQuery($query)->loadObjectList() ?: []);

		foreach ($conversations as $conversation)
		{
			$conversation->messages = $this->messages($conversation->id, $userId);
		}

		return $conversations;
	}

	/**
	 * Adds the user and search conditions of list() to a query on the conversations table, aliased `c`.
	 *
	 * @param   QueryInterface  $query   The query.
	 * @param   int             $userId  The owner.
	 * @param   string          $search  Text to look for; empty for all.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyListFilters(QueryInterface $query, int $userId, string $search): void
	{
		$db = $this->db;

		$query->where($db->quoteName('c.user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$search = trim($search);

		if ($search === '')
		{
			return;
		}

		$pattern  = '%' . $this->escapeLike(mb_strtolower($search)) . '%';
		$pattern2 = $pattern;
		$escape   = ' ESCAPE ' . $db->quote(self::LIKE_ESCAPE);

		$subQuery = $db->createQuery()
			->select('1')
			->from($db->quoteName(self::MESSAGES, 'm'))
			->where($db->quoteName('m.conversation_id') . ' = ' . $db->quoteName('c.id'))
			->where('LOWER(' . $db->quoteName('m.content') . ') LIKE :search_content' . $escape);

		$query->where(
			'(LOWER(' . $db->quoteName('c.title') . ') LIKE :search_title' . $escape
			. ' OR EXISTS (' . $subQuery . '))'
		)
			->bind(':search_title', $pattern)
			->bind(':search_content', $pattern2);
	}

	/**
	 * Adds the conditions of a conversation Dream should process to a query on the conversations table, aliased `c`.
	 *
	 * @param   QueryInterface      $query       The query.
	 * @param   \DateTimeInterface  $idleBefore  The conversation's last message must be older than this.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyDirtyFilters(QueryInterface $query, \DateTimeInterface $idleBefore): void
	{
		$db         = $this->db;
		$idleBefore = $this->toSql($idleBefore);

		$subQuery = $db->createQuery()
			->select('1')
			->from($db->quoteName(self::MESSAGES, 'm'))
			->where($db->quoteName('m.conversation_id') . ' = ' . $db->quoteName('c.id'))
			->where($db->quoteName('m.id') . ' > ' . $db->quoteName('c.dream_watermark'));

		$query->where($db->quoteName('c.modified') . ' < :idle_before')
			->where('EXISTS (' . $subQuery . ')')
			->bind(':idle_before', $idleBefore);
	}

	/**
	 * Deletes the oldest conversations, by last message, beyond a limit.
	 *
	 * @param   int       $max     How many to keep.
	 * @param   int|null  $userId  Only this user's conversations; NULL for all.
	 *
	 * @return  int  How many were deleted.
	 * @since   3.0.0
	 */
	private function deleteOldestBeyond(int $max, ?int $userId): int
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('COUNT(*)')
			->from($db->quoteName(self::CONVERSATIONS));

		if ($userId !== null)
		{
			$query->where($db->quoteName('user_id') . ' = :user_id')
				->bind(':user_id', $userId, ParameterType::INTEGER);
		}

		$excess = (int) $db->setQuery($query)->loadResult() - $max;

		if ($excess <= 0)
		{
			return 0;
		}

		$query = $db->createQuery()
			->select($db->quoteName('id'))
			->from($db->quoteName(self::CONVERSATIONS))
			->order($db->quoteName('modified') . ' ASC')
			->order($db->quoteName('id') . ' ASC')
			->setLimit($excess);

		if ($userId !== null)
		{
			$query->where($db->quoteName('user_id') . ' = :user_id')
				->bind(':user_id', $userId, ParameterType::INTEGER);
		}

		$ids = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

		$this->deleteByIds($ids);

		return count($ids);
	}

	/**
	 * Deletes conversations and their messages by ID, without any ownership check.
	 *
	 * @param   int[]  $ids  The conversation IDs.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function deleteByIds(array $ids): void
	{
		$db = $this->db;

		foreach (array_chunk($ids, 500) as $chunk)
		{
			$query = $db->createQuery()
				->delete($db->quoteName(self::MESSAGES))
				->whereIn($db->quoteName('conversation_id'), $chunk);
			$db->setQuery($query)->execute();

			$query = $db->createQuery()
				->delete($db->quoteName(self::CONVERSATIONS))
				->whereIn($db->quoteName('id'), $chunk);
			$db->setQuery($query)->execute();
		}
	}

	/**
	 * Does a table have at least one row?
	 *
	 * @param   string  $table  The table.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private function tableHasRows(string $table): bool
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('1')
			->from($db->quoteName($table))
			->setLimit(1);

		return (bool) $db->setQuery($query)->loadResult();
	}

	/**
	 * Normalises a conversation row.
	 *
	 * @param   object  $row  The database row.
	 *
	 * @return  object
	 * @since   3.0.0
	 */
	private function mapConversation(object $row): object
	{
		$row->id              = (int) $row->id;
		$row->user_id         = (int) $row->user_id;
		$row->dream_watermark = (int) $row->dream_watermark;
		$row->options         = $this->decode($row->options ?? '');

		return $row;
	}

	/**
	 * Normalises a message row.
	 *
	 * @param   object  $row  The database row.
	 *
	 * @return  object
	 * @since   3.0.0
	 */
	private function mapMessage(object $row): object
	{
		$row->id              = (int) $row->id;
		$row->conversation_id = (int) $row->conversation_id;
		$row->attachments     = array_values($this->decode($row->attachments ?? ''));

		return $row;
	}

	/**
	 * Reduces attachments to their name and MIME type.
	 *
	 * @param   array  $attachments  Arrays or objects with name and mime.
	 *
	 * @return  array<array{name: string, mime: string}>
	 * @since   3.0.0
	 */
	private function attachmentMetadata(array $attachments): array
	{
		$result = [];

		foreach ($attachments as $attachment)
		{
			$attachment = (array) $attachment;
			$name       = $attachment['name'] ?? '';
			$mime       = $attachment['mime'] ?? '';

			$result[] = [
				'name' => is_scalar($name) ? (string) $name : '',
				'mime' => is_scalar($mime) ? (string) $mime : '',
			];
		}

		return $result;
	}

	/**
	 * Escapes the LIKE wildcards of a search term, with LIKE_ESCAPE as the escape character.
	 *
	 * @param   string  $term  The search term.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function escapeLike(string $term): string
	{
		$e = self::LIKE_ESCAPE;

		return str_replace([$e, '%', '_'], [$e . $e, $e . '%', $e . '_'], $term);
	}

	/**
	 * Shortens a title to the 255 characters the column holds.
	 *
	 * @param   string  $title  The title.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function truncateTitle(string $title): string
	{
		return mb_substr(trim($title), 0, 255);
	}

	/**
	 * Encodes a value as JSON.
	 *
	 * @param   array   $value     The value.
	 * @param   string  $fallback  What to store for an empty value.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function encode(array $value, string $fallback): string
	{
		if ($value === [])
		{
			return $fallback;
		}

		return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
			?: $fallback;
	}

	/**
	 * Decodes a JSON array or object as an array.
	 *
	 * @param   mixed  $json  The JSON text.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function decode(mixed $json): array
	{
		if (!is_string($json) || $json === '')
		{
			return [];
		}

		try
		{
			$value = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
		}
		catch (\JsonException)
		{
			return [];
		}

		return is_array($value) ? $value : [];
	}

	/**
	 * Returns the current time, in UTC, in SQL format.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function now(): string
	{
		return $this->toSql(($this->clock)());
	}

	/**
	 * Formats a point in time, in UTC, in SQL format.
	 *
	 * @param   \DateTimeInterface  $time  The point in time.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function toSql(\DateTimeInterface $time): string
	{
		return \DateTimeImmutable::createFromInterface($time)
			->setTimezone(new \DateTimeZone('UTC'))
			->format('Y-m-d H:i:s');
	}
}
