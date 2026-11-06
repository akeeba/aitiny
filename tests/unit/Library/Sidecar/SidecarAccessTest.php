<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Sidecar;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\UserContext;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The AI overlay's access rules (spec §4).
 */
final class SidecarAccessTest extends TestCase
{
	/**
	 * A Super User: groups Public (1) and Super Users (8), view levels Public (1), Registered (2), Special (3) and
	 * Super Users (6).
	 */
	private const SUPER_USER = ['groups' => [1, 8], 'levels' => [1, 2, 3, 6]];

	/**
	 * An Administrator: Public (1) > Registered (2) > Manager (6) > Administrator (7). View levels 1, 2, 3.
	 */
	private const ADMINISTRATOR = ['groups' => [1, 2, 6, 7], 'levels' => [1, 2, 3]];

	/**
	 * A member of a custom group 10, a child of Administrator (7).
	 */
	private const CHILD_OF_ADMINISTRATOR = ['groups' => [1, 2, 6, 7, 10], 'levels' => [1, 2, 3]];

	private const ALL_DECISIONS = [
		'canAsk', 'canImage', 'overlayFeatureAllowed', 'canUseOverlay', 'showButton', 'conversationsFeatureAllowed',
		'saveConversations', 'memoryFeatureAllowed', 'useMemory', 'sendSiteInfo', 'dreamFeatureAllowed', 'useDream',
	];

	/**
	 * @return array<string, array{0: array, 1: array, 2: array<string, bool>}>  plugin params, user, expected decisions
	 */
	public static function truthTable(): array
	{
		$allButDream = array_fill_keys(self::ALL_DECISIONS, true);
		$allButDream['dreamFeatureAllowed'] = false;
		$allButDream['useDream']            = false;

		$nothing = array_fill_keys(self::ALL_DECISIONS, false);

		return [
			'defaults, Super User: everything but Dream' => [[], self::SUPER_USER, $allButDream],
			'Dream enabled, Super User'                  => [
				['dream_enabled' => 1], self::SUPER_USER, array_fill_keys(self::ALL_DECISIONS, true),
			],
			'guest'                                      => [
				[], self::SUPER_USER + ['id' => 0],
				['canAsk' => true, 'canImage' => true] + $nothing,
			],
			'no backend access'                          => [
				[], self::SUPER_USER + ['backend' => false],
				['canAsk' => true, 'canImage' => true] + $nothing,
			],
			'overlay master switch off'                  => [
				['sidecar_enabled' => 0, 'dream_enabled' => 1], self::SUPER_USER,
				['canAsk' => true, 'canImage' => true] + $nothing,
			],
			'no Ask and no Image: no overlay'            => [
				['custom_show' => 0, 'image_show' => 0], self::SUPER_USER, $nothing,
			],
			'Image only: overlay, but nothing that needs Ask' => [
				['custom_show' => 0, 'dream_enabled' => 1], self::SUPER_USER,
				[
					'canAsk' => false, 'canImage' => true, 'overlayFeatureAllowed' => true, 'canUseOverlay' => true,
					'showButton' => true, 'conversationsFeatureAllowed' => false, 'saveConversations' => false,
					'memoryFeatureAllowed' => false, 'useMemory' => false, 'sendSiteInfo' => false,
					'dreamFeatureAllowed' => false, 'useDream' => false,
				],
			],
			'Ask only'                                   => [
				['image_show' => 0], self::SUPER_USER, ['canImage' => false] + $allButDream,
			],
			'Administrator, default groups and access levels' => [[], self::ADMINISTRATOR, $nothing],
			'Administrator allowed, but no access level for Ask and Image' => [
				['sidecar_groups_allow' => ['7']], self::ADMINISTRATOR, $nothing,
			],
			'Administrator allowed, Ask access level Special' => [
				[
					'sidecar_groups_allow' => ['7'], 'conversations_groups_allow' => ['7'],
					'memory_groups_allow'  => ['7'], 'custom_accesslevel' => '3',
				],
				self::ADMINISTRATOR,
				['canImage' => false] + $allButDream,
			],
			'child group of an allowed group is allowed' => [
				['sidecar_groups_allow' => ['7'], 'custom_accesslevel' => '3', 'image_accesslevel' => '3'],
				self::CHILD_OF_ADMINISTRATOR,
				[
					'canAsk' => true, 'canImage' => true, 'overlayFeatureAllowed' => true, 'canUseOverlay' => true,
					'showButton' => true,
					// Conversations and Memory are still Super Users only.
					'conversationsFeatureAllowed' => false, 'saveConversations' => false,
					'memoryFeatureAllowed' => false, 'useMemory' => false, 'sendSiteInfo' => false,
				],
			],
			'deny wins over allow'                       => [
				['sidecar_groups_allow' => ['8'], 'sidecar_groups_deny' => ['8']], self::SUPER_USER,
				['canAsk' => true, 'canImage' => true] + $nothing,
			],
			'denying a parent group denies its children' => [
				[
					'sidecar_groups_allow' => ['10'], 'sidecar_groups_deny' => ['6'],
					'custom_accesslevel' => '3', 'image_accesslevel' => '3',
				],
				self::CHILD_OF_ADMINISTRATOR,
				['canAsk' => true, 'canImage' => true] + $nothing,
			],
			'conversations denied for the group'         => [
				['conversations_groups_deny' => ['8']], self::SUPER_USER,
				['conversationsFeatureAllowed' => false, 'saveConversations' => false] + $allButDream,
			],
			'memory denied for the group'                => [
				['memory_groups_deny' => ['8'], 'dream_enabled' => 1], self::SUPER_USER,
				[
					'memoryFeatureAllowed' => false, 'useMemory' => false, 'sendSiteInfo' => false,
					'dreamFeatureAllowed'  => false, 'useDream' => false,
				] + $allButDream,
			],
			'Dream denied for the group'                 => [
				['dream_enabled' => 1, 'dream_groups_deny' => ['8']], self::SUPER_USER, $allButDream,
			],
			'saving conversations off'                   => [
				['conversations_save' => 0, 'dream_enabled' => 1], self::SUPER_USER,
				['conversationsFeatureAllowed' => false, 'saveConversations' => false] + $allButDream,
			],
			'memory off'                                 => [
				['memory_enabled' => 0, 'dream_enabled' => 1], self::SUPER_USER,
				['memoryFeatureAllowed' => false, 'useMemory' => false, 'sendSiteInfo' => false] + $allButDream,
			],
		];
	}

