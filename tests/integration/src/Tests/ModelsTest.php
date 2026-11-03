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
 * The plugin options' model list, live, for every provider which has one. Also catches a stale test model in .env.
 */
final class ModelsTest extends AbstractE2ETestCase
{
	public static function providers(): iterable
	{
		return self::providersFor('models');
	}

	#[DataProvider('providers')]
	public function testModelListNonEmpty(string $provider): void
	{
		$settings = self::provider($provider);
		$reply    = self::ajax(
			self::adminBrowser(),
			'models',
			['service' => $settings['service'], 'endpoint' => $settings['endpoint'], 'apikey' => $settings['apikey']],
			true
		);

		// Never echo the reply in a message: it was produced from a request carrying the API key.
		$this->assertTrue($reply['success'] ?? false, "The $provider model list request failed");

		$models = array_map('strval', array_keys((array) ($reply['data'][0] ?? $reply['data'] ?? [])));
		$models = array_merge($models, array_map('strval', array_values((array) ($reply['data'][0] ?? $reply['data'] ?? []))));

		$this->assertNotEmpty($models, "The $provider model list is empty");
		$this->assertContains($settings['model'], $models, "The $provider test model in .env is not offered by the provider");
	}
}
