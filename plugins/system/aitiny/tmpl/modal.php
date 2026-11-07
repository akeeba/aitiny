<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\HTML\Helpers\Bootstrap;
use Joomla\CMS\HTML\Helpers\Select;

$l = $this->getApplication()->getLanguage();

/**
 * Joomla's helper classes are called directly, not through HTMLHelper::_(): on the first call of a key in a
 * request, HTMLHelper::_() calls its own deprecated register(), raising two deprecation notices (Joomla 6.2).
 */
Bootstrap::toast('.toast');

?>
<div id="plg_system_aitiny_modal" class="plg_system_aitiny_modal" style="display: none">
	<div id="plg_system_aitiny_modal_dialog">

		<div class="toast position-absolute align-items-center text-white bg-success border-0"
			 id="plg_system_aitiny_toast_copied"
			 role="alert" aria-live="assertive" aria-atomic="true">
			<div class="d-flex">
				<div class="toast-body">
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_COPIED') ?>
				</div>
				<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
			</div>
		</div>

		<div class="toast position-absolute align-items-center text-white bg-danger border-0"
			 id="plg_system_aitiny_toast_not_copied"
			 role="alert" aria-live="assertive" aria-atomic="true">
			<div class="d-flex">
				<div class="toast-body">
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_NOT_COPIED') ?>
				</div>
				<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
			</div>
		</div>

		<h4>
			<span><?= $l->_('PLG_SYSTEM_AITINY_MODAL_TITLE') ?></span>
			<button type="button" id="plg_system_aitiny_close">
				<span class="fa fa-fw fa-xmark-circle" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $l->_('JCLOSE') ?></span>
			</button>
		</h4>

		<details id="plg_system_aitiny_card_conversation" class="plg_system_aitiny_card" open>
			<summary><?= $l->_('PLG_SYSTEM_AITINY_MODAL_CONVERSATION') ?></summary>
			<div id="plg_system_aitiny_conversation"></div>
		</details>

		<div id="plg_system_aitiny_card_prompt" class="plg_system_aitiny_card">
			<label for="plg_system_aitiny_prompt"><?= $l->_('PLG_SYSTEM_AITINY_MODAL_PROMPT') ?></label>
			<textarea id="plg_system_aitiny_prompt" cols="30" rows="10"></textarea>
			<div>
				<button type="button" id="plg_system_aitiny_send">
					<span class="fa fa-fw fa-paper-plane" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_SEND') ?>
				</button>
			</div>
		</div>

		<div id="plg_system_aitiny_card_attachments" class="plg_system_aitiny_card" style="display: none">
			<label id="plg_system_aitiny_attachments_label">
				<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ATTACHMENTS') ?>
			</label>
			<div id="plg_system_aitiny_attachment_rows" aria-labelledby="plg_system_aitiny_attachments_label"></div>
			<div>
				<button type="button" id="plg_system_aitiny_add_attachment">
					<span class="fa fa-fw fa-paperclip" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ADD_ATTACHMENT') ?>
				</button>
			</div>
			<div id="plg_system_aitiny_attachment_validation" class="text-danger" aria-live="polite"></div>
		</div>

		<div id="plg_system_aitiny_card_extras" class="plg_system_aitiny_card" style="display: none">
			<div class="form-check">
				<input type="checkbox" class="form-check-input" id="plg_system_aitiny_include_extras" value="1">
				<label class="form-check-label" for="plg_system_aitiny_include_extras">
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_INCLUDE_EXTRAS') ?>
				</label>
			</div>
		</div>

		<div id="plg_system_aitiny_card_tone" class="plg_system_aitiny_card" style="display: none">
			<label for="plg_system_aitiny_tone"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_TONE') ?></label>
			<?= Select::genericlist(
				array_merge(
						['' => \Joomla\CMS\Language\Text::_('PLG_SYSTEM_AITINY_CONFIG_TONE_OPT_INHERIT')],
					\Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice::getVoicesOptions()
				),
				'plg_system_aitiny_tone',
				[
						'class' => 'form-select',
				],
				'value',
				'text',
				'',
				'plg_system_aitiny_tone',
				false
			) ?>
		</div>

		<details id="plg_system_aitiny_card_content" class="plg_system_aitiny_card">
			<summary><?= $l->_('PLG_SYSTEM_AITINY_MODAL_CONTENT') ?></summary>
			<div id="plg_system_aitiny_content"></div>
		</details>

		<div id="plg_system_aitiny_response_card" class="plg_system_aitiny_card">
			<label for="plg_system_aitiny_response"><?= $l->_('PLG_SYSTEM_AITINY_MODAL_RESPONSE') ?></label>
			<div>
				<button type="button" id="plg_system_aitiny_stop">
					<span class="fa fa-fw fa-xmark" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_STOP') ?>
				</button>
				<button type="button" id="plg_system_aitiny_accept">
					<span class="fa fa-fw fa-check" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ACCEPT') ?>
				</button>
				<button type="button" id="plg_system_aitiny_copy">
					<span class="fa fa-fw fa-clipboard" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_COPY') ?>
				</button>
				<button type="button" id="plg_system_aitiny_retry" style="display: none">
					<span class="fa fa-fw fa-rotate" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_RETRY') ?>
				</button>
				<button type="button" id="plg_system_aitiny_converse" style="display: none">
					<span class="fa fa-fw fa-comments" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_CONVERSE') ?>
				</button>
			</div>
			<div id="plg_system_aitiny_notices" class="alert alert-warning" role="status" style="display: none">
				<p class="mb-1"><?= $l->_('PLG_SYSTEM_AITINY_MODAL_EXTRAS_NOTICES') ?></p>
				<ul id="plg_system_aitiny_notices_list" class="mb-0"></ul>
			</div>
			<iframe id="plg_system_aitiny_response" class="w-100"
					frameborder="2" allowtransparency="true" title="AI Response Preview"
					srcdoc="<!DOCTYPE html><html><head></head><body></body></html>"></iframe>
		</div>
	</div>
</div>
