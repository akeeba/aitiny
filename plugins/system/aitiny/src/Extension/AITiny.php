<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension;

use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\AjaxHandlerInterface;
use BadMethodCallException;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeRenderEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use RuntimeException;
use Throwable;

class AITiny extends CMSPlugin implements SubscriberInterface
{
	private const AITINY_BUTTONS = 'aitiny_generate';

	public static function getSubscribedEvents(): array
	{
		return [
			'onBeforeRender' => 'onBeforeRender',
			'onAjaxAitiny'   => 'onAjaxAitiny',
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

		if (!$this->isAllowedUserGroup())
		{
			return;
		}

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
	 * Handles the AJAX requests through Joomla's com_ajax.
	 *
	 * The endpoint URL is `index.php?option=com_ajax&plugin=aitiny&group=system`.
	 *
	 * We use the parameter `aktask` to route the request to a specific handler.
	 *
	 * @param   AjaxEvent  $event
	 *
	 * @return  void
	 *
	 * @throws  BadMethodCallException  If the handler does not exist or does not implement the required interface.
	 * @throws  RuntimeException        If the user is not allowed to use the plugin.
	 * @throws  Throwable               If the handler throws an exception.
	 *
	 * @since   1.0.0
	 */
	public function onAjaxAitiny(AjaxEvent $event): void
	{
		$akTask = $this->getApplication()->input->get('aktask', '', 'string');
		$ajaxHandler = __NAMESPACE__ . '\\AjaxHandler\\' . ucfirst($akTask);

		if (!$this->isAllowedUserGroup())
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		if (!class_exists($ajaxHandler) || !class_implements($ajaxHandler, AjaxHandlerInterface::class))
		{
			throw new BadMethodCallException(sprintf('Invalid AJAX handler "%s"', $ajaxHandler), 500);
		}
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

	/**
	 * Checks if the current user belongs to any of the allowed user groups.
	 *
	 * @return  bool  True if the user belongs to at least one of the allowed groups, false otherwise.
	 *
	 * @since   1.0.0
	 */
	private function isAllowedUserGroup(): bool
	{
		$allowedUserGroups = $this->params->get('usergroups', []);
		$allowedUserGroups = is_array($allowedUserGroups) ? $allowedUserGroups : explode(',', $allowedUserGroups);;
		$allowedUserGroups = array_filter($allowedUserGroups);
		$user              = $this->getApplication()->getIdentity() ?? Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);

		return !empty(array_intersect($allowedUserGroups, $user->groups));
	}
}