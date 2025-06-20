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

trait AccessLevelTrait
{
	/**
	 * Checks if the current user is authorised for the access level specified.
	 *
	 * Access will be allowed without further checks If you provide a null or numeric 0 input.
	 *
	 * @param   int|null  $accessLevelToCheck  The access level to check against.
	 *
	 * @return  bool
	 *
	 * @since   1.0.0
	 */
	protected function isAllowedAccessLevel(?int $accessLevelToCheck = null): bool
	{
		$app = method_exists($this, 'getApplication') ? $this->getApplication() : Factory::getApplication();

		$user                 = $app->getIdentity() ??
		                        Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);
		$authorisedViewLevels = $user->getAuthorisedViewLevels();

		return empty($accessLevelToCheck) || in_array($accessLevelToCheck, $authorisedViewLevels);
	}
}