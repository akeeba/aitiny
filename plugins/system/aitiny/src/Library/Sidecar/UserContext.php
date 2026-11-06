<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * What the AI overlay's access rules need to know about a user.
 *
 * A plain value object, so that SidecarAccess can be unit tested without Joomla. Use fromUser() to build one from a
 * Joomla user.
 *
 * @since 2.2.0
 */
final class UserContext
{
	/**
	 * Constructor.
	 *
	 * @param   int       $id                The user ID; 0 for a guest.
	 * @param   string    $name              The user's full name.
	 * @param   int[]     $authorisedGroups  The user's groups, including the groups they inherit from.
	 * @param   bool      $backendAccess     Can the user log into the administrator application (core.login.admin)?
	 * @param   Registry  $userParams        The user's parameters (#__users.params).
	 * @param   callable  $viewLevelCheck    callable(int $viewLevel): bool. Is the user authorised for the view level?
	 * @param   string    $language          The user's backend language tag; empty for the site default.
	 *
	 * @since   2.2.0
	 */
	public function __construct(
		public int $id,
		public string $name,
		public array $authorisedGroups,
		public bool $backendAccess,
		public Registry $userParams,
		/** @var callable(int):bool */
		public $viewLevelCheck,
		public string $language = ''
	)
	{
		if (!is_callable($viewLevelCheck))
		{
			throw new \InvalidArgumentException('The view level check must be callable.');
		}

		$this->authorisedGroups = array_values(array_unique(array_map('intval', $authorisedGroups)));
	}

	/**
	 * Creates the user context of a Joomla user.
	 *
	 * @param   User  $user  The Joomla user.
	 *
	 * @return  self
	 * @since   2.2.0
	 */
	public static function fromUser(User $user): self
	{
		$isGuest = (bool) $user->guest || empty($user->id);

		return new self(
			(int) $user->id,
			(string) $user->name,
			$user->getAuthorisedGroups(),
			!$isGuest && (bool) $user->authorise('core.login.admin'),
			new Registry($user->params ?: '{}'),
			fn(int $level): bool => in_array($level, array_map('intval', $user->getAuthorisedViewLevels()), true),
			(string) $user->getParam('admin_language', '')
		);
	}

	/**
	 * Is the user authorised for this view level?
	 *
	 * @param   int  $viewLevel  The view level ID.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public function hasViewLevel(int $viewLevel): bool
	{
		return (bool) ($this->viewLevelCheck)($viewLevel);
	}
}
