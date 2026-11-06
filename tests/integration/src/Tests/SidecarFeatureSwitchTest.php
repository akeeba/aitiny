<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The overlay's tasks honour its options, the user groups and the user's own AI Preferences: a feature which is off
 * refuses even a Super User with the token, and the features left on keep working.
 *
 * The options change in the database; every request comes from a browser logged in afterwards, because a session
 * keeps the user object (and its AI Preferences) it started with. Text replies come from the echo stub; the image
 * service has an invalid key. No AI provider is called.
 */
final class SidecarFeatureSwitchTest extends SidecarTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->useEchoStub();
		self::docker()->mergePluginParams(
			['image_service' => 'OpenAI', 'image_apikey' => 'invalid-key-for-the-access-test', 'image_model' => 'gpt-image-2']
		);
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(['image_service' => 'Gemini', 'image_apikey' => '', 'image_model' => '']);

		parent::tearDown();
	}

	public static function operations(): array
	{
		return self::allOperations();
	}

	/**
	 * With the overlay disabled, every op of every task is refused. The memory task would also let a user who still
	 * has a memory file reset it; this one has none.
	 */
	#[DataProvider('operations')]
	public function testOverlayDisabledRefusesEverything(string $task, string $op, array $fields): void
	{
		self::docker()->mergePluginParams(['sidecar_enabled' => 0]);
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::accessRefusal($task), "$task/$op with the AI overlay disabled");
	}

	/**
	 * The user's own "Use the AI overlay: No" works like the option.
	 */
	#[DataProvider('operations')]
	public function testOverlayPreferenceOffRefusesEverything(string $task, string $op, array $fields): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_overlay', '0');
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::accessRefusal($task), "$task/$op with the user's AI overlay preference off");
	}

	/**
	 * A user group denied the overlay is refused, even Super Users.
	 */
	#[DataProvider('operations')]
	public function testDeniedGroupRefusesEverything(string $task, string $op, array $fields): void
	{
		self::docker()->mergePluginParams(['sidecar_groups_deny' => [8]]);
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::accessRefusal($task), "$task/$op with Super Users denied the AI overlay");
	}

	/**
	 * The ops which need saved conversations. A conversation ID of 0 means "not saved", which is allowed.
	 */
	public static function savingOperations(): array
	{
		$saved = ['conversation_id' => self::MISSING_ID];

		return [
			'sidecarAsk send'                   => ['sidecarAsk', 'send', ['message' => 'Hello'] + $saved],
			'sidecarAsk reply (saved)'          => ['sidecarAsk', 'reply', $saved],
			'sidecarAsk saveReply'              => ['sidecarAsk', 'saveReply', ['content' => 'Hello'] + $saved],
			'sidecarAsk title (saved)'          => ['sidecarAsk', 'title', $saved],
			'sidecarAsk setOptions'             => ['sidecarAsk', 'setOptions', ['model' => 'echo'] + $saved],
			'sidecarConversations list'         => ['sidecarConversations', 'list', []],
			'sidecarConversations load'         => ['sidecarConversations', 'load', ['id' => self::MISSING_ID]],
			'sidecarConversations delete'       => ['sidecarConversations', 'delete', ['id' => self::MISSING_ID]],
			'sidecarConversations deleteAll'    => ['sidecarConversations', 'deleteAll', []],
			'sidecarConversations rename'       => ['sidecarConversations', 'rename', ['id' => self::MISSING_ID, 'title' => 'T']],
			'sidecarConversations setCurrent 1' => ['sidecarConversations', 'setCurrent', ['id' => self::MISSING_ID]],
		];
	}

	#[DataProvider('savingOperations')]
	public function testSavingDisabledRefusesSavedConversations(string $task, string $op, array $fields): void
	{
		self::docker()->mergePluginParams(['conversations_save' => 0]);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::REFUSED_SIDECAR, "$task/$op with Save conversations disabled");
	}

	#[DataProvider('savingOperations')]
	public function testSavingPreferenceOffRefusesSavedConversations(string $task, string $op, array $fields): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_save', '0');

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::REFUSED_SIDECAR, "$task/$op with the user's Save conversations preference off");
	}

	/**
	 * Without saving, a conversation lives in the page: replies and titles still work, and nothing is stored.
	 */
	public function testSavingDisabledStillAnswers(): void
	{
		self::docker()->mergePluginParams(['conversations_save' => 0]);

		$browser = self::adminBrowser();
		$message = 'Unsaved question ' . self::uniqueWord('w');
		$context = json_encode([['role' => 'user', 'message' => 'Earlier question'], ['role' => 'assistant', 'message' => 'Earlier answer']]);

		$reply = self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'reply', ['conversation_id' => 0, 'message' => $message, 'context' => $context]),
			'An unsaved reply'
		);

		$this->assertIsArray($reply);
		$this->assertStringContainsString($message, (string) ($reply['reply'] ?? ''), 'The message did not reach the AI service');
		$this->assertNull($reply['message_id'] ?? null, 'An unsaved reply was stored');

		$title = self::succeeded(self::sidecar($browser, 'sidecarAsk', 'title', ['message' => $message]), 'An unsaved title');

		$this->assertNotSame('', trim((string) ($title['title'] ?? '')), 'No title for an unsaved conversation');

		self::succeeded(self::sidecar($browser, 'sidecarConversations', 'setCurrent', ['id' => 0]), 'Starting a new unsaved conversation');

		$this->assertSame(0, self::countRows('#__aitiny_conversations', 'user_id = ' . self::ADMIN_ID), 'A conversation was saved');
	}

	public static function imageOperations(): array
	{
		return array_filter(self::allOperations(), fn(array $operation) => $operation[0] === 'sidecarImage');
	}

	/**
	 * The Image tab follows the AI Image feature's "show" option, like the editor's image task (ImageAccessTest).
	 */
	#[DataProvider('imageOperations')]
	public function testImageFeatureOffRefusesImageTab(string $task, string $op, array $fields): void
	{
		self::docker()->mergePluginParams(['image_show' => 0]);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::REFUSED_NO_ACCESS, "$task/$op with the image feature off");
	}

	/**
	 * With images off, Ask still works.
	 */
	public function testImageFeatureOffKeepsAsk(): void
	{
		self::docker()->mergePluginParams(['image_show' => 0]);

		$options = self::succeeded(self::sidecar(self::adminBrowser(), 'sidecarAsk', 'options'), 'The Ask options with images off');

		$this->assertNotEmpty($options['tones'] ?? null, 'The Ask options carry no tones of voice');
	}

	public static function askOperations(): array
	{
		return array_filter(
			self::allOperations(), fn(array $operation) => in_array($operation[0], ['sidecarAsk', 'sidecarMemory'], true)
		) + ['sidecarConversations list' => ['sidecarConversations', 'list', []]];
	}

	/**
	 * Ask, saved conversations and the memory file all use the Custom action: with it off they are refused.
	 */
	#[DataProvider('askOperations')]
	public function testCustomActionOffRefusesAsk(string $task, string $op, array $fields): void
	{
		self::docker()->mergePluginParams(['custom_show' => 0]);
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		self::assertRefused($reply, self::REFUSED_SIDECAR, "$task/$op with the Custom action off");
	}

	/**
	 * With the Custom action off the overlay still offers images: the image task gets past its access checks and
	 * stops at the missing prompt.
	 */
	public function testCustomActionOffKeepsImages(): void
	{
		self::docker()->mergePluginParams(['custom_show' => 0]);

		$reply = self::sidecar(self::adminBrowser(), 'sidecarImage', 'generate', ['prompt' => '']);

		self::assertRefused($reply, self::IMAGE_NO_PROMPT, 'An image request without a prompt, with the Custom action off');
	}

	/**
	 * Memory disabled: no fresh memory file for a user without one.
	 */
	public function testMemoryDisabledRefusesSeed(): void
	{
		self::docker()->mergePluginParams(['memory_enabled' => 0]);
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), 'sidecarMemory', 'seed');

		self::assertRefused($reply, self::REFUSED_SIDECAR, 'A memory seed with Memory disabled');
	}

	public function testMemoryPreferenceOffRefusesSeed(): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_memory', '0');
		self::deleteMemory(self::ADMIN_ID);

		$reply = self::sidecar(self::adminBrowser(), 'sidecarMemory', 'seed');

		self::assertRefused($reply, self::REFUSED_SIDECAR, "A memory seed with the user's Memory preference off");
	}
}
