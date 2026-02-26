<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * A custom form field that renders the "Auto-fill Meta" button.
 *
 * This field does not produce an input element; it only renders a button. As a result,
 * it does not participate in form submission or validation.
 *
 * @since  2.1.0
 */
class AITinyMetagenField extends FormField
{
	use AccessLevelTrait;

	/**
	 * The form field type.
	 *
	 * @var    string
	 * @since  2.1.0
	 */
	protected $type = 'AITinyMetagen';

	private static ?Registry $pParams = null;

	/**
	 * @inheritDoc
	 * @since 2.1.0
	 */
	protected function getInput()
	{
		$pParams     = $this->getPluginParams();
		$doShow      = $pParams->get('metagen_show', 1);
		$accessLevel = $pParams->get('metagen_accesslevel', 6) ?: 6;

		if (!$doShow || !$this->isAllowedAccessLevel($accessLevel))
		{
			return '';
		}

		$editorFields   = (string) $this->element['editorFields'];
		$metadescField  = (string) $this->element['metadescField'];
		$metakeyField   = (string) $this->element['metakeyField'];
		$titleField     = (string) $this->element['titleField'];

		$app      = Factory::getApplication();
		$btnClass = $app->isClient('administrator') ? 'btn btn-dark btn-sm mt-1' : 'aitinybtn';
		$label    = Text::_('PLG_SYSTEM_AITINY_CONFIG_METAGEN');

		return <<< HTML

<button type="button" class="aitinybtn-metagen $btnClass"
		data-editorfields="$editorFields"
		data-metadesc-field="$metadescField"
		data-metakey-field="$metakeyField"
		data-title-field="$titleField">
	<span class="fas fa-fw fa-tags me-2" aria-hidden="true"></span>
	$label
</button>

HTML;
	}

	/**
	 * @inheritDoc
	 * @since 2.1.0
	 */
	protected function getLabel()
	{
		return '';
	}

	/**
	 * Get the plugin parameters
	 *
	 * @return  Registry|null
	 * @since   2.1.0
	 */
	private function getPluginParams(): ?Registry
	{
		return self::$pParams ??= Factory::getApplication()->bootPlugin('aitiny', 'system')->getParams();
	}
}
