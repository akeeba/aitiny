<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\AjaxHandlerInterface;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessCheckTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\APIRouteTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\HousekeepingTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ExtrasTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\JceTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\LanguageTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\MediaVersionTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ModalsTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\PrivacyTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\RegisterCLICommandTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\SchedulerTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\ScriptOptionsTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\SidecarAccessTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\SidecarTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\TinyMCETrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\UserProfileTrait;
use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\WAMDependenciesTrait;
use Akeeba\Plugin\System\AITiny\Library\CommandFactory\CommandFactoryInterface;
use BadMethodCallException;
use Exception;
use Joomla\Application\ApplicationEvents;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeRenderEvent;
use Joomla\CMS\Event\Model\FormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\Attribute\AllowUnauthorizedAdministratorAccess;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use RuntimeException;
use Throwable;

/**
 * The main extension file for the AITiny system plugin.
 *
 * @since 1.0.0
 */
class AITiny extends CMSPlugin implements SubscriberInterface
{
	use AccessCheckTrait;
	use AccessLevelTrait;
	use HousekeepingTrait;
	use ExtrasTrait;
	use JceTrait;
	use LanguageTrait;
	use MediaVersionTrait;
	use ModalsTrait;
	use PrivacyTrait;
	use RegisterCLICommandTrait;
	use SchedulerTrait;
	use ScriptOptionsTrait;
	use SidecarAccessTrait;
	use SidecarTrait;
	use TinyMCETrait;
	use UserProfileTrait;
	use WAMDependenciesTrait;
	use APIRouteTrait;

	private const AITINY_BUTTONS = 'aitiny';

	private const USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise', 'custom'];

	/**
	 * The routine ID of Dream's resumable Scheduled Task.
	 *
	 * @since 3.0.0
	 */
	private const DREAM_ROUTINE = 'aitiny.dream';

	/**
	 * The routine ID of Dream's CLI-only Scheduled Task.
	 *
	 * @since 3.0.0
	 */
	private const DREAM_CLI_ROUTINE = 'aitiny.dream.cli';

