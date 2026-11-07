<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\FileUpload;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Exception;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;

trait ScriptOptionsTrait
{
	/**
	 * Have I already pushed the AITiny script options to the frontend?
	 *
	 * @var   true
	 * @since 1.0.0
	 */
	private bool $hasPushedScriptOptions = false;

	/**
	 * Push the AITiny script options to the frontend of the application.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function pushScriptOptions(): void
	{
		if ($this->hasPushedScriptOptions)
		{
			return;
		}

		$this->hasPushedScriptOptions = true;

		/** @var HtmlDocument $document */
		$document = $this->getApplication()->getDocument();
		$document->addScriptOptions('plg_system_aitiny', $this->getScriptOptions());
	}

	/**
	 * Returns the associative array of plugin options to push to the front-end.
	 *
	 * @return  array
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function getScriptOptions(): array
	{
		// Get the service object and its configuration
		$serviceName = $this->params->get('service', 'openai');

		// Create the basic service configuration
		$stream = $this->params->get('stream', 0) == 1;
		$config = [
			'endpoint'        => sprintf(
				'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=' . ($stream ? 'proxy'
					: 'generate'),
				Uri::base()
			),
			'altgenendpoint'  => sprintf(
				'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=altgen',
				Uri::base()
			),
			'metagenendpoint' => sprintf(
				'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=metagen',
				Uri::base()
			),
			'imagepromptendpoint'  => sprintf(
				'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=imagePrompt',
				Uri::base()
			),
			'edit_plugin_url' => 'index.php?option=com_plugins&task=plugin.edit&extension_id=' .
			                     PluginHelper::getPlugin($this->_type, $this->_name)->id,
			'alt_maxsize'     => $this->params->get('alt_maxsize', 768),
			'stream'          => $stream,
			'service'         => $serviceName,
			'useCase'         => [],
			'image'           => [
				'endpoint'    => sprintf(
					'%sindex.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=image',
					Uri::base()
				),
				'service'     => $this->params->get('image_service', 'Gemini'),
				'show'        => $this->params->get('image_show', 1)
				                 && $this->isAllowedAccessLevel($this->params->get('image_accesslevel', '6')),
				'shortcut'    => $this->params->get('image_shortcut', ''),
				'icon'        => $this->params->get('image_icon', 'fa-paintbrush'),
				'editIcon'    => $this->params->get('image_edit_icon', 'fa-image-portrait'),
				'style'       => $this->params->get('image_style', ''),
				'aspectratio' => $this->params->get('image_aspect', ''),
				'size'        => $this->params->get('image_size', ''),
				'img2img'     => false,
			],
		];

		// Check for Image to Image capability
		if ($config['image']['show'])
		{
			try
			{
				$imageServiceFactory        = new ImageServiceFactory();
				$imageServiceConfig         = AIImageConfig::fromPlugin($this->params);
				$imageService               = $imageServiceFactory->get($config['image']['service'], $imageServiceConfig);
				$config['image']['img2img'] = $imageService->hasCapability(ImageServiceInterface::CAP_IMG2IMG);
			}
			catch (\Throwable)
			{
				// Ignore errors, we just won't show the feature
			}
		}

		// Attachment capability and limits for the configured text service
		$config['attachments'] = [
			'maxFiles'  => 10,
			'maxBytes'  => FileUpload::resolveMaxUploadBytes(),
			'mimeTypes' => [],
		];

		try
		{
			if ($config['attachments']['maxBytes'] <= 0)
			{
				// PHP's limits leave no room for attachments at all; keep the UI hidden.
				throw new \RuntimeException('Attachments do not fit in the PHP upload or memory limits.');
			}

			$aiServiceFactory                 = new AIServiceFactory();
			$aiServiceConfig                  = AIServiceConfiguration::fromPlugin($this->params);
			$aiService                        = $aiServiceFactory->get($serviceName, $aiServiceConfig);
			$config['attachments']['mimeTypes'] = $aiService->getSupportedAttachmentMimeTypes();
		}
		catch (\Throwable)
		{
			// Capability or setup failure: keep the empty MIME list so the UI hides attachments.
		}

		// The edit_plugin_url can only be populated if the user is allowed to edit this plugin, and it's the backend
		try
		{
			$user = $this->getApplication()->getIdentity();
		}
		catch (\Throwable)
		{
			$user = null;
		}

		if (
			!$this->getApplication()->isClient('administrator')
			|| !($user?->authorise('core.edit', 'com_plugins') ?? false)
		)
		{
			unset($config['edit_plugin_url']);
		}

		// Use case configuration
		foreach (self::USE_CASES as $useCase)
		{
			$ucConf                      = UseCaseConfiguration::fromPlugin($useCase, $this->params);
			$show                        = $ucConf->show && $this->isAllowedAccessLevel($ucConf->accessLevel);
			$config['useCase'][$useCase] = [
				'show'          => $show,
				'shortcut'      => $ucConf->shortcut,
				// The Custom… action asks the user instead, with a checkbox in its dialog.
				'includeExtras' => $useCase !== 'custom' && $ucConf->includeExtras,
				'icon'          => $ucConf->icon ?? match ($useCase)
					{
						'gen' => 'fa-laptop-code',
						'proofread' => 'fa-check',
						'friendly' => 'fa-face-grin',
						'professional' => 'fa-user-tie',
						'concise' => 'fa-down-left-and-up-right-to-center',
						'custom' => 'fa-keyboard',
					},
			];
		}

		// Add custom actions
		foreach ($this->getUsableCustomActions() as $key => ['action' => $customAction, 'config' => $ucConf])
		{
			$config['useCase'][$key] = [
				'label'         => $customAction['title'] ?? Text::_('PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOMACTION_GENERIC'),
				'show'          => $ucConf->show,
				'shortcut'      => $ucConf->shortcut,
				'icon'          => $ucConf->icon ?? 'fa-code',
				'includeExtras' => $ucConf->includeExtras,
			];
		}

		// Meta generator active flag (set by onPreprocessForm when on an article edit page)
		$config['metagen'] = false;

		return $config;
	}

	/**
	 * Returns the custom actions the current user may use: enabled, and the user has their access level.
	 *
	 * @return  array<string, array{action: array, config: UseCaseConfiguration}>  Keyed by the custom action's key
	 *                                                                             (customactionN). `action` is the
	 *                                                                             saved options of the action.
	 * @since   3.0.0
	 */
	private function getUsableCustomActions(): array
	{
		$customActions = $this->params->get('customactions') ?: [];
		$customActions = is_object($customActions) ? get_object_vars($customActions) : (array) $customActions;
		$usable        = [];

		foreach ($customActions as $key => $customAction)
		{
			if (is_object($customAction))
			{
				$customAction = get_object_vars($customAction);
			}

			$accessLevel = $customAction['accesslevel'] ?? null;
			$accessLevel = is_numeric($accessLevel) ? intval($accessLevel) : null;

			if (!$this->isAllowedAccessLevel($accessLevel))
			{
				continue;
			}

			$customAction['systemPrompt']  = $customAction['system_prompt'] ?? null;
			$customAction['includeExtras'] = $customAction['include_extras'] ?? false;
			$ucConf                        = new UseCaseConfiguration($customAction);

			if (!$ucConf->show)
			{
				continue;
			}

			$usable[$key] = ['action' => $customAction, 'config' => $ucConf];
		}

		return $usable;
	}
}