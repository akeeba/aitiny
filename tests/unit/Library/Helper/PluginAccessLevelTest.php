<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\PluginAccessLevel;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * AITiny's own plugin Access must be Public: reading and fixing the stored value, and who gets which warning.
 */
final class PluginAccessLevelTest extends SqliteTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->db->setQuery(
			'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` TEXT NOT NULL, `element` TEXT NOT NULL, '
			. '`folder` TEXT NOT NULL, `access` INTEGER NOT NULL DEFAULT 1)'
		)->execute();
		$this->db->setQuery('CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` TEXT NOT NULL)')->execute();
		$this->db->setQuery(
			"INSERT INTO `#__viewlevels` (`id`, `title`) VALUES (1, 'Public'), (2, 'Registered'), (3, 'Special'), "
			. "(6, 'Super Users')"
		)->execute();
		$this->db->setQuery(
			"INSERT INTO `#__extensions` (`extension_id`, `type`, `element`, `folder`, `access`) VALUES "
			. "(10, 'plugin', 'aitiny', 'system', 3), "
			// Look-alikes which must never be read or changed.
			. "(11, 'plugin', 'aitiny', 'content', 3), (12, 'module', 'aitiny', 'system', 3), "
			. "(13, 'plugin', 'cache', 'system', 3)"
		)->execute();
	}

	public function testReadsTheStoredAccessAndItsTitle(): void
	{
		$this->assertSame(['level' => 3, 'title' => 'Special'], $this->repository()->read());
	}

	/**
	 * joomla/database 2.0+ deprecates setQuery()'s $offset and $limit. Its trigger_deprecation() is silenced with @,
	 * which PHPUnit does not report, so catch it here.
	 */
	public function testReadRaisesNoDeprecation(): void
	{
		$deprecations = [];

		set_error_handler(
			function (int $errno, string $errstr) use (&$deprecations): bool {
				$deprecations[] = $errstr;

				return true;
			},
			E_USER_DEPRECATED | E_DEPRECATED
		);

		try
		{
			$this->repository()->read();
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertSame([], $deprecations);
	}

	public function testTitleIsNullForAMissingViewLevel(): void
	{
		$this->setAccess(9);

		$stored = $this->repository()->read();

		$this->assertSame(['level' => 9, 'title' => null], $stored);
		$this->assertSame('PLG_SYSTEM_AITINY_ACCESSCHECK_UNKNOWN_LEVEL:9', PluginAccessLevel::levelName($stored));
	}

	public function testReadsNullWithoutAITinysRow(): void
	{
		$this->db->setQuery('DELETE FROM `#__extensions` WHERE `extension_id` = 10')->execute();

		$this->assertNull($this->repository()->read());
	}

	public function testMakePublicChangesOnlyAITiny(): void
	{
		$this->repository()->makePublic();

		$this->assertSame(['level' => 1, 'title' => 'Public'], $this->repository()->read());
		$this->assertSame(
			[11 => 3, 12 => 3, 13 => 3],
			array_map(
				'intval',
				$this->db->setQuery(
					'SELECT `extension_id`, `access` FROM `#__extensions` WHERE `extension_id` <> 10 ORDER BY `extension_id`'
				)->loadAssocList('extension_id', 'access')
			)
		);
	}

	public function testLevelNameIsTheTitle(): void
	{
		$this->assertSame('Special', PluginAccessLevel::levelName(['level' => 3, 'title' => 'Special']));
	}

	/**
	 * @return array<string, array{0: int|null, 1: bool, 2: bool, 3: string|null}>
	 */
	public static function notices(): array
	{
		return [
			'Public, editor'                       => [1, true, true, null],
			'Public, feature user'                 => [1, true, false, null],
			'unknown Access'                       => [null, true, true, null],
			'Special, can edit plugins and use AI' => [3, true, true, PluginAccessLevel::NOTICE_FIX],
			'Special, can edit plugins only'       => [3, false, true, PluginAccessLevel::NOTICE_FIX],
			'Special, uses AI only'                => [3, true, false, PluginAccessLevel::NOTICE_ASK],
			'Special, neither'                     => [3, false, false, null],
			'Registered, uses AI only'             => [2, true, false, PluginAccessLevel::NOTICE_ASK],
			'Guest, can edit plugins'              => [5, false, true, PluginAccessLevel::NOTICE_FIX],
		];
	}

	#[DataProvider('notices')]
	public function testNoticeFor(?int $level, bool $usesAITiny, bool $canEditPlugins, ?string $expected): void
	{
		$this->assertSame($expected, PluginAccessLevel::noticeFor($level, $usesAITiny, $canEditPlugins));
	}

	public function testOnlyUsersOfAITinyOrPluginEditorsCanSeeTheNotice(): void
	{
		$this->assertTrue(PluginAccessLevel::canSeeNotice(true, false));
		$this->assertTrue(PluginAccessLevel::canSeeNotice(false, true));
		$this->assertFalse(PluginAccessLevel::canSeeNotice(false, false));
	}

	public function testOwnEditPage(): void
	{
		$this->assertTrue(PluginAccessLevel::isOwnEditPage('com_plugins', 'plugin', 10, 10));
		$this->assertFalse(PluginAccessLevel::isOwnEditPage('com_plugins', 'plugin', 13, 10), 'Another plugin');
		$this->assertFalse(PluginAccessLevel::isOwnEditPage('com_plugins', 'plugins', 0, 10), 'The plugins list');
		$this->assertFalse(PluginAccessLevel::isOwnEditPage('com_content', 'plugin', 10, 10));
		$this->assertFalse(PluginAccessLevel::isOwnEditPage('com_plugins', 'plugin', 0, 0), 'Unknown plugin ID');
	}

	public function testFixUrlCarriesTheTokenAndTheReturnUrl(): void
	{
		$return = 'https://www.example.com/administrator/index.php?option=com_content&view=articles&filter[search]=a+b';
		$url    = PluginAccessLevel::fixUrl('0123456789abcdef0123456789abcdef', $return);

		$this->assertStringStartsWith('index.php?option=com_ajax&plugin=aitiny&group=system&format=raw&aktask=fixAccess&', $url);

		parse_str(parse_url($url, PHP_URL_QUERY), $query);

		$this->assertSame('1', $query['0123456789abcdef0123456789abcdef'] ?? null);
		$this->assertSame('fixAccess', $query['aktask']);
		$this->assertSame($return, PluginAccessLevel::decodeReturnUrl($query['return']));
	}

	public function testInvalidReturnUrlsDecodeToNull(): void
	{
		$this->assertNull(PluginAccessLevel::decodeReturnUrl(''));
		$this->assertNull(PluginAccessLevel::decodeReturnUrl('not base64!'));
	}

	private function repository(): PluginAccessLevel
	{
		return new PluginAccessLevel($this->db);
	}

	private function setAccess(int $level): void
	{
		$this->db->setQuery('UPDATE `#__extensions` SET `access` = ' . $level . ' WHERE `extension_id` = 10')->execute();
	}
}
