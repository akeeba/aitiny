<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Installer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PlgSystemAitinyInstallerScript;
use ReflectionMethod;

require_once __DIR__ . '/../../../plugins/system/aitiny/aitiny.script.php';

/**
 * The option migration the installer script runs on update. Only the pure array transformation is tested here; the
 * database read and write around it need a Joomla site.
 */
final class InstallerScriptTest extends TestCase
{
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
	public function testOldCompletionTokensKeyIsMoved(string $action): void
	{
		$migrated = $this->migrate([$action . '_completion_tokens' => '512']);

		$this->assertSame([$action . '_max_completion_tokens' => '512'], $migrated);
	}

	#[DataProvider('renamedActions')]
	public function testExistingNewKeyIsNotOverwritten(string $action): void
	{
		$migrated = $this->migrate(
			[
				$action . '_completion_tokens'     => '512',
				$action . '_max_completion_tokens' => '1024',
			]
		);

		$this->assertSame([$action . '_max_completion_tokens' => '1024'], $migrated);
	}

	public function testUnrelatedKeysAreKept(): void
	{
		$params = [
			'max_completion_tokens'           => '100',
			'gen_max_completion_tokens'       => '200',
			'proofread_max_completion_tokens' => '300',
			'friendly_system_prompt'          => 'Be friendly.',
			'customactions'                   => [
				'customactions0' => ['system_prompt' => 'x', 'max_completion_tokens' => '400'],
			],
		];

		$this->assertSame($params, $this->migrate($params));
	}

	public function testSecondRunChangesNothing(): void
	{
		$once = $this->migrate(['friendly_completion_tokens' => '512', 'alt_completion_tokens' => '64']);

		$this->assertSame($once, $this->migrate($once));
	}

	/**
	 * Image models the providers retired, as saved model => the model it is replaced with (gh-46). Up to 2.1.0 GPT
	 * Image 1.5 was saved as gpt-image-1-5 (gh-41).
	 */
	public static function retiredImageModels(): array
	{
		return [
			'GPT Image 1.5, pre-2.2.0 key' => ['OpenAI', 'gpt-image-1-5', 'gpt-image-2.5-sunburst'],
			'GPT Image 1.5'                => ['OpenAI', 'gpt-image-1.5', 'gpt-image-2.5-sunburst'],
			'GPT Image 1'                  => ['OpenAI', 'gpt-image-1', 'gpt-image-2.5-sunburst'],
			'GPT Image 1 Mini'             => ['OpenAI', 'gpt-image-1-mini', 'gpt-image-2.5-sunburst'],
			'Dall-E 2'                     => ['OpenAI', 'dall-e-2', 'gpt-image-2.5-sunburst'],
			'Dall-E 3'                     => ['OpenAI', 'dall-e-3', 'gpt-image-2.5-sunburst'],
			'Gemini 3 Pro Image Preview'   => ['Gemini', 'gemini-3-pro-image-preview', 'gemini-3-pro-image'],
			'Gemini 2.5 Flash Image'       => ['Gemini', 'gemini-2.5-flash-image', 'gemini-nano-banana-2.1'],
			'Gemini 3.1 Flash Image'       => ['Gemini', 'gemini-3.1-flash-image', 'gemini-nano-banana-2.1'],
			'FLUX.1 [pro]'                 => ['Flux', 'flux-pro', 'flux-pro-1.1'],
		];
	}

	#[DataProvider('retiredImageModels')]
	public function testRetiredImageModelIsReplaced(string $service, string $old, string $new): void
	{
		$migrated = $this->migrate(['image_service' => $service, 'image_model' => $old]);

		$this->assertSame(['image_service' => $service, 'image_model' => $new], $migrated);
	}

	public static function imagenModels(): array
	{
		return [
			'Imagen 4'       => ['imagen-4.0-generate-001'],
			'Imagen 4 Ultra' => ['imagen-4.0-ultra-generate-001'],
			'Imagen 4 Fast'  => ['imagen-4.0-fast-generate-001'],
			'Imagen 3'       => ['imagen-3.0-generate-002'],
			'default'        => [''],
		];
	}

