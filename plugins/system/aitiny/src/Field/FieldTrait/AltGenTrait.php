<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field\FieldTrait;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * Alt text generator trait for media input.s
 *
 * Provides functionality to augment the media field's HTML with an AI-generated alt attribute button.
 *
 * @since 1.0.0
 */
trait AltGenTrait
{
	use AccessLevelTrait;

	private static ?Registry $pParams = null;

	/**
	 * Overridden method to augment the media field's HTML with our AI alt attribute generator button.
	 *
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getInput()
	{
		// Get the regular HTML of the media field
		$coreInputHTML = parent::getInput();

		// Create the alt-text generator button
		$btnAltGen    = $this->getAltGenButton();
		$btnImageGen  = $this->getImageGenButton();
		$btnImageEdit = $this->getImageEditButton();

		// If neither $btnAltGen, $btnImageGen, nor $btnImageEdit have a button, use the original field's output.
		if (empty($btnAltGen) && empty($btnImageGen) && empty($btnImageEdit))
		{
			return $coreInputHTML;
		}

		// Wrap the regular HTML of the media field in a DIV and add our special button underneath.
		return <<< HTML
<div class="plg_system_aitiny_mediafield_altgen">
$coreInputHTML$btnAltGen$btnImageGen$btnImageEdit
</div>
HTML;
	}

	/**
	 * Generate the HTML for the AI alt attribute generator button.
	 *
	 * @return  string  The rendered HTML string for the AI alt attribute generator button.
	 * @throws  Exception
	 * @since   2.0.0
	 */
	protected function getAltGenButton()
	{
		// If this feature is not allowed for the current user, don't show the button.
		if (!$this->isAllowedFeature('alt'))
		{
			return '';
		}

		// Construct the alt attribute field name from the attribute (set by the plugin) and the field name.
		$altFieldName = $this->element['altfieldname'] && (string) $this->element['altfieldname']
			? (string) $this->element['altfieldname']
			: '';
		// The name of the field holding the image path
		$imageFieldName = $this->id;
		$editorFields   = (string) $this->element['editorFields'];

		$btnClass = $this->getButtonClass();
		$label    = Text::_('PLG_SYSTEM_AITINY_CONFIG_ALTGEN');

		return <<< HTML

<button type="button" class="aitinybtn-altgen $btnClass"
		data-imagefield="$imageFieldName" 
		data-editorfields="$editorFields"
		data-altfield="$altFieldName">
	<span class="fas fa-fw fa-closed-captioning me-2" aria-hidden="true"></span>
	$label
</button>

HTML;
	}

	/**
	 * Generate the HTML for the AI image generator button.
	 *
	 * @return  string  The rendered HTML string for the AI image generator button.
	 * @throws  Exception
	 * @since   2.0.0
	 */
	protected function getImageGenButton()
	{
		// If this feature is not allowed for the current user, don't show the button.
		if (!$this->isAllowedFeature('image'))
		{
			return '';
		}

		// The name of the field holding the image path
		$imageFieldName = $this->id;
		$editorFields   = (string) $this->element['editorFields'];

		$btnClass = $this->getButtonClass();
		$label    = Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGEGEN');
		$icon     = $this->getPluginParams()->get('image_icon', 'fa-paintbrush');

		return <<< HTML

<button type="button" class="aitinybtn-imagegen $btnClass"
		data-imagefield="$imageFieldName" 
		data-editorfields="$editorFields">
	<span class="fas fa-fw $icon me-2" aria-hidden="true"></span>
	$label
</button>

HTML;
	}

	/**
	 * Generate the HTML for the AI image edit button.
	 *
	 * @return  string  The rendered HTML string for the AI image edit button.
	 * @throws  Exception
	 * @since   2.1.0
	 */
	protected function getImageEditButton()
	{
		// If this feature is not allowed for the current user, don't show the button.
		if (!$this->isAllowedFeature('image') || !$this->isImg2ImgSupported())
		{
			return '';
		}

		// The name of the field holding the image path
		$imageFieldName = $this->id;
		$editorFields   = (string) $this->element['editorFields'];

		$btnClass = $this->getButtonClass();
		$label    = Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGEEDIT');
		$icon     = $this->getPluginParams()->get('image_edit_icon', 'fa-image-portrait');

		return <<< HTML

<button type="button" class="aitinybtn-imageedit $btnClass"
		data-imagefield="$imageFieldName" 
		data-editorfields="$editorFields">
	<span class="fas fa-fw $icon me-2" aria-hidden="true"></span>
	$label
</button>

HTML;
	}

	/**
	 * Checks if the current AI image service supports image-to-image editing.
	 *
	 * @return  bool
	 * @since   2.1.0
	 */
	private function isImg2ImgSupported(): bool
	{
		try
		{
			$pParams             = $this->getPluginParams();
			$serviceName         = $pParams->get('image_service', 'Gemini');
			$imageServiceFactory = new ImageServiceFactory();
			$imageServiceConfig  = AIImageConfig::fromPlugin($pParams);
			$imageService        = $imageServiceFactory->get($serviceName, $imageServiceConfig);

			return $imageService->hasCapability(ImageServiceInterface::CAP_IMG2IMG);
		}
		catch (\Throwable)
		{
			return false;
		}
	}

	/**
	 * Get the CSS class of the AI alt attribute generator button.
	 *
	 * We use a different class in the backend (where we know we have the standard Bootstrap classes available) and the
	 * frontend (where we load our own, custom CSS).
	 *
	 * @return  string
	 * @throws  Exception
	 * @since   1.0.0
	 */
	private function getButtonClass(): string
	{
		$app = Factory::getApplication();

		if ($app->isClient('administrator'))
		{
			return 'btn btn-dark mt-1';
		}

		return 'aitinybtn';
	}

	/**
	 * Determines if the given feature is allowed based on plugin parameters and access level.
	 *
	 * @param   string  $feature  The feature to check for allowance.
	 *
	 * @return  bool True if the feature is allowed, otherwise false.
	 * @since   2.0.0
	 */
	private function isAllowedFeature(string $feature): bool
	{
		$pParams     = $this->getPluginParams();
		$doShow      = $pParams->get($feature . '_show', 1);
		$accessLevel = $pParams->get($feature . '_accesslevel', 6) ?: 6;

		if (!$doShow)
		{
			return false;
		}

		return $this->isAllowedAccessLevel($accessLevel);
	}

	/**
	 * Get the plugin parameters
	 *
	 * @return  Registry|null The plugin parameters
	 * @since   2.0.0
	 */
	private function getPluginParams(): ?Registry
	{
		return self::$pParams ??= Factory::getApplication()->bootPlugin('aitiny', 'system')->getParams();
	}

}