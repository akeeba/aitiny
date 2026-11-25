<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * gh-58: AITiny's Joomla API endpoints require "Access Web Services" (core.api) on Joomla 5.4.11+ / 6.2.1+.
 *
 * Joomla checks core.api in its ApiDispatcher, which never runs for AITiny's routes: the plugin answers them in
 * onAfterInitialiseDocument, before Joomla would render the (non-existent) com_aitiny. AITiny makes the same check
 * itself, on the root asset (Global Configuration, Permissions), because there is no com_aitiny asset. Joomla versions
 * without core.api (5.4.0 to 5.4.10, 6.0.x, 6.1.x, 6.2.0) are not checked: nobody could be granted it there.
 *
 * Personas, all with Web Services Login (core.login.api) and an API token; see docker/scripts/provision-api.php:
 *
 * - superuser:  the Super User.
 * - apimanager: Manager, with core.api. That is an upgraded site, or a fresh one where the administrator granted it.
 * - apiauthor:  Author, without core.api. That is a fresh 5.4.11 / 6.2.1 install.
 * - apireader:  Registered, without core.api, and below the Generate feature's Access level: refused on every version.
 *
 * Allowed requests make one short, live Generate call each (MiniMax). Refused ones never reach the AI service.
 */
final class WebServicesAccessTest extends AbstractE2ETestCase
{
	private const PERSONAS = ['apimanager' => 6, 'apiauthor' => 3, 'apireader' => 2];

	private const GROUP_NAMES = [6 => 'Manager', 3 => 'Author', 2 => 'Registered'];

	/** The Special view level: Manager, Author and Super Users, not Registered. */
	private const VIEW_LEVEL_SPECIAL = 3;

	private const GENERATE = ['useCase' => 'gen', 'prompt' => 'Reply with the single word OK.'];

	/** The title of Joomla's JSON:API answer to a NotAllowed exception (NotAllowedExceptionHandler). */
	private const ACCESS_DENIED = 'Access Denied';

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
	 * Guard: a request without a token is a 401, so the 403s below cannot be authentication failures in disguise.
	 *
	 * It also covers Joomla's error page firing onAfterInitialiseDocument again: AITiny used to handle the request there
	 * a second time, which turned every error on its routes, this one included, into a bare HTTP 500 page.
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
		$this->assertGenerated(self::api('generate', 'apimanager', self::GENERATE), 'A Manager with Access Web Services');
	}

	public function testUserWithoutWebServices(): void
	{
		$response = self::api('generate', 'apiauthor', self::GENERATE);

		if (self::joomlaHasWebServicesPermission())
		{
			$this->assertAccessDenied($response, 'An Author without Access Web Services');

			return;
		}

		$this->assertGenerated($response, 'An Author on Joomla ' . self::config()['joomla'] . ', which has no Access Web Services');
	}

	/**
	 * Guard: the same Author, with the same token, generates once granted core.api. So the refusal above is core.api's.
	 */
	public function testUserWithoutWebServicesGeneratesOnceGranted(): void
	{
		$this->requireWebServicesPermission();

		self::setAuthorWebServices(true);

		try
		{
			$this->assertGenerated(
				self::api('generate', 'apiauthor', self::GENERATE), 'An Author granted Access Web Services'
			);
		}
		finally
		{
			self::setAuthorWebServices(false);
		}
	}

	public function testApiLoginOnlyIsRefused(): void
	{
		$response = self::api('generate', 'apireader', self::GENERATE);

		if (self::joomlaHasWebServicesPermission())
		{
			$this->assertAccessDenied($response, 'A Registered user without Access Web Services');

			return;
		}

		/**
		 * Refused by the Generate feature's Access level instead. AITiny reports that with a RuntimeException, which
		 * Joomla's JSON:API error renderer turns into a generic 500 "Internal server error", so the reply cannot say
		 * more than "authenticated, but not served".
		 */
		$this->assertNotContains($response['status'], [200, 401], 'A Registered user below the Access level was not refused by AITiny');
		$this->assertArrayNotHasKey('data', $response['json'], 'A Registered user below the Access level got a reply');
		$this->assertArrayHasKey('errors', $response['json'], 'A Registered user below the Access level got no JSON:API error');
	}

	public function testImageRefusedWithoutWebServices(): void
	{
		$this->requireWebServicesPermission();

		$this->assertAccessDenied(
			self::api('image', 'apiauthor', ['prompt' => 'A single red dot on a white background']),
			'An image request from an Author without Access Web Services'
		);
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
	 * Whether this Joomla version has the core.api permission: AITiny's own feature test, run on the site's code.
	 */
	private static function joomlaHasWebServicesPermission(): bool
	{
		$file = self::config()['site']['root'] . '/libraries/src/Application/ApiApplication.php';

		return str_contains((string) file_get_contents($file), 'function getActiveRoute(');
	}

	private function requireWebServicesPermission(): void
	{
		if (!self::joomlaHasWebServicesPermission())
		{
			$this->markTestSkipped('Joomla ' . self::config()['joomla'] . ' has no Access Web Services (core.api) permission');
		}
	}

	/**
	 * Grants or removes core.api for the Author group (3) on the root asset. provision-api.php created the core.api
	 * key (for Manager), so JSON_SET has a parent to write into.
	 */
	private static function setAuthorWebServices(bool $granted): void
	{
		self::docker()->sql(
			$granted
				? "UPDATE #__assets SET rules = JSON_SET(rules, '$.\"core.api\".\"3\"', 1) WHERE name = 'root.1'"
				: "UPDATE #__assets SET rules = JSON_REMOVE(rules, '$.\"core.api\".\"3\"') WHERE name = 'root.1'"
		);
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

	private function assertAccessDenied(array $response, string $who): void
	{
		$this->assertSame(403, $response['status'], "$who was not refused with a 403 (" . self::summary($response) . ')');
		$this->assertSame(
			self::ACCESS_DENIED, $response['json']['errors'][0]['title'] ?? null, "$who was refused, but not as Access Denied"
		);
	}
}
