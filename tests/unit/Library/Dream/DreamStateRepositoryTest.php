<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Dream;

use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;

/**
 * Dream's per-user lock and last run time, on SQLite.
 */
final class DreamStateRepositoryTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private DreamStateRepository $repo;

	protected function setUp(): void
	{
		parent::setUp();

		$this->repo = new DreamStateRepository($this->db, $this->clock());
	}

	public function testLockIsExclusiveUntilItExpires(): void
	{
		$this->assertFalse($this->repo->isLocked(self::ALICE));
		$this->assertTrue($this->repo->acquireLock(self::ALICE, 300));
		$this->assertTrue($this->repo->isLocked(self::ALICE));
		$this->assertFalse($this->repo->acquireLock(self::ALICE, 300));

		$this->advance('+299 seconds');
		$this->assertFalse($this->repo->acquireLock(self::ALICE, 300));

		// Expired: a crashed run does not block the user for ever.
		$this->advance('+1 second');
		$this->assertFalse($this->repo->isLocked(self::ALICE));
		$this->assertTrue($this->repo->acquireLock(self::ALICE, 300));
	}

	public function testLocksArePerUser(): void
	{
		$this->assertTrue($this->repo->acquireLock(self::ALICE, 300));
		$this->assertTrue($this->repo->acquireLock(self::BOB, 300));
		$this->assertFalse($this->repo->acquireLock(self::BOB, 300));
	}

	public function testReleaseFreesTheLockAndRecordsTheRun(): void
	{
		$this->assertNull($this->repo->lastRun(self::ALICE));

		$this->repo->acquireLock(self::ALICE, 300);
		$this->advance('+30 seconds');
		$this->repo->release(self::ALICE);

		$this->assertFalse($this->repo->isLocked(self::ALICE));
		$this->assertEquals(
			new \DateTimeImmutable('2026-01-15 12:00:30', new \DateTimeZone('UTC')), $this->repo->lastRun(self::ALICE)
		);
		$this->assertSame('UTC', $this->repo->lastRun(self::ALICE)->getTimezone()->getName());
		$this->assertTrue($this->repo->acquireLock(self::ALICE, 300));
		$this->assertNull($this->repo->lastRun(self::BOB));
	}

	public function testReleaseKeepsALockTakenAfterOursExpired(): void
	{
		$this->assertTrue($this->repo->acquireLock(self::ALICE, 300));

		// Ours expires, and another process takes the lock.
		$this->advance('+301 seconds');
		$other = new DreamStateRepository($this->db, $this->clock());
		$this->assertTrue($other->acquireLock(self::ALICE, 300));

		$this->repo->release(self::ALICE);

		$this->assertTrue($this->repo->isLocked(self::ALICE), 'Another process’ lock was released');
		$this->assertNotNull($this->repo->lastRun(self::ALICE), 'The run is still recorded');

		$other->release(self::ALICE);
		$this->assertFalse($this->repo->isLocked(self::ALICE));
	}

	public function testReleaseNeverCreatesARow(): void
	{
		$this->repo->acquireLock(self::ALICE, 300);
		// The user's data is erased while the step runs.
		$this->repo->deleteForUser(self::ALICE);

		$this->repo->release(self::ALICE);

		$this->assertFalse($this->repo->hasAny(), 'release() brought the Dream state back');
		$this->assertNull($this->repo->lastRun(self::ALICE));
	}

	public function testDeleteForUserAndTruncate(): void
	{
		$this->repo->acquireLock(self::ALICE, 300);
		$this->repo->acquireLock(self::BOB, 300);

		$this->repo->deleteForUser(self::ALICE);

		$this->assertFalse($this->repo->isLocked(self::ALICE));
		$this->assertTrue($this->repo->isLocked(self::BOB));
		$this->assertTrue($this->repo->hasAny());

		$this->repo->truncate();

		$this->assertFalse($this->repo->hasAny());
		$this->assertFalse($this->repo->isLocked(self::BOB));
	}
}
