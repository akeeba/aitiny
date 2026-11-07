<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Source;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use SimpleXMLElement;

/**
 * The plugin manifest's database schema, files and AI overlay options are complete and consistent.
 *
 * Joomla's installer aborts on a missing file or folder, so a typo here breaks every install and update.
 */
final class SidecarManifestTest extends SqliteTestCase
{
	private const PLUGIN_ROOT = __DIR__ . '/../../../plugins/system/aitiny';

	private const TABLES = ['aitiny_conversations', 'aitiny_messages', 'aitiny_memory', 'aitiny_dream_state'];

	public function testEverySqlFileExists(): void
	{
		$files = $this->manifest()->xpath('/extension/install/sql/file | /extension/uninstall/sql/file');

		$this->assertCount(4, $files);

		foreach ($files as $file)
		{
			$this->assertFileExists(self::PLUGIN_ROOT . '/' . trim((string) $file));
			$this->assertSame('utf8', (string) $file['charset']);
			$this->assertContains((string) $file['driver'], ['mysql', 'postgresql']);
		}
	}

	public function testEverySchemaPathExistsAndHasUpdates(): void
	{
		$paths = $this->manifest()->xpath('/extension/update/schemas/schemapath');
		$types = [];

		foreach ($paths as $path)
		{
			$types[] = (string) $path['type'];
			$dir     = self::PLUGIN_ROOT . '/' . trim((string) $path);

			$this->assertDirectoryExists($dir);
			$this->assertNotEmpty(glob($dir . '/*.sql'), 'No update files in ' . trim((string) $path));
		}

		$this->assertEqualsCanonicalizing(['mysql', 'postgresql'], $types);
	}

	public function testEveryPackagedFolderExists(): void
	{
		$manifest = $this->manifest();

		foreach ($manifest->xpath('/extension/files/folder') as $folder)
		{
			$this->assertDirectoryExists(self::PLUGIN_ROOT . '/' . trim((string) $folder));
		}

		foreach ($manifest->xpath('/extension/files/filename') as $file)
		{
			$this->assertFileExists(self::PLUGIN_ROOT . '/' . trim((string) $file));
		}

		$this->assertContains('sql', array_map('trim', array_map('strval', $manifest->xpath('/extension/files/folder'))));
		$this->assertContains('forms', array_map('trim', array_map('strval', $manifest->xpath('/extension/files/folder'))));
	}

	public function testTheDreamTaskFormIsValid(): void
	{
		$form = new SimpleXMLElement(file_get_contents(self::PLUGIN_ROOT . '/forms/dream.xml'));

		$this->assertCount(1, $form->xpath('/form/fields[@name="params"]/fieldset[@name="task_params"]'));
	}

	public static function drivers(): array
	{
		return ['MySQL' => ['mysql'], 'PostgreSQL' => ['postgresql']];
	}

	/**
	 * An existing install has no #__schemas row, so Joomla runs every update file: it must create the tables safely.
	 */
	#[DataProvider('drivers')]
	public function testUpdateFilesCreateTheSameTablesAsTheInstallFile(string $driver): void
	{
		$install = file_get_contents(self::PLUGIN_ROOT . "/sql/install/$driver/install.sql");

		$this->assertSame(self::TABLES, $this->createdTables($install));

		foreach (glob(self::PLUGIN_ROOT . "/sql/updates/$driver/*.sql") as $update)
		{
			$this->assertSame($install, file_get_contents($update), basename($update));
		}
	}

	#[DataProvider('drivers')]
	public function testUninstallDropsEveryTable(string $driver): void
	{
		$sql = file_get_contents(self::PLUGIN_ROOT . "/sql/uninstall/$driver/uninstall.sql");

		preg_match_all('/DROP TABLE IF EXISTS [`"]#__(\w+)[`"]/', $sql, $matches);

		$this->assertEqualsCanonicalizing(self::TABLES, $matches[1]);
	}

