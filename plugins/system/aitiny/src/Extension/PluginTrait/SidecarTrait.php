<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Dream\DreamProcessor;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;
use Throwable;

/**
 * The AI overlay ("sidecar") shell: the overlay itself, its status bar button, and its script options.
 *
 * @since 3.0.0
 */
trait SidecarTrait
{
	/**
	 * Has the overlay been rendered into this page? Stops renderSidecar() from rendering it twice.
	 *
	 * Not usable by the status bar button: the template renders the button before onBeforeRender renders the overlay.
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	private bool $hasRenderedSidecar = false;

	/**
	 * Renders the AI overlay into backend HTML pages, for users who may use it.
	 *
	 * Called from onBeforeRender. Never throws: a broken overlay must not break the backend.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function renderSidecar(): void
	{
		if ($this->hasRenderedSidecar)
		{
			return;
		}

		$obLevel = ob_get_level();

		try
		{
			if (!$this->isSidecarPage())
			{
				return;
			}

			$access = $this->getSidecarAccess();

			if (!$access->canUseOverlay())
			{
				return;
			}

			$this->loadLanguage();
			$this->loadDependencies();
			// The tabs reuse AITinyAPI and AITinyAttachments, which use the general strings.
			$this->pushTranslations();
			$this->pushSidecarTranslations();

			$options = $this->getSidecarScriptOptions($access);

			/** @var HtmlDocument $document */
			$document = $this->getApplication()->getDocument();
			$document->addScriptOptions('plg_system_aitiny_sidecar', $options);

			$wam = $document->getWebAssetManager();

			if (!$wam->getRegistry()->exists('script', 'plg_system_aitiny.sidecar'))
			{
				$wam->getRegistry()->addExtensionRegistryFile('plg_system_aitiny');
			}

			$wam->useScript('plg_system_aitiny.sidecar');
			$wam->useStyle('plg_system_aitiny.sidecar');

			$this->outputTemplate('sidecar', ['access' => $access, 'sidecarOptions' => $options]);

