<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\AjaxHandlerInterface;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\LanguageTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\MediaVersionTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ModalsTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ScriptOptionsTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\TinyMCETrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\UserGroupsTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\WAMDependenciesTrait;
use BadMethodCallException;
use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeRenderEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use RuntimeException;
use Throwable;

/**
 * The main extension file for the AITiny system plugin.
 *
 * @since 1.0.0
 */
class AITiny extends CMSPlugin implements SubscriberInterface
{
	use ModalsTrait;
	use ScriptOptionsTrait;
	use MediaVersionTrait;
	use LanguageTrait;
	use WAMDependenciesTrait;
	use TinyMCETrait;
	use UserGroupsTrait;

	private const AITINY_BUTTONS = 'aitiny';

	private const USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise', 'custom'];

	/**
	 * Returns an array of events this plugin will listen to.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onBeforeRender'    => 'onBeforeRender',
			'onAjaxAitiny'      => 'onAjaxAitiny',
			'onLoadAitinyModal' => 'onLoadAitinyModal',
		];
	}

	/**
	 * Runs before Joomla! renders the HTML document.
	 *
	 * @param   BeforeRenderEvent  $event
	 *
	 * @return  void
	 * @throws  Exception
	 * @since        1.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onBeforeRender(BeforeRenderEvent $event): void
	{
		// Make sure we have TinyMCE (or at least its options) on the page.
		if (!$this->hasTinyMCEEditorOnPage())
		{
			return;
		}

		// Make sure the user accessing that belongs to an allowed user group.
		if (!$this->isAllowedUserGroup())
		{
			return;
		}

		// We must have an HTML document.
		/** @var HtmlDocument $document */
		$document = $event->getApplication()->getDocument();

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		// Construct a media version number
		$mediaVersion = $this->getMediaVersionNumber();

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

		$default['external_plugins']['aitiny'] =
			Uri::root(true) . '/media/plg_system_aitiny/js/main.bundle.js?' . $mediaVersion;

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

		$showAlt = $this->params->get('alt_show', 1) == 1;

		if ($showAlt)
		{
			/**
			 * Joomla sets `contextmenu` to `null`, i.e. "use default configuration". We need to expand this to a string
			 * before we add our own toolbar items.
			 */
			$default['contextmenu'] ??= 'link linkchecker image editimage permanentpen table tinymcespellchecker';

			/**
			 * If, however, it was set to false, or an empty string, the context menu was disabled. In this case, we will
			 * set the context menu to just our own plugin, so let's start with an empty string.
			 */
			$default['contextmenu'] = $default['contextmenu'] ?: '';

			// And add our plugin
			$default['contextmenu'] = ltrim($default['contextmenu'] . ' aiimagealt');
		}

		$tinyOpts['tinyMCE']['default'] = $default;
		$document->addScriptOptions('plg_editor_tinymce', $tinyOpts, false);

		// Add the plugin options, translations, and the JS/CSS dependencies to the page.
		$this->loadLanguage();
		$this->pushScriptOptions();
		$this->pushTranslations();
		$this->loadDependencies();

		// Load the modals
		$this->loadResponseModal();
		$this->loadAltGeneratorModal();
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
	 * @since        1.0.0
	 * @noinspection PhpUnused
	 */
	public function onAjaxAitiny(AjaxEvent $event): void
	{
		$akTask      = $this->getApplication()->input->get('aktask', '', 'string');
		$ajaxHandler = __NAMESPACE__ . '\\AjaxHandler\\' . ucfirst($akTask);

		if (empty($akTask) || !$this->isAllowedUserGroup())
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$this->loadLanguage();

		if (!class_exists($ajaxHandler) || !class_implements($ajaxHandler, AjaxHandlerInterface::class))
		{
			throw new BadMethodCallException(Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_AKTASK', $akTask), 500);
		}

		/** @var AjaxHandlerInterface $handler */
		$handler = new $ajaxHandler($this->getApplication(), $this);

		$event->addResult($handler->handle());
	}

	/**
	 * Handles the `onLoadAitinyModal` event which loads the HTML for AITiny's modals.
	 *
	 * @param   Event  $event
	 *
	 * @return  void
	 * @since        1.0.0
	 * @noinspection PhpUnused
	 */
	public function onLoadAitinyModal(Event $event): void
	{
		// We must have an HTML document.
		/** @var HtmlDocument $document */
		$document = $this->getApplication()->getDocument();

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		// We must have at least one argument, telling us which modal to load.
		$arguments = $event->getArguments();

		if (count($arguments) < 1)
		{
			return;
		}

		$type = $arguments[0];

		// Load the language file and dependencies
		$this->loadLanguage();
		$this->pushTranslations();
		$this->loadDependencies();

		// Load the correct modal depending on the argument
		switch ($type)
		{
			case 'response':
				$this->loadResponseModal();
				break;

			case 'alt':
				$this->loadAltGeneratorModal();
				break;
		}
	}
}