	/**
	 * The unit tests' SQLite schema has the same tables and columns as the MySQL and PostgreSQL schemas.
	 */
	#[DataProvider('drivers')]
	public function testTheTestSchemaMatchesTheRealOne(string $driver): void
	{
		$sql        = file_get_contents(self::PLUGIN_ROOT . "/sql/install/$driver/install.sql");
		$statements = $this->createStatements($sql);

		$this->assertSame(self::TABLES, array_keys($statements));

		foreach ($statements as $table => $body)
		{
			preg_match_all('/^\s*[`"](\w+)[`"]\s/m', $body, $matches);

			$this->assertNotEmpty($matches[1], $table);

			$sqliteColumns = array_column(
				$this->db->setQuery('PRAGMA table_info(' . $this->db->quoteName('#__' . $table) . ')')
					->loadAssocList(),
				'name'
			);

			$this->assertSame($matches[1], $sqliteColumns, $table);
		}
	}

	public function testShortcutDefaultsMatchTheCode(): void
	{
		foreach (SidecarAccess::SHORTCUTS as $name => $default)
		{
			$this->assertSame($default, (string) $this->field('sidecar_shortcut_' . $name)['default'], $name);
		}
	}

	public static function features(): array
	{
		return array_combine(SidecarAccess::FEATURES, array_map(fn($f) => [$f], SidecarAccess::FEATURES));
	}

	#[DataProvider('features')]
	public function testGroupListsDefaultToSuperUsersAllowedAndNobodyDenied(string $feature): void
	{
		$allow = $this->field($feature . '_groups_allow');
		$deny  = $this->field($feature . '_groups_deny');

		$this->assertSame('usergrouplist', (string) $allow['type']);
		$this->assertSame('true', (string) $allow['multiple']);
		$this->assertSame('8', (string) $allow['default']);
		$this->assertSame('usergrouplist', (string) $deny['type']);
		$this->assertSame('', (string) $deny['default']);
	}

	public function testMasterSwitchDefaults(): void
	{
		$this->assertSame('1', (string) $this->field('sidecar_enabled')['default']);
		$this->assertSame('1', (string) $this->field('sidecar_button')['default']);
		$this->assertSame('1', (string) $this->field('conversations_save')['default']);
		$this->assertSame('1', (string) $this->field('memory_enabled')['default']);
		$this->assertSame('0', (string) $this->field('dream_enabled')['default']);
		$this->assertSame('overlay', (string) $this->field('dream_trigger')['default']);
	}

	/**
	 * The Dream service offers "same as the main service" plus exactly the main service's choices.
	 */
	public function testDreamServicesMatchTheMainServices(): void
	{
		$main  = array_map(fn($o) => (string) $o['value'], $this->field('service')->xpath('option'));
		$dream = array_map(fn($o) => (string) $o['value'], $this->field('dream_service')->xpath('option'));

		$this->assertSame(array_merge([''], $main), $dream);
	}

	/**
	 * Conversations, Memory and Dream are the three sections of one Memory tab, in that order.
	 */
	public function testConversationsMemoryAndDreamShareOneTab(): void
	{
		$manifest = $this->manifest();

		$this->assertSame([], $manifest->xpath('//config//fieldset[@name="conversations" or @name="dream"]'));

		$fieldsets = $manifest->xpath('//config//fieldset[@name="memory"]');
		$this->assertCount(1, $fieldsets);

		// The tab holds a custom field type (AIModel), which needs the prefix on its own fieldset.
		$this->assertSame('Akeeba\Plugin\System\AITiny\Field', (string) $fieldsets[0]['addfieldprefix']);

		$names    = array_map(fn($f) => (string) $f['name'], $fieldsets[0]->xpath('field'));
		$sections = array_values(array_filter($names, fn($n) => in_array($n, ['conversations_sep', 'memory_sep', 'dream_sep'])));

		$this->assertSame(['conversations_sep', 'memory_sep', 'dream_sep'], $sections);

		foreach ($names as $name)
		{
			$section = match (true)
			{
				str_starts_with($name, 'conversations_') => 'conversations_sep',
				str_starts_with($name, 'memory_')        => 'memory_sep',
				str_starts_with($name, 'dream_')         => 'dream_sep',
			};

			$this->assertGreaterThanOrEqual(array_search($section, $names), array_search($name, $names), $name);
		}
	}

