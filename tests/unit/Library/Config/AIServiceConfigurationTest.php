<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AIServiceConfigurationTest extends TestCase
{
	private static function registry(array $params): Registry
	{
		return new Registry(
			$params + ['service' => 'OpenAI', 'apikey' => 'k', 'model' => 'm', 'system_prompt' => 'Be terse.',
			           'max_completion_tokens' => 100]
		);
	}

	public static function temperatures(): array
	{
		return [
			'below range' => [-1, 0.0],
			'in range'    => [1.25, 1.25],
			'above range' => [5, 2.0],
			'string'      => ['0.5', 0.5],
		];
	}

	#[DataProvider('temperatures')]
	public function testTemperatureIsClamped(mixed $in, float $expected): void
	{
		$this->assertSame($expected, AIServiceConfiguration::fromPlugin(self::registry(['temperature' => $in]))->temperature);
	}

	public static function topPs(): array
	{
		return [
			'below range' => [-0.5, 0.0],
			'in range'    => [0.9, 0.9],
			'above range' => [3, 1.0],
		];
	}

	#[DataProvider('topPs')]
	public function testTopPIsClamped(mixed $in, float $expected): void
	{
		$this->assertSame($expected, AIServiceConfiguration::fromPlugin(self::registry(['top_p' => $in]))->top_p);
	}

	public function testMaxTokensAreCapped(): void
	{
		$this->assertSame(50000, AIServiceConfiguration::fromPlugin(self::registry(['max_completion_tokens' => 999999]))->max_completion_tokens);
		$this->assertSame(1234, AIServiceConfiguration::fromPlugin(self::registry(['max_completion_tokens' => '1234']))->max_completion_tokens);
		$this->assertNull(AIServiceConfiguration::fromPlugin(self::registry(['max_completion_tokens' => 0]))->max_completion_tokens);
	}

	public function testEndpointOnlyForCustomService(): void
	{
		$params = ['endpoint' => ' http://llm.local/v1 '];

		$this->assertNull(AIServiceConfiguration::fromPlugin(self::registry($params))->endpoint);
		$this->assertSame(
			'http://llm.local/v1',
			AIServiceConfiguration::fromPlugin(self::registry($params + ['service' => 'Custom']))->endpoint
		);
	}

	public function testBlankApiKeyIsNull(): void
	{
		$this->assertNull(AIServiceConfiguration::fromPlugin(self::registry(['apikey' => '   ']))->apiKey);
		$this->assertSame('sk', AIServiceConfiguration::fromPlugin(self::registry(['apikey' => ' sk ']))->apiKey);
	}

	public function testUnknownPropertyThrows(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		AIServiceConfiguration::fromPlugin(self::registry([]))->noSuchThing;
	}

	public function testToArrayRoundTrips(): void
	{
		$config = AIServiceConfiguration::fromPlugin(self::registry(['temperature' => 0.3]));
		$copy   = new AIServiceConfiguration($config->toArray());

		$this->assertSame($config->toArray(), $copy->toArray());
	}

	public function testEmptySystemPromptFallsBackToDefault(): void
	{
		$this->assertSame(
			DefaultConfig::systemPrompt(),
			AIServiceConfiguration::fromPlugin(self::registry(['system_prompt' => '']))->systemPrompt
		);
		$this->assertSame(
			DefaultConfig::systemPrompt(),
			AIServiceConfiguration::fromPlugin(self::registry(['system_prompt' => "  \n"]))->systemPrompt
		);

		$registry = self::registry([]);
		$registry->remove('system_prompt');

		$this->assertSame(DefaultConfig::systemPrompt(), AIServiceConfiguration::fromPlugin($registry)->systemPrompt);
	}

	public function testNeverSavedOptionsUseDefaults(): void
	{
		$config = AIServiceConfiguration::fromPlugin(new Registry([]));

		$this->assertSame(DefaultConfig::systemPrompt(), $config->systemPrompt);
		$this->assertNull($config->max_completion_tokens);
	}

	public function testMissingMaxTokensIsNull(): void
	{
		$registry = self::registry([]);
		$registry->remove('max_completion_tokens');

		$this->assertNull(AIServiceConfiguration::fromPlugin($registry)->max_completion_tokens);
		// A field the user cleared is saved as an empty string
		$this->assertNull(AIServiceConfiguration::fromPlugin(self::registry(['max_completion_tokens' => '']))->max_completion_tokens);
	}
}