	/**
	 * Dream's Scheduled Task routines, read by Joomla's TaskPluginTrait (through SchedulerTrait).
	 *
	 * Titles and descriptions are the language strings `<langConstPrefix>_TITLE` and `<langConstPrefix>_DESC`; the
	 * forms are `forms/<form>.xml`.
	 *
	 * @since 3.0.0
	 */
	protected const TASKS_MAP = [
		self::DREAM_ROUTINE     => [
			'langConstPrefix' => 'PLG_SYSTEM_AITINY_TASK_DREAM',
			'form'            => 'dream',
			'method'          => 'dreamRoutine',
		],
		self::DREAM_CLI_ROUTINE => [
			'langConstPrefix' => 'PLG_SYSTEM_AITINY_TASK_DREAM_CLI',
			'form'            => 'dream_cli',
			'method'          => 'dreamCliRoutine',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param   array                    $config             Plugin configuration
	 * @param   CommandFactoryInterface  $cliCommandFactory  CLI command object factory
	 *
	 * @since   2.0.0
	 */
	public function __construct(array $config, protected CommandFactoryInterface $cliCommandFactory)
	{
		parent::__construct($config);
	}

	/**
	 * Returns an array of events this plugin will listen to.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onBeforeRender'                  => 'onBeforeRender',
			// Lowest priority: see the extras other extensions add in their own onBeforeCompileHead handlers.
			'onBeforeCompileHead'             => ['onBeforeCompileHead', Priority::MIN],
			'onBeforeWfEditorRender'          => 'onBeforeWfEditorRender', // JCE 2.x
			'onWfEditorBeforeRender'          => 'onBeforeWfEditorRender', // JCE 3.x
			'onAjaxAitiny'                    => 'onAjaxAitiny',
			'onLoadAitinyModal'               => 'onLoadAitinyModal',
			// Low priority: see each form after other plugins changed it, e.g. after JCE Pro turned media fields
			// into mediajce fields. Plugins sharing an `ordering` value load in no defined order.
			'onContentPrepareForm'            => ['onPreprocessForm', Priority::LOW],
			ApplicationEvents::BEFORE_EXECUTE => 'registerCLICommands',
			'onBeforeApiRoute'                => 'onBeforeApiRoute',
			'onAfterInitialiseDocument'       => 'onAfterInitialiseDocument',
			'onExtensionAfterSave'            => 'onExtensionAfterSave',
			'onAfterCleanModuleList'          => 'onAfterCleanModuleList',
			'onRenderModule'                  => 'onRenderModule',
			// AI Preferences, memory file, user deletion (UserProfileTrait); com_privacy (PrivacyTrait)
			'onUserAfterSave'                   => 'onUserAfterSave',
			'onUserAfterDelete'                 => 'onUserAfterDelete',
			'onPrivacyCollectAdminCapabilities' => 'onPrivacyCollectAdminCapabilities',
			'onPrivacyCanRemoveData'            => 'onPrivacyCanRemoveData',
			'onPrivacyRemoveData'               => 'onPrivacyRemoveData',
			'onPrivacyExportRequest'            => 'onPrivacyExportRequest',
			// Dream's Scheduled Tasks (SchedulerTrait)
			'onTaskOptionsList'                 => 'onTaskOptionsList',
			'onExecuteTask'                     => 'onExecuteTask',
			'onContentBeforeSave'               => 'onContentBeforeSave',
			'onContentAfterSave'                => 'onContentAfterSave',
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
		// Empty the tables of disabled AI overlay features. Backend HTML pages only; never throws.
		$this->runSidecarHousekeeping();

		// Add the AI overlay to backend HTML pages, for users who may use it. Never throws.
		$this->renderSidecar();

		// Warn backend users when AITiny's own Access is not Public. Never throws.
		$this->warnAboutPluginAccess();

		// Make sure we have TinyMCE (or at least its options) on the page.
		if (!$this->hasTinyMCEEditorOnPage())
		{
			return;
		}

		// We must have an HTML document.
		/** @var HtmlDocument $document */
		$document = $this->getApplication()->getDocument();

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
		$tinyOpts['tinyMCE']['default'] = $this->applyTinyMCEProfileOptions($tinyOpts['tinyMCE']['default']);
		$document->addScriptOptions('plg_editor_tinymce', $tinyOpts, false);

		$this->loadAllRequirements();
	}

	/**
	 * Inject the ALT attribute generator to Joomla forms.
	 *
	 * @param   Event  $event  The expected FormEvent we are going to be handling.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	public function onPreprocessForm(Event $event): void
	{
		// The AI Preferences tab of the backend user edit form. Never throws.
		$this->addUserProfileForm($event);

		// The fields of Dream's Scheduled Task routines. Never throws.
		$this->addSchedulerTaskForm($event);

		// The event MUST be a FormEvent (that's how onContentPrepareForm is defined in Joomla 5 and later versions).
		if (!$event instanceof FormEvent)
		{
			return;
		}

		// We must have an HTML document.
		try
		{
			/** @var HtmlDocument $document */
			$document = $this->getApplication()->getDocument();
		}
		catch (Throwable)
		{
			// This will happen e.g. under CLI
			return;
		}

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		// Get references to the form and its fields
		$form         = $event->getForm();
		$fields       = $form->getXml()->xpath('//field');
		$editorFields = [];
		$numChanged   = 0;

		/**
		 * Find all editor fields.
		 *
		 * The contents of editor fields will be used as context when generating an ALT attribute. Passing their IDs
		 * allows the client-side JavaScript to retrieve their contents.
		 */
		foreach ($fields as $field)
		{
			$type = strtolower((string) $field->attributes()['type']);

			if ($type !== 'editor')
			{
				continue;
			}

			$fieldName = $this->getFieldId($form, (string) $field->attributes()['name']);

			if ($fieldName)
			{
				$editorFields[] = $fieldName;
			}
		}

