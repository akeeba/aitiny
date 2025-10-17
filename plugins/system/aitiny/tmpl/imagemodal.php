<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

$l = $this->getApplication()->getLanguage();

?>
<div id="plg_system_aitiny_imagemodal" class="plg_system_aitiny_modal" style="display:none">
	<div id="plg_system_aitiny_imagemodal_dialog">
		<h4>
			<span><?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_TITLE') ?></span>
			<button type="button" id="plg_system_aitiny_imagemodal_close">
				<span class="fa fa-fw fa-xmark-circle" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $l->_('JCLOSE') ?></span>
			</button>
		</h4>

		<div class="plg_system_aitiny_imagemodal_ui_container plg_system_aitiny_card">
			<div class="plg_system_aitiny_imagemodal_prompt plg_system_aitiny_card"
				 id="plg_system_aitiny_imagemodal_prompt_container">
				<label id="plg_system_aitiny_imagemodal_prompt_label" class="h5"
					   for="plg_system_aitiny_imagemodal_prompt">
					<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_PROMPT') ?>
				</label>
				<textarea class="plg_system_aitiny_prompt"
						  id="plg_system_aitiny_imagemodal_prompt"
						  cols="30" rows="10"></textarea>

				<div class="plg_system_aitiny_imagemodal_buttons mt-2">
					<div>
						<button type="button" id="plg_system_aitiny_imagemodal_send">
							<span class="fa fa-fw fa-paper-plane" aria-hidden="true"></span>
							<?= $l->_('PLG_SYSTEM_AITINY_MODAL_SEND') ?>
						</button>
					</div>
					<div>
						<button type="button" id="plg_system_aitiny_imagemodal_retry">
							<span class="fa fa-fw fa-rotate" aria-hidden="true"></span>
							<?= $l->_('PLG_SYSTEM_AITINY_MODAL_RETRY') ?>
						</button>
					</div>
					<div>
						<button type="button" id="plg_system_aitiny_imagemodal_accept">
							<span class="fa fa-fw fa-check" aria-hidden="true"></span>
							<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ACCEPT') ?>
						</button>
					</div>
				</div>
			</div>

			<div class="plg_system_aitiny_imagemodal_image_container plg_system_aitiny_card"
				 id="plg_system_aitiny_imagemodal_image_container"
				 style="display: none;"
			>
				<label class="h5" for="plg_system_aitiny_imagemodal_image">
					<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_IMAGE') ?>
				</label>
				<p>
					<img
							id="plg_system_aitiny_imagemodal_image"
							src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA1MTIgNTEyIj48IS0tIUZvbnQgQXdlc29tZSBGcmVlIDYuNy4yIGJ5IEBmb250YXdlc29tZSAtIGh0dHBzOi8vZm9udGF3ZXNvbWUuY29tIExpY2Vuc2UgLSBodHRwczovL2ZvbnRhd2Vzb21lLmNvbS9saWNlbnNlL2ZyZWUgQ29weXJpZ2h0IDIwMjUgRm9udGljb25zLCBJbmMuLS0+PHBhdGggZD0iTTMwNCA0OGE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwem0wIDQxNmE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwek00OCAzMDRhNDggNDggMCAxIDAgMC05NiA0OCA0OCAwIDEgMCAwIDk2em00NjQtNDhhNDggNDggMCAxIDAgLTk2IDAgNDggNDggMCAxIDAgOTYgMHpNMTQyLjkgNDM3QTQ4IDQ4IDAgMSAwIDc1IDM2OS4xIDQ4IDQ4IDAgMSAwIDE0Mi45IDQzN3ptMC0yOTQuMkE0OCA0OCAwIDEgMCA3NSA3NWE0OCA0OCAwIDEgMCA2Ny45IDY3Ljl6TTM2OS4xIDQzN0E0OCA0OCAwIDEgMCA0MzcgMzY5LjEgNDggNDggMCAxIDAgMzY5LjEgNDM3eiIvPjwvc3ZnPg=="
							alt="<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_IMAGE') ?>" />
				</p>
				<p>
					<a target="_blank" href="#" id="plg_system_aitiny_altmodal_opentab">
						<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_OPEN_NEW_TAB') ?>
					</a>
				</p>
			</div>

			<div class="plg_system_aitiny_imagemodal_wait" id="plg_system_aitiny_imagemodal_wait"
				 style="display: none;"
			>
				<p>
					<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_PLEASE_WAIT') ?>
				</p>
				<button type="button" id="plg_system_aitiny_imagemodal_stop">
					<span class="fa fa-fw fa-xmark" aria-hidden="true"></span>
					<?= $l->_('PLG_SYSTEM_AITINY_MODAL_STOP') ?>
				</button>
			</div>
		</div>
	</div>
</div>
