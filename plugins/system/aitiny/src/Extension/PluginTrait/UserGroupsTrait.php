<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;

trait UserGroupsTrait
{
	/**
	 * Checks if the current user belongs to any of the allowed user groups.
	 *
	 * @param   string|array|null  $allowedUserGroups  The allowed user groups. NULL to get from plugin options.
	 *
	 * @return  bool  True if the user belongs to at least one of the allowed groups, false otherwise.
	 *
	 * @since   1.0.0
	 */
	private function isAllowedUserGroup(string|array|null $allowedUserGroups = null): bool
	{
		$allowedUserGroups ??= $this->params->get('usergroups', []);
		$allowedUserGroups = is_array($allowedUserGroups) ? $allowedUserGroups : explode(',', $allowedUserGroups);;
		$allowedUserGroups = array_filter($allowedUserGroups);
		$user              = $this->getApplication()->getIdentity() ??
		                     Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);

		return !empty(array_intersect($allowedUserGroups, $user->groups));
	}
}