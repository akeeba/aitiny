<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITinyE2EExtras\Extension;

defined('_JEXEC') || die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

/**
 * Publishes the extras in JPATH_ROOT/aitiny-e2e-extras.json, written by the browser specs, as a third-party extension
 * would. No file, no extras.
 */
final class AITinyE2EExtras extends CMSPlugin implements SubscriberInterface
{
	public static function getSubscribedEvents(): array
	{
		return ['onBeforeRender' => 'onBeforeRender'];
	}

	public function onBeforeRender(): void
	{
		$app  = $this->getApplication();
		$file = JPATH_ROOT . '/aitiny-e2e-extras.json';

		if (!$app->isClient('administrator') || !is_file($file))
		{
			return;
		}

		$document = $app->getDocument();
		$extras   = json_decode((string) file_get_contents($file), true);

		if ($document instanceof HtmlDocument && is_array($extras))
		{
			$document->addScriptOptions('plg_system_aitiny_extras', $extras);
		}
	}
}
