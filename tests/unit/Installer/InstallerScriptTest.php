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
			'GPT Image 1.5, pre-3.0.0 key' => ['OpenAI', 'gpt-image-1-5', 'gpt-image-2.5-sunburst'],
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

	/**
	 * OpenAI removes GPT Image 2 on 2027-02-10; the installer switches sites to GPT Image 2.6 Sunburst from
	 * 2027-02-08, leaving headroom for timezone differences.
	 */
	public static function gptImageTwoDates(): array
	{
		return [
			'day before' => ['2027-02-07'],
			'first day'  => ['2027-02-08'],
			'shutdown'   => ['2027-02-10'],
		];
	}

	#[DataProvider('gptImageTwoDates')]
	public function testGptImageTwoIsReplacedFromItsMigrationDate(string $today): void
	{
		$migrated = $this->migrate(['image_service' => 'OpenAI', 'image_model' => 'gpt-image-2'], $today);

		$expected = $today >= '2027-02-08'
			? ['image_service' => 'OpenAI', 'image_model' => 'gpt-image-2.6-sunburst']
			: ['image_service' => 'OpenAI', 'image_model' => 'gpt-image-2'];

		$this->assertSame($expected, $migrated);
	}

	/**
	 * OpenAI removes gpt-5.4-nano on 2027-04-01; the installer switches sites to gpt-6-luna from 2027-03-29, leaving
	 * headroom for timezone differences. Every text model option is migrated: the global one, each action's, and each
	 * custom action's.
	 */
	public function testGptFiveFourNanoIsReplacedFromItsMigrationDate(): void
	{
		$params = [
			'service'         => 'OpenAI',
			'model'           => 'gpt-5.4-nano',
			'gen_model'       => 'gpt-5.4-nano',
			'proofread_model' => 'gpt-5.4-nano',
			'customactions'   => [
				'customactions0' => ['title' => 'Fix', 'model' => 'gpt-5.4-nano'],
				'customactions1' => ['title' => 'Inherit', 'model' => ''],
			],
		];

		$this->assertSame($params, $this->migrate($params, '2027-03-28'));

		$migrated = $this->migrate($params, '2027-03-29');

		$this->assertSame(
			[
				'service'         => 'OpenAI',
				'model'           => 'gpt-6-luna',
				'gen_model'       => 'gpt-6-luna',
				'proofread_model' => 'gpt-6-luna',
				'customactions'   => [
					'customactions0' => ['title' => 'Fix', 'model' => 'gpt-6-luna'],
					'customactions1' => ['title' => 'Inherit', 'model' => ''],
				],
			],
			$migrated
		);
		$this->assertSame($migrated, $this->migrate($migrated, '2027-03-29'));
	}

	/**
	 * A custom OpenAI-compatible endpoint using the model name is migrated too; another service's model which happens
	 * to be called gpt-5.4-nano is not.
	 */
	public static function gptFiveFourNanoServices(): array
	{
		return [
			'custom endpoint' => ['Custom', 'gpt-6-luna'],
			'other service'   => ['Google', 'gpt-5.4-nano'],
		];
	}

	#[DataProvider('gptFiveFourNanoServices')]
	public function testGptFiveFourNanoMigrationDependsOnTheService(string $service, string $expected): void
	{
		$migrated = $this->migrate(['service' => $service, 'model' => 'gpt-5.4-nano'], '2027-03-29');

		$this->assertSame(['service' => $service, 'model' => $expected], $migrated);
	}

	/**
	 * Up to 2.1.0 the Flux options labelled "EU Single Cluster" and "USA Multi-cluster" saved each other's endpoint. A
	 * site without the marker option was saved by such a version: it gets the endpoint it chose (gh-46).
	 */
	public static function swappedFluxEndpoints(): array
	{
		return [
			'chose EU single cluster, no marker' => [['image_flux_endpoint' => 'api.us.bfl.ai'], 'api.eu1.bfl.ai'],
			'chose US multi-cluster, no marker'  => [['image_flux_endpoint' => 'api.eu1.bfl.ai'], 'api.us.bfl.ai'],
			'chose EU1, marker 0'                => [['image_flux_endpoint' => 'api.us.bfl.ai', 'image_flux_endpoint_fixed' => '0'], 'api.eu1.bfl.ai'],
			'correct labels, marker 1'           => [['image_flux_endpoint' => 'api.us.bfl.ai', 'image_flux_endpoint_fixed' => '1'], 'api.us.bfl.ai'],
			'correct labels, integer marker'     => [['image_flux_endpoint' => 'api.eu1.bfl.ai', 'image_flux_endpoint_fixed' => 1], 'api.eu1.bfl.ai'],
			'EU multi-cluster'                   => [['image_flux_endpoint' => 'api.eu.bfl.ai'], 'api.eu.bfl.ai'],
			'US single cluster'                  => [['image_flux_endpoint' => 'api.us1.bfl.ai'], 'api.us1.bfl.ai'],
			'global'                             => [['image_flux_endpoint' => 'api.bfl.ai'], 'api.bfl.ai'],
		];
	}

	#[DataProvider('swappedFluxEndpoints')]
	public function testFluxEndpointChosenUnderSwappedLabelIsCorrected(array $params, string $expected): void
	{
		$migrated = $this->migrateFlux($params);

		$this->assertSame($expected, $migrated['image_flux_endpoint']);
		$this->assertSame('1', (string) $migrated['image_flux_endpoint_fixed']);
		$this->assertSame($migrated, $this->migrateFlux($migrated), 'A second run swapped the endpoint back');
	}

	/**
	 * A new install, or a site which never chose a Flux endpoint, only gets the marker.
	 */
	public function testFluxMarkerIsSetWithoutEndpoint(): void
	{
		$this->assertSame(['image_flux_endpoint_fixed' => '1'], $this->migrateFlux([]));
		$this->assertSame(
			['image_flux_endpoint' => '', 'image_flux_endpoint_fixed' => '1'],
			$this->migrateFlux(['image_flux_endpoint' => ''])
		);
	}

	/**
	 * The Imagen service folder, removed in 3.0.0, is deleted on update: Joomla leaves files the new version no longer
	 * has in place.
	 */
	public function testObsoleteFoldersAreRemoved(): void
	{
		$root   = sys_get_temp_dir() . '/aitiny-installer-' . bin2hex(random_bytes(4));
		$imagen = $root . '/src/Library/ImageService/Imagen';
		$gemini = $root . '/src/Library/ImageService/Gemini';

		mkdir($imagen . '/Sub', 0777, true);
		mkdir($gemini, 0777, true);
		file_put_contents($imagen . '/Service.php', '<?php');
		file_put_contents($imagen . '/Sub/Other.php', '<?php');
		file_put_contents($gemini . '/Service.php', '<?php');

		try
		{
			$this->removeObsoleteFolders($root);

			$this->assertDirectoryDoesNotExist($imagen);
			$this->assertFileExists($gemini . '/Service.php');

			// Nothing to remove: no error.
			$this->removeObsoleteFolders($root);
		}
		finally
		{
			@unlink($gemini . '/Service.php');
			@rmdir($gemini);
			@rmdir($root . '/src/Library/ImageService');
			@rmdir($root . '/src/Library');
			@rmdir($root . '/src');
			@rmdir($root);
		}
	}

	private function migrateFlux(array $params): array
	{
		return (new ReflectionMethod(PlgSystemAitinyInstallerScript::class, 'migrateFluxEndpoint'))
			->invoke(new PlgSystemAitinyInstallerScript(), $params);
	}

	private function removeObsoleteFolders(string $root): void
	{
		(new ReflectionMethod(PlgSystemAitinyInstallerScript::class, 'removeObsoleteFolders'))
			->invoke(new PlgSystemAitinyInstallerScript(), $root);
	}

	private function migrate(array $params, ?string $today = null): array
	{
		return (new ReflectionMethod(PlgSystemAitinyInstallerScript::class, 'migrateParams'))
			->invoke(new PlgSystemAitinyInstallerScript(), $params, $today);
	}
}
