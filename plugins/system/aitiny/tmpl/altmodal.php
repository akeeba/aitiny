<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

$l = $this->getApplication()->getLanguage();

?>
<div id="plg_system_aitiny_altmodal" class="plg_system_aitiny_modal" style="display: none">
	<div id="plg_system_aitiny_altmodal_dialog">
		<h4>
			<span><?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_TITLE') ?></span>
			<button type="button" id="plg_system_aitiny_altmodal_close">
				<span class="fa fa-fw fa-xmark-circle" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $l->_('JCLOSE') ?></span>
			</button>
		</h4>

		<div class="plg_system_aitiny_altmodal_ui_container plg_system_aitiny_card">
			<div class="plg_system_aitiny_altmodal_sourceimage plg_system_aitiny_card">
				<label class="h5" for="plg_system_aitiny_altmodal_sourceimage">
					<?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_LBL_SOURCEIMAGE') ?>
				</label>
				<img
						id="plg_system_aitiny_altmodal_sourceimage"
						src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA1MTIgNTEyIj48IS0tIUZvbnQgQXdlc29tZSBGcmVlIDYuNy4yIGJ5IEBmb250YXdlc29tZSAtIGh0dHBzOi8vZm9udGF3ZXNvbWUuY29tIExpY2Vuc2UgLSBodHRwczovL2ZvbnRhd2Vzb21lLmNvbS9saWNlbnNlL2ZyZWUgQ29weXJpZ2h0IDIwMjUgRm9udGljb25zLCBJbmMuLS0+PHBhdGggZD0iTTMwNCA0OGE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwem0wIDQxNmE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwek00OCAzMDRhNDggNDggMCAxIDAgMC05NiA0OCA0OCAwIDEgMCAwIDk2em00NjQtNDhhNDggNDggMCAxIDAgLTk2IDAgNDggNDggMCAxIDAgOTYgMHpNMTQyLjkgNDM3QTQ4IDQ4IDAgMSAwIDc1IDM2OS4xIDQ4IDQ4IDAgMSAwIDE0Mi45IDQzN3ptMC0yOTQuMkE0OCA0OCAwIDEgMCA3NSA3NWE0OCA0OCAwIDEgMCA2Ny45IDY3Ljl6TTM2OS4xIDQzN0E0OCA0OCAwIDEgMCA0MzcgMzY5LjEgNDggNDggMCAxIDAgMzY5LjEgNDM3eiIvPjwvc3ZnPg=="
						alt="<?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_LBL_SOURCEIMAGE') ?>" />
			</div>

			<div class="plg_system_aitiny_altmodal_wait" id="plg_system_aitiny_altmodal_wait">
				<p>
					<?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_LBL_PLEASE_WAIT') ?>
				</p>
				<button type="button" id="plg_system_aitiny_alt_stop">
					<span class="fa fa-fw fa-xmark" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_STOP') ?>
				</button>
			</div>

			<div class="plg_system_aitiny_altmodal_results plg_system_aitiny_card"
				 id="plg_system_aitiny_altmodal_results"
				 style="display:none;">
				<label id="plg_system_aitiny_altmodal_lbl_alt" class="h5" for="plg_system_aitiny_altmodal_results_alt">
					<?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_LBL_ALT') ?>
				</label>
				<textarea class="plg_system_aitiny_altmodal_results_alt"
						  id="plg_system_aitiny_altmodal_results_alt"></textarea>

				<label class="h5" for="plg_system_aitiny_altmodal_results_reasoning">
					<?= $l->_('PLG_SYSTEM_AITINY_ALTMODAL_LBL_REASONING') ?>
				</label>
				<div class="plg_system_aitiny_altmodal_results_reasoning"
					 id="plg_system_aitiny_altmodal_results_reasoning"
				></div>

				<div class="plg_system_aitiny_altmodal_results_buttons mt-2">
					<div>
						<button type="button" id="plg_system_aitiny_alt_retry">
							<span class="fa fa-fw fa-rotate" aria-hidden="true"></span>
							<?= $l->_('PLG_SYSTEM_AITINY_MODAL_RETRY') ?>
						</button>
					</div>
					<div>
						<button type="button" id="plg_system_aitiny_alt_accept">
							<span class="fa fa-fw fa-check" aria-hidden="true"></span>
							<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ACCEPT') ?>
						</button>
					</div>
				</div>
			</div>
		</div>

	</div>
</div>