	#[DataProvider('truthTable')]
	public function testTruthTable(array $params, array $user, array $expected): void
	{
		$access = $this->access($params, $user);

		foreach ($expected as $decision => $result)
		{
			$this->assertSame($result, $access->$decision(), $decision);
		}
	}

	/**
	 * @return array<string, array{0: array, 1: array, 2: array<string, bool>}>  plugin params, prefs, expected
	 */
	public static function preferences(): array
	{
		return [
			'overlay No: no overlay, but the feature is still allowed' => [
				[], ['aitiny_overlay' => '0'],
				[
					'overlayFeatureAllowed' => true, 'canUseOverlay' => false, 'showButton' => false,
					'conversationsFeatureAllowed' => true, 'saveConversations' => false,
					'memoryFeatureAllowed' => true, 'useMemory' => false,
				],
			],
			'overlay empty means Yes'                => [[], ['aitiny_overlay' => ''], ['canUseOverlay' => true]],
			'button Use Global follows the option (off)' => [
				['sidecar_button' => 0], ['aitiny_button' => ''], ['canUseOverlay' => true, 'showButton' => false],
			],
			'button Yes overrides the option (off)'  => [
				['sidecar_button' => 0], ['aitiny_button' => '1'], ['showButton' => true],
			],
			'button No overrides the option (on)'    => [
				['sidecar_button' => 1], ['aitiny_button' => '0'], ['canUseOverlay' => true, 'showButton' => false],
			],
			'button preference as an integer'        => [[], ['aitiny_button' => 0], ['showButton' => false]],
			'save No'                                => [
				[], ['aitiny_save' => '0'], ['conversationsFeatureAllowed' => true, 'saveConversations' => false],
			],
			'save Yes cannot override the master switch' => [
				['conversations_save' => 0], ['aitiny_save' => '1'], ['saveConversations' => false],
			],
			'memory No'                              => [
				[], ['aitiny_memory' => '0'],
				['memoryFeatureAllowed' => true, 'useMemory' => false, 'sendSiteInfo' => false],
			],
			'memory Yes cannot override the master switch' => [
				['memory_enabled' => 0], ['aitiny_memory' => '1'], ['useMemory' => false],
			],
			'site info No'                           => [
				[], ['aitiny_siteinfo' => '0'], ['useMemory' => true, 'sendSiteInfo' => false],
			],
			'Dream No'                               => [
				['dream_enabled' => 1], ['aitiny_dream' => '0'], ['dreamFeatureAllowed' => true, 'useDream' => false],
			],
			'Dream Yes cannot override the master switch' => [
				['dream_enabled' => 0], ['aitiny_dream' => '1'], ['useDream' => false],
			],
			'Dream needs saved conversations'        => [
				['dream_enabled' => 1], ['aitiny_save' => '0', 'aitiny_dream' => '1'],
				['dreamFeatureAllowed' => false, 'useDream' => false],
			],
			'Dream needs memory'                     => [
				['dream_enabled' => 1], ['aitiny_memory' => '0', 'aitiny_dream' => '1'],
				['dreamFeatureAllowed' => false, 'useDream' => false],
			],
			'an unknown value means Use Global'      => [
				['sidecar_button' => 0], ['aitiny_button' => 'maybe'], ['showButton' => false],
			],
		];
	}

