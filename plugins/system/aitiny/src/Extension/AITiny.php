<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension;

\defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Library\AIService\AIServiceFactory;
use Akeeba\Component\AITiny\Administrator\Library\Config\AIServiceConfiguration;
use Akeeba\Component\AITiny\Administrator\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\AjaxHandlerInterface;
use BadMethodCallException;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\BeforeRenderEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\SubscriberInterface;
use RuntimeException;
use Throwable;

class AITiny extends CMSPlugin implements SubscriberInterface
{
	private const AITINY_BUTTONS = 'aitiny';

	private const USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise', 'custom'];

	/**
	 * The media version string for static files.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $mediaVersionNumber = null;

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

		$default['external_plugins']['aitiny'] = Uri::root(true) . '/media/plg_system_aitiny/js/main.bundle.js?' . $mediaVersion;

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

		/**
		 * Joomla sets `contextmenu` to `null`, i.e. "use default configuration". We need to expand this to a string
		 * before we add our own toolbar items.
		 */
		$default['contextmenu'] ??= 'link linkchecker image editimage permanentpen table ctinymcespellchecker';

		/**
		 * If, however, it was set to false, or an empty string, the context menu was disabled. In this case, we will
		 * set the context menu to just our own plugin, so let's start with an empty string.
		 */
		$default['contextmenu'] = $default['contextmenu'] ?: '';

		// And add our plugin
		$default['contextmenu'] = ltrim($default['contextmenu'] . ' aiimagealt');

		$tinyOpts['tinyMCE']['default'] = $default;
		$document->addScriptOptions('plg_editor_tinymce', $tinyOpts, false);

		// Add the plugin options to the page.
		$document->addScriptOptions('plg_system_aitiny', $this->getScriptOptions());

		// Push the necessary translations to the page.
		$this->pushTranslations();

		// Load JavaScript dependencies
		$document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('plg_system_aitiny');
		$document->getWebAssetManager()->usePreset('plg_system_aitiny.dependencies');

		// Append the modal dialog markup
		$path = PluginHelper::getLayoutPath('system', 'aitiny', 'modal');
		ob_start();
		include $path;
		$extraContent = ob_get_clean();
		$buffer       = $document->getBuffer('component');
		$document->setBuffer($buffer . $extraContent, 'component');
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
	 * @param   string|array|null  $allowedUserGroups  The allowed user groups. NULL to get from plugin options.
	 *
	 * @return  bool  True if the user belongs to at least one of the allowed groups, false otherwise.
	 *
	 * @since   1.0.0
	 */
	private function isAllowedUserGroup(string|array|null $allowedUserGroups = null): bool
	{
		$allowedUserGroups ??= $this->params->get('usergroups', []);
		$allowedUserGroups = is_array($allowedUserGroups) ? $allowedUserGroups : explode(',', $allowedUserGroups);;
		$allowedUserGroups = array_filter($allowedUserGroups);
		$user              = $this->getApplication()->getIdentity() ??
		                     Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById(0);

		return !empty(array_intersect($allowedUserGroups, $user->groups));
	}

