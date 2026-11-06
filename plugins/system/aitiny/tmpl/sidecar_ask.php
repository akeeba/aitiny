<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Joomla\CMS\Language\Language;

/**
 * The CONTENT of the AI overlay's Ask tab panel.
 *
 * Included by tmpl/sidecar.php inside `<section class="aitiny-sidecar-tab" data-tab="ask" role="tabpanel">`, which it
 * must not repeat. Toolbar buttons carry `data-action="new|export|delete|options"`; the message input carries
 * `data-autofocus`. The behaviour is in media/src/sidecar/ask.js, which finds its elements by their `data-ask-*`
 * attributes.
 *
 * @var SidecarAccess $access          The current user's access decisions.
 * @var array         $sidecarOptions  The overlay's script options.
 * @var Language      $l               The language object.
 * @var callable      $e               HTML escaper.
 */

$askSaved = $access->saveConversations();

?>
<div class="aitiny-sidecar-ask">
	<div class="aitiny-sidecar-toolbar" role="toolbar"
		 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_TOOLBAR')) ?>">
		<button type="button" class="btn btn-sm btn-outline-secondary" data-action="new"
				title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_NEW_DESC')) ?>">
			<span class="fa fa-fw fa-plus" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_NEW')) ?></span>
		</button>
		<button type="button" class="btn btn-sm btn-outline-secondary" data-action="export" disabled
				title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_EXPORT_DESC')) ?>">
			<span class="fa fa-fw fa-file-export" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_EXPORT')) ?></span>
		</button>
		<button type="button" class="btn btn-sm btn-outline-danger" data-action="delete" disabled
				title="<?= $e($l->_($askSaved ? 'PLG_SYSTEM_AITINY_SIDECAR_ASK_DELETE_DESC' : 'PLG_SYSTEM_AITINY_SIDECAR_ASK_DELETE_DESC_UNSAVED')) ?>">
			<span class="fa fa-fw fa-trash" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_DELETE')) ?></span>
		</button>
		<button type="button" class="btn btn-sm btn-outline-secondary" data-action="options"
				aria-expanded="false" aria-controls="aitiny-sidecar-ask-options"
				title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_OPTIONS_DESC')) ?>">
			<span class="fa fa-fw fa-sliders" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_OPTIONS')) ?></span>
		</button>
	</div>

	<div class="aitiny-sidecar-ask-options card card-body" id="aitiny-sidecar-ask-options" data-ask-options hidden>
		<div class="mb-2">
			<label class="form-label" for="aitiny-sidecar-ask-model">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_MODEL')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-ask-model" data-ask-model>
				<option value=""><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_DEFAULT')) ?></option>
			</select>
		</div>
		<div class="mb-2" data-ask-model-custom-wrapper hidden>
			<label class="form-label" for="aitiny-sidecar-ask-model-custom">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_MODEL_CUSTOM')) ?>
			</label>
			<input type="text" class="form-control form-control-sm" id="aitiny-sidecar-ask-model-custom"
				   maxlength="200" autocomplete="off" spellcheck="false" data-ask-model-custom>
		</div>
		<div>
			<label class="form-label" for="aitiny-sidecar-ask-tone">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_TONE')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-ask-tone" data-ask-tone>
				<option value=""><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_DEFAULT')) ?></option>
			</select>
		</div>
		<div class="small text-danger mt-2" data-ask-options-status aria-live="polite"></div>
	</div>

	<div class="aitiny-sidecar-ask-titlebar">
		<div class="aitiny-sidecar-ask-titleview" data-ask-title-view>
			<h3 class="aitiny-sidecar-ask-title" id="aitiny-sidecar-ask-title" data-ask-title><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_NEW_CONVERSATION')) ?></h3>
			<button type="button" class="btn btn-sm btn-link aitiny-sidecar-ask-rename" data-ask-rename
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME')) ?>">
				<span class="fa fa-fw fa-pencil" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME')) ?></span>
			</button>
		</div>
		<form class="aitiny-sidecar-ask-titleform" data-ask-title-form hidden>
			<label class="visually-hidden" for="aitiny-sidecar-ask-title-input">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_TITLE_LABEL')) ?>
			</label>
			<input type="text" class="form-control form-control-sm" id="aitiny-sidecar-ask-title-input"
				   maxlength="255" autocomplete="off" data-ask-title-input>
			<button type="submit" class="btn btn-sm btn-success"
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME_SAVE')) ?>">
				<span class="fa fa-fw fa-check" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME_SAVE')) ?></span>
			</button>
			<button type="button" class="btn btn-sm btn-outline-secondary" data-ask-title-cancel
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME_CANCEL')) ?>">
				<span class="fa fa-fw fa-xmark" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_RENAME_CANCEL')) ?></span>
			</button>
		</form>
	</div>

	<div class="aitiny-sidecar-ask-conversation" data-ask-scroll tabindex="0"
		 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_CONVERSATION')) ?>">
		<div class="alert alert-warning aitiny-sidecar-ask-warning" data-ask-warning>
			<span class="fa fa-fw fa-triangle-exclamation" aria-hidden="true"></span>
			<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_WARNING')) ?>
			<?php if ($askSaved): ?>
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_WARNING_SAVED')) ?>
			<?php endif ?>
		</div>
		<div class="aitiny-sidecar-ask-notices" data-ask-notices></div>
		<div class="aitiny-sidecar-ask-messages" role="log" aria-live="polite" aria-relevant="additions"
			 aria-labelledby="aitiny-sidecar-ask-title" data-ask-messages></div>
		<div class="aitiny-sidecar-ask-errors" data-ask-errors></div>
	</div>

	<form class="aitiny-sidecar-ask-composer" data-ask-form>
		<ul class="aitiny-sidecar-ask-images list-unstyled" data-ask-images hidden
			aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_IMAGES')) ?>"></ul>

		<div class="aitiny-sidecar-ask-attachments" id="aitiny-sidecar-ask-attachments" style="display: none">
			<div id="aitiny-sidecar-ask-attachment-rows"
				 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_ATTACHMENTS')) ?>"></div>
			<div id="aitiny-sidecar-ask-attachment-validation" class="text-danger small" aria-live="polite"></div>
		</div>

		<label class="visually-hidden" for="aitiny-sidecar-ask-input">
			<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_INPUT')) ?>
		</label>
		<textarea class="form-control aitiny-sidecar-ask-input" id="aitiny-sidecar-ask-input" rows="3"
				  placeholder="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_INPUT_PLACEHOLDER')) ?>"
				  aria-describedby="aitiny-sidecar-ask-shortwarning"
				  data-ask-input data-autofocus></textarea>

		<div class="aitiny-sidecar-ask-actions">
			<button type="button" class="btn btn-sm btn-outline-secondary" id="aitiny-sidecar-ask-add-attachment"
					data-ask-attach title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_ATTACH')) ?>">
				<span class="fa fa-fw fa-paperclip" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_ATTACH')) ?></span>
			</button>
			<small class="text-body-secondary aitiny-sidecar-ask-shortwarning" id="aitiny-sidecar-ask-shortwarning">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_ASK_WARNING_SHORT')) ?>
			</small>
			<button type="submit" class="btn btn-sm btn-primary aitiny-sidecar-ask-send" data-ask-send>
				<span class="fa fa-fw fa-paper-plane" aria-hidden="true" data-ask-send-icon></span>
				<span data-ask-send-label><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_SEND')) ?></span>
			</button>
		</div>
	</form>
</div>
