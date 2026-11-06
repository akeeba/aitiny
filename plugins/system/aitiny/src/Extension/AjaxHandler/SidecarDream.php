<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Dream\DreamProcessor;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Throwable;

/**
 * Handles the `sidecarDream` AJAX task: Dream's overlay trigger.
 *
 * Op `step`: the AI overlay fires it, without waiting for the result, when it opens and when a new conversation
 * starts, if Dream runs "when the AI overlay opens" (`dream_trigger = overlay`). It runs one Dream step for the current
 * user only when the user may use Dream, their cooldown (`dream_cooldown` minutes since their last run) has passed and
 * their Dream lock is free; the idle rule applies within the step.
 *
 * Always returns `{}`: the result is never shown, and errors are logged (without any content) and swallowed.
 *
 * @since 2.2.0
 */
class SidecarDream extends AbstractHandler implements AjaxHandlerInterface
{
	use SidecarHandlerTrait;

	/**
	 * The ops of this task.
	 *
	 * @since 2.2.0
	 */
	private const OPS = ['step'];

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function handle(): mixed
	{
		try
		{
			$this->step();
		}
		catch (Throwable $e)
		{
			// Never the message: it could quote a query or a provider's reply.
			Logger::warning(sprintf('AI overlay: sidecarDream op step failed (%s #%d)', get_class($e), $e->getCode()));
		}

		return (object) [];
	}

	/**
	 * Runs one Dream step for the current user, when allowed and due.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function step(): void
	{
		$this->guard(fn(SidecarAccess $access): bool => $access->useDream());
		$this->getOp(self::OPS);

		Logger::info('Handling AJAX method: sidecarDream, op step');

		$params = $this->getPluginParams();

		if ($params === null || $params->get('dream_trigger', 'overlay') !== 'overlay')
		{
			return;
		}

		$plugin   = $this->getSidecarPlugin();
		$userId   = $this->getUserId();
		$state    = $plugin->getDreamStateRepository();
		$cooldown = max(1, (int) $params->get('dream_cooldown', 15));
		$lastRun  = $state->lastRun($userId);
		$now      = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

		if ($lastRun !== null && $lastRun > $now->modify(sprintf('-%d minutes', $cooldown)))
		{
			return;
		}

		// The step takes the lock atomically; this only avoids building the AI service for nothing.
		if ($state->isLocked($userId))
		{
			return;
		}

		$this->detachFromTheBrowser();

		$result = $plugin->getDreamProcessor()->step($userId);

		Logger::info(sprintf('Dream (AI overlay): user #%d: %s', $userId, $result));
	}

	/**
	 * Lets the step finish without holding up the user.
	 *
	 * The browser does not wait for this request, but the user may leave the page; the step continues, because its
	 * messages are already marked as processed. The session is closed first: with a session handler which locks
	 * (e.g. PHP files), the user's other requests would otherwise wait for the AI call. Nothing below needs the session;
	 * should anything read it again, Joomla's session restarts.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function detachFromTheBrowser(): void
	{
		try
		{
			ignore_user_abort(true);

			if (function_exists('set_time_limit'))
			{
				@set_time_limit(DreamProcessor::LOCK_SECONDS);
			}

			$session = $this->getSession();

			if ($session->isActive())
			{
				$session->close();
			}
		}
		catch (Throwable)
		{
			// Not essential.
		}
	}
}
