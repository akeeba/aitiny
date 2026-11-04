<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;

trait AccessLevelTrait
{
	/**
	 * Checks if the current user is authorised for the access level specified.
	 *
	 * An empty feature access level means Super Users only (view level 6). Every per-feature Access option defaults to
	 * 6 and offers an empty "- Use Plugin Access -" option; a feature whose option was never saved is also empty. Null,
	 * an empty string, a non-numeric value, and zero or less are therefore all treated as level 6, never as "anyone".
	 *
	 * @param   int|string|null  $accessLevelToCheck  The access level to check against.
	 *
	 * @return  bool
	 *
	 * @since   1.0.0
	 */
	protected function isAllowedAccessLevel(int|string|null $accessLevelToCheck = null): bool
	{
		// The Super Users view level. A trait cannot hold a constant before PHP 8.2, so it is a documented literal.
		$accessLevelToCheck = is_numeric($accessLevelToCheck) ? (int) $accessLevelToCheck : 0;
		$accessLevelToCheck = $accessLevelToCheck > 0 ? $accessLevelToCheck : 6;

		$app = method_exists($this, 'getApplication') ? $this->getApplication() : Factory::getApplication();

		$user                 = $app->getIdentity() ??
		                        Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);
		$authorisedViewLevels = $user->getAuthorisedViewLevels();

		return in_array($accessLevelToCheck, $authorisedViewLevels);
	}
}
