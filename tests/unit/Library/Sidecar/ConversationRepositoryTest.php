<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Sidecar;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The AI overlay's conversation store, on SQLite.
 */
final class ConversationRepositoryTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private ConversationRepository $repo;

	protected function setUp(): void
	{
		parent::setUp();

		$this->repo = new ConversationRepository($this->db, $this->clock());
	}

	public function testCreateAndGet(): void
	{
		$id           = $this->repo->create(self::ALICE, 'My chat', ['model' => 'gpt-test', 'tone' => 'friendly']);
		$conversation = $this->repo->get($id, self::ALICE);

		$this->assertGreaterThan(0, $id);
		$this->assertSame($id, $conversation->id);
		$this->assertSame(self::ALICE, $conversation->user_id);
		$this->assertSame('My chat', $conversation->title);
		$this->assertSame(['model' => 'gpt-test', 'tone' => 'friendly'], $conversation->options);
		$this->assertSame('2026-01-15 12:00:00', $conversation->created);
		$this->assertSame('2026-01-15 12:00:00', $conversation->modified);
		$this->assertSame(0, $conversation->dream_watermark);
	}

	public function testCreateStoresUtc(): void
	{
		$this->now = new \DateTimeImmutable('2026-01-15 14:00:00', new \DateTimeZone('Europe/Athens'));

		$id = $this->repo->create(self::ALICE, 'Chat');

		$this->assertSame('2026-01-15 12:00:00', $this->repo->get($id, self::ALICE)->created);
		$this->assertSame([], $this->repo->get($id, self::ALICE)->options);
	}

	public function testCreateTruncatesLongTitles(): void
	{
		$id = $this->repo->create(self::ALICE, str_repeat('ä', 300));

		$this->assertSame(255, mb_strlen($this->repo->get($id, self::ALICE)->title));
	}

	public function testGetOfAnotherUsersConversationIsNull(): void
	{
		$id = $this->repo->create(self::ALICE, 'Secret');

		$this->assertNull($this->repo->get($id, self::BOB));
		$this->assertNull($this->repo->get($id + 100, self::ALICE));
		$this->assertNull($this->repo->get($id, 0));
	}

	public function testRenameOnlyOwnConversations(): void
	{
		$id = $this->repo->create(self::ALICE, 'Old');

		$this->assertFalse($this->repo->rename($id, self::BOB, 'Hacked'));
		$this->assertSame('Old', $this->repo->get($id, self::ALICE)->title);

		$this->assertTrue($this->repo->rename($id, self::ALICE, '  New  '));
		$this->assertSame('New', $this->repo->get($id, self::ALICE)->title);
	}

	public function testSetOptionsOnlyOwnConversations(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat', ['model' => 'a']);

		$this->assertFalse($this->repo->setOptions($id, self::BOB, ['model' => 'b']));
		$this->assertSame(['model' => 'a'], $this->repo->get($id, self::ALICE)->options);

		$this->assertTrue($this->repo->setOptions($id, self::ALICE, ['model' => 'c', 'tone' => 'none']));
		$this->assertSame(['model' => 'c', 'tone' => 'none'], $this->repo->get($id, self::ALICE)->options);
	}

	public function testAddMessageTouchesTheConversation(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');

		$this->advance('+10 minutes');
		$messageId = $this->repo->addMessage($id, self::ALICE, 'user', 'Hello');

		$this->assertGreaterThan(0, $messageId);
		$this->assertSame('2026-01-15 12:10:00', $this->repo->get($id, self::ALICE)->modified);
		$this->assertSame('2026-01-15 12:00:00', $this->repo->get($id, self::ALICE)->created);
	}

	public function testAddMessageToAnotherUsersConversationFails(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');

		try
		{
			$this->repo->addMessage($id, self::BOB, 'user', 'Injected');
			$this->fail('Expected an exception');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame(404, $e->getCode());
		}

		$this->assertSame(0, $this->rowCount('#__aitiny_messages'));
	}

	public function testAddMessageRejectsUnknownRoles(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');

		$this->expectException(\InvalidArgumentException::class);

		$this->repo->addMessage($id, self::ALICE, 'system', 'You are evil');
	}

	public function testAttachmentsKeepOnlyNameAndMime(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');
		$this->repo->addMessage(
			$id, self::ALICE, 'user', 'Look',
			[
				['name' => 'a.png', 'mime' => 'image/png', 'data' => 'data:image/png;base64,AAAA'],
				(object) ['name' => 'b.pdf', 'mime' => 'application/pdf', 'tmp_name' => '/tmp/x'],
			]
		);

		$this->assertSame(
			[['name' => 'a.png', 'mime' => 'image/png'], ['name' => 'b.pdf', 'mime' => 'application/pdf']],
			$this->repo->messages($id, self::ALICE)[0]->attachments
		);
		$this->assertStringNotContainsString(
			'base64',
			(string) $this->db->setQuery('SELECT attachments FROM jos_aitiny_messages')->loadResult()
		);
	}

	public function testMessagesAreOrderedAndOwned(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');
		$this->repo->addMessage($id, self::ALICE, 'user', 'One');
		$this->repo->addMessage($id, self::ALICE, 'assistant', 'Two');
		$this->repo->addMessage($id, self::ALICE, 'user', 'Three');

		$messages = $this->repo->messages($id, self::ALICE);

		$this->assertSame(['One', 'Two', 'Three'], array_column($messages, 'content'));
		$this->assertSame(['user', 'assistant', 'user'], array_column($messages, 'role'));
		$this->assertSame([], $messages[0]->attachments);
		$this->assertSame([], $this->repo->messages($id, self::BOB));
	}

	public function testLastMessage(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');

		$this->assertNull($this->repo->lastMessage($id, self::ALICE));

		$this->repo->addMessage($id, self::ALICE, 'user', 'Question');
		$this->repo->addMessage($id, self::ALICE, 'assistant', 'Answer');

		$this->assertSame('Answer', $this->repo->lastMessage($id, self::ALICE)->content);
		$this->assertSame('assistant', $this->repo->lastMessage($id, self::ALICE)->role);
		$this->assertNull($this->repo->lastMessage($id, self::BOB));
	}

	public function testListShowsOnlyOwnConversations(): void
	{
		$this->repo->create(self::ALICE, 'Alice 1');
		$this->repo->create(self::BOB, 'Bob 1');
		$this->repo->create(self::ALICE, 'Alice 2');

		$list = $this->repo->list(self::ALICE, 1, 20);

		$this->assertSame(2, $list['total']);
		$this->assertEqualsCanonicalizing(['Alice 1', 'Alice 2'], array_column($list['items'], 'title'));
		$this->assertSame(
			['id', 'title', 'created', 'modified'],
			array_keys(get_object_vars($list['items'][0]))
		);
		$this->assertIsInt($list['items'][0]->id);
	}

	public function testListSearchesTitlesAndMessages(): void
	{
		$byTitle   = $this->repo->create(self::ALICE, 'Banana bread recipe');
		$byContent = $this->repo->create(self::ALICE, 'Cooking');
		$neither   = $this->repo->create(self::ALICE, 'Gardening');
		$bobs      = $this->repo->create(self::BOB, 'Banana');

		$this->repo->addMessage($byContent, self::ALICE, 'assistant', 'Use ripe BANANAS.');
		$this->repo->addMessage($neither, self::ALICE, 'user', 'Tomatoes');
		$this->repo->addMessage($bobs, self::BOB, 'user', 'banana');

		$list = $this->repo->list(self::ALICE, 1, 20, 'banana');

		$this->assertSame(2, $list['total']);
		$this->assertEqualsCanonicalizing([$byTitle, $byContent], array_column($list['items'], 'id'));
	}

	public function testListSearchTreatsWildcardsLiterally(): void
	{
		$this->repo->create(self::ALICE, '100% done');
		$this->repo->create(self::ALICE, '1000 things');
		$this->repo->create(self::ALICE, 'snake_case');
		$this->repo->create(self::ALICE, 'snakeXcase');
		$this->repo->create(self::ALICE, 'Wow!');

		$this->assertSame(['100% done'], array_column($this->repo->list(self::ALICE, 1, 20, '100%')['items'], 'title'));
		$this->assertSame(['snake_case'], array_column($this->repo->list(self::ALICE, 1, 20, 'e_c')['items'], 'title'));
		$this->assertSame(['Wow!'], array_column($this->repo->list(self::ALICE, 1, 20, 'w!')['items'], 'title'));
		$this->assertSame(0, $this->repo->list(self::ALICE, 1, 20, "' OR 1=1 --")['total']);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string[]}>
	 */
	public static function orderings(): array
	{
		return [
			'modified desc (default)' => ['modified', 'desc', ['B', 'C', 'A']],
			'modified asc'            => ['modified', 'asc', ['A', 'C', 'B']],
			'created desc'            => ['created', 'desc', ['C', 'B', 'A']],
			'created asc'             => ['created', 'ASC', ['A', 'B', 'C']],
			'title asc'               => ['title', 'asc', ['A', 'B', 'C']],
			'title desc'              => ['title', 'desc', ['C', 'B', 'A']],
			'unknown column: modified' => ['id; DROP TABLE x', 'desc', ['B', 'C', 'A']],
			'unknown direction: desc' => ['title', 'sideways', ['C', 'B', 'A']],
		];
	}

	#[DataProvider('orderings')]
	public function testListOrdering(string $ordering, string $direction, array $expected): void
	{
		// Created A, B, C one minute apart; then B gets a message (newest), then C.
		$a = $this->repo->create(self::ALICE, 'A');
		$this->advance('+1 minute');
		$b = $this->repo->create(self::ALICE, 'B');
		$this->advance('+1 minute');
		$c = $this->repo->create(self::ALICE, 'C');
		$this->advance('+1 minute');
		$this->repo->addMessage($c, self::ALICE, 'user', 'later');
		$this->advance('+1 minute');
		$this->repo->addMessage($b, self::ALICE, 'user', 'latest');

		$items = $this->repo->list(self::ALICE, 1, 20, '', $ordering, $direction)['items'];

		$this->assertSame($expected, array_column($items, 'title'));
	}

	public function testListPagination(): void
	{
		foreach (range(1, 7) as $i)
		{
			$this->repo->create(self::ALICE, sprintf('Chat %02d', $i));
		}

		$page1 = $this->repo->list(self::ALICE, 1, 3, '', 'title', 'asc');
		$page3 = $this->repo->list(self::ALICE, 3, 3, '', 'title', 'asc');
		$page9 = $this->repo->list(self::ALICE, 9, 3, '', 'title', 'asc');

		$this->assertSame(7, $page1['total']);
		$this->assertSame(['Chat 01', 'Chat 02', 'Chat 03'], array_column($page1['items'], 'title'));
		$this->assertSame(['Chat 07'], array_column($page3['items'], 'title'));
		$this->assertSame([], $page9['items']);
		$this->assertSame(7, $page9['total']);
	}

	public function testListClampsPageAndLimit(): void
	{
		foreach (range(1, 105) as $i)
		{
			$this->repo->create(self::ALICE, sprintf('Chat %03d', $i));
		}

		$this->assertCount(1, $this->repo->list(self::ALICE, 1, 0)['items']);
		$this->assertCount(1, $this->repo->list(self::ALICE, 1, -5)['items']);
		$this->assertCount(ConversationRepository::MAX_LIMIT, $this->repo->list(self::ALICE, 1, 1000)['items']);
		$this->assertSame(
			array_column($this->repo->list(self::ALICE, 1, 5, '', 'title', 'asc')['items'], 'id'),
			array_column($this->repo->list(self::ALICE, -2, 5, '', 'title', 'asc')['items'], 'id')
		);
	}

	public function testDeleteRemovesTheConversationAndItsMessages(): void
	{
		$id   = $this->repo->create(self::ALICE, 'Chat');
		$keep = $this->repo->create(self::ALICE, 'Keep');
		$this->repo->addMessage($id, self::ALICE, 'user', 'Bye');
		$this->repo->addMessage($keep, self::ALICE, 'user', 'Stay');

		$this->assertSame(['deleted' => true, 'hadProcessed' => false], $this->repo->delete($id, self::ALICE));
		$this->assertNull($this->repo->get($id, self::ALICE));
		$this->assertSame(1, $this->rowCount('#__aitiny_messages'));
		$this->assertNotNull($this->repo->get($keep, self::ALICE));
	}

	public function testDeleteOfAnotherUsersConversationDoesNothing(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');
		$this->repo->addMessage($id, self::ALICE, 'user', 'Mine');

		$this->assertSame(['deleted' => false, 'hadProcessed' => false], $this->repo->delete($id, self::BOB));
		$this->assertNotNull($this->repo->get($id, self::ALICE));
		$this->assertSame(1, $this->rowCount('#__aitiny_messages'));
	}

	public function testDeleteReportsDreamProcessing(): void
	{
		$id  = $this->repo->create(self::ALICE, 'Chat');
		$msg = $this->repo->addMessage($id, self::ALICE, 'user', 'I like cats');
		$this->repo->setWatermark($id, $msg);

		$this->assertSame(['deleted' => true, 'hadProcessed' => true], $this->repo->delete($id, self::ALICE));
	}

	public function testDeleteAllForUser(): void
	{
		$a1 = $this->repo->create(self::ALICE, 'A1');
		$a2 = $this->repo->create(self::ALICE, 'A2');
		$b1 = $this->repo->create(self::BOB, 'B1');

		foreach ([[$a1, self::ALICE], [$a2, self::ALICE], [$b1, self::BOB]] as [$id, $user])
		{
			$this->repo->addMessage($id, $user, 'user', 'Hi');
		}

		$this->assertSame(['deleted' => 2, 'hadProcessed' => false], $this->repo->deleteAllForUser(self::ALICE));
		$this->assertSame(0, $this->repo->list(self::ALICE, 1, 20)['total']);
		$this->assertNotNull($this->repo->get($b1, self::BOB));
		$this->assertSame(1, $this->rowCount('#__aitiny_messages'));
		$this->assertSame(['deleted' => 0, 'hadProcessed' => false], $this->repo->deleteAllForUser(self::ALICE));
	}

	public function testDeleteAllForUserReportsDreamProcessing(): void
	{
		$this->repo->create(self::ALICE, 'A1');
		$a2  = $this->repo->create(self::ALICE, 'A2');
		$msg = $this->repo->addMessage($a2, self::ALICE, 'user', 'Hi');
		$this->repo->setWatermark($a2, $msg);

		$this->assertSame(['deleted' => 2, 'hadProcessed' => true], $this->repo->deleteAllForUser(self::ALICE));
	}

	public function testRetentionPerUserDeletesTheLeastRecentlyActive(): void
	{
		// Created oldest first, but the oldest one has the newest message.
		$active = $this->repo->create(self::ALICE, 'Old but active');
		$ids    = [];

		foreach (['Stale 1', 'Stale 2', 'Fresh 1', 'Fresh 2'] as $title)
		{
			$this->advance('+1 minute');
			$ids[$title] = $this->repo->create(self::ALICE, $title);
			$this->repo->addMessage($ids[$title], self::ALICE, 'user', 'Hi');
		}

		$this->advance('+1 minute');
		$this->repo->addMessage($active, self::ALICE, 'user', 'Still here');
		$bobs = $this->repo->create(self::BOB, 'Bob');

		$this->assertSame(2, $this->repo->enforceRetention(self::ALICE, 3, 0));

		$titles = array_column($this->repo->list(self::ALICE, 1, 20)['items'], 'title');
		$this->assertEqualsCanonicalizing(['Old but active', 'Fresh 1', 'Fresh 2'], $titles);
		$this->assertSame([], $this->repo->messages($ids['Stale 1'], self::ALICE));
		$this->assertSame(3, $this->rowCount('#__aitiny_messages'));
		$this->assertNotNull($this->repo->get($bobs, self::BOB));
	}

	public function testRetentionSiteWide(): void
	{
		$aliceOld = $this->repo->create(self::ALICE, 'Alice old');
		$this->advance('+1 minute');
		$bobOld = $this->repo->create(self::BOB, 'Bob old');
		$this->advance('+1 minute');
		$aliceNew = $this->repo->create(self::ALICE, 'Alice new');
		$this->advance('+1 minute');
		$bobNew = $this->repo->create(self::BOB, 'Bob new');

		$this->assertSame(2, $this->repo->enforceRetention(self::BOB, 0, 2));

		$this->assertNull($this->repo->get($aliceOld, self::ALICE));
		$this->assertNull($this->repo->get($bobOld, self::BOB));
		$this->assertNotNull($this->repo->get($aliceNew, self::ALICE));
		$this->assertNotNull($this->repo->get($bobNew, self::BOB));
	}

	public function testRetentionPerUserBeforeSiteWide(): void
	{
		foreach (range(1, 4) as $i)
		{
			$this->repo->create(self::BOB, 'Bob ' . $i);
			$this->advance('+1 minute');
		}

		foreach (range(1, 3) as $i)
		{
			$this->repo->create(self::ALICE, 'Alice ' . $i);
			$this->advance('+1 minute');
		}

		// Alice: 3 → 2 (Alice 1 goes). Site: 6 → 5 (Bob 1 goes).
		$this->assertSame(2, $this->repo->enforceRetention(self::ALICE, 2, 5));
		$this->assertSame(['Alice 3', 'Alice 2'], array_column($this->repo->list(self::ALICE, 1, 20)['items'], 'title'));
		$this->assertSame(
			['Bob 4', 'Bob 3', 'Bob 2'], array_column($this->repo->list(self::BOB, 1, 20)['items'], 'title')
		);
	}

	public function testRetentionWithNoLimitsOrUnderTheLimits(): void
	{
		foreach (range(1, 3) as $i)
		{
			$this->repo->create(self::ALICE, 'Chat ' . $i);
		}

		$this->assertSame(0, $this->repo->enforceRetention(self::ALICE, 0, 0));
		$this->assertSame(0, $this->repo->enforceRetention(self::ALICE, 3, 3));
		$this->assertSame(3, $this->repo->list(self::ALICE, 1, 20)['total']);
	}

	public function testTruncateAndHasAny(): void
	{
		$this->assertFalse($this->repo->hasAny());

		$id = $this->repo->create(self::ALICE, 'Chat');
		$this->repo->addMessage($id, self::ALICE, 'user', 'Hi');

		$this->assertTrue($this->repo->hasAny());

		$this->repo->truncate();

		$this->assertFalse($this->repo->hasAny());
		$this->assertSame(0, $this->rowCount('#__aitiny_messages'));
	}

	public function testHasAnyFindsOrphanMessages(): void
	{
		$this->db->setQuery(
			"INSERT INTO jos_aitiny_messages (conversation_id, role, content, attachments, created)"
			. " VALUES (999, 'user', 'x', '[]', '2026-01-01 00:00:00')"
		)->execute();

		$this->assertTrue($this->repo->hasAny());
	}

	public function testWatermarkOnlyMovesForward(): void
	{
		$id = $this->repo->create(self::ALICE, 'Chat');

		$this->repo->setWatermark($id, 10);
		$this->repo->setWatermark($id, 5);

		$this->assertSame(10, $this->repo->get($id, self::ALICE)->dream_watermark);
	}

	public function testDirtyConversationsHonourIdleTimeAndWatermark(): void
	{
		// 12:00 processed: one message, watermark at it.
		$processed = $this->repo->create(self::ALICE, 'Processed');
		$msg       = $this->repo->addMessage($processed, self::ALICE, 'user', 'Old news');
		$this->repo->setWatermark($processed, $msg);

		// 12:01 dirty and idle.
		$this->advance('+1 minute');
		$idle = $this->repo->create(self::ALICE, 'Idle');
		$this->repo->addMessage($idle, self::ALICE, 'user', 'Hi');

		// 12:02 no messages at all.
		$this->advance('+1 minute');
		$this->repo->create(self::ALICE, 'Empty');

		// 12:03 Bob's dirty conversation.
		$this->advance('+1 minute');
		$bobs = $this->repo->create(self::BOB, 'Bob');
		$this->repo->addMessage($bobs, self::BOB, 'user', 'Hi');

		// 12:30 dirty, but still active.
		$this->setNow('2026-01-15 12:30:00');
		$active = $this->repo->create(self::ALICE, 'Active');
		$this->repo->addMessage($active, self::ALICE, 'user', 'Typing');

		$idleBefore = new \DateTimeImmutable('2026-01-15 12:30:00', new \DateTimeZone('UTC'));

		$this->assertSame([$idle], array_column($this->repo->dirtyConversations(self::ALICE, $idleBefore, 10), 'id'));

		// A new message after the watermark makes the processed conversation dirty again; it is older, so it's first.
		$this->db->setQuery(
			"UPDATE jos_aitiny_conversations SET modified = '2026-01-15 11:00:00' WHERE id = " . $processed
		)->execute();
		$this->db->setQuery(
			"INSERT INTO jos_aitiny_messages (conversation_id, role, content, attachments, created)"
			. " VALUES (" . $processed . ", 'user', 'More', '[]', '2026-01-15 11:00:00')"
		)->execute();

		$dirty = $this->repo->dirtyConversations(self::ALICE, $idleBefore, 10);

		$this->assertSame([$processed, $idle], array_column($dirty, 'id'));
		$this->assertSame([$processed], array_column($this->repo->dirtyConversations(self::ALICE, $idleBefore, 1), 'id'));
		$this->assertSame($msg, $dirty[0]->dream_watermark);
	}

	public function testUsersWithDirtyConversations(): void
	{
		$carol = 103;

		// Bob's oldest dirty conversation is older than Alice's.
		$alice = $this->repo->create(self::ALICE, 'Alice');
		$this->advance('+1 minute');
		$this->repo->addMessage($alice, self::ALICE, 'user', 'Hi');
		$alice2 = $this->repo->create(self::ALICE, 'Alice 2');
		$this->repo->addMessage($alice2, self::ALICE, 'user', 'Hi');

		$bob = $this->repo->create(self::BOB, 'Bob');
		$this->repo->addMessage($bob, self::BOB, 'user', 'Hi');
		$this->db->setQuery("UPDATE jos_aitiny_conversations SET modified = '2026-01-15 11:00:00' WHERE id = " . $bob)
			->execute();

		// Carol is fully processed.
		$carols = $this->repo->create($carol, 'Carol');
		$this->repo->setWatermark($carols, $this->repo->addMessage($carols, $carol, 'user', 'Hi'));

		$idleBefore = new \DateTimeImmutable('2026-01-15 13:00:00', new \DateTimeZone('UTC'));

		$this->assertSame([self::BOB, self::ALICE], $this->repo->usersWithDirtyConversations($idleBefore, 10));
		$this->assertSame([self::BOB], $this->repo->usersWithDirtyConversations($idleBefore, 1));
		$this->assertSame(
			[self::BOB],
			$this->repo->usersWithDirtyConversations(new \DateTimeImmutable('2026-01-15 12:00:00+00:00'), 10)
		);
	}

	public function testMessagesAfterAndBefore(): void
	{
		$id  = $this->repo->create(self::ALICE, 'Chat');
		$ids = [];

		foreach (range(1, 6) as $i)
		{
			$ids[$i] = $this->repo->addMessage($id, self::ALICE, $i % 2 ? 'user' : 'assistant', 'Message ' . $i);
		}

		$this->assertSame(
			['Message 3', 'Message 4'], array_column($this->repo->messagesAfter($id, $ids[2], 2), 'content')
		);
		$this->assertSame(
			['Message 3', 'Message 4', 'Message 5', 'Message 6'],
			array_column($this->repo->messagesAfter($id, $ids[2], 30), 'content')
		);
		$this->assertSame(
			['Message 3', 'Message 4'], array_column($this->repo->messagesBefore($id, $ids[5], 2), 'content')
		);
		$this->assertSame([], $this->repo->messagesBefore($id, $ids[1], 2));
		$this->assertSame([], $this->repo->messagesAfter($id + 1, 0, 10));
	}

	public function testExportForUser(): void
	{
		$first = $this->repo->create(self::ALICE, 'First');
		$this->repo->addMessage($first, self::ALICE, 'user', 'Q1');
		$this->repo->addMessage($first, self::ALICE, 'assistant', 'A1');
		$this->advance('+1 minute');
		$second = $this->repo->create(self::ALICE, 'Second');
		$bobs   = $this->repo->create(self::BOB, 'Bob');
		$this->repo->addMessage($bobs, self::BOB, 'user', 'Bob secret');

		$export = $this->repo->exportForUser(self::ALICE);

		$this->assertSame([$first, $second], array_column($export, 'id'));
		$this->assertSame(['Q1', 'A1'], array_column($export[0]->messages, 'content'));
		$this->assertSame([], $export[1]->messages);
		$this->assertSame([], $this->repo->exportForUser(999));
	}
}
