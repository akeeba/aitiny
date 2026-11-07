<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * The Reset button of the memory file editor in the user's own profile.
 *
 * memory_profile.js wires it: it fetches a fresh seed (`sidecarMemory`, op `seed`) and puts it in the editor named by
 * the `editorfield` attribute (same group). Nothing is saved until the profile is saved.
 *
 * @since 3.0.0
 */
class AIMemoryResetField extends FormField
{
	/**
	 * The form field type.
	 *
	 * @var   string
	 * @since 3.0.0
	 */
	protected $type = 'AIMemoryReset';

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function getInput()
	{
		$editorName = (string) ($this->element['editorfield'] ?? 'content');
		$editor     = $this->form ? $this->form->getField($editorName, $this->group) : false;
		$editorId   = $editor ? (string) $editor->id : '';
		$endpoint   = Uri::base() . 'index.php?option=com_ajax&plugin=aitiny&group=system&format=json&aktask=sidecarMemory';
		$id         = htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8');
		$label      = htmlspecialchars(Text::_('PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_RESET_BUTTON'), ENT_QUOTES, 'UTF-8');
		$editorId   = htmlspecialchars($editorId, ENT_QUOTES, 'UTF-8');
		$endpoint   = htmlspecialchars($endpoint, ENT_QUOTES, 'UTF-8');

		return <<< HTML
<div class="aitiny-memory-reset">
	<button type="button" id="$id" class="btn btn-secondary aitiny-memory-reset-button"
			data-editor="$editorId" data-endpoint="$endpoint" aria-describedby="{$id}-status">
		<span class="icon-refresh" aria-hidden="true"></span>
		$label
	</button>
	<span id="{$id}-status" class="aitiny-memory-reset-status ms-2" role="status" aria-live="polite"></span>
</div>
HTML;
	}
}
