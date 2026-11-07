<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Extension;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessCheckTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ScriptOptionsTrait;
use Akeeba\Plugin\System\AITiny\Library\Helper\PluginAccessLevel;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\UserContext;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The backend warning about AITiny's own Access: who sees it, with which wording, and that the stored Access is read at
 * most once per request and only for a user who could see the warning.
 */
final class AccessCheckTraitTest extends SqliteTestCase
{
	private const PLUGIN_ID = 10;

	/**
	 * A Super User: may edit plugins, view levels Public, Registered, Special and Super Users.
	 */
	private const SUPER_USER = ['levels' => [1, 2, 3, 6], 'editPlugins' => true];

	/**
	 * A backend user who may not edit plugins: view levels Public, Registered and Special.
	 */
	private const EDITOR = ['levels' => [1, 2, 3], 'editPlugins' => false];

	/**
	 * A Manager who may edit plugins, but none of AITiny's features (all default to Super Users).
	 */
	private const PLUGIN_MANAGER = ['levels' => [1, 2, 3], 'editPlugins' => true];

	private object $plugin;

	protected function setUp(): void
	{
		parent::setUp();

		$this->db->setQuery(
			'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` TEXT NOT NULL, `element` TEXT NOT NULL, '
			. '`folder` TEXT NOT NULL, `access` INTEGER NOT NULL DEFAULT 1)'
		)->execute();
		$this->db->setQuery('CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` TEXT NOT NULL)')->execute();
		$this->db->setQuery("INSERT INTO `#__viewlevels` (`id`, `title`) VALUES (1, 'Public'), (3, 'Special <&>')")->execute();
		$this->db->setQuery(
			"INSERT INTO `#__extensions` (`extension_id`, `type`, `element`, `folder`, `access`) VALUES "
			. '(' . self::PLUGIN_ID . ", 'plugin', 'aitiny', 'system', 3)"
		)->execute();

		PluginHelper::$plugins = ['system' => ['aitiny' => (object) ['id' => self::PLUGIN_ID]]];

		$this->plugin = new class($this->db) {
			use AccessCheckTrait {
				canUseAnyAITinyFeature as public;
				warnAboutPluginAccess as public;
			}
			use AccessLevelTrait;
			use ScriptOptionsTrait;

			private const USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise', 'custom'];

			public Registry $params;

			public bool $sidecarPage = true;

			public int $databaseCalls = 0;

			public int $languageLoads = 0;

			public object $app;

			protected $_type = 'system';

			protected $_name = 'aitiny';

			public function __construct(private DatabaseInterface $db)
			{
				$this->params = new Registry();
			}

			public function getApplication(): object
			{
				return $this->app;
			}

			public function getDatabase(): DatabaseInterface
			{
				$this->databaseCalls++;

				return $this->db;
			}

			public function getSidecarAccess(): SidecarAccess
			{
				$levels = $this->app->getIdentity()->getAuthorisedViewLevels();

				return new SidecarAccess(
					$this->params,
					new UserContext(100, 'Test', [1, 8], true, new Registry(), fn(int $level) => in_array($level, $levels, true))
				);
			}

			public function loadLanguage(): bool
			{
				$this->languageLoads++;

				return true;
			}

			private function isSidecarPage(): bool
			{
				return $this->sidecarPage;
			}
		};

		$this->setUser(self::SUPER_USER);
	}

	protected function tearDown(): void
	{
		PluginHelper::$plugins = [];

		parent::tearDown();
	}

	public function testPluginEditorGetsTheFixButton(): void
	{
		$this->plugin->warnAboutPluginAccess();

		$messages = $this->plugin->app->messages;

		$this->assertCount(1, $messages);
		$this->assertSame('warning', $messages[0][1]);

		$html = $messages[0][0];

		$this->assertStringContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_NOTICE:<strong>Special &lt;&amp;&gt;</strong>', $html, 'The level title is missing or not escaped');
		$this->assertStringContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_WHY', $html);
		$this->assertStringContainsString('class="btn btn-primary btn-sm"', $html);
		$this->assertStringContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_BTN_FIX', $html);
		$this->assertStringNotContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_ASK_ADMIN', $html);

		$this->assertSame(1, preg_match('/href="([^"]+)"/', $html, $match));

		$url = htmlspecialchars_decode($match[1]);

		$this->assertSame(PluginAccessLevel::fixUrl(Session::TEST_FORM_TOKEN, 'http://localhost/'), $url);
	}

	public function testFeatureUserWhoCannotEditPluginsIsToldToAskAnAdministrator(): void
	{
		$this->setUser(self::EDITOR);
		$this->plugin->params->set('gen_accesslevel', 3);

		$this->plugin->warnAboutPluginAccess();

		$this->assertCount(1, $this->plugin->app->messages);

		$html = $this->plugin->app->messages[0][0];

		$this->assertStringContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_ASK_ADMIN', $html);
		$this->assertStringNotContainsString('href=', $html);
		$this->assertStringNotContainsString('fixAccess', $html);
	}

	public function testPluginEditorWithoutFeaturesGetsTheFixButton(): void
	{
		$this->setUser(self::PLUGIN_MANAGER);

		$this->plugin->warnAboutPluginAccess();

		$this->assertCount(1, $this->plugin->app->messages);
		$this->assertStringContainsString('fixAccess', $this->plugin->app->messages[0][0]);
	}

	public function testNothingForAUserWhoNeitherUsesAITinyNorEditsPlugins(): void
	{
		$this->setUser(self::EDITOR);

		$this->plugin->warnAboutPluginAccess();

		$this->assertSame([], $this->plugin->app->messages);
		$this->assertSame(0, $this->plugin->databaseCalls, 'The Access was read for a user who cannot see the warning');
	}

