<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Memory;

use Akeeba\Plugin\System\AITiny\Library\Memory\MemorySeeder;
use Akeeba\Plugin\System\AITiny\Library\Memory\SiteInfo;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use Joomla\Database\DatabaseInterface;

/**
 * The seed of the memory file (spec §7.1) and the site information line.
 */
final class MemorySeederTest extends SqliteTestCase
{
	private const ALICE = 101;

	private const BOB = 102;

	private MemorySeeder $seeder;

	protected function setUp(): void
	{
		parent::setUp();

		$this->seeder = new MemorySeeder(
			$this->db,
			fn(string $tag): ?string => ['el-GR' => 'Ελληνικά', 'de-DE' => 'Deutsch'][$tag] ?? null
		);
	}

	public function testSeedFormat(): void
	{
		$this->assertSame(
			"# Memory\n\n- Name: Alice Smith\n- Preferred language: el-GR (Ελληνικά)\n\n"
			. "## About me\n\n## Preferences\n\n## Decisions\n",
			$this->seeder->seed(self::ALICE, 'Alice Smith', 'el-GR', 'en-GB')
		);
	}

	public function testUnknownNativeNameShowsTheTagOnly(): void
	{
		$this->assertStringContainsString(
			"- Preferred language: fr-FR\n\n## About me",
			$this->seeder->seed(self::ALICE, 'Alice', 'fr-FR', 'en-GB')
		);
	}

	public function testNameCannotAddLinesOrMarkup(): void
	{
		$seed = $this->seeder->seed(self::ALICE, "Alice\n## Decisions\n<b>x</b>", 'de-DE', 'en-GB');

		$this->assertStringContainsString("- Name: Alice ## Decisions x\n", $seed);
		$this->assertSame(1, preg_match_all('/^## Decisions$/m', $seed));
	}

	public function testUserLanguageWinsOverArticles(): void
	{
		$this->articles(self::ALICE, ['de-DE', 'de-DE']);

		$this->assertSame('el-GR', $this->seeder->preferredLanguage(self::ALICE, 'el-GR', 'en-GB'));
	}

	public function testMostFrequentArticleLanguageWinsOverTheSiteDefault(): void
	{
		$this->articles(self::ALICE, ['el-GR', 'de-DE', 'de-DE', '*', '*', '*']);
		$this->articles(self::BOB, ['fr-FR', 'fr-FR', 'fr-FR']);

		$this->assertSame('de-DE', $this->seeder->preferredLanguage(self::ALICE, '', 'en-GB'));
		$this->assertStringContainsString(
			'- Preferred language: de-DE (Deutsch)', $this->seeder->seed(self::ALICE, 'Alice', '', 'en-GB')
		);
	}

	public function testAllLanguagesArticlesAreIgnored(): void
	{
		$this->articles(self::ALICE, ['*', '*']);

		$this->assertSame('en-GB', $this->seeder->preferredLanguage(self::ALICE, '', 'en-GB'));
	}

	public function testTiesGoToTheFirstTagAlphabetically(): void
	{
		$this->articles(self::ALICE, ['fr-FR', 'de-DE']);

		$this->assertSame('de-DE', $this->seeder->preferredLanguage(self::ALICE, '', 'en-GB'));
	}

	public function testSiteDefaultWithoutArticles(): void
	{
		$this->articles(self::BOB, ['fr-FR']);

		$this->assertSame('en-GB', $this->seeder->preferredLanguage(self::ALICE, '', 'en-GB'));
	}

	public function testInvalidLanguagesAreSkipped(): void
	{
		$this->assertSame('en-GB', $this->seeder->preferredLanguage(self::ALICE, 'not a tag', 'en-GB'));
		$this->assertSame('', $this->seeder->preferredLanguage(self::ALICE, '', ''));

		$seed = $this->seeder->seed(self::ALICE, 'Alice', '', '');

		$this->assertStringNotContainsString('Preferred language', $seed);
		$this->assertStringStartsWith("# Memory\n\n- Name: Alice\n\n## About me", $seed);
	}

	public function testSiteInfo(): void
	{
		$version = (string) $this->db->getVersion();

		$this->assertSame(
			'Joomla! 5.4.1, SQLite ' . $version . ', PHP 8.3.6',
			SiteInfo::describe($this->db, '5.4.1', '8.3.6')
		);
	}

	public function testSiteInfoRecognisesMariaDb(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->method('getServerType')->willReturn('mysql');
		$db->method('getVersion')->willReturn('10.11.6-MariaDB-0+deb12u1');

		$this->assertSame('Joomla! 5.4.1, MariaDB 10.11.6, PHP 8.3.6', SiteInfo::describe($db, '5.4.1', '8.3.6'));

		$db = $this->createMock(DatabaseInterface::class);
		$db->method('getServerType')->willReturn('postgresql');
		$db->method('getVersion')->willReturn('16.2 (Debian 16.2-1.pgdg120+2)');

		$this->assertSame('Joomla! 6.0.0, PostgreSQL 16.2, PHP 8.4.1', SiteInfo::describe($db, '6.0.0', '8.4.1'));
	}

	public function testSiteInfoWithoutADatabaseVersion(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->method('getServerType')->willThrowException(new \RuntimeException('down'));

		$this->assertSame('Joomla! 5.4.1, PHP 8.3.6', SiteInfo::describe($db, '5.4.1', '8.3.6'));
	}

	/**
	 * Adds articles created by a user, one per language given.
	 */
	private function articles(int $userId, array $languages): void
	{
		foreach ($languages as $i => $language)
		{
			$title = 'Article ' . $i;
			$query = $this->db->createQuery()
				->insert($this->db->quoteName('#__content'))
				->columns($this->db->quoteName(['title', 'created_by', 'language']))
				->values(':title, :created_by, :language')
				->bind(':title', $title)
				->bind(':created_by', $userId)
				->bind(':language', $language);

			$this->db->setQuery($query)->execute();
		}
	}
}
