<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny;
use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemorySeeder;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;
use RuntimeException;

/**
 * Common code of the AI overlay's AJAX handlers: request guards, `op` routing, the current conversation, errors.
 *
 * Every op is POST only, needs the anti-CSRF token, the administrator application, a logged-in user, and passes the
 * handler's access check; anything else is HTTP 403. An unknown `op` is HTTP 400.
 *
 * @since 2.2.0
 */
trait SidecarHandlerTrait
{
	/**
	 * Returns the ID of the user's current conversation, from the Joomla session; 0 for a new conversation.
	 *
	 * The session key is `plg_system_aitiny.sidecar.conversation`; the value is always an int.
	 *
	 * @param   SessionInterface  $session  The Joomla session.
	 *
	 * @return  int
	 * @since   2.2.0
	 */
	public static function getCurrentConversation(SessionInterface $session): int
	{
		return max(0, (int) $session->get('plg_system_aitiny.sidecar.conversation', 0));
	}

	/**
	 * Sets the ID of the user's current conversation in the Joomla session; 0 for a new conversation.
	 *
	 * @param   SessionInterface  $session         The Joomla session.
	 * @param   int               $conversationId  The conversation ID.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	public static function setCurrentConversation(SessionInterface $session, int $conversationId): void
	{
		$session->set('plg_system_aitiny.sidecar.conversation', max(0, $conversationId));
	}

	/**
	 * Checks the request and the user's access.
	 *
	 * @param   callable(SidecarAccess): bool  $accessCheck  The handler's access check.
	 *
	 * @return  SidecarAccess  The current user's access decisions.
	 * @throws  RuntimeException  HTTP 403 when any check fails.
	 * @since   2.2.0
	 */
	protected function guard(callable $accessCheck): SidecarAccess
	{
		$app = $this->getApplication();

		if (strtoupper((string) $app->getInput()->getMethod()) !== 'POST' || !$app->checkToken('post'))
		{
			Logger::critical('AI overlay: not a POST request, or the anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		if (!$app->isClient('administrator'))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$user = $app->getIdentity();

		if (!$user instanceof User || $user->guest || (int) $user->id <= 0)
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$access = $this->getSidecarPlugin()->getSidecarAccess();

		if (!$accessCheck($access))
		{
			Logger::alert(sprintf('User #%d is not allowed to use this AI overlay feature.', (int) $user->id));

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_NO_ACCESS'), 403);
		}

		return $access;
	}

	/**
	 * Returns the requested `op`, which must be one of the handler's.
	 *
	 * @param   string[]  $ops  The handler's ops.
	 *
	 * @return  string
	 * @throws  RuntimeException  HTTP 400 for an unknown op.
	 * @since   2.2.0
	 */
	protected function getOp(array $ops): string
	{
		$op = $this->getApplication()->getInput()->post->getCmd('op', '');

		if (!in_array($op, $ops, true))
		{
			$this->badRequest();
		}

		return $op;
	}

	/**
	 * Returns the plugin object.
	 *
	 * @return  AITiny
	 * @since   2.2.0
	 */
	protected function getSidecarPlugin(): AITiny
	{
		$plugin = $this->getPlugin();

		if (!$plugin instanceof AITiny)
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 500);
		}

		return $plugin;
	}

	/**
	 * Returns the current user's ID. Only call after guard().
	 *
	 * @return  int
	 * @since   2.2.0
	 */
	protected function getUserId(): int
	{
		return (int) $this->getApplication()->getIdentity()->id;
	}

	/**
	 * Returns the Joomla session.
	 *
	 * @return  SessionInterface
	 * @since   2.2.0
	 */
	protected function getSession(): SessionInterface
	{
		return $this->getApplication()->getSession();
	}

	/**
	 * Returns a fresh seed of the current user's memory file. Only call after guard().
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	protected function makeMemorySeed(): string
	{
		/** @var User $user */
		$user         = $this->getApplication()->getIdentity();
		$userLanguage = (string) ($user->getParam('admin_language', '') ?: $user->getParam('language', ''));
		$languages    = ComponentHelper::getParams('com_languages');
		$siteLanguage = (string) ($languages->get('site', '') ?: $languages->get('administrator', 'en-GB'));

		$seeder = new MemorySeeder(
			$this->getSidecarPlugin()->getDatabase(),
			function (string $tag): ?string {
				$metadata = LanguageHelper::getMetadata($tag);

				return (is_array($metadata) ? ($metadata['nativeName'] ?? null) : null)
					?: MemorySeeder::intlNativeName($tag);
			}
		);

		return $seeder->seed((int) $user->id, (string) $user->name, $userLanguage, $siteLanguage);
	}

	/**
	 * Throws the HTTP 400 error.
	 *
	 * @return  never
	 * @since   2.2.0
	 */
	protected function badRequest(): never
	{
		throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_BAD_REQUEST'), 400);
	}

	/**
	 * Throws the HTTP 403 error.
	 *
	 * @return  never
	 * @since   2.2.0
	 */
	protected function forbidden(): never
	{
		throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_NO_ACCESS'), 403);
	}

	/**
	 * Throws the HTTP 404 error, for a conversation which does not exist or is not the user's.
	 *
	 * @return  never
	 * @since   2.2.0
	 */
	protected function notFound(): never
	{
		throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_NOT_FOUND'), 404);
	}
}
