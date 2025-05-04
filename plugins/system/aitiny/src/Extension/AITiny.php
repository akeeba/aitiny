<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeRenderEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;

class AITiny extends CMSPlugin implements SubscriberInterface
{
	private const AITINY_BUTTONS = 'aitiny_generate';

	public static function getSubscribedEvents(): array
	{
		return [
			'onBeforeRender' => 'onBeforeRender',
		];
	}

	/**
	 * Runs before Joomla! renders the HTML document.
	 *
	 * @param   BeforeRenderEvent  $event
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function onBeforeRender(BeforeRenderEvent $event): void
	{
		// Make sure we have TinyMCE (or at least its options) on the page.
		if (!$this->hasTinyMCEEditorOnPage())
		{
			return;
		}

		// TODO Access check

		// Load the plugin language.
		$this->loadLanguage();

		// We must have an HTML document.
		/** @var HtmlDocument $document */
		$document = $event->getApplication()->getDocument();

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		// Make sure we have the TinyMCE options which will render the page.
		$tinyOpts = $document->getScriptOptions('plg_editor_tinymce');

		if (!isset($tinyOpts['tinyMCE']) || !is_array($tinyOpts['tinyMCE']))
		{
			return;
		}

		if (!isset($tinyOpts['tinyMCE']['default']) || !is_array($tinyOpts['tinyMCE']['default']))
		{
			return;
		}

		// Modify the TinyMCE options
		$default = $tinyOpts['tinyMCE']['default'];

		$default['external_plugins']['aitiny'] = Uri::root(true) . '/media/plg_system_aitiny/js/plugin.js';

		if (str_contains($default['toolbar'], 'jxtdbuttons'))
		{
			$default['toolbar'] = str_replace(
				'jxtdbuttons',
				sprintf('jxtdbuttons | %s | ', self::AITINY_BUTTONS),
				$default['toolbar']
			);
		}
		else
		{
			$default['toolbar'] .= ' | aitiny_generate';
		}

		$tinyOpts['tinyMCE']['default'] = $default;
		$document->addScriptOptions('plg_editor_tinymce', $tinyOpts, false);
	}

	/**
	 * Does the current page have a TinyMCE editor loaded?
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	private function hasTinyMCEEditorOnPage(): bool
	{
		$app      = $this->getApplication();
		$document = $app->getDocument();
		$tinyOpts = $document->getScriptOptions('plg_editor_tinymce');

		return !(empty($tinyOpts) || !is_array($tinyOpts));
	}
}