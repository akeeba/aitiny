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