		/**
		 * Replace all `media` and `mediajce` fields with our "enhanced" versions.
		 *
		 * This allows us to inject a button under those fields which allow us to generate the ALT attribute using AI.
		 */
		foreach ($fields as $field)
		{
			// Get the `type` and `name` attributes of the form field.
			$type = strtolower((string) $field->attributes()['type']);
			$name = (string) $field->attributes()['name'];

			// The field type must be either `media` (standard Joomla!) or `mediajce` (when using JCE Pro)
			if (!in_array($type, ['media', 'mediajce']))
			{
				continue;
			}

			/**
			 * Detect misconfiguration: JCE Pro replaced the field type, but the field type is unavailable.
			 *
			 * THIS SHOULD NEVER HAPPEN! It would mean that, somehow, plg_system_jcepro replaced the `media` field type
			 * with `mediajce`, but the plg_fields_mediajce is disabled or completely broken. JCE Pro's system plugin
			 * *SHOULD* have caught that and not replaced the media type. This code is, therefore, a paranoid precaution
			 * for an error condition that should never occur. But that's me. I always include paranoid precautions in
			 * my code because I've been around long enough to know that only the paranoid survive ;)
			 */
			$newType = $type === 'mediajce' ? $this->getJceMediaFieldType() : null;
			$newType ??= 'AITinyMedia';

			// Do we have a field whose name follows Joomla's default ALT attribute convention?
			$altField = $this->getFieldId($form, $name . '_alt');

			$field->attributes()['type'] = $newType;

			// Adjust the `addfieldprefix` attribute so that Joomla's Form package loads our field classes.
			if (!$field->attributes()['addfieldprefix'])
			{
				$field->addAttribute('addfieldprefix', 'Akeeba\Plugin\System\AITiny\Field');
			}
			else
			{
				$field->attributes()['addfieldprefix'] = 'Akeeba\Plugin\System\AITiny\Field';
			}

			/**
			 * Add the attributes which communicate the alt and editor fields.
			 *
			 * These are converted into data attributes for the BUTTON element by the custom form field's code.
			 */
			$field->addAttribute('altfieldname', $altField ?? '');
			$field->addAttribute('editorFields', implode(',', $editorFields));

			// Increase the tally of fields changed.
			$numChanged++;
		}

		// Inject the meta generator field for article edit forms
		$metagenInjected = false;
		$formName        = $form->getName();

		if ($formName === 'com_content.article' && $this->params->get('metagen_show', 1))
		{
			$metadescFieldId = $this->getFieldId($form, 'metadesc');
			$metakeyFieldId  = $this->getFieldId($form, 'metakey');
			$titleFieldId    = $this->getFieldId($form, 'title');

			if ($metadescFieldId && $metakeyFieldId)
			{
				$metagenInjected = $this->injectMetagenField(
					$form, $editorFields, $metadescFieldId, $metakeyFieldId, $titleFieldId
				);
			}
		}

		// If no fields were changed, I have nothing to do here.
		if (!$numChanged && !$metagenInjected)
		{
			return;
		}

		FormHelper::addFieldPrefix('Akeeba\Plugin\System\AITiny\Field');

		// Load prerequisites
		$this->loadLanguage();
		$this->loadDependencies();
		$this->pushScriptOptions();

		/** @var HtmlDocument $document */
		$document = $this->getApplication()->getDocument();
		$wam      = $document->getWebAssetManager();

		$wam->getRegistry()->addExtensionRegistryFile('plg_system_aitiny');

		if ($numChanged)
		{
			$this->loadAltGeneratorModal();
			$this->loadImageGeneratorModal();
			$wam->useScript('plg_system_aitiny.altgen');
			$wam->useScript('plg_system_aitiny.imagegen');

			if ($this->getScriptOptions()['image']['img2img'] ?? false)
			{
				$wam->useScript('plg_system_aitiny.imageedit');
			}
		}

