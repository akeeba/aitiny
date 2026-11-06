<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Memory;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Stores the users' memory files and their history.
 *
 * Each save adds a version; the newest version of a user is their current memory file. Only the newest HISTORY
 * versions of each user are kept. Datetimes are stored and returned in UTC, in SQL format (Y-m-d H:i:s).
 *
 * @since 2.2.0
 */
final class MemoryRepository
{
	/**
	 * How many versions of a user's memory file are kept, the current one included.
	 *
	 * @since 2.2.0
	 */
	public const HISTORY = 10;

	/**
	 * Where a version came from.
	 *
	 * @since 2.2.0
	 */
	public const SOURCES = ['seed', 'user', 'dream', 'rollback'];

	/**
	 * The memory table.
	 *
	 * @since 2.2.0
	 */
	private const TABLE = '#__aitiny_memory';

	/**
	 * Returns the current time as a UTC \DateTimeImmutable.
	 *
	 * @var   \Closure
	 * @since 2.2.0
	 */
	private \Closure $clock;

	/**
	 * Constructor.
	 *
	 * @param   DatabaseInterface  $db     The database driver.
	 * @param   \Closure|null      $clock  Returns the current time as a \DateTimeImmutable; default: now, in UTC.
	 *
	 * @since   2.2.0
	 */
	public function __construct(private DatabaseInterface $db, ?\Closure $clock = null)
	{
		$this->clock = $clock ?? fn() => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}

	/**
	 * Returns the user's current memory file.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  object|null  {id, content, source, created}; NULL when the user has none.
	 * @since   2.2.0
	 */
	public function current(int $userId): ?object
	{
		return $this->history($userId, 1)[0] ?? null;
	}

	/**
	 * Returns the stored versions of the user's memory file, newest (the current one) first.
	 *
	 * @param   int  $userId  The user.
	 * @param   int  $limit   The most versions to return.
	 *
	 * @return  object[]  Each {id, content, source, created}.
	 * @since   2.2.0
	 */
	public function history(int $userId, int $limit = self::HISTORY): array
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName(['id', 'content', 'source', 'created']))
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('user_id') . ' = :user_id')
			->order($db->quoteName('id') . ' DESC')
			->setLimit(max(1, min(self::HISTORY, $limit)))
			->bind(':user_id', $userId, ParameterType::INTEGER);

		return array_map(
			function (object $row): object {
				$row->id = (int) $row->id;

				return $row;
			},
			$db->setQuery($query)->loadObjectList() ?: []
		);
	}

	/**
	 * Returns one version of the user's memory file.
	 *
	 * @param   int  $userId     The user.
	 * @param   int  $versionId  The version's ID.
	 *
	 * @return  object|null  {id, content, source, created}; NULL when missing or not the user's.
	 * @since   2.2.0
	 */
	public function version(int $userId, int $versionId): ?object
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName(['id', 'content', 'source', 'created']))
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':id', $versionId, ParameterType::INTEGER)
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadObject();

		if (!$row)
		{
			return null;
		}

		$row->id = (int) $row->id;

		return $row;
	}

	/**
	 * Saves a new version of the user's memory file, which becomes the current one.
	 *
	 * Versions beyond the newest HISTORY are deleted.
	 *
	 * @param   int     $userId   The user.
	 * @param   string  $content  The memory file, in Markdown.
	 * @param   string  $source   One of SOURCES.
	 *
	 * @return  int  The new version's ID.
	 * @throws  \InvalidArgumentException  When the source is invalid.
	 * @since   2.2.0
	 */
	public function save(int $userId, string $content, string $source): int
	{
		if (!in_array($source, self::SOURCES, true))
		{
			throw new \InvalidArgumentException('Invalid memory source.');
		}

		$db  = $this->db;
		$now = \DateTimeImmutable::createFromInterface(($this->clock)())
			->setTimezone(new \DateTimeZone('UTC'))
			->format('Y-m-d H:i:s');

		$query = $db->createQuery()
			->insert($db->quoteName(self::TABLE))
			->columns($db->quoteName(['user_id', 'content', 'source', 'created']))
			->values(':user_id, :content, :source, :created')
			->bind(':user_id', $userId, ParameterType::INTEGER)
			->bind(':content', $content)
			->bind(':source', $source)
			->bind(':created', $now);

		$db->setQuery($query)->execute();

		$id = (int) $db->insertid();

		$this->trimHistory($userId);

		return $id;
	}

	/**
	 * Makes an earlier version the current one, by saving a copy of it with the source `rollback`.
	 *
	 * @param   int  $userId     The user.
	 * @param   int  $versionId  The version to restore.
	 *
	 * @return  int|null  The new version's ID; NULL when the version is missing or not the user's.
	 * @since   2.2.0
	 */
	public function rollback(int $userId, int $versionId): ?int
	{
		$version = $this->version($userId, $versionId);

		if (!$version)
		{
			return null;
		}

		return $this->save($userId, (string) $version->content, 'rollback');
	}

	/**
	 * Deletes the user's memory file and all its history.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	public function deleteForUser(int $userId): void
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->delete($db->quoteName(self::TABLE))
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * Deletes the memory files of all users.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	public function truncate(): void
	{
		$this->db->truncateTable(self::TABLE);
	}

	/**
	 * Is any memory file stored?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function hasAny(): bool
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('1')
			->from($db->quoteName(self::TABLE))
			->setLimit(1);

		return (bool) $db->setQuery($query)->loadResult();
	}

	/**
	 * Deletes the user's versions beyond the newest HISTORY.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function trimHistory(int $userId): void
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName('id'))
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('user_id') . ' = :user_id')
			->order($db->quoteName('id') . ' DESC')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$obsolete = array_slice(array_map('intval', $db->setQuery($query)->loadColumn() ?: []), self::HISTORY);

		if ($obsolete === [])
		{
			return;
		}

		$query = $db->createQuery()
			->delete($db->quoteName(self::TABLE))
			->whereIn($db->quoteName('id'), $obsolete);

		$db->setQuery($query)->execute();
	}
}