	/**
	 * Returns the associative array of plugin options to push to the front-end.
	 *
	 * @return  array
	 * @throws  \Exception
	 * @since   1.0.0
	 */
	private function getScriptOptions(): array
	{
		// Get the service object and its configuration
		$serviceName   = $this->params->get('service', 'openai');
		$serviceConfig = AIServiceConfiguration::fromPlugin($this->params);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		// Create the basic service configuration
		$connection = $this->params->get('connection', 'direct');
		$stream     = $this->params->get('stream', 0) == 1;
		$config     = [
			'connection' => $connection,
			'endpoint'   => match ($connection)
			{
				'direct' => $service->getEndpoint(),
				'proxy' => sprintf(
					'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=' . ($stream ? 'proxy'
						: 'generate'),
					Uri::base()
				),
			},
			'stream'     => $stream,
			'service'    => $serviceName,
			'useCase'    => [],
		];

		// Direct connection requires additional parameters
		if ($connection === 'direct')
		{
			$config = array_merge(
				$config,
				[
					'apiKey'          => $serviceConfig->apiKey,
					'supportedParams' => [
						'model'                 => $service->supportsParameter('model'),
						'n'                     => $service->supportsParameter('n'),
						'temperature'           => $service->supportsParameter('temperature'),
						'top_p'                 => $service->supportsParameter('top_p'),
						'max_completion_tokens' => $service->supportsParameter('max_completion_tokens'),
					],
					'model'           => $this->params->get('model', ''),
					'try_start'       => $serviceName === 'Custom' && $this->params->get('try_start', 0) == 1,
					'systemPrompt'    => $this->params->get('system_prompt', ''),
				]
			);
		}

		// Use case configuration
		foreach (self::USE_CASES as $useCase)
		{
			$ucConf                      = UseCaseConfiguration::fromPlugin($useCase, $this->params);
			$config['useCase'][$useCase] = [
				'show'     => $ucConf->show,
				'shortcut' => $ucConf->shortcut,
				'icon'     => $ucConf->icon ?? match ($useCase)
					{
						'gen' => 'fa-laptop-code',
						'proofread' => 'fa-check',
						'friendly' => 'fa-face-grin',
						'professional' => 'fa-user-tie',
						'concise' => 'fa-down-left-and-up-right-to-center',
						'custom' => 'fa-keyboard',
					},
			];

			// Direct connection requires additional parameters
			if ($connection === 'direct')
			{
				$config['useCase'][$useCase]['model']        = $ucConf->model;
				$config['useCase'][$useCase]['systemPrompt'] = $ucConf->systemPrompt;
				$config['useCase'][$useCase]['temperature']  = $ucConf->temperature;
				$config['useCase'][$useCase]['top_p']        = $ucConf->top_p;

				if ($ucConf->max_completion_tokens > 0)
				{
					$config['useCase'][$useCase]['max_completion_tokens'] = $ucConf->max_completion_tokens;
				}
			}
		}

		// Add custom actions
		$customActions = $this->params->get('customactions') ?: [];
		$customActions = is_object($customActions) ? get_object_vars($customActions) : (array) $customActions;

		foreach ($customActions as $key => $customAction)
		{
			if (is_object($customAction))
			{
				$customAction = get_object_vars($customAction);
			}

			$userGroups = $customAction['usergroups'] ?? [];
			$userGroups = is_array($userGroups) ? $userGroups : explode(',', $userGroups);

			if (!empty($userGroups) && !$this->isAllowedUserGroup($userGroups))
			{
				continue;
			}

			$customAction['systemPrompt'] = $customAction['system_prompt'] ?? null;
			$ucConf                       = new UseCaseConfiguration($customAction);

			if (!$ucConf->show)
			{
				continue;
			}

			$config['useCase'][$key] = [
				'label'    => $customAction['title'] ?? Text::_('PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOMACTION_GENERIC'),
				'show'     => $ucConf->show,
				'shortcut' => $ucConf->shortcut,
				'icon'     => $ucConf->icon ?? 'fa-code',
			];

			// Direct connection requires additional parameters
			if ($connection === 'direct')
			{
				$config['useCase'][$key]['model']        = $ucConf->model;
				$config['useCase'][$key]['systemPrompt'] = $ucConf->systemPrompt;
				$config['useCase'][$key]['temperature']  = $ucConf->temperature;
				$config['useCase'][$key]['top_p']        = $ucConf->top_p;

				if ($ucConf->max_completion_tokens > 0)
				{
					$config['customAction'][$useCase]['max_completion_tokens'] = $ucConf->max_completion_tokens;
				}
			}
		}

		return $config;
	}

	/**
	 * Pushes specific translation strings to the JavaScript environment.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function pushTranslations()
	{
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_HTTP');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_EMPTY');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER');
	}

	/**
	 * Get the static media files version string.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	private function getMediaVersionNumber(): string
	{
		if ($this->mediaVersionNumber !== null)
		{
			return $this->mediaVersionNumber;
		}

		$mediaPath = JPATH_SITE . '/media/plg_system_aitiny';
		$filePath  = $mediaPath . '/js/main.bundle.js';
		$fileMTime = @filemtime($filePath) ?: 0;
		$fileSize  = @filesize($filePath) ?: 0;
		$extMTime  = @filemtime(__FILE__) ?: 0;
		$extSize   = @filesize(__FILE__) ?: 0;

		return $this->mediaVersionNumber = md5(
			sprintf(
				"%d:%d:%d:%d:%s",
				$fileMTime,
				$fileSize,
				$extMTime,
				$extSize,
				$this->getApplication()->get('secret', '') ?: ''
			)
		);
	}

}