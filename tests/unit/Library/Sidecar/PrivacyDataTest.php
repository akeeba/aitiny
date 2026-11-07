<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Sidecar;

use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\PrivacyData;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\TempImageStore;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Privacy export / removal, user deletion and per-user opt-outs of the AI overlay data, on SQLite.
 */
final class PrivacyDataTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private ConversationRepository $conversations;

	private MemoryRepository $memory;

	private DreamStateRepository $dreamState;

	private PrivacyData $privacy;

	protected function setUp(): void
	{
		parent::setUp();

		$this->conversations = new ConversationRepository($this->db, $this->clock());
		$this->memory        = new MemoryRepository($this->db, $this->clock());
		$this->dreamState    = new DreamStateRepository($this->db, $this->clock());
		$this->privacy       = new PrivacyData($this->conversations, $this->memory, $this->dreamState);
	}

	public function testExportHasOneItemPerMessageWithItsConversation(): void
	{
		$first = $this->conversations->create(self::ALICE, 'Cats', ['model' => 'gpt-x']);
		$this->conversations->addMessage($first, self::ALICE, 'user', 'Tell me about cats', [
			['name' => 'cat.png', 'mime' => 'image/png'],
		]);
		$this->advance('+1 minute');
		$this->conversations->addMessage($first, self::ALICE, 'assistant', 'Cats are great.');
		$this->advance('+1 hour');
		$second = $this->conversations->create(self::ALICE, 'Dogs');
		$this->conversations->addMessage($second, self::ALICE, 'user', 'And dogs?');

		// Someone else's data is never exported.
		$other = $this->conversations->create(self::BOB, 'Bob');
		$this->conversations->addMessage($other, self::BOB, 'user', 'Secret of Bob');

		$items = $this->privacy->export(self::ALICE)[PrivacyData::DOMAIN_CONVERSATIONS];

		$this->assertCount(3, $items);
		$this->assertSame(
			['Tell me about cats', 'Cats are great.', 'And dogs?'],
			array_map(fn(array $item) => $item['fields']['content'], $items)
		);
		$this->assertSame(['user', 'assistant', 'user'], array_map(fn(array $item) => $item['fields']['role'], $items));

		$firstItem = $items[0];

		$this->assertSame((string) $first, $firstItem['fields']['conversation_id']);
		$this->assertSame('Cats', $firstItem['fields']['conversation_title']);
		$this->assertSame('{"model":"gpt-x"}', $firstItem['fields']['conversation_options']);
		$this->assertSame('2026-01-15 12:00:00', $firstItem['fields']['created']);
		$this->assertSame((string) $firstItem['id'], $firstItem['fields']['message_id']);
		$this->assertSame('[{"name":"cat.png","mime":"image/png"}]', $firstItem['fields']['attachments']);
		$this->assertSame('', $items[1]['fields']['attachments']);
		$this->assertSame('Dogs', $items[2]['fields']['conversation_title']);

		foreach ($items as $item)
		{
			$this->assertContainsOnly('string', $item['fields']);
		}
	}

	public function testExportKeepsAConversationWithoutMessages(): void
	{
		$id = $this->conversations->create(self::ALICE, 'Empty');

		$items = $this->privacy->export(self::ALICE)[PrivacyData::DOMAIN_CONVERSATIONS];

		$this->assertCount(1, $items);
		$this->assertSame((string) $id, $items[0]['fields']['conversation_id']);
		$this->assertSame('', $items[0]['fields']['content']);
	}

	public function testExportHasOneItemPerMemoryVersionOldestFirst(): void
	{
		$seed = $this->memory->save(self::ALICE, "# Memory\n\n- Name: Alice", 'seed');
		$this->advance('+1 day');
		$edit = $this->memory->save(self::ALICE, "# Memory\n\n- Name: Alice\n- Likes cats", 'user');
		$this->memory->save(self::BOB, '# Memory of Bob', 'seed');

		$items = $this->privacy->export(self::ALICE)[PrivacyData::DOMAIN_MEMORY];

		$this->assertSame([$seed, $edit], array_column($items, 'id'));
		$this->assertSame('seed', $items[0]['fields']['source']);
		$this->assertSame('2026-01-15 12:00:00', $items[0]['fields']['created']);
		$this->assertSame("# Memory\n\n- Name: Alice\n- Likes cats", $items[1]['fields']['content']);
		$this->assertSame('user', $items[1]['fields']['source']);
	}

	public function testExportOfAUserWithoutDataIsEmpty(): void
	{
		$this->assertSame(
			[PrivacyData::DOMAIN_CONVERSATIONS => [], PrivacyData::DOMAIN_MEMORY => []],
			$this->privacy->export(self::ALICE)
		);
	}

	public function testRemoveDeletesEverythingOfTheUserOnly(): void
	{
		$this->seedUser(self::ALICE);
		$this->seedUser(self::BOB);

		$this->assertSame(2, $this->privacy->remove(self::ALICE));

		$this->assertSame([], $this->conversations->list(self::ALICE, 1, 100)['items']);
		$this->assertNull($this->memory->current(self::ALICE));
		$this->assertNull($this->dreamState->lastRun(self::ALICE));

		// Bob keeps his: 2 conversations of 2 messages, a memory file and his Dream state.
		$this->assertSame(2, $this->conversations->list(self::BOB, 1, 100)['total']);
		$this->assertSame(4, $this->rowCount('#__aitiny_messages'));
		$this->assertNotNull($this->memory->current(self::BOB));
		$this->assertNotNull($this->dreamState->lastRun(self::BOB));
		$this->assertSame(1, $this->rowCount('#__aitiny_dream_state'));
	}

	public function testRemoveDeletesTheUsersTemporaryImages(): void
	{
		$baseDir = sys_get_temp_dir() . '/aitiny_privacydata_' . bin2hex(random_bytes(6));

		try
		{
			$alice = new TempImageStore($baseDir, self::ALICE);
			$bob   = new TempImageStore($baseDir, self::BOB);
			$alice->put('x', 'png');
			$theirs = $bob->put('y', 'png');

			(new PrivacyData($this->conversations, $this->memory, $this->dreamState, $baseDir))->remove(self::ALICE);

			$this->assertDirectoryDoesNotExist($baseDir . '/aitiny_sidecar/' . self::ALICE);
			$this->assertNotNull($bob->path($theirs), 'Another user\'s images were deleted');
		}
		finally
		{
			TempImageStore::deleteUserFolder($baseDir, self::ALICE);
			TempImageStore::deleteUserFolder($baseDir, self::BOB);
			@unlink($baseDir . '/aitiny_sidecar/index.html');
			@rmdir($baseDir . '/aitiny_sidecar');
			@rmdir($baseDir);
		}
	}

	public function testRemoveIgnoresInvalidUsers(): void
	{
		$this->seedUser(self::ALICE);

		$this->assertSame(0, $this->privacy->remove(0));
		$this->assertSame(2, $this->conversations->list(self::ALICE, 1, 100)['total']);
	}

	public static function optOutProvider(): array
	{
		// user params, plugin params, conversations deleted, memory deleted
		return [
			'Use Global, features on'           => [[], [], false, false],
			'explicit Yes'                      => [['aitiny_save' => '1', 'aitiny_memory' => '1'], [], false, false],
			'save No'                           => [['aitiny_save' => '0'], [], true, false],
			'memory No'                         => [['aitiny_memory' => '0'], [], false, true],
			'both No (integers)'                => [['aitiny_save' => 0, 'aitiny_memory' => 0], [], true, true],
			'Use Global, conversations off'     => [[], ['conversations_save' => 0], true, false],
			'Use Global, memory off'            => [[], ['memory_enabled' => 0], false, true],
			// The master switch's own housekeeping deletes everybody's data; the opt-out is only about the preference.
			'Yes, conversations off'            => [['aitiny_save' => '1'], ['conversations_save' => 0], false, false],
			'other preferences do not matter'   => [['aitiny_overlay' => '0', 'aitiny_dream' => '0'], [], false, false],
		];
	}

	#[DataProvider('optOutProvider')]
	public function testRemoveOptedOut(array $userParams, array $pluginParams, bool $conversations, bool $memory): void
	{
		$this->seedUser(self::ALICE);
		$this->seedUser(self::BOB);

		$result = $this->privacy->removeOptedOut(self::ALICE, new Registry($userParams), new Registry($pluginParams));

		$this->assertSame(['conversations' => $conversations, 'memory' => $memory], $result);
		$this->assertSame($conversations ? 0 : 2, $this->conversations->list(self::ALICE, 1, 100)['total']);
		$this->assertSame($memory, $this->memory->current(self::ALICE) === null);
		$this->assertSame($memory, $this->dreamState->lastRun(self::ALICE) === null);

		// Never anyone else's.
		$this->assertSame(2, $this->conversations->list(self::BOB, 1, 100)['total']);
		$this->assertNotNull($this->memory->current(self::BOB));
	}

	/**
	 * Gives a user two conversations of two messages each, a memory file with two versions, and a Dream state.
	 */
	private function seedUser(int $userId): void
	{
		foreach (['One', 'Two'] as $title)
		{
			$id = $this->conversations->create($userId, $title);
			$this->conversations->addMessage($id, $userId, 'user', 'Question ' . $title);
			$this->conversations->addMessage($id, $userId, 'assistant', 'Answer ' . $title);
		}

		$this->memory->save($userId, '# Memory', 'seed');
		$this->memory->save($userId, "# Memory\n\n- Likes tea", 'user');
		$this->dreamState->acquireLock($userId, 60);
		$this->dreamState->release($userId);
	}
}
