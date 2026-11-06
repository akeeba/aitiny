<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

use Joomla\Registry\Registry;

/**
 * Decides what a user may do with the AI overlay ("sidecar").
 *
 * The single place for the access rules: the plugin options, the user's groups and view levels, and the user's own AI
 * Preferences. Every AJAX handler re-checks these server-side; hiding the interface is never the only guard.
 *
 * A user preference is a tri-state: missing or empty means "Use Global" (follow the plugin option), '1' Yes, '0' No.
 * A master switch which is off always wins over the user's preference.
 *
 * @since 2.2.0
 */
final class SidecarAccess
{
	/**
	 * The features with their own allowed / denied user groups.
	 *
	 * @since 2.2.0
	 */
	public const FEATURES = ['sidecar', 'conversations', 'memory', 'dream'];

	/**
	 * The keyboard shortcuts of the overlay, as name => default.
	 *
	 * @since 2.2.0
	 */
	public const SHORTCUTS = [
		'toggle'        => 'ALT-SHIFT-I',
		'ask'           => 'CTRL-SHIFT-1',
		'image'         => 'CTRL-SHIFT-2',
		'conversations' => 'CTRL-SHIFT-3',
		'new'           => 'ALT-SHIFT-N',
		'delete'        => 'CTRL-SHIFT-BACKSPACE',
		'options'       => 'CTRL-SHIFT-,',
	];

	/**
	 * The Super Users group, the default allowed group of every feature.
	 *
	 * @since 2.2.0
	 */
	private const SUPER_USERS_GROUP = 8;

	/**
	 * The Super Users view level, used when a feature's access level is empty or invalid (as in AccessLevelTrait).
	 *
	 * @since 2.2.0
	 */
	private const SUPER_USERS_VIEW_LEVEL = 6;

	/**
	 * Memoised decisions, as method name => result.
	 *
	 * @var   array<string, bool>
	 * @since 2.2.0
	 */
	private array $cache = [];

	/**
	 * Constructor.
	 *
	 * @param   Registry     $pluginParams  The plugin options.
	 * @param   UserContext  $user          The user to decide for.
	 *
	 * @since   2.2.0
	 */
	public function __construct(private Registry $pluginParams, private UserContext $user)
	{
	}

	/**
	 * Returns the user these decisions are about.
	 *
	 * @return  UserContext
	 * @since   2.2.0
	 */
	public function getUser(): UserContext
	{
		return $this->user;
	}

