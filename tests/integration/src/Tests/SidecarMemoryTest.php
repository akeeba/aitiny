<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;

/**
 * The memory file: created on the first question asked in the AI overlay, and offered afresh by the profile's Reset
 * button (sidecarMemory, op seed), which saves nothing by itself.
 *
 * The Custom service points at the echo stub: no AI provider is called.
 */
final class SidecarMemoryTest extends SidecarTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->useEchoStub();
	}

	public function testSeedIsAFreshMemoryFileWhichIsNotSaved(): void
	{
		$name = self::docker()->sql('SELECT name FROM #__users WHERE id = ' . self::ADMIN_ID)[0][0];

		$seed = self::succeeded(self::sidecar(self::adminBrowser(), 'sidecarMemory', 'seed'), 'A memory seed');

		$this->assertIsString($seed['content'] ?? null);
		$this->assertStringStartsWith("# Memory\n", $seed['content']);
		$this->assertStringContainsString("- Name: $name", $seed['content'], "The seed does not carry the user's name");
		$this->assertSame(0, self::countRows('#__aitiny_memory', 'user_id = ' . self::ADMIN_ID), 'The seed was saved');
	}

	/**
	 * A user who opted out of Memory but still has a memory file may reset it before deleting it.
	 */
	public function testSeedAllowedWithAMemoryFileWhenMemoryIsOffForTheUser(): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_memory', '0');
		self::docker()->sql(
			"INSERT INTO #__aitiny_memory (user_id, content, source, created) VALUES (" . self::ADMIN_ID
			. ", '# Memory\\n\\n- An older memory file', 'user', UTC_TIMESTAMP())"
		);

		$seed = self::succeeded(self::sidecar(self::adminBrowser(), 'sidecarMemory', 'seed'), 'A memory seed with a memory file');

		$this->assertStringStartsWith("# Memory\n", (string) ($seed['content'] ?? ''));
	}

	/**
	 * The first question creates the memory file (a seed); later questions use it.
	 */
	public function testFirstQuestionCreatesTheMemoryFile(): void
	{
		$browser = self::adminBrowser();

		foreach (['First question', 'Second question'] as $message)
		{
			self::succeeded(
				self::sidecar($browser, 'sidecarAsk', 'reply', ['conversation_id' => 0, 'message' => $message]), 'A reply'
			);
		}

		$this->assertSame(
			[['seed']], self::docker()->sql('SELECT source FROM #__aitiny_memory WHERE user_id = ' . self::ADMIN_ID),
			'The first question did not create exactly one memory file'
		);
	}

	public function testNoMemoryFileWhenMemoryIsOffForTheUser(): void
	{
		self::setPreference(self::ADMIN_ID, 'aitiny_memory', '0');

		self::succeeded(
			self::sidecar(self::adminBrowser(), 'sidecarAsk', 'reply', ['conversation_id' => 0, 'message' => 'A question']),
			'A reply'
		);

		$this->assertSame(0, self::countRows('#__aitiny_memory', 'user_id = ' . self::ADMIN_ID), 'A memory file was created');
	}
}