			$this->hasRenderedSidecar = true;
		}
		catch (Throwable)
		{
			// Discard any half-rendered template output.
			while (ob_get_level() > $obLevel)
			{
				ob_end_clean();
			}
		}
	}

	/**
	 * Adds the AI overlay's button to the `status` module position.
	 *
	 * WHY A SYNTHETIC MODULE. Atum renders the `status` position from its `html/layouts/status.php`, which calls
	 * ModuleHelper::getModules('status') and renders each module with the document's module renderer, wrapping each
	 * output in its own `<div class="header-item">`. There is no `<jdoc:include>` to hook into, and no markup to inject
	 * into reliably. So we append a module object of our own to the module list in onAfterCleanModuleList, the last
	 * event of ModuleHelper::load() (the list is then cached for the request, so every caller of getModules() sees it).
	 *
	 * The module object has `contentRendered = true`, so ModuleHelper::renderRawModule() returns early and never tries
	 * to boot a `mod_aitiny_sidecar` module (which doesn't exist). Its content is filled in onRenderModule (see
	 * renderSidecarButtonModule()), which runs while the template's index.php executes in HtmlDocument::parse(), i.e.
	 * BEFORE onBeforeRender renders the overlay. Content left unset makes ModuleHelper::renderModule() return an empty
	 * string, which Atum skips. The module has id 0 and empty params, like the dummy modules of
	 * ModuleHelper::createDummyModule().
	 *
	 * Checked against Joomla 5.4 and 6.2: ModuleHelper::load(), renderModule(), renderRawModule(), the module list
	 * events (AfterCleanModuleListEvent::getModules() / updateModules()) and Atum's status layout are the same; 6.2
	 * only adds the `custom_data` property to module objects, which we set. A template without a `status` position
	 * simply never renders the module: no button, while the overlay and its keyboard shortcut still work.
	 *
	 * @param   Event  $event  The onAfterCleanModuleList event.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function addSidecarButtonModule(Event $event): void
	{
		try
		{
			if (!$this->isSidecarPage() || !$this->getSidecarAccess()->showButton())
			{
				return;
			}

			$modules = method_exists($event, 'getModules')
				? $event->getModules()
				: (array) ($event->getArgument('modules') ?? []);

			foreach ($modules as $module)
			{
				if (!empty($module->aitinySidecar))
				{
					return;
				}
			}

			$module = (object) [
				'id'              => 0,
				'title'           => 'AITiny',
				'module'          => 'mod_aitiny_sidecar',
				'name'            => 'aitiny_sidecar',
				'position'        => 'status',
				'content'         => null,
				'contentRendered' => true,
				'showtitle'       => 0,
				'control'         => '',
				'params'          => '{}',
				'menuid'          => 0,
				'style'           => null,
				'custom_data'     => '',
				'aitinySidecar'   => true,
			];

			// First in the list: the leftmost item of the status bar, away from the user menu at the far end.
			array_unshift($modules, $module);

			if (method_exists($event, 'updateModules'))
			{
				$event->updateModules($modules);

				return;
			}

			$event->setArgument('modules', $modules);
		}
		catch (Throwable)
		{
			// No button, then; the keyboard shortcut still works.
		}
	}

	/**
	 * Fills in the content of the AI overlay's status bar button module, when the overlay is on the page.
	 *
	 * @param   Event  $event  The onRenderModule event.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function renderSidecarButtonModule(Event $event): void
	{
		$module = $event->getArgument('subject');

		if (!is_object($module) || empty($module->aitinySidecar))
		{
			return;
		}

		$module->content = null;

		try
		{
			/**
			 * This runs BEFORE onBeforeRender: the template's index.php, which renders the `status` position, runs in
			 * HtmlDocument::parse(), which CMSApplication::render() calls before dispatching onBeforeRender. So the
			 * overlay is not on the page yet, and the language is not loaded yet. Apply the same access decision
			 * renderSidecar() will, and load the language ourselves.
			 */
			if (!$this->isSidecarPage() || !$this->getSidecarAccess()->showButton())
			{
				return;
			}

			$this->loadLanguage();

			$module->content = $this->renderSidecarLayout('sidecar_button');
		}
		catch (Throwable)
		{
			$module->content = null;
		}
	}

	/**
	 * Is this a page which can have the AI overlay?
	 *
	 * Backend, HTML document, not a `tmpl=component` page (modals, iframes), a logged-in user.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private function isSidecarPage(): bool
	{
		$app = $this->getApplication();

		if (!$app->isClient('administrator') || !$app->getDocument() instanceof HtmlDocument)
		{
			return false;
		}

		if ($app->getInput()->getCmd('tmpl', '') === 'component')
		{
			return false;
		}

		$user = $app->getIdentity();

		return $user !== null && !$user->guest && $user->id > 0;
	}

	/**
	 * Returns the AI overlay's script options (key `plg_system_aitiny_sidecar`).
	 *
	 * @param   SidecarAccess  $access  The current user's access decisions.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function getSidecarScriptOptions(SidecarAccess $access): array
	{
		$endpoints = [];

		foreach (['sidecarAsk', 'sidecarConversations', 'sidecarImage', 'sidecarDream', 'sidecarMemory'] as $task)
		{
			$endpoints[$task] = Uri::base() . 'index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask='
			                    . $task;
		}

		$mainOptions = $this->getScriptOptions();
		$imageConfig = $mainOptions['image'] ?? [];
		$save        = $access->saveConversations();
		$userId      = $access->getUser()->id;
		$current     = $save
			? (int) $this->getApplication()->getSession()->get('plg_system_aitiny.sidecar.conversation', 0)
			: 0;

		return [
			'endpoints'           => $endpoints,
			'tabs'                => [
				'ask'           => $access->canAsk(),
				'image'         => $access->canImage(),
				'conversations' => $save,
			],
			'save'                => $save,
			'stream'              => (bool) ($mainOptions['stream'] ?? false),
			'service'             => (string) ($mainOptions['service'] ?? ''),
			'currentConversation' => max(0, $current),
			'shortcuts'           => $access->shortcuts(),
			'dreamOnOverlay'      => $access->useDream()
			                         && $this->params->get('dream_trigger', 'overlay') === 'overlay'
			                         && DreamProcessor::isConfigured($this->params),
			'image'               => $access->canImage() ? $this->getSidecarImageOptions($imageConfig) : null,
			'attachments'         => $mainOptions['attachments'] ?? ['maxFiles' => 0, 'maxBytes' => 0, 'mimeTypes' => []],
			'profileUrl'          => 'index.php?option=com_users&task=user.edit&id=' . $userId,
		];
	}

	/**
	 * Returns the Image tab's options: the same choices and defaults as the editor's image modal.
	 *
	 * Lists are `[{value, label}]`, in display order; the first entry (empty value) means "use the plugin's default".
	 * `sizes` is empty when the image model takes no size (see tmpl/imagemodal.php).
	 *
	 * @param   array  $imageConfig  The `image` key of the main script options.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function getSidecarImageOptions(array $imageConfig): array
	{
		$toList = static function (array $options): array {
			$list = [];

			foreach ($options as $value => $label)
			{
				$list[] = ['value' => (string) $value, 'label' => $label];
			}

			return $list;
		};

		$styles = ['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE_OPT_INHERIT')] + ImageStyle::getStyleLabels();

		$aspectRatios = ['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_INHERIT')];

		foreach (['1:1', '3:4', '4:3', '2:3', '3:2', '9:16', '16:9', '21:9'] as $ratio)
		{
			$aspectRatios[$ratio] = Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_' . str_replace(':', '_', $ratio));
		}

		$sizes = [];

		if ($this->sidecarImageModelTakesSize())
		{
			$sizes = [
				''       => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_INHERIT'),
				'small'  => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_SMALL'),
				'medium' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_MEDIUM'),
				'large'  => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_LARGE'),
			];
		}

		return [
			'service'      => (string) ($imageConfig['service'] ?? ''),
			'img2img'      => (bool) ($imageConfig['img2img'] ?? false),
			'styles'       => $toList($styles),
			'aspectRatios' => $toList($aspectRatios),
			'sizes'        => $toList($sizes),
			'defaults'     => [
				'style'       => (string) ($imageConfig['style'] ?? ''),
				'aspectRatio' => (string) ($imageConfig['aspectratio'] ?? ''),
				'size'        => (string) ($imageConfig['size'] ?? ''),
			],
		];
	}

	/**
	 * Does the configured image model take an image size? Mirrors the size field logic of tmpl/imagemodal.php.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private function sidecarImageModelTakesSize(): bool
	{
		$imageModel = $this->params->get('image_model') ?: match ($this->params->get('image_service', 'Gemini'))
		{
			default => 'default',
			'Gemini', 'Imagen' => 'gemini-nano-banana-2.1',
			'Flux' => 'flux-3-image',
			'Minimax' => 'image-01',
			'OpenAI' => 'gpt-image-2.6-sunburst',
		};

		// Models which take no image size, or work out the size from the aspect ratio alone.
		return !in_array(
			$imageModel,
			[
				'gemini-nano-banana-2.1', 'gemini-3-pro-image', 'gemini-3.1-flash-lite-image', 'image-01',
				'flux-kontext-pro', 'flux-kontext-max', 'flux-pro-1.1-ultra', 'gpt-image-2.6-sunburst',
				'gpt-image-2.6-flare', 'gpt-image-2.5-sunburst', 'gpt-image-2.5-flare', 'gpt-image-2',
			]
		);
	}

	/**
	 * Renders a plugin layout (tmpl/<name>.php, template overrides allowed) to a string.
	 *
	 * @param   string  $layout  The layout name.
	 * @param   array   $vars    Variables available to the layout.
	 *
	 * @return  string
	 * @throws  Throwable  When the layout fails; its partial output is discarded.
	 * @since   3.0.0
	 */
	private function renderSidecarLayout(string $layout, array $vars = []): string
	{
		$path = PluginHelper::getLayoutPath('system', 'aitiny', $layout);

		extract($vars, EXTR_SKIP);

		ob_start();

		try
		{
			include $path;
		}
		catch (Throwable $e)
		{
			ob_end_clean();

			throw $e;
		}

		return (string) ob_get_clean();
	}
}
