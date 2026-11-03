<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every AI-calling AJAX task refuses requests without the anti-CSRF token, and refuses users below the feature's
 * access level (all features default to Super Users). The refusal is recognised by its exact message: a provider
 * error is not a refusal. The control test proves a permitted request gets past these checks.
 */
final class AjaxAccessTest extends AbstractE2ETestCase
{
	public static function tasks(): array
	{
		return [
			'generate'    => ['generate', ['useCase' => 'gen', 'prompt' => 'Say OK']],
			'proxy'       => ['proxy', ['useCase' => 'gen', 'prompt' => 'Say OK']],
			'altgen'      => ['altgen', ['prompt' => ['An article about lighthouses']]],
			'metagen'     => ['metagen', ['prompt' => ['An article about lighthouses']]],
			'imageprompt' => ['imageprompt', ['title' => 'Lighthouses', 'article' => 'An article about lighthouses']],
		];
	}

	#[DataProvider('tasks')]
	public function testRefusedWithoutToken(string $task, array $fields): void
	{
		$reply = self::ajax(self::adminBrowser(), $task, $fields, true, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A $task request without a token");
	}

	#[DataProvider('tasks')]
	public function testRefusedBelowAccessLevel(string $task, array $fields): void
	{
		$reply = self::ajax(self::frontendBrowser(), $task, $fields, false);

		self::assertRefused($reply, self::REFUSED_NO_ACCESS, "A $task request from a Registered user");
	}

	public function testModelsRefusedWithoutToken(): void
	{
		$reply = self::ajax(self::adminBrowser(), 'models', ['service' => 'OpenAI', 'apikey' => 'x'], true, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, 'A models request without a token');
	}

	public function testModelsRefusedWithoutPluginEditPermission(): void
	{
		$reply = self::ajax(self::frontendBrowser(), 'models', ['service' => 'OpenAI', 'apikey' => 'x'], false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, 'A models request from a Registered user');
	}

	/**
	 * Control: the same kind of request, from a permitted user with a token, is answered by the AI. Without this, a
	 * broken request shape would make every refusal test above pass for the wrong reason.
	 */
	public function testAdminPassesAccessCheck(): void
	{
		self::useProvider('minimax');

		$reply = self::ajax(self::adminBrowser(), 'generate', ['useCase' => 'gen', 'prompt' => 'Reply with the single word OK.'], true);

		$this->assertTrue($reply['success'] ?? null, 'A permitted generate request failed: ' . ($reply['message'] ?? ''));
		$this->assertNotEmpty($reply['data'] ?? null);
	}
}