	public function testNothingWhenTheAccessIsPublic(): void
	{
		$this->db->setQuery('UPDATE `#__extensions` SET `access` = 1')->execute();

		$this->plugin->warnAboutPluginAccess();

		$this->assertSame([], $this->plugin->app->messages);
		$this->assertSame(0, $this->plugin->languageLoads);
	}

	public function testNothingOnAITinysOwnEditPage(): void
	{
		$this->setUser(self::SUPER_USER, ['option' => 'com_plugins', 'view' => 'plugin', 'extension_id' => self::PLUGIN_ID]);

		$this->plugin->warnAboutPluginAccess();

		$this->assertSame([], $this->plugin->app->messages);
		$this->assertSame(0, $this->plugin->databaseCalls);
	}

	public function testShownOnAnotherPluginsEditPage(): void
	{
		$this->setUser(self::SUPER_USER, ['option' => 'com_plugins', 'view' => 'plugin', 'extension_id' => 99]);

		$this->plugin->warnAboutPluginAccess();

		$this->assertCount(1, $this->plugin->app->messages);
	}

	public function testNothingOutsideBackendHtmlPages(): void
	{
		$this->plugin->sidecarPage = false;

		$this->plugin->warnAboutPluginAccess();

		$this->assertSame([], $this->plugin->app->messages);
		$this->assertSame(0, $this->plugin->databaseCalls);
	}

	public function testReadsTheAccessOncePerRequest(): void
	{
		$this->plugin->warnAboutPluginAccess();
		$this->plugin->warnAboutPluginAccess();

		$this->assertCount(1, $this->plugin->app->messages);
		$this->assertSame(1, $this->plugin->databaseCalls);
	}

	public function testMissingViewLevelIsNamedByItsId(): void
	{
		$this->db->setQuery('UPDATE `#__extensions` SET `access` = 9')->execute();

		$this->plugin->warnAboutPluginAccess();

		$this->assertStringContainsString('PLG_SYSTEM_AITINY_ACCESSCHECK_UNKNOWN_LEVEL:9', $this->plugin->app->messages[0][0]);
	}

	public function testNeverThrows(): void
	{
		$this->db->setQuery('DROP TABLE `#__extensions`')->execute();

		$this->plugin->warnAboutPluginAccess();

		$this->assertSame([], $this->plugin->app->messages);
	}

	/**
	 * @return array<string, array{0: array, 1: bool}>  plugin params, can a Special (1, 2, 3) user use AITiny?
	 */
	public static function features(): array
	{
		$customAction = fn(array $options) => [
			'customactions' => [
				'customaction0' => $options + ['title' => 'Mine', 'system_prompt' => 'Be brief.', 'show' => 1, 'accesslevel' => 3],
			],
		];

		return [
			'defaults: Super Users only'           => [[], false],
			'a built-in action'                    => [['proofread_accesslevel' => 3], true],
			'a built-in action, hidden'            => [['proofread_accesslevel' => 3, 'proofread_show' => 0], false],
			'empty level means Super Users'        => [['proofread_accesslevel' => ''], false],
			'alt text'                             => [['alt_accesslevel' => 2], true],
			'alt text, hidden'                     => [['alt_accesslevel' => 2, 'alt_show' => 0], false],
			'meta generation'                      => [['metagen_accesslevel' => 1], true],
			'meta generation, hidden'              => [['metagen_accesslevel' => 1, 'metagen_show' => 0], false],
			'image generation'                     => [['image_accesslevel' => 3], true],
			'image generation, hidden'             => [['image_accesslevel' => 3, 'image_show' => 0], false],
			'a custom action'                      => [$customAction([]), true],
			'a custom action, hidden'              => [$customAction(['show' => 0]), false],
			'a custom action above the user level' => [$customAction(['accesslevel' => 6]), false],
		];
	}

	#[DataProvider('features')]
	public function testCanUseAnyAITinyFeature(array $params, bool $expected): void
	{
		$this->setUser(self::EDITOR);
		$this->plugin->params = new Registry($params);

		$this->assertSame($expected, $this->plugin->canUseAnyAITinyFeature());
	}

	public function testSuperUserCanUseTheDefaults(): void
	{
		$this->assertTrue($this->plugin->canUseAnyAITinyFeature());
	}

	/**
	 * @param   array{levels: int[], editPlugins: bool}  $user   The user.
	 * @param   array<string, string|int>                $input  The request.
	 */
	private function setUser(array $user, array $input = []): void
	{
		$this->plugin->app = new class($user, $input) {
			public array $messages = [];

			public function __construct(private array $user, private array $input)
			{
			}

			public function getIdentity(): object
			{
				return new class($this->user) {
					public int $id = 100;

					public int $guest = 0;

					public function __construct(private array $user)
					{
					}

					public function authorise(string $action, ?string $asset = null): bool
					{
						return $action === 'core.edit' && $asset === 'com_plugins' && $this->user['editPlugins'];
					}

					public function getAuthorisedViewLevels(): array
					{
						return $this->user['levels'];
					}
				};
			}

			public function getInput(): object
			{
				return new class($this->input) {
					public function __construct(private array $input)
					{
					}

					public function getCmd(string $name, string $default = ''): string
					{
						return (string) ($this->input[$name] ?? $default);
					}

					public function getInt(string $name, int $default = 0): int
					{
						return (int) ($this->input[$name] ?? $default);
					}
				};
			}

			public function enqueueMessage(string $message, string $type = 'message'): void
			{
				$this->messages[] = [$message, $type];
			}
		};
	}
}
