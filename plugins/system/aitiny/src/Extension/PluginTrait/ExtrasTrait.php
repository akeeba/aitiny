<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Helper\Extras;
use Akeeba\Plugin\System\AITiny\Library\Helper\ExtrasSigner;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;

/**
 * Publishes the extension-specific information (extras) third-party extensions add to the page.
 *
 * @since 3.0.0
 */
trait ExtrasTrait
{
	/**
	 * Replaces the extras' attachments with tokens before the page's script options are output.
	 *
	 * This runs at the lowest priority, after other extensions' onBeforeCompileHead handlers, which may still add extras.
	 * The option is rewritten even when there is no editor on the page, so server paths never reach the browser.
	 *
	 * @param   Event  $event  The event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUnused
	 */
	public function onBeforeCompileHead(Event $event): void
	{
		try
		{
			$document = $this->getApplication()->getDocument();
		}
		catch (\Throwable)
		{
			return;
		}

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		$raw = $document->getScriptOptions(Extras::OPTION_KEY);

		if (empty($raw))
		{
			return;
		}

		try
		{
			$app    = $this->getApplication();
			$signer = new ExtrasSigner((string) $app->get('secret', ''), (int) ($app->getIdentity()?->id ?? 0));
			$extras = Extras::forPage(Extras::normalise($raw), $signer, JPATH_ROOT, $this->getMediaUriResolver());
		}
		catch (\Throwable $e)
		{
			Logger::warning('Cannot publish the extension-specific information: ' . $e->getMessage());

			$extras = [];
		}

		$document->addScriptOptions(Extras::OPTION_KEY, $extras, false);
	}

	/**
	 * Returns a resolver from a Joomla media URI (adapter name and path) to an absolute local path or a URL.
	 *
	 * @return  callable
	 * @since   3.0.0
	 */
	private function getMediaUriResolver(): callable
	{
		return function (string $adapterName, string $path): ?string {
			$adapter = (new MediaProviderHelper($this->getApplication()))->getAdapter($adapterName);
			$url     = $adapter->getUrl($path);

			if (!\is_string($url) || $url === '')
			{
				return null;
			}

			// Files of the local filesystem adapters are under the site's root URL; map them to the filesystem.
			foreach ([Uri::root(false), Uri::root(true) . '/'] as $rootUrl)
			{
				if ($rootUrl !== '/' && str_starts_with($url, $rootUrl))
				{
					return JPATH_ROOT . '/' . rawurldecode(explode('?', substr($url, \strlen($rootUrl)), 2)[0]);
				}
			}

			if (str_starts_with($url, '/') && !str_starts_with($url, '//'))
			{
				return JPATH_ROOT . '/' . rawurldecode(explode('?', ltrim($url, '/'), 2)[0]);
			}

			return $url;
		};
	}
}
