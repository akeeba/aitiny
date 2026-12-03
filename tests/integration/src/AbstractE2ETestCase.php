<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration;

use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Browser;
use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Docker;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the E2E tests: real HTTP against the throwaway site run.sh provisioned.
 *
 * Provider settings (and their API keys) come from the environment run.sh exports. Never put one in an assertion
 * message: PHPUnit prints those.
 */
abstract class AbstractE2ETestCase extends TestCase
{
	public const PROVIDERS = ['minimax', 'openai', 'google', 'anthropic'];

	protected const AJAX = 'index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=';

	/** Joomla's anti-CSRF refusal (JERROR_ALERTNOAUTHOR, en-GB). */
	protected const REFUSED_NO_TOKEN = "You don't have permission to access this. Please contact a website administrator if this is incorrect.";

	/** AITiny's access level refusal (PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL, en-GB). */
	protected const REFUSED_NO_ACCESS = 'You do not have access to this feature.';

	protected static function config(): array
	{
		return $GLOBALS['testConfiguration'];
	}

	protected static function docker(): Docker
	{
		$config = self::config();

		return new Docker($config['docker'], $config['db']['name'], $config['db']['prefix'], $config['db']['rootPass']);
	}

	protected static function browser(): Browser
	{
		return new Browser(self::config()['site']['url']);
	}

	protected static function adminBrowser(): Browser
	{
		$browser = self::browser();
		$browser->login(self::config()['admin']['username'], self::config()['admin']['password'], true);

		return $browser;
	}

	protected static function frontendBrowser(): Browser
	{
		$browser = self::browser();
		$browser->login(self::config()['frontend']['username'], self::config()['frontend']['password'], false);

		return $browser;
	}

	/**
	 * POSTs to an AITiny AJAX task and decodes com_ajax's JSON envelope ({success, message, data}).
	 *
	 * @param   bool  $withToken  Add the anti-CSRF token scraped from a page the same visitor can see.
	 */
	protected static function ajax(Browser $browser, string $task, array $fields, bool $backend, bool $withToken = true): array
	{
		$prefix = $backend ? 'administrator/' : '';

		if ($withToken)
		{
			$page                                              = $browser->get($backend ? 'administrator/index.php' : 'index.php');
			$fields[Browser::formToken($page['body'])] = '1';
		}

		$response = $browser->post($prefix . self::AJAX . $task, $fields);
		$decoded  = json_decode($response['body'], true);

		self::assertIsArray($decoded, "The $task task did not answer with com_ajax JSON (HTTP {$response['status']})");

		return $decoded;
	}

	/**
	 * A short, redacted summary of a reply's message, safe for an assertion message: a provider's error text can echo
	 * an API key. Anything shaped like a key or a long token is masked first, then the text is cut to 80 characters.
	 */
	protected static function redactedMessage(array $reply): string
	{
		$message = (string) ($reply['message'] ?? '');
		$pattern = '/(sk-[A-Za-z0-9_-]{4,}|AIza[A-Za-z0-9_-]{4,}|[A-Za-z0-9+\/_=-]{20,})/';
		$message = preg_replace($pattern, '[redacted]', $message) ?? '';

		return mb_substr($message, 0, 80);
	}

	/**
	 * Asserts a com_ajax reply is the given refusal. The refusal message is checked exactly, so a request which
	 * failed for another reason (a provider error, a missing parameter) does not pass as "refused".
	 */
	protected static function assertRefused(array $reply, string $message, string $what): void
	{
		self::assertFalse($reply['success'] ?? null, "$what was not refused");
		self::assertSame($message, $reply['message'] ?? null, "$what failed, but not with the expected refusal");
	}