	/**
	 * Every Dream option shows only when Save conversations and Enable Memory are both Yes. Joomla's showon does not
	 * cascade, so each field states both conditions itself.
	 */
	public function testDreamOptionsNeedConversationsAndMemory(): void
	{
		$fields = $this->manifest()->xpath('//config//fieldset[@name="memory"]/field[starts-with(@name, "dream_")]');

		$this->assertNotEmpty($fields);

		foreach ($fields as $field)
		{
			$name = (string) $field['name'];

			// The section heading always shows: its description says what Dream needs.
			if ($name === 'dream_sep')
			{
				$this->assertSame('', (string) $field['showon']);

				continue;
			}

			$this->assertStringStartsWith(
				'conversations_save:1[AND]memory_enabled:1', (string) $field['showon'], $name
			);
			$this->assertStringNotContainsString('[OR]', (string) $field['showon'], $name);
		}
	}

	/**
	 * Dream's model is a drop-down of the Dream service's models, with "Use Default" for the main model.
	 */
	public function testDreamModelIsAModelDropDownOfTheDreamService(): void
	{
		$field = $this->field('dream_model');

		$this->assertSame('AIModel', (string) $field['type']);
		$this->assertSame('true', (string) $field['inherit']);
		$this->assertSame('dream_service', (string) $field['servicefield']);
		$this->assertSame('dream_endpoint', (string) $field['endpointfield']);
		$this->assertSame('dream_apikey', (string) $field['apikeyfield']);
	}

	/**
	 * Every language key the AI overlay's option fieldsets use exists in the en-GB language file.
	 */
	public function testEveryOptionLanguageKeyExists(): void
	{
		$strings = parse_ini_file(
			self::PLUGIN_ROOT . '/language/en-GB/plg_system_aitiny.ini', false, INI_SCANNER_RAW
		);

		$this->assertIsArray($strings);

		$keys = [];

		foreach (['sidecar', 'memory'] as $fieldset)
		{
			$nodes = $this->manifest()->xpath(
				sprintf(
					'//config//fieldset[@name="%1$s"]/@label | //config//fieldset[@name="%1$s"]/@description'
					. ' | //config//fieldset[@name="%1$s"]//@label | //config//fieldset[@name="%1$s"]//@description'
					. ' | //config//fieldset[@name="%1$s"]//option',
					$fieldset
				)
			);

			foreach ($nodes as $node)
			{
				$key = trim((string) $node);

				if (str_starts_with($key, 'PLG_SYSTEM_AITINY_'))
				{
					$keys[] = $key;
				}
			}
		}

		$this->assertNotEmpty($keys);

		foreach (array_unique($keys) as $key)
		{
			$this->assertArrayHasKey($key, $strings, $key);
		}
	}

	/**
	 * @return string[]  The tables created by an SQL file, without the prefix, in order.
	 */
	private function createdTables(string $sql): array
	{
		preg_match_all('/CREATE TABLE IF NOT EXISTS [`"]#__(\w+)[`"]/', $sql, $matches);

		// Every CREATE TABLE must be guarded.
		$this->assertSame(substr_count($sql, 'CREATE TABLE'), count($matches[1]));

		return $matches[1];
	}

	/**
	 * @return array<string, string>  table => the body of its CREATE TABLE statement
	 */
	private function createStatements(string $sql): array
	{
		preg_match_all('/CREATE TABLE IF NOT EXISTS [`"]#__(\w+)[`"] \((.*?)\n\)/s', $sql, $matches);

		return array_combine($matches[1], $matches[2]);
	}

	private function manifest(): SimpleXMLElement
	{
		return new SimpleXMLElement(file_get_contents(self::PLUGIN_ROOT . '/aitiny.xml'));
	}

	private function field(string $name): SimpleXMLElement
	{
		$fields = $this->manifest()->xpath(sprintf('//config//field[@name="%s"]', $name));

		$this->assertCount(1, $fields, $name);

		return $fields[0];
	}
}
