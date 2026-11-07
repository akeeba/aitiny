<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Dream;

\defined('_JEXEC') || die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;

/**
 * Stores Dream's per-user state: a processing lock, and the time of the last run.
 *
 * Datetimes are stored in UTC, in SQL format (Y-m-d H:i:s).
 *
 * @since 3.0.0
 */
final class DreamStateRepository
{
	/**
	 * The Dream state table.
	 *
	 * @since 3.0.0
	 */
	private const TABLE = '#__aitiny_dream_state';

	/**
	 * The `lock_until` value of each lock this object took and has not released yet: user ID => SQL datetime.
	 *
	 * @var   array<int, string>
	 * @since 3.0.0
	 */
	private array $heldLocks = [];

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
	 * Takes the user's Dream lock, unless someone else holds it and it has not expired.
	 *
	 * Atomic: of two processes trying at the same time, only one gets the lock. This object remembers the lock it
	 * took, so that release() frees only that lock, never one another process took after it expired.
	 *
	 * @param   int  $userId   The user.
	 * @param   int  $seconds  How long the lock lasts, unless released earlier.
	 *
	 * @return  bool  True when the lock was taken.
	 * @since   3.0.0
	 */
	public function acquireLock(int $userId, int $seconds): bool
	{
		$this->ensureRow($userId);

		$db        = $this->db;
		$now       = $this->now();
		$nowSql    = $this->toSql($now);
		$untilSql  = $this->toSql($now->modify(sprintf('+%d seconds', max(1, $seconds))));
		$query     = $db->createQuery()
			->update($db->quoteName(self::TABLE))
			->set($db->quoteName('lock_until') . ' = :until')
			->where($db->quoteName('user_id') . ' = :user_id')
			->where(
				'(' . $db->quoteName('lock_until') . ' IS NULL OR ' . $db->quoteName('lock_until') . ' <= :now)'
			)
			->bind(':until', $untilSql)
			->bind(':user_id', $userId, ParameterType::INTEGER)
			->bind(':now', $nowSql);

		$db->setQuery($query)->execute();

		if ($db->getAffectedRows() <= 0)
		{
			return false;
		}

		$this->heldLocks[$userId] = $untilSql;

		return true;
	}

	/**
	 * Releases the user's Dream lock this object took, and records now as the time of the user's last Dream run.
	 *
	 * The lock is cleared only when it is still the one acquireLock() took: should it have expired, and another process
	 * have taken it since, that process keeps its lock. The user's row is only updated, never created: when the user's
	 * data was deleted meanwhile (privacy removal, user deletion), no Dream state comes back.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public function release(int $userId): void
	{
		$ours = $this->heldLocks[$userId] ?? null;

		unset($this->heldLocks[$userId]);

		$db    = $this->db;
		$now   = $this->toSql($this->now());
		$query = $db->createQuery()
			->update($db->quoteName(self::TABLE))
			->set($db->quoteName('last_run') . ' = :now')
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':now', $now)
			->bind(':user_id', $userId, ParameterType::INTEGER);

		if ($ours !== null)
		{
			$query
				->set(
					$db->quoteName('lock_until') . ' = CASE WHEN ' . $db->quoteName('lock_until')
					. ' = :ours THEN NULL ELSE ' . $db->quoteName('lock_until') . ' END'
				)
				->bind(':ours', $ours);
		}

		$db->setQuery($query)->execute();
	}

	/**
	 * Is the user's Dream lock held, and not expired?
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public function isLocked(int $userId): bool
	{
		$until = $this->readDate($userId, 'lock_until');

		return $until !== null && $until > $this->now();
	}

	/**
	 * Returns when Dream last ran for the user.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  \DateTimeImmutable|null  In UTC; NULL when it never ran.
	 * @since   3.0.0
	 */
	public function lastRun(int $userId): ?\DateTimeImmutable
	{
		return $this->readDate($userId, 'last_run');
	}

	/**
	 * Deletes the user's Dream state.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  void
	 * @since   3.0.0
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
	 * Deletes the Dream state of all users.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public function truncate(): void
	{
		$this->db->truncateTable(self::TABLE);
	}

	/**
	 * Is any Dream state stored?
	 *
	 * @return  bool
	 * @since   3.0.0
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
	 * Creates the user's row if it does not exist yet.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function ensureRow(int $userId): void
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select('1')
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		if ($db->setQuery($query)->loadResult())
		{
			return;
		}

		$query = $db->createQuery()
			->insert($db->quoteName(self::TABLE))
			->columns($db->quoteName(['user_id']))
			->values(':user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		try
		{
			$db->setQuery($query)->execute();
		}
		catch (ExecutionFailureException)
		{
			// Another process created it in the meantime.
		}
	}

	/**
	 * Reads a datetime column of the user's row.
	 *
	 * @param   int     $userId  The user.
	 * @param   string  $column  lock_until or last_run.
	 *
	 * @return  \DateTimeImmutable|null  In UTC; NULL when missing or empty.
	 * @since   3.0.0
	 */
	private function readDate(int $userId, string $column): ?\DateTimeImmutable
	{
		$db    = $this->db;
		$query = $db->createQuery()
			->select($db->quoteName($column))
			->from($db->quoteName(self::TABLE))
			->where($db->quoteName('user_id') . ' = :user_id')
			->bind(':user_id', $userId, ParameterType::INTEGER);

		$value = $db->setQuery($query)->loadResult();

		if (!is_string($value) || $value === '' || str_starts_with($value, '0000-00-00'))
		{
			return null;
		}

		try
		{
			return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
		}
		catch (\Exception)
		{
			return null;
		}
	}

	/**
	 * Returns the current time, in UTC.
	 *
	 * @return  \DateTimeImmutable
	 * @since   3.0.0
	 */
	private function now(): \DateTimeImmutable
	{
		return \DateTimeImmutable::createFromInterface(($this->clock)())->setTimezone(new \DateTimeZone('UTC'));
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
