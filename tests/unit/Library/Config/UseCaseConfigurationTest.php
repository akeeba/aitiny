<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\KnownBug;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

final class UseCaseConfigurationTest extends TestCase
{
	use KnownBug;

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

	public function testFriendlyMaxTokensAreRead(): void
	{
		$this->knownBug(38, 'per-action max completion tokens ignored for six actions');

		$config = UseCaseConfiguration::fromPlugin(
			'friendly', new Registry(['friendly_system_prompt' => 'x', 'friendly_completion_tokens' => 777])
		);

		$this->assertSame(777, $config->max_completion_tokens);
	}
}