	/**
	 * Can the user use the Custom action, which the Ask tab uses?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function canAsk(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->flag('custom_show', true)
			&& $this->viewLevelAllowed($this->pluginParams->get('custom_accesslevel', self::SUPER_USERS_VIEW_LEVEL));
	}

	/**
	 * Can the user use AI image generation, which the Image tab uses?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function canImage(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->flag('image_show', true)
			&& $this->viewLevelAllowed($this->pluginParams->get('image_accesslevel', self::SUPER_USERS_VIEW_LEVEL));
	}

	/**
	 * May the user use the overlay, ignoring their own "Use the AI overlay" preference?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function overlayFeatureAllowed(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->user->id > 0
			&& $this->user->backendAccess
			&& $this->flag('sidecar_enabled', true)
			&& $this->groupAllowed('sidecar')
			&& ($this->canAsk() || $this->canImage());
	}

	/**
	 * Does the user get the overlay?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function canUseOverlay(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->overlayFeatureAllowed()
			&& $this->preference('aitiny_overlay', true);
	}

	/**
	 * Does the user get the AI button in the header?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function showButton(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->canUseOverlay()
			&& $this->preference('aitiny_button', $this->flag('sidecar_button', true));
	}

	/**
	 * May the user's conversations be saved, ignoring their own "Save conversations" preference?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function conversationsFeatureAllowed(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->overlayFeatureAllowed()
			&& $this->canAsk()
			&& $this->flag('conversations_save', true)
			&& $this->groupAllowed('conversations');
	}

	/**
	 * Are the user's conversations saved?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function saveConversations(): bool
	{
		// The plugin option is known to be on here, so "Use Global" means Yes.
		return $this->cache[__FUNCTION__] ??= $this->canUseOverlay()
			&& $this->conversationsFeatureAllowed()
			&& $this->preference('aitiny_save', true);
	}

	/**
	 * May the user have a memory file, ignoring their own "Memory" preference?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function memoryFeatureAllowed(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->overlayFeatureAllowed()
			&& $this->canAsk()
			&& $this->flag('memory_enabled', true)
			&& $this->groupAllowed('memory');
	}

	/**
	 * Is the user's memory file sent with their questions (and created when missing)?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function useMemory(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->canUseOverlay()
			&& $this->memoryFeatureAllowed()
			&& $this->preference('aitiny_memory', true);
	}

	/**
	 * Are the Joomla, database and PHP versions sent with the user's memory file?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function sendSiteInfo(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->useMemory()
			&& $this->preference('aitiny_siteinfo', true);
	}

	/**
	 * May Dream process the user's conversations, ignoring their own "Dream" preference?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function dreamFeatureAllowed(): bool
	{
		return $this->cache[__FUNCTION__] ??= $this->flag('dream_enabled', false)
			&& $this->groupAllowed('dream')
			&& $this->saveConversations()
			&& $this->useMemory();
	}

	/**
	 * Does Dream process the user's conversations?
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function useDream(): bool
	{
		// The plugin option is known to be on here, so "Use Global" means Yes.
		return $this->cache[__FUNCTION__] ??= $this->dreamFeatureAllowed()
			&& $this->preference('aitiny_dream', true);
	}

	/**
	 * Is the user in an allowed group, and in no denied group, of a feature?
	 *
	 * The user's authorised groups include the groups they inherit from, so allowing or denying a group also allows or
	 * denies its child groups. Deny wins.
	 *
	 * @param   string  $feature  One of sidecar, conversations, memory, dream.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function groupAllowed(string $feature): bool
	{
		if (!in_array($feature, self::FEATURES, true))
		{
			throw new \InvalidArgumentException(sprintf('Unknown AI overlay feature “%s”.', $feature));
		}

		$allow = $this->groupList($feature . '_groups_allow', [self::SUPER_USERS_GROUP]);
		$deny  = $this->groupList($feature . '_groups_deny', []);

		// An empty selection is not saved by Joomla; treat a stored empty list the same way, as the default.
		$allow = $allow ?: [self::SUPER_USERS_GROUP];
		$mine  = $this->user->authorisedGroups;

		return array_intersect($mine, $allow) !== [] && array_intersect($mine, $deny) === [];
	}

	/**
	 * Returns the overlay's keyboard shortcuts, as name => shortcut.
	 *
	 * An empty string means the shortcut is disabled.
	 *
	 * @return  array<string, string>
	 * @since   2.2.0
	 */
	public function shortcuts(): array
	{
		$shortcuts = [];

		foreach (self::SHORTCUTS as $name => $default)
		{
			$key   = 'sidecar_shortcut_' . $name;
			$value = $this->pluginParams->get($key);

			// Registry::get() returns NULL for a saved empty string; that means "disabled", not "default".
			if ($value === null)
			{
				$value = $this->pluginParams->exists($key) ? '' : $default;
			}

			$shortcuts[$name] = is_scalar($value) ? trim((string) $value) : $default;
		}

		return $shortcuts;
	}

	/**
	 * Resolves a tri-state user preference.
	 *
	 * @param   string  $key     The preference in the user's parameters.
	 * @param   bool    $global  What "Use Global" (missing or empty) means.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function preference(string $key, bool $global): bool
	{
		$value = $this->user->userParams->get($key, '');

		if (is_bool($value))
		{
			return $value;
		}

		$value = is_scalar($value) ? trim((string) $value) : '';

		return match ($value)
		{
			'1'     => true,
			'0'     => false,
			default => $global,
		};
	}

	/**
	 * Reads a yes/no plugin option.
	 *
	 * @param   string  $key      The option.
	 * @param   bool    $default  The default when the option was never saved.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private function flag(string $key, bool $default): bool
	{
		$value = $this->pluginParams->get($key, $default ? 1 : 0);

		return is_scalar($value) && (int) $value === 1;
	}

	/**
	 * Is the user authorised for a feature's view level?
	 *
	 * Same semantics as AccessLevelTrait: an empty, non-numeric, zero or negative level means Super Users (6).
	 *
	 * @param   mixed  $level  The view level option's value.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private function viewLevelAllowed(mixed $level): bool
	{
		$level = is_numeric($level) ? (int) $level : 0;
		$level = $level > 0 ? $level : self::SUPER_USERS_VIEW_LEVEL;

		return $this->user->hasViewLevel($level);
	}

	/**
	 * Reads a user group list option as a list of positive integers.
	 *
	 * @param   string  $key      The option.
	 * @param   int[]   $default  The default when the option was never saved.
	 *
	 * @return  int[]
	 * @since   2.2.0
	 */
	private function groupList(string $key, array $default): array
	{
		$value = $this->pluginParams->get($key, $default);

		if (is_object($value))
		{
			$value = (array) $value;
		}

		if (is_scalar($value))
		{
			$value = explode(',', (string) $value);
		}

		if (!is_array($value))
		{
			return [];
		}

		$value = array_filter($value, 'is_scalar');
		$value = array_map(fn($group) => (int) trim((string) $group), $value);

		return array_values(array_unique(array_filter($value, fn(int $group) => $group > 0)));
	}
}
