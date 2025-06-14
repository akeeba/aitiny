<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Helper;

defined('_JEXEC') or die;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;

/**
 * Utility class to retrieve user objects given the user ID.
 *
 * This replaces Factory::getUser in Joomla since it's deprecated as of Joomla 4 and might go away anytime.
 *
 * Furthermore, it caches the fetching — unlike the user service — making returning users in comment threads
 * substantially faster that going through Joomla!'s services.
 *
 * @since  1.0.0
 */
class UserFetcher
{
	/**
	 * Should I cache user identities?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private static bool $cacheIdentities = true;

	/**
	 * Cache of email addresses to user IDs.
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	private static array $emailToIdCache = [];

	/**
	 * Cached copy of the identity user
	 *
	 * @var   User|null
	 * @since 1.0.0
	 */
	private static ?User $identityUserCache = null;

	/**
	 * Cache of user IDs to user objects
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	private static array $usersCache = [];

	/**
	 * Get a Joomla user object
	 *
	 * @param   int|null  $id  The ID of the user; NULL for currently logged in user
	 *
	 * @return  User|null
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public static function getUser(?int $id = null): ?User
	{
		if (is_null($id))
		{
			if (!self::$cacheIdentities || empty(self::$identityUserCache))
			{
				$identityUser = Factory::getApplication()->getIdentity() ?? new User();
			}

			if (!self::$cacheIdentities)
			{
				return $identityUser;
			}

			if (empty(self::$identityUserCache))
			{
				self::$identityUserCache = $identityUser;
			}

			return self::$identityUserCache;
		}

		if (!self::$cacheIdentities)
		{
			return Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($id);
		}

		if (isset(self::$usersCache[$id]))
		{
			return self::$usersCache[$id];
		}

		self::$usersCache[$id] = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($id);

		return self::$usersCache[$id];
	}
}