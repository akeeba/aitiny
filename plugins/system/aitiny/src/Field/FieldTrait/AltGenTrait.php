<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field\FieldTrait;

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

trait AltGenTrait
{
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

		// Construct the alt attribute field name from the attribute (set by the plugin) and the field name.
		$altFieldName = $this->element['altfieldname'] && (string) $this->element['altfieldname']
			? (string) $this->element['altfieldname']
			: '';

		// The name of the field holding the image path
		$imageFieldName = $this->id;

		$editorFields = (string) $this->element['editorFields'];

		// Wrap the regular HTML of the media field in a DIV and add our special button underneath.
		$btnClass = $this->getButtonClass();
		$label    = Text::_('PLG_SYSTEM_AITINY_CONFIG_ALTGEN');

		return <<< HTML
<div class="plg_system_aitiny_mediafield_altgen">
$coreInputHTML
<button type="button" class="aitinybtn-altgen $btnClass"
		data-imagefield="$imageFieldName" 
		data-editorfields="$editorFields"
		data-altfield="$altFieldName">
	<span class="fas fa-fw fa-eye me-2" aria-hidden="true"></span>
	$label
</button>
</div>
HTML;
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
}