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
 * installed again over it, which Joomla runs as an update. Only the token keys are read or written: the saved options
 * also hold API keys.
 */
final class UpdateMigrationTest extends AbstractE2ETestCase
{
	/** Up to 2.1.0 these actions saved their maximum completion tokens as "<action>_completion_tokens" (gh-38). */
	private const ACTIONS = ['friendly', 'professional', 'concise', 'custom', 'alt', 'metagen'];

	private const MISSING = '<missing>';

	private const WHERE = "type = 'plugin' AND folder = 'system' AND element = 'aitiny'";

	public function testUpdateRenamesPre220CompletionTokens(): void
	{
		$snapshot = $this->tokenParams();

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

			$this->writeTokenParams($old + $new);

			$this->reinstallPackage();

			$after = $this->tokenParams();

			foreach (self::ACTIONS as $i => $action)
			{
				$this->assertSame(
					self::MISSING, $after[$action . '_completion_tokens'], "$action: the pre-2.2.0 option was not removed"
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
			$this->writeTokenParams($snapshot);
		}
	}

	/**
	 * The old and new token options of every renamed action, as option name => value (MISSING when not saved).
	 *
	 * @return  array<string, string>
	 */
	private function tokenParams(): array
	{
		$names   = $this->tokenParamNames();
		$columns = array_map(
			fn(string $name) => sprintf("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.%s')), '%s')", $name, self::MISSING),
			$names
		);
		$rows    = self::docker()->sql('SELECT ' . implode(', ', $columns) . ' FROM #__extensions WHERE ' . self::WHERE);

		$this->assertCount(1, $rows, 'AITiny is not installed');

		return array_combine($names, $rows[0]);
	}

	/**
	 * Saves token options: MISSING removes the option, anything else sets it. Values are numeric strings only.
	 *
	 * @param   array<string, string>  $values
	 */
	private function writeTokenParams(array $values): void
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

			$this->assertMatchesRegularExpression('/^\d*$/', $value, "$name: unexpected value");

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
