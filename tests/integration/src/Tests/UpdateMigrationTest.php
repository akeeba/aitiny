<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * Updating over an older AITiny migrates its saved options (aitiny.script.php, postflight).
 *
 * The site is made to look like a 2.1.0 install by rewriting the saved options, then the package run.sh installed is
 * installed again over it, which Joomla runs as an update. Only the options under test are read or written: the saved
 * options also hold API keys.
 */
final class UpdateMigrationTest extends AbstractE2ETestCase
{
	/** Up to 2.1.0 these actions saved their maximum completion tokens as "<action>_completion_tokens" (gh-38). */
	private const ACTIONS = ['friendly', 'professional', 'concise', 'custom', 'alt', 'metagen'];

	private const MISSING = '<missing>';

	private const WHERE = "type = 'plugin' AND folder = 'system' AND element = 'aitiny'";

	public function testUpdateRenamesPre220CompletionTokens(): void
	{
		$snapshot = $this->params($this->tokenParamNames());

		try
		{
			$old = [];
			$new = [];

			foreach (self::ACTIONS as $i => $action)
			{
				$old[$action . '_completion_tokens'] = (string) (501 + $i);
				$new[$action . '_max_completion_tokens'] = self::MISSING;
			}

			// A value already saved under the new name must survive the update.
			$new['concise_max_completion_tokens'] = '999';

			$this->writeParams($old + $new);

			$this->reinstallPackage();

			$after = $this->params($this->tokenParamNames());

			foreach (self::ACTIONS as $i => $action)
			{
				$this->assertSame(
					self::MISSING, $after[$action . '_completion_tokens'], "$action: the pre-3.0.0 option was not removed"
				);
				$this->assertSame(
					$action === 'concise' ? '999' : (string) (501 + $i),
					$after[$action . '_max_completion_tokens'],
					"$action: the saved value did not end up under the new option name"
				);
			}
		}
		finally
		{
			$this->writeParams($snapshot);
		}
	}

	/**
	 * Retired image models are replaced with their successors (gh-46). Up to 2.1.0 GPT Image 1.5 was saved as
	 * gpt-image-1-5, which is not OpenAI's model ID (gh-41).
	 */
	public function testUpdateReplacesRetiredImageModel(): void
	{
		$snapshot = $this->params(['image_service', 'image_model']);

		try
		{
			$this->writeParams(['image_service' => 'OpenAI', 'image_model' => 'gpt-image-1-5']);

			$this->reinstallPackage();

			$this->assertSame(
				['image_service' => 'OpenAI', 'image_model' => 'gpt-image-2.5-sunburst'],
				$this->params(['image_service', 'image_model']),
				'The retired GPT Image 1.5 model was not replaced'
			);
		}
		finally
		{
			$this->writeParams($snapshot);
		}
	}

	/** Google shut down every Imagen model; the Imagen service is replaced with Gemini (gh-46). */
	public function testUpdateReplacesImagenWithGemini(): void
	{
		$snapshot = $this->params(['image_service', 'image_model']);

		try
		{
			$this->writeParams(['image_service' => 'Imagen', 'image_model' => 'imagen-4.0-generate-001']);

			$this->reinstallPackage();

			$this->assertSame(
				['image_service' => 'Gemini', 'image_model' => 'gemini-nano-banana-2.1'],
				$this->params(['image_service', 'image_model']),
				'The Imagen service was not replaced with Gemini'
			);
		}
		finally
		{
			$this->writeParams($snapshot);
		}
	}

	/**
	 * Perplexity's Sonar models are replaced with the Agent API effort levels (gh-46). Uses the Generate action's model
	 * option, so the provider settings the suite runs with (service, model) are only touched for the service name.
	 */
	public function testUpdateReplacesPerplexitySonarModels(): void
	{
		$snapshot = $this->params(['service', 'gen_model']);

		try
		{
			$this->writeParams(['service' => 'Perplexity', 'gen_model' => 'sonar-reasoning-pro']);

			$this->reinstallPackage();

			$this->assertSame(
				['service' => 'Perplexity', 'gen_model' => 'low'],
				$this->params(['service', 'gen_model']),
				'The Sonar model was not replaced with its Agent API effort level'
			);
		}
		finally
		{
			$this->writeParams($snapshot);
		}
	}

