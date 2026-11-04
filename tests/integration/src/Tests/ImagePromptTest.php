<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * "Generate image prompt from article" sends the AI the article as written (gh-44).
 *
 * The Custom service points at docker/fixtures/echo-ai.php, an OpenAI-compatible endpoint which replies with the user
 * message it received, so the test sees exactly what AITiny sent. No AI provider is called.
 */
final class ImagePromptTest extends AbstractE2ETestCase
{
	private const STUB = 'echo-ai.php';

	private string $stubPath;

	protected function setUp(): void
	{
		parent::setUp();

		$this->stubPath = self::config()['docker'] . '/www/' . self::STUB;

		copy(__DIR__ . '/../../docker/fixtures/' . self::STUB, $this->stubPath);

		// The web container serves the site to the php container, which runs AITiny, as http://web/.
		self::docker()->mergePluginParams(
			[
				'service'   => 'Custom',
				'endpoint'  => 'http://web/' . self::STUB . '/',
				'apikey'    => 'not-a-real-key',
				'model'     => 'echo',
				'try_start' => 0,
			]
		);
	}

	protected function tearDown(): void
	{
		self::useProvider('minimax');

		@unlink($this->stubPath);

		parent::tearDown();
	}

	public function testArticleTextReachesTheAiVerbatim(): void
	{
		$title   = 'Lighthouses, old & new';
		$article = 'The keeper climbed 217 steps, every night: rain or shine! Would you? (I would not.)';

		$reply = self::ajax(self::adminBrowser(), 'imageprompt', ['title' => $title, 'article' => $article], true);

		$this->assertTrue($reply['success'] ?? null, 'The imageprompt request failed: ' . self::redactedMessage($reply));

		$sent = $reply['data'][0] ?? null;

		$this->assertIsString($sent, 'The imageprompt reply carries no text');
		// Control: the title has always been sent as is. Without it, a broken stub would fail the next assertion too.
		$this->assertStringContainsString($title, $sent, 'The title did not reach the AI service as written');
		$this->assertStringContainsString($article, $sent, 'The article text did not reach the AI service as written');
	}
}