	/**
	 * Google shut down every Imagen model; the Imagen service is replaced by Gemini, which takes the same API key.
	 */
	#[DataProvider('imagenModels')]
	public function testImagenIsReplacedWithGemini(string $model): void
	{
		$migrated = $this->migrate(['image_service' => 'Imagen', 'image_model' => $model, 'image_apikey' => 'k']);

		$this->assertSame(
			['image_service' => 'Gemini', 'image_model' => $model === '' ? '' : 'gemini-nano-banana-2.1', 'image_apikey' => 'k'],
			$migrated
		);
	}

	public static function currentImageModels(): array
	{
		return [
			'GPT Image 2.5 Sunburst' => ['OpenAI', 'gpt-image-2.5-sunburst'],
			'GPT Image 2'            => ['OpenAI', 'gpt-image-2'],
			'Nano Banana 2.1'        => ['Gemini', 'gemini-nano-banana-2.1'],
			'Nano Banana Pro'        => ['Gemini', 'gemini-3-pro-image'],
			'FLUX 3 Image'           => ['Flux', 'flux-3-image'],
			'FLUX1.1 [pro]'          => ['Flux', 'flux-pro-1.1'],
			'Image-01'               => ['Minimax', 'image-01'],
			'empty'                  => ['OpenAI', ''],
		];
	}

	#[DataProvider('currentImageModels')]
	public function testCurrentImageModelsAreKept(string $service, string $model): void
	{
		$params = ['image_service' => $service, 'image_model' => $model];

		$this->assertSame($params, $this->migrate($params));
	}

	/**
	 * Perplexity replaced its Sonar models with the Agent API's effort levels (gh-46). Every model option is migrated:
	 * the global one, each action's, and each custom action's.
	 */
	public function testPerplexitySonarModelsBecomeEffortLevels(): void
	{
		$migrated = $this->migrate(
			[
				'service'           => 'Perplexity',
				'model'             => 'sonar-pro',
				'gen_model'         => 'sonar',
				'proofread_model'   => 'sonar-reasoning',
				'friendly_model'    => 'sonar-reasoning-pro',
				'metagen_model'     => 'sonar-deep-research',
				'alt_model'         => '',
				'customactions'     => [
					'customactions0' => ['title' => 'Fix', 'model' => 'sonar-reasoning-pro'],
					'customactions1' => ['title' => 'Inherit', 'model' => ''],
				],
			]
		);

		$this->assertSame(
			[
				'service'           => 'Perplexity',
				'model'             => 'fast',
				'gen_model'         => 'fast',
				'proofread_model'   => 'low',
				'friendly_model'    => 'low',
				'metagen_model'     => 'high',
				'alt_model'         => '',
				'customactions'     => [
					'customactions0' => ['title' => 'Fix', 'model' => 'low'],
					'customactions1' => ['title' => 'Inherit', 'model' => ''],
				],
			],
			$migrated
		);
		$this->assertSame($migrated, $this->migrate($migrated));
	}

	/**
	 * Another service's model which happens to be called like a Sonar model is not touched.
	 */
	public function testSonarModelOfAnotherServiceIsKept(): void
	{
		$params = ['service' => 'Custom', 'model' => 'sonar', 'customactions' => ['customactions0' => ['model' => 'sonar-pro']]];

		$this->assertSame($params, $this->migrate($params));
	}

	public function testOldValueInAnotherOptionIsKept(): void
	{
		$params = ['model' => 'gpt-image-1-5', 'custom_system_prompt' => 'gpt-image-1-5'];

		$this->assertSame($params, $this->migrate($params));
	}

	public function testSecondRunOfImageModelMigrationChangesNothing(): void
	{
		$once = $this->migrate(['image_model' => 'gpt-image-1-5', 'friendly_completion_tokens' => '512']);

		$this->assertSame(['image_model' => 'gpt-image-2.5-sunburst', 'friendly_max_completion_tokens' => '512'], $once);
		$this->assertSame($once, $this->migrate($once));
	}

	private function migrate(array $params): array
	{
		return (new ReflectionMethod(PlgSystemAitinyInstallerScript::class, 'migrateParams'))
			->invoke(new PlgSystemAitinyInstallerScript(), $params);
	}
}
