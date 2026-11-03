<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Joomla\CMS\Language\Text;

trait LanguageTrait
{
	/**
	 * Have I already loaded the plugin's language files?
	 *
	 * @var   true
	 * @since 1.0.0
	 */
	private bool $hasLoadedLanguage = false;

	/**
	 * Have I already pushed the necessary translation strings to the frontend?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $hasPushedTranslations = false;

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function loadLanguage($extension = '', $basePath = JPATH_ADMINISTRATOR): bool
	{
		// Make sure this only runs **once**.
		if ($this->hasLoadedLanguage)
		{
			return true;
		}

		$this->hasLoadedLanguage = true;

		// Use the parent method to load the language file.
		return parent::loadLanguage($extension, $basePath);
	}

	/**
	 * Pushes specific translation strings to the JavaScript environment.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function pushTranslations(): void
	{
		if ($this->hasPushedTranslations)
		{
			return;
		}

		$this->hasPushedTranslations = true;

		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_GENERATE');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_PROOFREAD');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_FRIENDLY');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_PROFESSIONAL');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_CONCISE');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_CUSTOM');
		Text::script('PLG_SYSTEM_AITINY_FE_BTN_AI_IMAGE');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_UNKNOWN_SERVICE');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_NO_CONTENT');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_HTTP');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_NO_IMAGE_SELECTED');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_FAILURE');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_RESPONSE_EMPTY');
		Text::script('PLG_SYSTEM_AITINY_FE_ERR_ERROR_HEADER');
		Text::script('PLG_SYSTEM_AITINY_CONFIG_ALTGEN');
		Text::script('PLG_SYSTEM_AITINY_CONFIG_METAGEN');
		Text::script('PLG_SYSTEM_AITINY_CONFIG_EDIT_PLUGIN');
		Text::script('PLG_SYSTEM_AITINY_CONFIG_IMAGEEDIT');
		Text::script('PLG_SYSTEM_AITINY_IMAGEMODAL_TITLE');
		Text::script('PLG_SYSTEM_AITINY_IMAGEEDITMODAL_TITLE');
		Text::script('PLG_SYSTEM_AITINY_FE_METAGEN_LOADING');
		Text::script('PLG_SYSTEM_AITINY_FE_METAGEN_CONFIRM_OVERWRITE');
		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_LOADING');
		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_NO_RESPONSE');
		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_CANNOT_LOAD');
		Text::script('PLG_SYSTEM_AITINY_MODAL_ATTACHMENT');
		Text::script('PLG_SYSTEM_AITINY_MODAL_REMOVE_ATTACHMENT');
		Text::script('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_COUNT');
		Text::script('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_SIZE');
		Text::script('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_TOTAL_SIZE');
		Text::script('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_MIME');
	}
}