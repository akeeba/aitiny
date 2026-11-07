<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Memory;

use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;

/**
 * The memory file store, on SQLite.
 */
final class MemoryRepositoryTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private MemoryRepository $repo;

	protected function setUp(): void
	{
		parent::setUp();

		$this->repo = new MemoryRepository($this->db, $this->clock());
	}

	public function testNoMemoryFile(): void
	{
		$this->assertNull($this->repo->current(self::ALICE));
		$this->assertSame([], $this->repo->history(self::ALICE));
		$this->assertFalse($this->repo->hasAny());
	}

	public function testSaveMakesTheNewestVersionCurrent(): void
	{
		$first = $this->repo->save(self::ALICE, "# Memory\n\n- Name: Alice", 'seed');
		$this->advance('+1 day');
		$second = $this->repo->save(self::ALICE, "# Memory\n\n- Name: Alice\n- Likes cats", 'user');

		$current = $this->repo->current(self::ALICE);

		$this->assertGreaterThan($first, $second);
		$this->assertSame($second, $current->id);
		$this->assertSame("# Memory\n\n- Name: Alice\n- Likes cats", $current->content);
		$this->assertSame('user', $current->source);
		$this->assertSame('2026-01-16 12:00:00', $current->created);
		$this->assertSame([$second, $first], array_column($this->repo->history(self::ALICE), 'id'));
		$this->assertNull($this->repo->current(self::BOB));
	}

	public function testSaveRejectsUnknownSources(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$this->repo->save(self::ALICE, 'x', 'hacker');
	}

	public function testHistoryIsTrimmedToTenVersionsPerUser(): void
	{
		$bobs = $this->repo->save(self::BOB, 'Bob', 'seed');
		$ids  = [];

		foreach (range(1, 12) as $i)
		{
			$ids[] = $this->repo->save(self::ALICE, 'Version ' . $i, 'dream');
		}

		$history = $this->repo->history(self::ALICE);

		$this->assertCount(MemoryRepository::HISTORY, $history);
		$this->assertSame(array_reverse(array_slice($ids, 2)), array_column($history, 'id'));
		$this->assertSame('Version 12', $history[0]->content);
		$this->assertSame(MemoryRepository::HISTORY + 1, $this->rowCount('#__aitiny_memory'));
		$this->assertSame($bobs, $this->repo->current(self::BOB)->id);
	}

	public function testRollbackCopiesTheVersion(): void
	{
		$old = $this->repo->save(self::ALICE, 'Old', 'seed');
		$this->repo->save(self::ALICE, 'New', 'dream');

		$restored = $this->repo->rollback(self::ALICE, $old);
		$current  = $this->repo->current(self::ALICE);

		$this->assertSame($restored, $current->id);
		$this->assertSame('Old', $current->content);
		$this->assertSame('rollback', $current->source);
		$this->assertCount(3, $this->repo->history(self::ALICE));
	}

	public function testRollbackOfAnotherUsersVersionFails(): void
	{
		$bobs = $this->repo->save(self::BOB, 'Bob secret', 'user');
		$this->repo->save(self::ALICE, 'Alice', 'user');

		$this->assertNull($this->repo->rollback(self::ALICE, $bobs));
		$this->assertNull($this->repo->rollback(self::ALICE, 9999));
		$this->assertSame('Alice', $this->repo->current(self::ALICE)->content);
		$this->assertNull($this->repo->version(self::ALICE, $bobs));
	}

	public function testSaveIfCurrentSavesOnTopOfTheExpectedVersion(): void
	{
		$first = $this->repo->save(self::ALICE, 'One', 'seed');
		$this->repo->save(self::BOB, 'Bob', 'seed');

		$second = $this->repo->saveIfCurrent(self::ALICE, $first, 'Two', 'dream');

		$this->assertNotNull($second);
		$this->assertSame($second, $this->repo->current(self::ALICE)->id);
		$this->assertSame('Two', $this->repo->current(self::ALICE)->content);
		$this->assertSame('dream', $this->repo->current(self::ALICE)->source);
	}

	public function testSaveIfCurrentRefusesWhenANewerVersionExists(): void
	{
		$first = $this->repo->save(self::ALICE, 'One', 'seed');
		$this->repo->save(self::ALICE, 'Edited', 'user');

		$this->assertNull($this->repo->saveIfCurrent(self::ALICE, $first, 'Two', 'dream'));
		$this->assertSame('Edited', $this->repo->current(self::ALICE)->content);
		$this->assertCount(2, $this->repo->history(self::ALICE));
	}

	public function testSaveIfCurrentRefusesAfterADeletion(): void
	{
		$first = $this->repo->save(self::ALICE, 'One', 'seed');
		$this->repo->deleteForUser(self::ALICE);

		$this->assertNull($this->repo->saveIfCurrent(self::ALICE, $first, 'Two', 'dream'));
		$this->assertNull($this->repo->current(self::ALICE));
	}

	public function testSaveIfCurrentWithNoExpectedVersion(): void
	{
		$this->repo->save(self::BOB, 'Bob', 'seed');

		$this->assertNotNull($this->repo->saveIfCurrent(self::ALICE, null, 'First', 'dream'));
		$this->assertNull($this->repo->saveIfCurrent(self::ALICE, null, 'Again', 'dream'), 'A version exists now');
		$this->assertSame('First', $this->repo->current(self::ALICE)->content);
	}

	public function testSaveIfCurrentKeepsTheHistoryLimit(): void
	{
		$id = 0;

		for ($i = 1; $i <= MemoryRepository::HISTORY; $i++)
		{
			$id = $this->repo->save(self::ALICE, "Version $i", 'user');
		}

		$this->repo->saveIfCurrent(self::ALICE, $id, 'Newest', 'dream');

		$this->assertCount(MemoryRepository::HISTORY, $this->repo->history(self::ALICE, 100));
		$this->assertSame(MemoryRepository::HISTORY, $this->rowCount('#__aitiny_memory'));
	}

	public function testDeleteForUser(): void
	{
		$this->repo->save(self::ALICE, 'A1', 'seed');
		$this->repo->save(self::ALICE, 'A2', 'user');
		$this->repo->save(self::BOB, 'B1', 'seed');

		$this->repo->deleteForUser(self::ALICE);

		$this->assertNull($this->repo->current(self::ALICE));
		$this->assertSame('B1', $this->repo->current(self::BOB)->content);
	}

	public function testTruncate(): void
	{
		$this->repo->save(self::ALICE, 'A1', 'seed');
		$this->repo->save(self::BOB, 'B1', 'seed');

		$this->assertTrue($this->repo->hasAny());

		$this->repo->truncate();

		$this->assertFalse($this->repo->hasAny());
	}
}
