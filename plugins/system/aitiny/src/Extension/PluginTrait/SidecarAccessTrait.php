<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\UserContext;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Access decisions and data stores of the AI overlay ("sidecar").
 *
 * @since 2.2.0
 */
trait SidecarAccessTrait
{
	/**
	 * The access decisions for the current user, once computed.
	 *
	 * @var   SidecarAccess|null
	 * @since 2.2.0
	 */
	private ?SidecarAccess $sidecarAccess = null;

	/**
	 * The database driver, once fetched.
	 *
	 * @var   DatabaseInterface|null
	 * @since 2.2.0
	 */
	private ?DatabaseInterface $sidecarDatabase = null;

	/**
	 * Returns the AI overlay access decisions for a user.
	 *
	 * @param   User|null  $user  The user; NULL for the current user (computed once per request).
	 *
	 * @return  SidecarAccess
	 * @since   2.2.0
	 */
	public function getSidecarAccess(?User $user = null): SidecarAccess
	{
		$params = $this->params instanceof Registry ? $this->params : new Registry();

		if ($user !== null)
		{
			return new SidecarAccess($params, UserContext::fromUser($user));
		}

		if ($this->sidecarAccess !== null)
		{
			return $this->sidecarAccess;
		}

		$user = $this->getApplication()->getIdentity()
		        ?? Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);

		return $this->sidecarAccess = new SidecarAccess($params, UserContext::fromUser($user));
	}

	/**
	 * Returns the site's database driver.
	 *
	 * @return  DatabaseInterface
	 * @since   2.2.0
	 */
	public function getDatabase(): DatabaseInterface
	{
		return $this->sidecarDatabase ??= Factory::getContainer()->get(DatabaseInterface::class);
	}

	/**
	 * Returns the store of the AI overlay's conversations.
	 *
	 * @return  ConversationRepository
	 * @since   2.2.0
	 */
	public function getConversationRepository(): ConversationRepository
	{
		return new ConversationRepository($this->getDatabase());
	}

	/**
	 * Returns the store of the users' memory files.
	 *
	 * @return  MemoryRepository
	 * @since   2.2.0
	 */
	public function getMemoryRepository(): MemoryRepository
	{
		return new MemoryRepository($this->getDatabase());
	}

	/**
	 * Returns the store of Dream's per-user state.
	 *
	 * @return  DreamStateRepository
	 * @since   2.2.0
	 */
	public function getDreamStateRepository(): DreamStateRepository
	{
		return new DreamStateRepository($this->getDatabase());
	}
}
