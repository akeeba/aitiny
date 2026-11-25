<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration;

use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Browser;

/**
 * Base class of the AI overlay ("sidecar") E2E tests.
 *
 * The overlay's AJAX tasks run through com_ajax with format=json, which answers every error with HTTP 200 and
 * {success: false, message}. The handlers' HTTP 403 / 400 / 404 codes never reach the client, so the tests tell the
 * refusals apart by their exact (en-GB) messages, like AjaxAccessTest does.
 *
 * Every test starts from the overlay's default options (all features on, Dream off, no streaming) and the users'
 * AI Preferences cleared, and puts them back afterwards. Text replies come from the docker/fixtures/echo-ai.php stub
 * where a test needs one: no AI provider is ever called by these tests.
 */
abstract class SidecarTestCase extends AbstractE2ETestCase
{
	/** The Super User run.sh creates (and renumbers to 1234). */
	protected const ADMIN_ID = 1234;

	/** A second backend Super User, created on first use; the browser specs use the same account. */
	protected const OTHER_USERNAME = 'aitiny-e2e-other';

	/** Not a secret: a throwaway account on a throwaway site, like the Registered user run.sh creates. */
	private const OTHER_PASSWORD = 'Other-Passw0rd-E2E-Admin';

	/** The overlay's tasks and their ops. */
	protected const OPS = [
		'sidecarAsk'           => ['send', 'reply', 'saveReply', 'title', 'options', 'setOptions'],
		'sidecarConversations' => ['list', 'load', 'delete', 'deleteAll', 'rename', 'setCurrent'],
		'sidecarImage'         => ['generate', 'save', 'discard'],
		'sidecarMemory'        => ['seed'],
	];

	/** PLG_SYSTEM_AITINY_SIDECAR_ERR_NO_ACCESS: the overlay's access refusal (HTTP 403). */
	protected const REFUSED_SIDECAR = 'You are not allowed to use this feature of the AI Assistant.';

	/** PLG_SYSTEM_AITINY_SIDECAR_ERR_BAD_REQUEST (HTTP 400). */
	protected const BAD_REQUEST = 'The request to the AI Assistant is not valid. Please reload the page and try again.';

	/** PLG_SYSTEM_AITINY_SIDECAR_ERR_NOT_FOUND (HTTP 404): missing, or another user's. */
	protected const NOT_FOUND = 'This conversation does not exist, or it is not yours.';

	/** PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_INVALID_OP (HTTP 400). */
	protected const IMAGE_BAD_OP = 'Unknown image operation.';

	/** PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NO_PROMPT (HTTP 400). */
	protected const IMAGE_NO_PROMPT = 'Please describe the image you want.';

	/** PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NOT_FOUND (HTTP 404). */
	protected const IMAGE_NOT_FOUND = 'This generated image is no longer available. Images which are not saved are deleted after 24 hours. Please generate it again.';

	/** PLG_SYSTEM_AITINY_SIDECAR_NEW_CONVERSATION: the title of a conversation `send` creates. */
	protected const NEW_CONVERSATION = 'New conversation';

	/**
	 * The overlay options every test starts from: everything on, as the installer leaves them, Dream off, no
	 * streaming (the echo stub does not stream).
	 */
	protected const SIDECAR_PARAMS = [
		'sidecar_enabled'            => 1,
		'sidecar_button'             => 1,
		'sidecar_groups_allow'       => '',
		'sidecar_groups_deny'        => '',
		'sidecar_shortcut_toggle'    => 'ALT-SHIFT-I',
		'conversations_save'         => 1,
		'conversations_groups_allow' => '',
		'conversations_groups_deny'  => '',
		'conversations_max_per_user' => 100,
		'conversations_max_total'    => 0,
		'memory_enabled'             => 1,
		'memory_groups_allow'        => '',
		'memory_groups_deny'         => '',
		'dream_enabled'              => 0,
		'custom_show'                => 1,
		'custom_accesslevel'         => 6,
		'image_show'                 => 1,
		'image_accesslevel'          => 6,
		'stream'                     => 0,
	];

