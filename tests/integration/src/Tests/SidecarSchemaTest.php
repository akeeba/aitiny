<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\SidecarTestCase;

/**
 * The AI overlay's four tables exist after installing AITiny, and after updating from a version without them (2.1.0):
 * the update runs sql/updates/mysql/3.0.0.sql. An update over a version which has them keeps their data.
 */
final class SidecarSchemaTest extends SidecarTestCase
{
	private const TABLES = ['aitiny_conversations', 'aitiny_messages', 'aitiny_memory', 'aitiny_dream_state'];

	private const WHERE = "type = 'plugin' AND folder = 'system' AND element = 'aitiny'";

	public function testInstallCreatedTheTables(): void
	{
		$this->assertSame(self::TABLES, $this->existingTables(), 'The installed AITiny lacks some of its tables');
		$this->assertSame(
			[[$this->newestSchemaVersion()]], $this->schemaVersion(), "The installer did not record AITiny's schema version"
		);
	}

	/**
	 * A 2.1.0 install has no tables and no schema version. Updating it creates the tables.
	 */
	public function testUpdateFromAVersionWithoutTablesCreatesThem(): void
	{
		$drop = implode(', ', array_map(fn(string $table) => "#__$table", self::TABLES));

		self::docker()->sql("DROP TABLE IF EXISTS $drop");
		self::docker()->sql(
			'DELETE s FROM #__schemas s JOIN #__extensions e ON e.extension_id = s.extension_id WHERE e.' . str_replace(
				' AND ', ' AND e.', self::WHERE
			)
		);

		try
		{
			$this->assertSame([], $this->existingTables(), 'Could not simulate a 2.1.0 install');

			$this->reinstallPackage();

			$this->assertSame(self::TABLES, $this->existingTables(), 'The update did not create the tables');
			$this->assertSame(
				[[$this->newestSchemaVersion()]], $this->schemaVersion(), 'The update did not record the schema version'
			);
		}
		finally
		{
			// Whatever happened, the rest of the suite needs the tables.
			if ($this->existingTables() !== self::TABLES)
			{
				self::docker()->sql(
					file_get_contents(__DIR__ . '/../../../../plugins/system/aitiny/sql/install/mysql/install.sql')
				);
			}
		}
	}

	/**
	 * Updating over a version which already has the tables leaves them, and what they hold, alone.
	 */
	public function testUpdateKeepsTheData(): void
	{
		$id = self::createConversation(self::adminBrowser(), 'Kept across updates');

		$this->reinstallPackage();

		$this->assertSame(
			[['Kept across updates']],
			self::docker()->sql("SELECT m.content FROM #__aitiny_messages m WHERE m.conversation_id = $id"),
			'The update lost the saved conversations'
		);
	}

	/**
	 * The AI overlay's tables which exist, in the order of TABLES.
	 *
	 * @return  string[]
	 */
	private function existingTables(): array
	{
		$names = implode(', ', array_map(fn(string $table) => "'#__$table'", self::TABLES));
		$rows  = self::docker()->sql(
			"SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($names)"
		);
		$found = array_map(fn(array $row) => substr($row[0], strlen(self::config()['db']['prefix'])), $rows);

		return array_values(array_filter(self::TABLES, fn(string $table) => in_array($table, $found, true)));
	}

	private function schemaVersion(): array
	{
		return self::docker()->sql(
			'SELECT s.version_id FROM #__schemas s JOIN #__extensions e ON e.extension_id = s.extension_id WHERE e.'
			. str_replace(' AND ', ' AND e.', self::WHERE)
		);
	}

	/**
	 * The newest version in sql/updates/mysql: what Joomla records as the schema version.
	 */
	private function newestSchemaVersion(): string
	{
		$versions = array_map(
			fn(string $file) => basename($file, '.sql'),
			glob(__DIR__ . '/../../../../plugins/system/aitiny/sql/updates/mysql/*.sql') ?: []
		);

		usort($versions, 'version_compare');

		$this->assertNotEmpty($versions, 'No schema update files');

		return end($versions);
	}

	/**
	 * Installs the package run.sh installed (the newest in release/) again. The plugin exists, so Joomla runs the
	 * installer's update route. See UpdateMigrationTest.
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

		$this->assertSame([['1']], self::docker()->sql('SELECT enabled FROM #__extensions WHERE ' . self::WHERE));
	}
}
