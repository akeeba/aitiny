<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Helper\PluginAccessLevel;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Event\Model\AfterCleanCacheEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Handles the `fixAccess` AJAX command: sets AITiny's own plugin Access to Public, then goes back to the page.
 *
 * The target of the "Set the Access to Public" button of the backend warning (AccessCheckTrait). A plain link, so the
 * anti-CSRF token is in the URL. Always ends with a redirect and a message, never with JSON: to the `return` URL
 * (base64) when it is internal, otherwise to the backend's home page.
 *
 * @since  2.2.0
 */
class FixAccess extends AbstractHandler implements AjaxHandlerInterface
{
	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: fixAccess');

		$app = $this->getApplication();

		if (!$app->checkToken('get'))
		{
			Logger::critical('fixAccess: the anti-CSRF token was not present in the URL');

			$this->finish(Text::_('JINVALID_TOKEN_NOTICE'), 'error');

			return null;
		}

		$user = $app->getIdentity();

		if (
			!$app->isClient('administrator')
			|| $user === null
			|| $user->guest
			|| !$user->authorise('core.edit', 'com_plugins')
		)
		{
			Logger::alert(sprintf('fixAccess: user #%d may not edit plugins', (int) ($user?->id ?? 0)));

			$this->finish(Text::_('JERROR_ALERTNOAUTHOR'), 'error');

			return null;
		}

		try
		{
			(new PluginAccessLevel(Factory::getContainer()->get(DatabaseInterface::class)))->makePublic();
		}
		catch (Throwable $e)
		{
			Logger::critical(sprintf('fixAccess: cannot set the Access to Public (%s #%d)', get_class($e), $e->getCode()));

			$this->finish(Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_ERR_FIX'), 'error');

			return null;
		}

		$this->cleanPluginsCache();

		Logger::info(sprintf('fixAccess: user #%d set AITiny\'s Access to Public', (int) $user->id));

		$this->finish(Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_FIXED'), 'message');

		return null;
	}

	/**
	 * Cleans the `com_plugins` cache, as core's plugin model does after saving a plugin.
	 *
	 * Joomla caches the list of plugins each set of view levels may load in that group (PluginHelper::load()).
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function cleanPluginsCache(): void
	{
		$app     = $this->getApplication();
		$options = [
			'defaultgroup' => 'com_plugins',
			'cachebase'    => $app->get('cache_path', JPATH_CACHE),
			'result'       => true,
		];

		try
		{
			Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('callback', $options)
				->clean();
		}
		catch (Throwable $e)
		{
			$options['result'] = false;

			Logger::warning(sprintf('fixAccess: cannot clean the plugins cache (%s #%d)', get_class($e), $e->getCode()));
		}

		try
		{
			if (class_exists(AfterCleanCacheEvent::class))
			{
				$app->getDispatcher()->dispatch(
					'onContentCleanCache', new AfterCleanCacheEvent('onContentCleanCache', $options)
				);
			}
		}
		catch (Throwable)
		{
			// Other extensions' cache clean-up must not stop us.
		}
	}

	/**
	 * Enqueues a message and redirects to the `return` URL when it is internal, otherwise to the backend's home page.
	 *
	 * @param   string  $message  The message.
	 * @param   string  $type     The message type: message, error, …
	 *
	 * @return  void  Does not return outside unit tests: the redirect closes the application.
	 * @since   2.2.0
	 */
	private function finish(string $message, string $type): void
	{
		$app = $this->getApplication();
		$url = PluginAccessLevel::decodeReturnUrl($app->getInput()->getBase64('return', ''));

		if ($url === null || !Uri::isInternal($url))
		{
			$url = 'index.php';
		}

		$app->enqueueMessage($message, $type);
		$app->redirect($url);
	}
}
