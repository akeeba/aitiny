<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use PHPUnit\Framework\TestCase;

/**
 * Base for tests of code which uses the database: a fresh in-memory SQLite database per test, with AITiny's tables
 * (schema.sqlite.sql) and table prefix jos_, plus a clock the test controls.
 *
 * Library code takes its clock as a \Closure returning a \DateTimeImmutable; pass clock(), then move time with
 * setNow() or advance().
 */
abstract class SqliteTestCase extends TestCase
{
	use KnownBug;

	protected DatabaseDriver $db;

	/**
	 * The time clock() returns. Starts at 2026-01-15 12:00:00 UTC.
	 */
	protected \DateTimeImmutable $now;

	protected function setUp(): void
	{
		parent::setUp();

		if (!in_array('sqlite', \PDO::getAvailableDrivers(), true))
		{
			$this->markTestSkipped('The pdo_sqlite PHP extension is required.');
		}

		$this->db = (new DatabaseFactory())->getDriver('sqlite', ['database' => ':memory:', 'prefix' => 'jos_']);

		foreach (DatabaseDriver::splitSql(file_get_contents(__DIR__ . '/schema.sqlite.sql')) as $query)
		{
			$this->db->setQuery($query)->execute();
		}

		$this->now = new \DateTimeImmutable('2026-01-15 12:00:00', new \DateTimeZone('UTC'));
	}

	protected function tearDown(): void
	{
		if (isset($this->db))
		{
			$this->db->disconnect();
		}

		parent::tearDown();
	}

	/**
	 * A clock for the code under test: returns $this->now at the time of each call.
	 */
	protected function clock(): \Closure
	{
		return fn(): \DateTimeImmutable => $this->now;
	}

	protected function setNow(string $time): void
	{
		$this->now = new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
	}

	/**
	 * Moves the clock, e.g. advance('+5 minutes').
	 */
	protected function advance(string $modifier): void
	{
		$this->now = $this->now->modify($modifier);
	}

	/**
	 * Counts the rows of a table, e.g. rowCount('#__aitiny_messages').
	 */
	protected function rowCount(string $table): int
	{
		return (int) $this->db->setQuery(
			$this->db->createQuery()->select('COUNT(*)')->from($this->db->quoteName($table))
		)->loadResult();
	}
}
