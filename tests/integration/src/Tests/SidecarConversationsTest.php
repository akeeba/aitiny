<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Browser;
use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Saved conversations of the AI overlay, end to end through the sidecarAsk and sidecarConversations tasks: send,
 * reply, list, search, rename, load, options, title, current conversation, delete, delete all. And nobody can read,
 * change or continue another user's conversation: those requests are answered "not found".
 *
 * The Custom service points at docker/fixtures/echo-ai.php, which replies with the last user message it received, so
 * the replies are known exactly and no AI provider is called.
 */
final class SidecarConversationsTest extends SidecarTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->useEchoStub();
	}

	public function testSavedConversationLifecycle(): void
	{
		$browser = self::adminBrowser();
		$word    = self::uniqueWord('lighthouse');
		$message = "Tell me about the $word keeper.";

		// Send: the message is stored in a new conversation, which becomes the current one.
		$sent = self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'send', ['conversation_id' => 0, 'message' => $message]),
			'Sending the first message'
		);
		$id   = (int) ($sent['conversation_id'] ?? 0);

		$this->assertGreaterThan(0, $id, 'send did not create a conversation');
		$this->assertGreaterThan(0, (int) ($sent['message_id'] ?? 0), 'send did not store the message');

		// Reply: the history comes from the database; the echo stub hands the stored message back.
		$reply = self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'reply', ['conversation_id' => $id]), 'Getting the reply'
		);

		$this->assertStringContainsString($message, (string) ($reply['reply'] ?? ''), 'The stored message did not reach the AI service');
		$this->assertGreaterThan(0, (int) ($reply['message_id'] ?? 0), 'The reply was not stored');

		// A second reply needs a new user message first.
		self::assertRefused(
			self::sidecar($browser, 'sidecarAsk', 'reply', ['conversation_id' => $id]), self::BAD_REQUEST,
			'A reply to a conversation which ends with a reply'
		);

		// List and search (titles and messages).
		$this->assertSame([$id], $this->listIds($browser), 'The new conversation is not listed');
		$this->assertSame([$id], $this->listIds($browser, $word), 'Searching a word of the message does not find it');
		$this->assertSame([], $this->listIds($browser, self::uniqueWord('nothing')), 'A search for nothing found something');

		$list = self::succeeded(self::sidecar($browser, 'sidecarConversations', 'list', []), 'Listing');

		$this->assertSame(1, $list['total'] ?? null);
		$this->assertSame(self::NEW_CONVERSATION, $list['items'][0]['title'] ?? null);
		$this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', (string) ($list['items'][0]['modified'] ?? ''));

		// Rename; the title is searchable.
		$title   = 'Renamed ' . self::uniqueWord('title');
		$renamed = self::succeeded(
			self::sidecar($browser, 'sidecarConversations', 'rename', ['id' => $id, 'title' => "  <b>$title</b>  "]), 'Renaming'
		);

		$this->assertSame($title, $renamed['title'] ?? null, 'The title was not cleaned up and saved');
		$this->assertSame([$id], $this->listIds($browser, $title), 'Searching the new title does not find it');
		self::assertRefused(
			self::sidecar($browser, 'sidecarConversations', 'rename', ['id' => $id, 'title' => '   ']), self::BAD_REQUEST,
			'Renaming to an empty title'
		);

		// Options: model and tone of voice.
		$choices = self::succeeded(self::sidecar($browser, 'sidecarAsk', 'options'), 'Getting the Ask options');
		$tone    = (string) array_key_first($choices['tones'] ?? []);

		$this->assertNotSame('', $tone, 'The Ask options carry no tones of voice');
		self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'setOptions', ['conversation_id' => $id, 'model' => 'echo-two', 'tone' => $tone]),
			'Saving the options'
		);

		// Load: everything as saved.
		$loaded = self::succeeded(self::sidecar($browser, 'sidecarConversations', 'load', ['id' => $id]), 'Loading');

		$this->assertSame($id, $loaded['id'] ?? null);
		$this->assertSame($title, $loaded['title'] ?? null);
		$this->assertSame(['model' => 'echo-two', 'tone' => $tone], $loaded['options'] ?? null);
		$this->assertSame(['user', 'assistant'], array_column($loaded['messages'] ?? [], 'role'));
		$this->assertSame($message, $loaded['messages'][0]['content'] ?? null, 'The message was not stored as sent');
		$this->assertStringContainsString($message, (string) ($loaded['messages'][1]['content'] ?? ''), 'The reply was not stored');

		// Title: generated from the conversation, saved as its title.
		$generated = self::succeeded(self::sidecar($browser, 'sidecarAsk', 'title', ['conversation_id' => $id]), 'Generating a title');
		$newTitle  = (string) ($generated['title'] ?? '');

		$this->assertNotSame('', trim($newTitle), 'The generated title is empty');
		$this->assertSame(
			$newTitle, self::succeeded(self::sidecar($browser, 'sidecarConversations', 'load', ['id' => $id]), 'Reloading')['title'] ?? null,
			'The generated title was not saved'
		);

		// A streamed reply is stored with saveReply, once per user message.
		self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'send', ['conversation_id' => $id, 'message' => 'A second question']),
			'Sending the second message'
		);
		$saved = self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'saveReply', ['conversation_id' => $id, 'content' => 'A streamed answer']),
			'Storing a streamed reply'
		);

		$this->assertGreaterThan(0, (int) ($saved['message_id'] ?? 0));
		self::assertRefused(
			self::sidecar($browser, 'sidecarAsk', 'saveReply', ['conversation_id' => $id, 'content' => 'Again']), self::BAD_REQUEST,
			'Storing a second reply to the same message'
		);
		$this->assertSame(4, self::countRows('#__aitiny_messages', "conversation_id = $id"));

		// The current conversation is in the session, and in the overlay's script options.
		self::succeeded(self::sidecar($browser, 'sidecarConversations', 'setCurrent', ['id' => 0]), 'Starting a new conversation');
		$this->assertSame(0, $this->currentConversation($browser));
		self::succeeded(self::sidecar($browser, 'sidecarConversations', 'setCurrent', ['id' => $id]), 'Making it current');
		$this->assertSame($id, $this->currentConversation($browser));

		// Delete: gone, and no longer the current conversation.
		$deleted = self::succeeded(self::sidecar($browser, 'sidecarConversations', 'delete', ['id' => $id]), 'Deleting');

		$this->assertFalse($deleted['hadProcessed'] ?? null, 'Dream is off, yet the conversation counts as processed');
		self::assertRefused(
			self::sidecar($browser, 'sidecarConversations', 'load', ['id' => $id]), self::NOT_FOUND, 'Loading a deleted conversation'
		);
		self::assertRefused(
			self::sidecar($browser, 'sidecarConversations', 'delete', ['id' => $id]), self::NOT_FOUND, 'Deleting it twice'
		);
		$this->assertSame(0, self::countRows('#__aitiny_messages', "conversation_id = $id"), 'Its messages were left behind');
		$this->assertSame(0, $this->currentConversation($browser), 'The deleted conversation is still the current one');
	}

	public function testDeleteAll(): void
	{
		$browser = self::adminBrowser();
		$ids     = [
			self::createConversation($browser, 'First conversation'),
			self::createConversation($browser, 'Second conversation'),
			self::createConversation($browser, 'Third conversation'),
		];

		$this->assertEqualsCanonicalizing($ids, $this->listIds($browser));

		$result = self::succeeded(self::sidecar($browser, 'sidecarConversations', 'deleteAll'), 'Deleting all conversations');

		$this->assertSame(3, $result['deleted'] ?? null);
		$this->assertSame([], $this->listIds($browser));
		$this->assertSame(0, self::countRows('#__aitiny_messages', 'conversation_id IN (' . implode(',', $ids) . ')'));
		$this->assertSame(0, $this->currentConversation($browser));
	}

	/**
	 * The oldest conversations go when a user has more than the maximum.
	 */
	public function testRetentionKeepsTheNewestConversations(): void
	{
		self::docker()->mergePluginParams(['conversations_max_per_user' => 2]);

		$browser = self::adminBrowser();
		$first   = self::createConversation($browser, 'First');
		$second  = self::createConversation($browser, 'Second');
		$third   = self::createConversation($browser, 'Third');

		$this->assertEqualsCanonicalizing([$second, $third], $this->listIds($browser), 'Retention did not delete the oldest');
		$this->assertSame(0, self::countRows('#__aitiny_messages', "conversation_id = $first"));
	}

	/**
	 * Every op naming a conversation, as another user would try it.
	 */
	public static function foreignOperations(): array
	{
		return [
			'sidecarConversations load'       => ['sidecarConversations', 'load', 'id', []],
			'sidecarConversations rename'     => ['sidecarConversations', 'rename', 'id', ['title' => 'Not yours']],
			'sidecarConversations delete'     => ['sidecarConversations', 'delete', 'id', []],
			'sidecarConversations setCurrent' => ['sidecarConversations', 'setCurrent', 'id', []],
			'sidecarAsk send'                 => ['sidecarAsk', 'send', 'conversation_id', ['message' => 'Not yours']],
			'sidecarAsk reply'                => ['sidecarAsk', 'reply', 'conversation_id', []],
			'sidecarAsk saveReply'            => ['sidecarAsk', 'saveReply', 'conversation_id', ['content' => 'Not yours']],
			'sidecarAsk title'                => ['sidecarAsk', 'title', 'conversation_id', []],
			'sidecarAsk setOptions'           => ['sidecarAsk', 'setOptions', 'conversation_id', ['model' => 'echo']],
		];
	}

	/**
	 * Another user's conversation does not exist, as far as the overlay is concerned: whoever asks for it is told
	 * "not found", and it stays as it was.
	 */
	#[DataProvider('foreignOperations')]
	public function testAnotherUsersConversationIsNotFound(string $task, string $op, string $idField, array $fields): void
	{
		$id = self::createConversation(self::adminBrowser(), 'A private question');

		$reply = self::sidecar(self::otherBrowser(), $task, $op, [$idField => $id] + $fields);

		self::assertRefused($reply, self::NOT_FOUND, "$task/$op on another user's conversation");

		$this->assertSame(
			[[self::NEW_CONVERSATION, '{}', '1']],
			self::docker()->sql(
				"SELECT c.title, c.options, (SELECT COUNT(*) FROM #__aitiny_messages m WHERE m.conversation_id = c.id)"
				. " FROM #__aitiny_conversations c WHERE c.id = $id AND c.user_id = " . self::ADMIN_ID
			),
			"$task/$op changed another user's conversation"
		);
	}

	/**
	 * Control for the test above: the other user can use their own conversations.
	 */
	public function testOtherUserUsesTheirOwnConversations(): void
	{
		$browser = self::otherBrowser();
		$id      = self::createConversation($browser, 'My own question');

		$this->assertSame([$id], $this->listIds($browser));
		$this->assertSame(
			self::NEW_CONVERSATION,
			self::succeeded(self::sidecar($browser, 'sidecarConversations', 'load', ['id' => $id]), 'Loading my own')['title'] ?? null
		);

		// And their list does not show the Super User's conversations.
		self::createConversation(self::adminBrowser(), 'Not for the other user');

		$this->assertSame([$id], $this->listIds($browser), "Another user's conversation is listed");
	}

	/**
	 * The IDs of the conversations the user's list returns (first page), optionally searched.
	 *
	 * @return  int[]
	 */
	private function listIds(Browser $browser, string $search = ''): array
	{
		$list = self::succeeded(
			self::sidecar($browser, 'sidecarConversations', 'list', ['page' => 1, 'limit' => 100, 'search' => $search]),
			'Listing the conversations'
		);

		return array_map(fn(array $item) => (int) $item['id'], $list['items'] ?? []);
	}

	/**
	 * The current conversation the overlay's script options carry on a backend page.
	 */
	private function currentConversation(Browser $browser): int
	{
		$page = $browser->get('administrator/index.php?option=com_content&view=articles');

		$this->assertMatchesRegularExpression(
			'/"currentConversation"\s*:\s*\d+/', $page['body'], 'The AI overlay is not on the page'
		);
		preg_match('/"currentConversation"\s*:\s*(\d+)/', $page['body'], $match);

		return (int) $match[1];
	}
}