	/**
	 * Up to 2.1.0 "EU Single Cluster" saved api.us.bfl.ai. Options without the marker were saved by such a version: the
	 * update gives them the endpoint they chose, and sets the marker (gh-46).
	 */
	public function testUpdateCorrectsFluxEndpointSavedWithSwappedLabels(): void
	{
		$names    = ['image_flux_endpoint', 'image_flux_endpoint_fixed'];
		$snapshot = $this->params($names);

		try
		{
			$this->writeParams(['image_flux_endpoint' => 'api.us.bfl.ai', 'image_flux_endpoint_fixed' => self::MISSING]);

			$this->reinstallPackage();

			$this->assertSame(
				['image_flux_endpoint' => 'api.eu1.bfl.ai', 'image_flux_endpoint_fixed' => '1'],
				$this->params($names),
				'The Flux endpoint chosen under the swapped label was not corrected'
			);

			// Updating again must not swap it back.
			$this->reinstallPackage();

			$this->assertSame(
				['image_flux_endpoint' => 'api.eu1.bfl.ai', 'image_flux_endpoint_fixed' => '1'],
				$this->params($names),
				'A second update swapped the Flux endpoint back'
			);
		}
		finally
		{
			$this->writeParams($snapshot);
		}
	}

	/**
	 * The Imagen service, removed in 3.0.0, is deleted on update; Joomla leaves files a new version no longer has.
	 */
	public function testUpdateRemovesImagenServiceFolder(): void
	{
		$folder = self::config()['site']['root'] . '/plugins/system/aitiny/src/Library/ImageService/Imagen';

		@mkdir($folder, 0777, true);
		file_put_contents($folder . '/Service.php', "<?php\n");

		$this->assertFileExists($folder . '/Service.php', 'Could not simulate the 2.1.0 Imagen service folder');

		$this->reinstallPackage();

		clearstatcache();
		$this->assertDirectoryDoesNotExist($folder, 'The update left the Imagen service folder behind');
		$this->assertFileExists(
			dirname($folder) . '/Gemini/Service.php', 'The update removed more than the Imagen service folder'
		);
	}

	/**
	 * The given saved options, as option name => value (MISSING when not saved).
	 *
	 * @param   string[]  $names
	 *
	 * @return  array<string, string>
	 */
	private function params(array $names): array
	{
		$columns = array_map(
			fn(string $name) => sprintf("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.%s')), '%s')", $name, self::MISSING),
			$names
		);
		$rows    = self::docker()->sql('SELECT ' . implode(', ', $columns) . ' FROM #__extensions WHERE ' . self::WHERE);

		$this->assertCount(1, $rows, 'AITiny is not installed');

		return array_combine($names, $rows[0]);
	}

	/**
	 * Saves options: MISSING removes the option, anything else sets it. Values are limited to letters, digits, "_", "."
	 * and "-", since they are written into the SQL as they are.
	 *
	 * @param   array<string, string>  $values
	 */
	private function writeParams(array $values): void
	{
		$remove = [];
		$set    = [];

		foreach ($values as $name => $value)
		{
			if ($value === self::MISSING)
			{
				$remove[] = "'$.$name'";

				continue;
			}

			$this->assertMatchesRegularExpression('/^[\w.\-]*$/', $value, "$name: unexpected value");

			$set[] = "'$.$name', '$value'";
		}

		$params = "COALESCE(NULLIF(params, ''), '{}')";
		$params = $set ? sprintf('JSON_SET(%s, %s)', $params, implode(', ', $set)) : $params;
		$params = $remove ? sprintf('JSON_REMOVE(%s, %s)', $params, implode(', ', $remove)) : $params;

		self::docker()->sql("UPDATE #__extensions SET params = $params WHERE " . self::WHERE);
	}

	private function tokenParamNames(): array
	{
		$names = [];

		foreach (self::ACTIONS as $action)
		{
			$names[] = $action . '_completion_tokens';
			$names[] = $action . '_max_completion_tokens';
		}

		return $names;
	}

	/**
	 * Installs the package run.sh installed (the newest in release/) again. The plugin exists, so Joomla runs the
	 * installer's update route.
	 */
	private function reinstallPackage(): void
	{
		$packages = glob(__DIR__ . '/../../../../release/plg_system_aitiny-*.zip') ?: [];
		usort($packages, fn(string $a, string $b) => filemtime($b) <=> filemtime($a));

		$this->assertNotEmpty($packages, 'No plg_system_aitiny-*.zip in release/');

		$copy = self::config()['site']['root'] . '/e2e-aitiny-update.zip';
		copy($packages[0], $copy);

		try
		{
			self::docker()->joomlaCli('extension:install', '--path=/var/www/html/e2e-aitiny-update.zip');
		}
		finally
		{
			@unlink($copy);
		}

		$rows = self::docker()->sql('SELECT enabled FROM #__extensions WHERE ' . self::WHERE);

		$this->assertSame([['1']], $rows, 'AITiny is not installed and enabled after the update');
	}
}