		if ($metagenInjected)
		{
			// At this point the script options for AITiny are already set, therefore we need to update them.
			$document->addScriptOptions('plg_system_aitiny', ['metagen' => true], true);

			$wam->useScript('plg_system_aitiny.metagen');
		}
	}

	/**
	 * Handles the AJAX requests through Joomla's com_ajax.
	 *
	 * The endpoint URL is `index.php?option=com_ajax&plugin=aitiny&group=system`.
	 *
	 * We use the parameter `aktask` to route the request to a specific handler.
	 *
	 * WHY AllowUnauthorizedAdministratorAccess. From Joomla 5.4.4 and 6.0.4, com_ajax refuses a guest in the
	 * administrator application before calling a listener without this attribute. Earlier supported versions, and the
	 * site application in every version, call it. The attribute makes AITiny behave the same everywhere. It also means
	 * Joomla does not protect any task here: EVERY AJAX handler must refuse guests (and anyone else not allowed) itself.
	 * The anti-CSRF token is not enough, as a guest has a valid one.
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
	#[AllowUnauthorizedAdministratorAccess]
	public function onAjaxAitiny(AjaxEvent $event): void
	{
		$akTask      = $this->getApplication()->getInput()->get('aktask', '', 'string');
		$ajaxHandler = __NAMESPACE__ . '\\AjaxHandler\\' . ucfirst($akTask);

		if (empty($akTask))
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$this->loadLanguage();

		if (
			!class_exists($ajaxHandler)
			|| !is_subclass_of($ajaxHandler, AjaxHandlerInterface::class)
			|| !(new \ReflectionClass($ajaxHandler))->isInstantiable()
		)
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

			case 'image':
				$this->loadImageGeneratorModal();
				break;
		}
	}

	/**
	 * Adds the AI overlay's button to the `status` module position.
	 *
	 * @param   Event  $event  The onAfterCleanModuleList event.
	 *
	 * @return  void
	 * @since        3.0.0
	 * @noinspection PhpUnused
	 */
	public function onAfterCleanModuleList(Event $event): void
	{
		$this->addSidecarButtonModule($event);
	}

	/**
	 * Renders the AI overlay's button module.
	 *
	 * @param   Event  $event  The onRenderModule event.
	 *
	 * @return  void
	 * @since        3.0.0
	 * @noinspection PhpUnused
	 */
	public function onRenderModule(Event $event): void
	{
		$this->renderSidecarButtonModule($event);
	}

	public function getParams(): ?Registry
	{
		return $this->params;
	}

	/**
	 * Runs the AI overlay housekeeping on backend HTML pages.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function runSidecarHousekeeping(): void
	{
		try
		{
			$app = $this->getApplication();

			if (!$app->isClient('administrator') || !$app->getDocument() instanceof HtmlDocument)
			{
				return;
			}

			$this->purgeDisabledFeatures();
			$this->purgeExpiredTemporaryImages();
		}
		catch (Throwable)
		{
			// Housekeeping must never break a page.
		}
	}

	/**
	 * Injects the AITinyMetagen custom field at the start of the jmetadata fieldset.
	 *
	 * The metadesc field is rendered "magically" by Joomla's layout code before any controls in the jmetadata group,
	 * so it does not appear as a regular field in the form XML. Our button must be injected at the start of the
	 * jmetadata fieldset so it appears right after the metadesc/metakey fields rendered by the layout.
	 *
	 * @param   Form    $form             The Joomla form object.
	 * @param   array   $editorFields     The editor field IDs.
	 * @param   string  $metadescFieldId  The HTML ID of the meta description field.
	 * @param   string  $metakeyFieldId   The HTML ID of the meta keywords field.
	 * @param   string  $titleFieldId     The HTML ID of the title field.
	 *
	 * @return  bool  True if the field was injected successfully.
	 * @since   2.1.0
	 */
	private function injectMetagenField(
		Form $form, array $editorFields, string $metadescFieldId, string $metakeyFieldId, ?string $titleFieldId
	): bool
	{
		// Verify the jmetadata fieldset exists
		$fieldsets = $form->getFieldsets();

		if (!isset($fieldsets['jmetadata']))
		{
			return false;
		}

		$editorFieldsStr = implode(',', $editorFields);
		$titleFieldId    = $titleFieldId ?? '';

		// Create the field element using SimpleXMLElement API
		$fieldElement = new \SimpleXMLElement('<field />');
		$fieldElement->addAttribute('name', 'aitiny_metagen_button');
		$fieldElement->addAttribute('type', 'AITinyMetagen');
		$fieldElement->addAttribute('addfieldprefix', 'Akeeba\\Plugin\\System\\AITiny\\Field');
		$fieldElement->addAttribute('label', '');
		$fieldElement->addAttribute('editorFields', $editorFieldsStr);
		$fieldElement->addAttribute('metadescField', $metadescFieldId);
		$fieldElement->addAttribute('metakeyField', $metakeyFieldId);
		$fieldElement->addAttribute('titleField', $titleFieldId);

		// Use Joomla's Form API to add the field to the jmetadata fieldset
		$form->setField($fieldElement, null, true, 'jmetadata');

		return true;
	}

	/**
	 * Returns the HTML ID of a Joomla form field.
	 *
	 * @param   Form    $form  The Joomla form to search the field into.
	 * @param   string  $name  The name of the field to locate.
	 *
	 * @return  string|null  The field ID if found, NULL if not found.
	 * @since   1.0.0
	 */
	private function getFieldId(Form $form, string $name): ?string
	{
		// Fields outside a fieldset.
		if ($field = $form->getField($name))
		{
			return $form->getFormControl() . '_' . $name;
		}

		// Fields in a fieldset.
		foreach ($form->getFieldsets() as $fieldsetName => $fieldsetInfo)
		{
			$fields = $form->getFieldset($fieldsetName);

			foreach ($fields as $fieldId => $field)
			{
				if ($field->name === $name || str_ends_with($field->name, '[' . $name . ']'))
				{
					return $fieldId;
				}
			}
		}

		// Not found :(
		return null;
	}

	/**
	 * Which of AITiny's field types extends the installed JCE's extended media field?
	 *
	 * JCE 2 ships the field as the global class `JFormFieldMediaJce` in `fields/mediajce.php`. JCE 3 ships it as the
	 * autoloaded, namespaced class `MediajceField`, and has neither the file nor the global class.
	 *
	 * @return  string|null  The AITiny field type, or NULL if JCE's media field class cannot be loaded.
	 * @since   1.0.0
	 */
	private function getJceMediaFieldType(): ?string
	{
		// The autoloader only knows JCE 3's namespace by the manifest's spelling, MediaJce.
		$jce3Class = 'Joomla\Plugin\Fields\MediaJce\Field\MediajceField';

		// Already loaded, e.g. by JCE itself.
		if (class_exists($jce3Class, false))
		{
			return 'AITinyMediaJCE3';
		}

		if (class_exists('JFormFieldMediaJce', false))
		{
			return 'AITinyMediaJCE';
		}

		if (!PluginHelper::isEnabled('fields', 'mediajce'))
		{
			return null;
		}

		if (!PluginHelper::isEnabled('system', 'jcepro'))
		{
			return null;
		}

		// JCE 3.
		if (class_exists($jce3Class))
		{
			return 'AITinyMediaJCE3';
		}

		// JCE 2. Its field class is not autoloaded.
		$filePath = JPATH_PLUGINS . '/fields/mediajce/fields/mediajce.php';

		if (!file_exists($filePath) || !is_file($filePath) || !is_readable($filePath))
		{
			return null;
		}

		try
		{
			require_once $filePath;
		}
		catch (Throwable)
		{
			return null;
		}

		return class_exists('JFormFieldMediaJce') ? 'AITinyMediaJCE' : null;
	}

	private function applyTinyMCEProfileOptions(array $tinyMceProfileOptions): array
	{
		$tinyMceProfileOptions['external_plugins']['aitiny'] =
			Uri::root(true) . '/media/plg_system_aitiny/js/main.bundle.js?' . $this->getMediaVersionNumber();

		$tinyMceProfileOptions['toolbar'] = $this->addAITinyToToolbar(
			$tinyMceProfileOptions['toolbar'] ?? null, self::AITINY_BUTTONS
		);

		$showAlt = $this->params->get('alt_show', 1) == 1;
		$showEdit = $this->getScriptOptions()['image']['img2img'] ?? false;

		if ($showAlt || $showEdit)
		{
			/**
			 * Joomla sets `contextmenu` to `null`, i.e. "use default configuration". We need to expand this to a string
			 * before we add our own toolbar items.
			 */
			$tinyMceProfileOptions['contextmenu'] ??= 'link linkchecker image editimage permanentpen table tinymcespellchecker';

			/**
			 * If, however, it was set to false, or an empty string, the context menu was disabled. In this case, we will
			 * set the context menu to just our own plugin, so let's start with an empty string.
			 */
			$tinyMceProfileOptions['contextmenu'] = $tinyMceProfileOptions['contextmenu'] ?: '';

			// And add our plugin
			if ($showAlt)
			{
				$tinyMceProfileOptions['contextmenu'] = ltrim($tinyMceProfileOptions['contextmenu'] . ' aiimagealt');
			}

			if ($showEdit)
			{
				$tinyMceProfileOptions['contextmenu'] = ltrim($tinyMceProfileOptions['contextmenu'] . ' aiimageedit');
			}
		}

		return $tinyMceProfileOptions;
	}

	/**
	 * @return  void
	 * @throws Exception
	 * @since   1.0.0
	 */
	private function loadAllRequirements(): void
	{
		// Add the plugin options, translations, and the JS/CSS dependencies to the page.
		$this->loadLanguage();
		$this->pushScriptOptions();
		$this->pushTranslations();
		$this->loadDependencies();

		// Load the modals
		$this->loadResponseModal();
		$this->loadAltGeneratorModal();
		$this->loadImageGeneratorModal();
	}
}