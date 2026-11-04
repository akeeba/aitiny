<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DefaultConfigTest extends TestCase
{
	private static function defaults(): array
	{
		return json_decode(file_get_contents(__DIR__ . '/../../../../plugins/system/aitiny/src/defaults.json'), true);
	}

	public static function actions(): iterable
	{
		foreach (array_keys(self::defaults()['actions']) as $action)
		{
			yield $action => [$action];
		}
	}

	private static function forgetLoadedDefaults(): void
	{
		$property = new \ReflectionProperty(DefaultConfig::class, 'defaults');
		$property->setValue(null, null);
	}

	public function testSystemPromptIsNotEmpty(): void
	{
		$this->assertNotEmpty(DefaultConfig::systemPrompt());
		$this->assertStringContainsString('{{ title }}', DefaultConfig::imagePrompt());
	}

	#[DataProvider('actions')]
	public function testEveryActionHasAPrompt(string $action): void
	{
		$this->assertNotEmpty(DefaultConfig::systemPrompt($action));
	}

	public function testJsonSchemasForAltAndMetagen(): void
	{
		foreach (['alt', 'metagen'] as $useCase)
		{
			$this->assertIsArray(DefaultConfig::jsonSchema($useCase));
			$this->assertNotEmpty(DefaultConfig::jsonSchemaAsEnglishText($useCase));
		}

		$this->assertNull(DefaultConfig::jsonSchema('gen'));
	}

	public function testToneOfAction(): void
	{
		$this->assertSame('unchanged', DefaultConfig::tone('proofread'));
		$this->assertSame('none', DefaultConfig::tone('no-such-action'));
	}

	public function testToneBeforeAnyOtherCall(): void
	{
		self::forgetLoadedDefaults();

		$this->assertSame(self::defaults()['system']['tone'], DefaultConfig::tone());
	}

	public function testNullUseCaseReturnsNothing(): void
	{
		$this->assertNull(DefaultConfig::icon(null));
		$this->assertNull(DefaultConfig::jsonSchema(null));
		$this->assertNull(DefaultConfig::jsonSchemaAsEnglishText(null));
	}
}
