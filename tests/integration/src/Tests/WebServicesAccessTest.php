<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * gh-58: AITiny's Joomla API endpoints, called with Joomla API tokens.
 *
 * Joomla's ExceptionHandler fires onAfterInitialiseDocument again while it renders an error. AITiny used to handle
 * its API request there a second time, which turned every error on its routes into a bare HTML 500 page.
 *
 * Personas, all with Web Services Login (core.login.api) and an API token; see docker/scripts/provision-api.php:
 *
 * - superuser:  the Super User.
 * - apimanager: Manager.
 *
 * Allowed requests make one short, live Generate call each (MiniMax).
 */
final class WebServicesAccessTest extends AbstractE2ETestCase
{
	private const PERSONAS = ['apimanager' => 6];

	private const GROUP_NAMES = [6 => 'Manager'];

	/** The Special view level: Manager, Author and Super Users, not Registered. */
	private const VIEW_LEVEL_SPECIAL = 3;

	private const GENERATE = ['useCase' => 'gen', 'prompt' => 'Reply with the single word OK.'];

	private static array $tokens = [];

	public static function setUpBeforeClass(): void
	{
		$docker = self::docker();

		foreach (self::PERSONAS as $username => $group)
		{
			if ($docker->sql("SELECT COUNT(*) FROM #__users WHERE username = '$username'")[0][0] !== '0')
			{
				continue;
			}

			$docker->joomlaCli(
				'user:add', '--username', $username, '--name', 'API ' . self::GROUP_NAMES[$group],
				'--password', 'Api-Persona-Passw0rd-E2E', '--email', $username . '@example.com',
				'--usergroup', self::GROUP_NAMES[$group]
			);
		}

		self::$tokens = $docker->provisionApi(self::PERSONAS);
	}

	protected function setUp(): void
	{
		// onBeforeApiRoute runs before Joomla logs the token user in, so AITiny's own Access must be Public; otherwise its
		// routes do not exist and every request is a 404.
		self::docker()->sql(
			"UPDATE #__extensions SET access = 1 WHERE type = 'plugin' AND folder = 'system' AND element = 'aitiny'"
		);
		self::useProvider('minimax');
		self::docker()->mergePluginParams(['gen_show' => 1, 'gen_accesslevel' => self::VIEW_LEVEL_SPECIAL]);
	}

	protected function tearDown(): void
	{
		self::docker()->mergePluginParams(['gen_accesslevel' => 6]);
	}

	/**
	 * Joomla's own refusal survives its error page firing onAfterInitialiseDocument again: a JSON 401, not an HTML 500.
	 */
	public function testNoTokenIsNotAuthenticated(): void
	{
		$response = self::api('generate', null, self::GENERATE);

		$this->assertSame(401, $response['status'], 'A request without a token');
		$this->assertArrayHasKey('errors', $response['json'], 'A request without a token got no JSON:API error');
	}

	public function testSuperUserGenerates(): void
	{
		$this->assertGenerated(self::api('generate', 'superuser', self::GENERATE), 'The Super User');
	}

	public function testUserWithWebServicesGenerates(): void
	{
		$this->assertGenerated(self::api('generate', 'apimanager', self::GENERATE), 'A Manager');
	}

	/**
	 * POSTs to one of AITiny's API endpoints, as the given persona (null: no token).
	 *
	 * @return  array{status: int, json: array}
	 */
	private static function api(string $endpoint, ?string $persona, array $fields): array
	{
		$headers = ['Accept: application/vnd.api+json'];

		if ($persona !== null)
		{
			$headers[] = 'X-Joomla-Token: ' . self::$tokens[$persona];
		}

		$response = self::browser()->post('api/index.php/v1/aitiny/' . $endpoint, $fields, $headers);
		$decoded  = json_decode($response['body'], true);

		return ['status' => $response['status'], 'json' => is_array($decoded) ? $decoded : []];
	}

	/**
	 * The status and, for an error, its title: safe for an assertion message. Never the reply's text, which might echo
	 * a provider's error.
	 */
	private static function summary(array $response): string
	{
		return sprintf('HTTP %d, %s', $response['status'], $response['json']['errors'][0]['title'] ?? 'no error title');
	}

	private function assertGenerated(array $response, string $who): void
	{
		$this->assertSame(200, $response['status'], "$who was not served (" . self::summary($response) . ')');

		$message = $response['json']['data']['attributes']['message'] ?? null;

		$this->assertIsString($message, "$who got no generated text");
		$this->assertNotSame('', trim($message), "$who got empty generated text");
	}

}