	#[DataProvider('preferences')]
	public function testUserPreferences(array $params, array $prefs, array $expected): void
	{
		$access = $this->access($params, self::SUPER_USER + ['prefs' => $prefs]);

		foreach ($expected as $decision => $result)
		{
			$this->assertSame($result, $access->$decision(), $decision);
		}
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>  custom_accesslevel, can a user with only view level 6 ask?
	 */
	public static function accessLevels(): array
	{
		return [
			'never saved (default 6)' => [null, true],
			'empty: Super Users'      => ['', true],
			'zero: Super Users'       => ['0', true],
			'negative: Super Users'   => ['-1', true],
			'non-numeric: Super Users' => ['public', true],
			'Public (1)'              => ['1', false],
			'Super Users (6)'         => ['6', true],
			'as an integer'           => [6, true],
		];
	}

	/**
	 * Same semantics as AccessLevelTrait: an empty or invalid level is Super Users (6), never "anyone".
	 */
	#[DataProvider('accessLevels')]
	public function testAccessLevelSemantics(mixed $level, bool $expected): void
	{
		$params = $level === null ? [] : ['custom_accesslevel' => $level];
		$access = $this->access($params, ['groups' => [8], 'levels' => [6]]);

		$this->assertSame($expected, $access->canAsk());
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function groupListFormats(): array
	{
		return [
			'list of strings'          => [['8'], true],
			'list of integers'         => [[8], true],
			'comma-separated string'   => ['7,8', true],
			'single string'            => ['8', true],
			'other group only'         => [['7'], false],
			'object (decoded JSON)'    => [(object) ['0' => '8'], true],
			'empty list means default' => [[], true],
			'empty string means default' => ['', true],
			'garbage is ignored'       => [['abc', '-3', '0'], true],
		];
	}

	#[DataProvider('groupListFormats')]
	public function testGroupListFormats(mixed $allow, bool $expected): void
	{
		$access = $this->access(['sidecar_groups_allow' => $allow], self::SUPER_USER);

		$this->assertSame($expected, $access->groupAllowed('sidecar'));
	}

	public function testGroupAllowedRejectsUnknownFeatures(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$this->access([], self::SUPER_USER)->groupAllowed('images');
	}

	public function testShortcutDefaults(): void
	{
		$this->assertSame(
			[
				'toggle'        => 'ALT-SHIFT-I',
				'ask'           => 'CTRL-SHIFT-1',
				'image'         => 'CTRL-SHIFT-2',
				'conversations' => 'CTRL-SHIFT-3',
				'new'           => 'ALT-SHIFT-N',
				'delete'        => 'CTRL-SHIFT-BACKSPACE',
				'options'       => 'CTRL-SHIFT-,',
			],
			$this->access([], self::SUPER_USER)->shortcuts()
		);
	}

	public function testShortcutsAreTrimmedAndAnEmptyOneStaysEmpty(): void
	{
		$shortcuts = $this->access(
			['sidecar_shortcut_toggle' => '  CTRL-ALT-A ', 'sidecar_shortcut_new' => ''], self::SUPER_USER
		)->shortcuts();

		$this->assertSame('CTRL-ALT-A', $shortcuts['toggle']);
		$this->assertSame('', $shortcuts['new']);
		$this->assertSame('CTRL-SHIFT-1', $shortcuts['ask']);
	}

	public function testUserContextRequiresACallableViewLevelCheck(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		new UserContext(1, 'Test', [8], true, new Registry(), 'not a function');
	}

	public function testUserContextNormalisesTheGroups(): void
	{
		$context = new UserContext(1, 'Test', ['8', 1, '8'], true, new Registry(), fn(int $l) => true);

		$this->assertSame([8, 1], $context->authorisedGroups);
	}

	/**
	 * @param   array  $params  Plugin params.
	 * @param   array  $user    groups, levels, and optionally id, backend, prefs.
	 */
	private function access(array $params, array $user): SidecarAccess
	{
		$levels = $user['levels'] ?? [];

		return new SidecarAccess(
			new Registry($params),
			new UserContext(
				$user['id'] ?? 42,
				'Test User',
				$user['groups'],
				$user['backend'] ?? true,
				new Registry($user['prefs'] ?? []),
				fn(int $level): bool => in_array($level, $levels, true)
			)
		);
	}
}
