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
 * Every op of the AI overlay's AJAX tasks (sidecarAsk, sidecarConversations, sidecarImage, sidecarMemory) is for
 * logged-in backend users with the anti-CSRF token only: guests, requests without the token, requests through the
 * site application (even a Super User's) and Registered users are refused. Unknown ops are bad requests.
 *
 * Refusals are recognised by their exact message. The Custom service points at the echo stub and the image service
 * has an invalid key, so a request which wrongly got through costs nothing. The control test proves a Super User with
 * the token gets past the checks of every op.
 */
final class SidecarAccessTest extends SidecarTestCase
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

	#[DataProvider('operations')]
	public function testBackendGuestRefused(string $task, string $op, array $fields): void
	{
		$reply = self::sidecar(self::browser(), $task, $op, $fields, true);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A backend $task/$op request from a guest");
	}

	#[DataProvider('operations')]
	public function testFrontendGuestRefused(string $task, string $op, array $fields): void
	{
		$reply = self::sidecar(self::browser(), $task, $op, $fields, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A frontend $task/$op request from a guest");
	}

	#[DataProvider('operations')]
	public function testRefusedWithoutToken(string $task, string $op, array $fields): void
	{
		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields, true, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A $task/$op request without a token");
	}

	/**
	 * The overlay is a backend feature: the site application refuses it even to a Super User.
	 */
	#[DataProvider('operations')]
	public function testFrontendSuperUserRefused(string $task, string $op, array $fields): void
	{
		$browser = self::browser();
		$browser->login(self::config()['admin']['username'], self::config()['admin']['password'], false);

		$reply = self::sidecar($browser, $task, $op, $fields, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A $task/$op request through the site application");
	}

	/**
	 * A Registered user cannot log in to the backend; through the site they are refused like everyone else.
	 */
	#[DataProvider('operations')]
	public function testRegisteredUserRefused(string $task, string $op, array $fields): void
	{
		$reply = self::sidecar(self::frontendBrowser(), $task, $op, $fields, false);

		self::assertRefused($reply, self::REFUSED_NO_TOKEN, "A $task/$op request from a Registered user");
	}

	public static function tasks(): array
	{
		$tasks = [];

		foreach (array_keys(self::OPS) as $task)
		{
			$tasks[$task . ' unknown op'] = [$task, 'bogus'];
			$tasks[$task . ' no op']      = [$task, ''];
		}

		return $tasks;
	}

	#[DataProvider('tasks')]
	public function testUnknownOpIsBadRequest(string $task, string $op): void
	{
		$reply = self::sidecar(self::adminBrowser(), $task, $op);

		self::assertRefused(
			$reply, $task === 'sidecarImage' ? self::IMAGE_BAD_OP : self::BAD_REQUEST, "The $task op “{$op}”"
		);
	}

	/**
	 * Control: a Super User with the token gets past every op's request and access checks. What stops each request
	 * afterwards (a missing conversation, a bad image token, the invalid image key) is not a refusal.
	 */
	#[DataProvider('operations')]
	public function testSuperUserPassesAccessChecks(string $task, string $op, array $fields): void
	{
		$reply = self::sidecar(self::adminBrowser(), $task, $op, $fields);

		$this->assertNotSame(self::REFUSED_NO_TOKEN, $reply['message'] ?? null, "A Super User was refused $task/$op");
		$this->assertNotSame(self::REFUSED_SIDECAR, $reply['message'] ?? null, "A Super User was refused $task/$op");
		$this->assertNotSame(self::REFUSED_NO_ACCESS, $reply['message'] ?? null, "A Super User was refused $task/$op");
		$this->assertNotSame(self::BAD_REQUEST, $reply['message'] ?? null, "The control request for $task/$op is malformed");
		$this->assertNotSame(self::IMAGE_BAD_OP, $reply['message'] ?? null, "The control request for $task/$op is malformed");
	}
}
