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
			// The task name's case matters: it names the handler's class file, ImagePrompt.php.
			'imageprompt' => ['imagePrompt', ['title' => 'Lighthouses', 'article' => 'An article about lighthouses']],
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

	/**
	 * A guest holds a valid anti-CSRF token (the login form has one), so only the access level stops them. Joomla's
	 * com_ajax has its own refusal of backend guests (from 5.4.4 and 6.0.4), which AITiny opts out of so that every
	 * supported Joomla version behaves the same: this is AITiny's refusal, not Joomla's.
	 */
	#[DataProvider('tasks')]
	public function testBackendGuestRefused(string $task, array $fields): void
	{
		$reply = self::ajax(self::browser(), $task, $fields, true);

		self::assertRefused($reply, self::REFUSED_NO_ACCESS, "A backend $task request from a guest");
	}

	/**
	 * The empty "- Use Plugin Access -" option means Super Users only, not "anyone the plugin itself admits".
	 */
	public static function emptyLevelTasks(): array
	{
		$tasks = self::tasks();

		return [
			'generate'    => [...$tasks['generate'], 'gen_accesslevel'],
			'proxy'       => [...$tasks['proxy'], 'gen_accesslevel'],
			'altgen'      => [...$tasks['altgen'], 'alt_accesslevel'],
			'metagen'     => [...$tasks['metagen'], 'metagen_accesslevel'],
			'imageprompt' => [...$tasks['imageprompt'], 'custom_accesslevel'],
		];
	}

	#[DataProvider('emptyLevelTasks')]
	public function testRefusedBelowEmptyAccessLevel(string $task, array $fields, string $param): void
	{
		try
		{
			self::docker()->mergePluginParams([$param => '']);

			$reply = self::ajax(self::frontendBrowser(), $task, $fields, false);
		}
		finally
		{
			self::docker()->mergePluginParams([$param => 6]);
		}

		self::assertRefused($reply, self::REFUSED_NO_ACCESS, "A $task request from a Registered user with an empty access level");
	}

	/**
	 * Control: a Super User gets a reply, from the dummy text service (free), so the refusals above are the access
	 * checks' and not some other failure.
	 */
	#[DataProvider('emptyLevelTasks')]
	public function testSuperUserPassesEmptyAccessLevel(string $task, array $fields, string $param): void
	{
		if ($task === 'proxy')
		{
			// The proxy task streams its reply instead of answering with com_ajax JSON.
			$this->markTestSkipped('The proxy task does not answer with JSON.');
		}

		try
		{
			self::useTextDummy();
			self::docker()->mergePluginParams([$param => '']);

			$reply = self::ajax(self::adminBrowser(), $task, $fields, true);
		}
		finally
		{
			self::docker()->mergePluginParams([$param => 6]);
			self::removeDummies();
		}

		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, "A Super User was refused $task");
		$this->assertNotSame(self::REFUSED_NO_TOKEN, $reply['message'] ?? null, "A Super User was refused $task");
		$this->assertTrue($reply['success'] ?? null, "A Super User got no $task reply: " . self::redactedMessage($reply));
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

	public function testModelsRefusedForBackendGuest(): void
	{
		$reply = self::ajax(self::browser(), 'models', ['service' => 'OpenAI', 'apikey' => 'x'], true);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, 'A backend models request from a guest');
	}

	/**
	 * Control: a Super User gets past the access checks of the models task. The invalid API key makes OpenAI refuse
	 * it (or return an empty list), which is not one of AITiny's refusals, and costs nothing.
	 */
	public function testModelsAdminPassesAccessCheck(): void
	{
		$reply = self::ajax(self::adminBrowser(), 'models', ['service' => 'OpenAI', 'apikey' => 'invalid-key-for-the-control-test'], true);

		$this->assertNotSame(self::REFUSED_NO_TOKEN, $reply['message'] ?? null, 'A Super User was refused the models task');
		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, 'A Super User was refused the models task');
	}

	/**
	 * A task naming a class which is not a usable handler (here the abstract base class) is refused with AITiny's
	 * "invalid task" error, not a PHP fatal error from trying to instantiate it (gh-45).
	 */
	public function testNonHandlerTaskIsRefused(): void
	{
		$reply = self::ajax(self::adminBrowser(), 'abstractHandler', [], true);

		self::assertRefused($reply, 'Invalid AITiny task requested: “abstractHandler”', 'The abstractHandler task');
	}

	public static function controlTasks(): array
	{
		$tasks = self::tasks();

		// The proxy task streams its reply instead of answering with com_ajax JSON; generate shares its checks.
		unset($tasks['proxy']);

		return $tasks;
	}

	/**
	 * Control for every refusal row above: a Super User with a token gets past the token, "show" and access level
	 * checks, and is stopped by the provider instead (an invalid API key, so the control costs nothing). Without
	 * this, a request which fails for another reason with the same message (a wrong use case resolves to "not
	 * shown") would let a refusal test pass.
	 */
	#[DataProvider('controlTasks')]
	public function testSuperUserPassesAccessChecks(string $task, array $fields): void
	{
		self::docker()->mergePluginParams(['service' => 'OpenAI', 'apikey' => 'invalid-key-for-the-control-test', 'model' => 'gpt-5.4-nano']);

		try
		{
			$reply = self::ajax(self::adminBrowser(), $task, $fields, true);
		}
		finally
		{
			self::useProvider('minimax');
		}

		$this->assertFalse($reply['success'] ?? null, "The $task control succeeded with an invalid API key");
		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, "A Super User was refused $task");
		$this->assertNotSame(self::REFUSED_NO_TOKEN, $reply['message'] ?? null, "A Super User was refused $task");
	}

	/**
	 * Control: the same kind of request, from a permitted user with a token, is answered by the AI. Without this, a
	 * broken request shape would make every refusal test above pass for the wrong reason.
	 */
	public function testAdminPassesAccessCheck(): void
	{
		self::useProvider('minimax');

		$reply = self::ajax(self::adminBrowser(), 'generate', ['useCase' => 'gen', 'prompt' => 'Reply with the single word OK.'], true);

		$this->assertTrue($reply['success'] ?? null, 'A permitted generate request failed: ' . self::redactedMessage($reply));
		$this->assertNotEmpty($reply['data'] ?? null);
	}
}
