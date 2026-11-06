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
 * The `sidecarDream` task, Dream's overlay trigger, is deliberately silent: it always answers success with an empty
 * result, so it is not in SidecarAccessTest's refusal table. These tests check that it does nothing at all for guests,
 * requests without the anti-CSRF token, requests through the site application (even a Super User's) and Registered
 * users: no Dream state, no memory file, and the conversation is not marked as processed.
 *
 * Dream is on, triggered by the overlay, and the Super User has an idle conversation Dream would process. The Custom
 * service points at the echo stub, so a step which wrongly ran costs nothing. The control test proves a Super User with
 * the token does run a step.
 */
final class SidecarDreamTest extends SidecarTestCase
{
	private int $conversationId = 0;

	protected function setUp(): void
	{
		parent::setUp();

		$this->useEchoStub();
		self::docker()->mergePluginParams(
			[
				'dream_enabled'  => 1,
				'dream_trigger'  => 'overlay',
				'dream_cooldown' => 15,
				'dream_idle'     => 60,
				'dream_service'  => '',
				'dream_model'    => '',
			]
		);
		self::deleteDreamState();

		// An idle conversation (last message two hours ago) with a message Dream has not processed.
		$rows = self::docker()->sql(
			'INSERT INTO #__aitiny_conversations (user_id, title, options, created, modified, dream_watermark) VALUES ('
			. self::ADMIN_ID . ", 'Dream E2E', '{}', UTC_TIMESTAMP() - INTERVAL 2 HOUR, UTC_TIMESTAMP() - INTERVAL 2 HOUR, 0);\n"
			. "SET @conversation = LAST_INSERT_ID();\n"
			. 'INSERT INTO #__aitiny_messages (conversation_id, role, content, attachments, created) VALUES '
			. "(@conversation, 'user', 'I always write in British English.', '', UTC_TIMESTAMP() - INTERVAL 2 HOUR);\n"
			. 'SELECT @conversation;'
		);

		$this->conversationId = (int) ($rows[0][0] ?? 0);

		$this->assertGreaterThan(0, $this->conversationId, 'Could not create the test conversation');
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(['dream_service' => '', 'dream_model' => '']);
		self::deleteDreamState();

		parent::tearDown();
	}

	/**
	 * Every context the task must ignore: [browser factory, backend?, with token?].
	 */
	public static function refusedContexts(): array
	{
		return [
			'backend guest'                 => ['guest', true, true],
			'frontend guest'                => ['guest', false, true],
			'Super User without the token'  => ['admin', true, false],
			'Super User, site application'  => ['adminSite', false, true],
			'Registered user'               => ['registered', false, true],
		];
	}

	#[DataProvider('refusedContexts')]
	public function testRefusedContextsDoNothing(string $who, bool $backend, bool $withToken): void
	{
		$reply = self::sidecar(self::browserFor($who), 'sidecarDream', 'step', [], $backend, $withToken);

		$this->assertSame([], self::succeeded($reply, 'sidecarDream (' . $who . ')'), 'sidecarDream returned a result');
		$this->assertSame(0, self::countRows('#__aitiny_dream_state', '1 = 1'), 'A Dream state row was created');
		$this->assertSame(0, self::countRows('#__aitiny_memory', 'user_id = ' . self::ADMIN_ID), 'A memory file was created');
		$this->assertSame(0, $this->watermark(), 'The conversation was marked as processed');
	}

	public function testNothingHappensWhileDreamIsOff(): void
	{
		self::docker()->mergePluginParams(['dream_enabled' => 0]);

		$reply = self::sidecar(self::adminBrowser(), 'sidecarDream', 'step');

		$this->assertSame([], self::succeeded($reply, 'sidecarDream'), 'sidecarDream returned a result');
		$this->assertSame(0, self::countRows('#__aitiny_dream_state', '1 = 1'), 'A Dream state row was created');
		$this->assertSame(0, $this->watermark(), 'The conversation was marked as processed');
	}

	public function testNothingHappensWithoutADreamModelForADifferentService(): void
	{
		self::docker()->mergePluginParams(['dream_service' => 'OpenAI', 'dream_model' => '']);

		$reply = self::sidecar(self::adminBrowser(), 'sidecarDream', 'step');

		$this->assertSame([], self::succeeded($reply, 'sidecarDream'), 'sidecarDream returned a result');
		$this->assertSame(0, $this->watermark(), 'The conversation was marked as processed');
	}

	/**
	 * Control: a Super User with the token, in the backend, runs a step. Its outcome (the echo stub's "rewrite" may be
	 * rejected) does not matter; the step itself is recorded.
	 */
	public function testSuperUserRunsAStep(): void
	{
		$reply = self::sidecar(self::adminBrowser(), 'sidecarDream', 'step');

		$this->assertSame([], self::succeeded($reply, 'sidecarDream'), 'sidecarDream returned a result');
		$this->assertSame(1, self::countRows('#__aitiny_dream_state', 'user_id = ' . self::ADMIN_ID . ' AND last_run IS NOT NULL'), 'No Dream step ran');
		$this->assertSame(0, self::countRows('#__aitiny_dream_state', 'lock_until IS NOT NULL'), 'The Dream lock was not released');
		$this->assertGreaterThan(0, $this->watermark(), 'The conversation was not marked as processed');
	}

	private static function browserFor(string $who): Browser
	{
		switch ($who)
		{
			case 'admin':
				return self::adminBrowser();

			case 'adminSite':
				$browser = self::browser();
				$browser->login(self::config()['admin']['username'], self::config()['admin']['password'], false);

				return $browser;

			case 'registered':
				return self::frontendBrowser();

			default:
				return self::browser();
		}
	}

	private function watermark(): int
	{
		return (int) (self::docker()->sql(
			'SELECT dream_watermark FROM #__aitiny_conversations WHERE id = ' . $this->conversationId
		)[0][0] ?? -1);
	}

	private static function deleteDreamState(): void
	{
		self::docker()->sql('DELETE FROM #__aitiny_dream_state');
	}
}
