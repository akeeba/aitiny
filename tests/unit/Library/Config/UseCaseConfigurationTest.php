<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UseCaseConfigurationTest extends TestCase
{
	public function testBuiltInUseCaseReadsPrefixedParams(): void
	{
		$config = UseCaseConfiguration::fromPlugin(
			'gen',
			new Registry(
				[
					'model'                     => 'global-model',
					'gen_system_prompt'         => ' Write well. ',
					'gen_model'                 => 'gen-model',
					'gen_tone'                  => 'concise',
					'gen_max_completion_tokens' => 321,
					'gen_temperature'           => 0.4,
					'gen_accesslevel'           => '3',
					'gen_shortcut'              => 'ctrl+alt+g',
				]
			)
		);

		$this->assertSame('Write well.', $config->systemPrompt);
		$this->assertSame('gen-model', $config->model);
		$this->assertSame(ToneOfVoice::getPrompt('concise'), $config->tonePrompt);
		$this->assertSame(321, $config->max_completion_tokens);
		$this->assertSame(0.4, $config->temperature);
		$this->assertSame(3, $config->accessLevel);
		$this->assertSame('ctrl+alt+g', $config->shortcut);
	}

	public function testIncludeExtrasDefaultsToOff(): void
	{
		$this->assertFalse(UseCaseConfiguration::fromPlugin('gen', new Registry([]))->includeExtras);
		$this->assertFalse((new UseCaseConfiguration([]))->includeExtras);
	}

	public function testIncludeExtrasIsReadForBuiltInActions(): void
	{
		$config = UseCaseConfiguration::fromPlugin('proofread', new Registry(['proofread_include_extras' => '1']));

		$this->assertTrue($config->includeExtras);
	}

	public function testIncludeExtrasIsReadForCustomActions(): void
	{
		$registry = new Registry(
			[
				'customactions' => [
					'customactions0' => ['system_prompt' => 'x', 'include_extras' => '1'],
					'customactions1' => ['system_prompt' => 'y', 'include_extras' => '0'],
				],
			]
		);

		$this->assertTrue(UseCaseConfiguration::fromPlugin('customactions0', $registry)->includeExtras);
		$this->assertFalse(UseCaseConfiguration::fromPlugin('customactions1', $registry)->includeExtras);
	}

	public function testModelFallsBackToGlobal(): void
	{
		$config = UseCaseConfiguration::fromPlugin(
			'proofread', new Registry(['model' => 'global-model', 'proofread_system_prompt' => 'x'])
		);

		$this->assertSame('global-model', $config->model);
	}

	public function testCustomActionIsReadFromSubform(): void
	{
		$config = UseCaseConfiguration::fromPlugin(
			'customactions0',
			new Registry(
				[
					'customactions' => [
						'customactions0' => [
							'title'           => 'Translate To Greek',
							'show'            => 1,
							'system_prompt'   => 'Translate this text to Greek.',
							'override_system' => 1,
							'tone'            => 'none',
							'accesslevel'     => '3',
						],
					],
				]
			)
		);

		$this->assertSame('Translate this text to Greek.', $config->systemPrompt);
		$this->assertTrue($config->overrideSystem);
		$this->assertNull($config->tonePrompt);
		$this->assertSame(3, $config->accessLevel);
	}

	public function testUnknownUseCaseThrows(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		UseCaseConfiguration::fromPlugin('nonexistent', new Registry([]));
	}

	public static function builtInActions(): array
	{
		return [
			'gen'          => ['gen'],
			'proofread'    => ['proofread'],
			'friendly'     => ['friendly'],
			'professional' => ['professional'],
			'concise'      => ['concise'],
		];
	}

	/**
	 * The installer does not store the prompt options (they have no default in the manifest; the options form fills
	 * them in). A site whose options were never saved must still have its built-in actions (gh-42).
	 */
	#[DataProvider('builtInActions')]
	public function testNeverSavedBuiltInActionUsesDefaultPrompt(string $useCase): void
	{
		$config = UseCaseConfiguration::fromPlugin($useCase, new Registry(['service' => 'OpenAI']));

		$this->assertNotEmpty(DefaultConfig::systemPrompt($useCase));
		$this->assertSame(trim(DefaultConfig::systemPrompt($useCase)), $config->systemPrompt);
	}

	#[DataProvider('builtInActions')]
	public function testPromptSavedEmptyStaysEmpty(string $useCase): void
	{
		$this->assertNull(UseCaseConfiguration::fromPlugin($useCase, new Registry([$useCase . '_system_prompt' => '']))->systemPrompt);
	}

	/**
	 * Up to 2.1.0 the manifest named these actions' field "<action>_completion_tokens"; it is now
	 * "<action>_max_completion_tokens" like gen and proofread.
	 */
	public static function renamedActions(): array
	{
		return [
			'friendly'     => ['friendly'],
			'professional' => ['professional'],
			'concise'      => ['concise'],
			'custom'       => ['custom'],
			'alt'          => ['alt'],
			'metagen'      => ['metagen'],
		];
	}

	#[DataProvider('renamedActions')]
	public function testPerActionMaxTokensAreRead(string $useCase): void
	{
		$this->assertSame(777, $this->maxTokens($useCase, ['_max_completion_tokens' => 777]));
	}

	#[DataProvider('renamedActions')]
	public function testPre220PerActionMaxTokensAreRead(string $useCase): void
	{
		$this->assertSame(777, $this->maxTokens($useCase, ['_completion_tokens' => 777]));
	}

	#[DataProvider('renamedActions')]
	public function testCurrentNameWinsOverPre220Name(string $useCase): void
	{
		$this->assertSame(
			777, $this->maxTokens($useCase, ['_max_completion_tokens' => 777, '_completion_tokens' => 555])
		);
	}

	#[DataProvider('renamedActions')]
	public function testPerActionMaxTokensFallBackToGlobal(string $useCase): void
	{
		$this->assertSame(111, $this->maxTokens($useCase, ['_max_completion_tokens' => '']));
	}

	/**
	 * Resolves a use case's max completion tokens, with a global value of 111.
	 *
	 * @param   string  $useCase    The use case.
	 * @param   array   $perAction  Per-action options, keyed by the suffix after the use case name.
	 */
	private function maxTokens(string $useCase, array $perAction): ?int
	{
		$params = [$useCase . '_system_prompt' => 'x', 'max_completion_tokens' => 111];

		foreach ($perAction as $suffix => $value)
		{
			$params[$useCase . $suffix] = $value;
		}

		return UseCaseConfiguration::fromPlugin($useCase, new Registry($params))->max_completion_tokens;
	}
}