	/** The AI Preferences a user may have in their `params`. */
	private const PREFERENCES = [
		'aitiny_overlay', 'aitiny_button', 'aitiny_save', 'aitiny_memory', 'aitiny_siteinfo', 'aitiny_dream',
	];

	private const STUB = 'echo-ai.php';

	private bool $echoStub = false;

	protected function setUp(): void
	{
		parent::setUp();

		self::docker()->mergePluginParams(self::SIDECAR_PARAMS);
		self::deleteTestData();
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(self::SIDECAR_PARAMS);
		self::deleteTestData();

		if ($this->echoStub)
		{
			self::useProvider('minimax');

			@unlink(self::config()['docker'] . '/www/' . self::STUB);

			$this->echoStub = false;
		}

		parent::tearDown();
	}

	/**
	 * Points the Custom service at docker/fixtures/echo-ai.php, which replies with the last user message it was sent.
	 * tearDown() restores MiniMax and removes the stub.
	 */
	protected function useEchoStub(): void
	{
		copy(__DIR__ . '/../docker/fixtures/' . self::STUB, self::config()['docker'] . '/www/' . self::STUB);

		$this->echoStub = true;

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

	/**
	 * Calls an op of one of the overlay's tasks.
	 */
	protected static function sidecar(
		Browser $browser, string $task, string $op, array $fields = [], bool $backend = true, bool $withToken = true
	): array
	{
		return self::ajax($browser, $task, ['op' => $op] + $fields, $backend, $withToken);
	}

	/**
	 * Asserts a reply is a success and returns the op's result (com_ajax wraps it in a list).
	 */
	protected static function succeeded(array $reply, string $what): mixed
	{
		self::assertTrue($reply['success'] ?? null, "$what failed: " . self::redactedMessage($reply));

		return $reply['data'][0] ?? null;
	}

	/** A conversation ID which does not exist. */
	protected const MISSING_ID = 999999999;

	/**
	 * Fields which make each op a well-formed request, for the refusal tests (which never get that far). Conversation
	 * IDs do not exist, so a request which gets through changes nothing.
	 */
	protected static function sampleFields(string $task, string $op): array
	{
		return match ("$task/$op")
		{
			'sidecarAsk/send'                => ['conversation_id' => 0, 'message' => 'Reply with the single word OK.'],
			'sidecarAsk/reply'               => ['conversation_id' => 0, 'message' => 'Reply with the single word OK.'],
			'sidecarAsk/saveReply'           => ['conversation_id' => self::MISSING_ID, 'content' => 'OK'],
			'sidecarAsk/title'               => ['message' => 'Reply with the single word OK.'],
			'sidecarAsk/setOptions'          => ['conversation_id' => self::MISSING_ID, 'model' => 'echo'],
			'sidecarConversations/list'      => ['page' => 1],
			'sidecarConversations/load',
			'sidecarConversations/delete',
			'sidecarConversations/setCurrent' => ['id' => self::MISSING_ID],
			'sidecarConversations/rename'    => ['id' => self::MISSING_ID, 'title' => 'Renamed'],
			'sidecarImage/generate'          => ['prompt' => 'A single red dot on a white background'],
			'sidecarImage/save'              => ['token' => str_repeat('a', 32), 'filename' => 'aitiny-e2e-refused'],
			'sidecarImage/discard'           => ['token' => str_repeat('a', 32)],
			default                          => [],
		};
	}

	/**
	 * Every task and op, as a PHPUnit data provider: [task, op, fields].
	 */
	protected static function allOperations(): array
	{
		$operations = [];

		foreach (self::OPS as $task => $ops)
		{
			foreach ($ops as $op)
			{
				$operations["$task $op"] = [$task, $op, self::sampleFields($task, $op)];
			}
		}

		return $operations;
	}

	/**
	 * The refusal a task answers with when the user may not use it: the image task has its own.
	 */
	protected static function accessRefusal(string $task): string
	{
		return $task === 'sidecarImage' ? self::REFUSED_NO_ACCESS : self::REFUSED_SIDECAR;
	}

	/**
	 * The second backend Super User's ID; the account is created on first use.
	 */
	protected static function otherUserId(): int
	{
		$find = fn() => self::docker()->sql(
			"SELECT id FROM #__users WHERE username = '" . self::OTHER_USERNAME . "'"
		);

		if ($find() === [])
		{
			self::docker()->joomlaCli(
				'user:add',
				'--username=' . self::OTHER_USERNAME,
				'--name=AITiny E2E Other Admin',
				'--password=' . self::OTHER_PASSWORD,
				'--email=aitiny-e2e-other@example.com',
				'--usergroup=Super Users'
			);
		}

		$rows = $find();

		self::assertCount(1, $rows, 'Could not create the second backend user');

		return (int) $rows[0][0];
	}

	/**
	 * A browser logged in to the backend as the second Super User.
	 */
	protected static function otherBrowser(): Browser
	{
		self::otherUserId();

		$browser = self::browser();
		$browser->login(self::OTHER_USERNAME, self::OTHER_PASSWORD, true);

		return $browser;
	}

	/**
	 * Sets one of a user's AI Preferences ('0', '1' or '' for "Use Global"). Log the user in afterwards: a session
	 * keeps the user object it started with. deleteTestData() removes them again.
	 */
	protected static function setPreference(int $userId, string $name, string $value): void
	{
		self::assertContains($name, self::PREFERENCES);
		self::assertMatchesRegularExpression('/^[01]?$/', $value);

		self::docker()->sql(
			"UPDATE #__users SET params = JSON_SET(IF(JSON_VALID(params), params, '{}'), '$.$name', '$value') WHERE id = $userId"
		);
	}

	/**
	 * Puts the Super User and the second backend user back as the tests expect them: no AI Preferences ("Use
	 * Global"), no saved conversations, no memory file. One round trip to the database.
	 */
	protected static function deleteTestData(): void
	{
		$where = 'id = ' . self::ADMIN_ID . " OR username = '" . self::OTHER_USERNAME . "'";
		$users = "(SELECT id FROM #__users WHERE $where)";
		$paths = implode(', ', array_map(fn(string $name) => "'$.$name'", self::PREFERENCES));

		self::docker()->sql(
			"UPDATE #__users SET params = JSON_REMOVE(IF(JSON_VALID(params), params, '{}'), $paths) WHERE $where;\n"
			. "DELETE m FROM #__aitiny_messages m JOIN #__aitiny_conversations c ON c.id = m.conversation_id WHERE c.user_id IN $users;\n"
			. "DELETE FROM #__aitiny_conversations WHERE user_id IN $users;\n"
			. "DELETE FROM #__aitiny_memory WHERE user_id IN $users;"
		);
	}

	/**
	 * Deletes a user's memory file and its history.
	 */
	protected static function deleteMemory(int $userId): void
	{
		self::docker()->sql("DELETE FROM #__aitiny_memory WHERE user_id = $userId");
	}

	/**
	 * Counts rows of a table matching a condition.
	 */
	protected static function countRows(string $table, string $where): int
	{
		return (int) (self::docker()->sql("SELECT COUNT(*) FROM $table WHERE $where")[0][0] ?? 0);
	}

	/**
	 * Saves a conversation with one user message through the `send` op (no AI involved) and returns its ID.
	 */
	protected static function createConversation(Browser $browser, string $message): int
	{
		$result = self::succeeded(
			self::sidecar($browser, 'sidecarAsk', 'send', ['conversation_id' => 0, 'message' => $message]),
			'Saving a new conversation'
		);

		self::assertIsArray($result);
		self::assertGreaterThan(0, (int) ($result['conversation_id'] ?? 0), 'send did not return a conversation ID');

		return (int) $result['conversation_id'];
	}

	/**
	 * A word no AI reply or other test contains, to search for.
	 */
	protected static function uniqueWord(string $prefix): string
	{
		return $prefix . bin2hex(random_bytes(5));
	}
}