	/**
	 * A provider's settings from the environment, keyed by AITiny parameter name.
	 */
	protected static function provider(string $provider): array
	{
		$value = fn(string $key): string => (string) getenv('AITINY_' . strtoupper($provider) . '_' . $key);

		$params = [
			'service'  => $value('SERVICE'),
			'endpoint' => $value('ENDPOINT'),
			'apikey'   => $value('APIKEY'),
			'model'    => $value('MODEL'),
		];

		if ($value('IMAGE_SERVICE') !== '')
		{
			$params += [
				'image_service' => $value('IMAGE_SERVICE'),
				'image_apikey'  => $value('IMAGE_APIKEY'),
				'image_model'   => $value('IMAGE_MODEL'),
			];
		}

		if ($params['service'] === '' || $params['apikey'] === '' || $params['model'] === '')
		{
			self::fail("Provider $provider is not configured. Run the suite through tests/integration/docker/run.sh.");
		}

		return $params;
	}

	protected static function useProvider(string $provider): void
	{
		self::docker()->mergePluginParams(self::provider($provider));
	}

	/**
	 * Points the Custom text service at the dummy docker/fixtures/echo-ai.php, copied into the site's web root: free
	 * replies of a known shape (see the dummy). $mode is one of its modes ('all', 'fail'), or '' for the plain echo.
	 * Undo with removeDummies().
	 */
	protected static function useTextDummy(string $mode = ''): void
	{
		self::installDummy('echo-ai.php');

		// The web container serves the site to the php container, which runs AITiny, as http://web/.
		self::docker()->mergePluginParams(
			[
				'service'   => 'Custom',
				'endpoint'  => 'http://web/echo-ai.php/' . ($mode === '' ? '' : $mode . '/'),
				'apikey'    => 'not-a-real-key',
				'model'     => 'echo',
				'try_start' => 0,
			]
		);
	}

	/**
	 * Points the image service at the dummy docker/fixtures/flux-ai.php, copied into the site's web root: a free copy
	 * of the Flux API, which generates and edits images (see the dummy). $mode is '' or 'fail'. Undo with
	 * removeDummies().
	 */
	protected static function useImageDummy(string $mode = ''): void
	{
		self::installDummy('flux-ai.php');

		// AITiny calls https://<image_flux_endpoint>/v1/<model>; flux-dummy.test is the web container over HTTPS.
		self::docker()->mergePluginParams(
			[
				'image_service'       => 'Flux',
				'image_flux_endpoint' => 'flux-dummy.test/flux-ai.php' . ($mode === '' ? '' : '/' . $mode),
				'image_apikey'        => 'not-a-real-key',
				'image_model'         => 'flux-3-image',
			]
		);
	}

	/**
	 * Removes the dummy AI services and puts the suite's baseline providers back: MiniMax for text, no image service.
	 */
	protected static function removeDummies(): void
	{
		self::useProvider('minimax');
		self::docker()->mergePluginParams(
			['image_service' => 'Gemini', 'image_flux_endpoint' => 'api.bfl.ai', 'image_apikey' => '', 'image_model' => '']
		);

		foreach (['echo-ai.php', 'flux-ai.php'] as $file)
		{
			@unlink(self::config()['docker'] . '/www/' . $file);
		}
	}

	private static function installDummy(string $file): void
	{
		$target = self::config()['docker'] . '/www/' . $file;

		if (!copy(__DIR__ . '/../docker/fixtures/' . $file, $target))
		{
			self::fail("Could not copy the dummy AI service $file into the site.");
		}

		chmod($target, 0644);
	}

	/**
	 * The reason a provider/feature pair is declared not applicable (tests/integration/exemptions.json), or null.
	 */
	protected static function exemption(string $provider, string $feature): ?string
	{
		static $exemptions = null;

		$exemptions ??= json_decode(file_get_contents(__DIR__ . '/../exemptions.json'), true);

		return $exemptions[$provider][$feature] ?? null;
	}

	/**
	 * Every provider not exempt from $feature, as a PHPUnit data provider.
	 */
	protected static function providersFor(string $feature): iterable
	{
		foreach (self::PROVIDERS as $provider)
		{
			if (self::exemption($provider, $feature) === null)
			{
				yield $provider => [$provider];
			}
		}
	}
}
