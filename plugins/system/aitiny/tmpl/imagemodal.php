<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\ImageStyle;
use Joomla\CMS\HTML\Helpers\Select;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

$l       = $this->getApplication()->getLanguage();
$pParams = new Registry(PluginHelper::getPlugin('system', 'aitiny')?->params ?: '{}');

$imageModel      = $pParams->get('image_model') ?: match ($pParams->get('image_service', 'Imagen'))
{
	default => 'default',
	'Gemini' => 'gemini-3-pro-image-preview',
	'Imagen' => 'imagen-4.0-generate-001',
	'Flux' => 'flux-kontext-pro',
	'Minimax' => 'image-01',
	'OpenAI' => 'gpt-image-1.5',
};
$showAspectRatio = !in_array($imageModel, ['dall-e-2']);
$showSize        = !in_array(
		$imageModel,
		[
				'gemini-3-pro-image-preview', 'gemini-2.5-flash-image', 'image-01', 'flux-kontext-pro',
				'flux-kontext-max', 'flux-pro-1.1-ultra', 'gpt-image-1-mini', 'gpt-image-1', 'gpt-image-1.5', 'gpt-image-1-5',
				'dall-e-3',
		]
);

?>
<div id="plg_system_aitiny_imagemodal" class="plg_system_aitiny_modal" style="display:none">
	<div id="plg_system_aitiny_imagemodal_dialog">
		<h4>
			<span id="plg_system_aitiny_imagemodal_title"><?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_TITLE') ?></span>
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

				<div class="plg_system_aitiny_form_row">
					<textarea class="plg_system_aitiny_prompt"
							  id="plg_system_aitiny_imagemodal_prompt"
							  cols="30" rows="10"></textarea>
				</div>

				<?php if ($showAspectRatio): ?>
				<div class="plg_system_aitiny_form_row">
					<label for="plg_system_aitiny_imagemodal_aspectratio" class="plg_system_aitiny_form_label">
						<?= Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT') ?>
					</label>
					<select name="plg_system_aitiny_imagemodal_aspectratio" id="plg_system_aitiny_imagemodal_aspectratio" class="plg_system_aitiny_form_input">
						<option value=""><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_INHERIT') ?></option>
						<option value="1:1"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_1_1') ?></option>
						<option value="3:4"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_3_4') ?></option>
						<option value="4:3"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_4_3') ?></option>
						<?php if (!in_array($imageModel, ['imagen-4.0-generate-001', 'imagen-4.0-ultra-generate-001', 'imagen-4.0-fast-generate-001', 'imagen-3.0-generate-002'])): ?>
						<option value="2:3"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_2_3') ?></option>
						<option value="3:2"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_3_2') ?></option>
						<?php endif; ?>
						<option value="9:16"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_9_16') ?></option>
						<option value="16:9"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_16_9') ?></option>
						<?php if (!in_array($imageModel, ['imagen-4.0-generate-001', 'imagen-4.0-ultra-generate-001', 'imagen-4.0-fast-generate-001', 'imagen-3.0-generate-002'])): ?>
						<option value="21:9"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_21_9') ?></option>
						<?php endif; ?>
					</select>
				</div>
				<?php endif; ?>

				<?php if ($showSize): ?>
				<div class="plg_system_aitiny_form_row">
					<label for="plg_system_aitiny_imagemodal_size" class="plg_system_aitiny_form_label">
						<?= Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE') ?>
					</label>
					<select name="plg_system_aitiny_imagemodal_size" id="plg_system_aitiny_imagemodal_size" class="plg_system_aitiny_form_input">
						<?php if (!in_array($imageModel, ['imagen-4.0-generate-001', 'imagen-4.0-ultra-generate-001', 'imagen-4.0-fast-generate-001', 'imagen-3.0-generate-002'])): ?>
							<option value=""><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_INHERIT') ?></option>
							<option value="small"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_SMALL') ?></option>
						<?php endif ?>
						<option value="medium"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_MEDIUM') ?></option>
						<option value="large"><?= $l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE_OPT_LARGE') ?></option>
					</select>
				</div>
				<?php endif; ?>

				<div class="plg_system_aitiny_form_row">
					<label for="plg_system_aitiny_imagemodal_style" class="plg_system_aitiny_form_label">
						<?= Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE') ?>
					</label>
					<?php // Not HTMLHelper::_(), which raises deprecation notices on Joomla 6.2 (see tmpl/modal.php) ?>
					<?= Select::genericlist(
							array_merge(
									['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE_OPT_INHERIT')],
									ImageStyle::getStyleLabels()
							),
							'plg_system_aitiny_imagemodal_style',
							[
									'class' => 'plg_system_aitiny_form_input',
							],
							'value',
							'text',
							'',
							'plg_system_aitiny_imagemodal_style',
							false

					) ?>
				</div>

				<div class="plg_system_aitiny_imagemodal_buttons mt-2">
					<button type="button" id="plg_system_aitiny_imagemodal_makeprompt">
						<span class="fa fa-fw fa-feather" aria-hidden="true"></span>
						<?= $l->_('PLG_SYSTEM_AITINY_MODAL_MAKEPROMPT') ?>
					</button>
					<button type="button" id="plg_system_aitiny_imagemodal_send">
						<span class="fa fa-fw fa-paper-plane" aria-hidden="true"></span>
						<?= $l->_('PLG_SYSTEM_AITINY_MODAL_SEND') ?>
					</button>
					<button type="button" id="plg_system_aitiny_imagemodal_retry">
						<span class="fa fa-fw fa-rotate" aria-hidden="true"></span>
						<?= $l->_('PLG_SYSTEM_AITINY_MODAL_RETRY') ?>
					</button>
					<button type="button" id="plg_system_aitiny_imagemodal_accept">
						<span class="fa fa-fw fa-check" aria-hidden="true"></span>
						<?= $l->_('PLG_SYSTEM_AITINY_MODAL_ACCEPT') ?>
					</button>
				</div>
			</div>

			<div class="plg_system_aitiny_imagemodal_image_container plg_system_aitiny_card"
				 id="plg_system_aitiny_imagemodal_image_container"
			>
				<label class="h5" for="plg_system_aitiny_imagemodal_image">
					<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_IMAGE') ?>
				</label>
				<p>
					<a target="_blank" href="#" id="plg_system_aitiny_altmodal_opentab"
					   title="<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_OPEN_NEW_TAB') ?>"
					>
						<img
								id="plg_system_aitiny_imagemodal_image"
								src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA1MTIgNTEyIj48IS0tIUZvbnQgQXdlc29tZSBGcmVlIDYuNy4yIGJ5IEBmb250YXdlc29tZSAtIGh0dHBzOi8vZm9udGF3ZXNvbWUuY29tIExpY2Vuc2UgLSBodHRwczovL2ZvbnRhd2Vzb21lLmNvbS9saWNlbnNlL2ZyZWUgQ29weXJpZ2h0IDIwMjUgRm9udGljb25zLCBJbmMuLS0+PHBhdGggZD0iTTMwNCA0OGE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwem0wIDQxNmE0OCA0OCAwIDEgMCAtOTYgMCA0OCA0OCAwIDEgMCA5NiAwek00OCAzMDRhNDggNDggMCAxIDAgMC05NiA0OCA0OCAwIDEgMCAwIDk2em00NjQtNDhhNDggNDggMCAxIDAgLTk2IDAgNDggNDggMCAxIDAgOTYgMHpNMTQyLjkgNDM3QTQ4IDQ4IDAgMSAwIDc1IDM2OS4xIDQ4IDQ4IDAgMSAwIDE0Mi45IDQzN3ptMC0yOTQuMkE0OCA0OCAwIDEgMCA3NSA3NWE0OCA0OCAwIDEgMCA2Ny45IDY3Ljl6TTM2OS4xIDQzN0E0OCA0OCAwIDEgMCA0MzcgMzY5LjEgNDggNDggMCAxIDAgMzY5LjEgNDM3eiIvPjwvc3ZnPg=="
								alt="<?= $l->_('PLG_SYSTEM_AITINY_IMAGEMODAL_LBL_IMAGE') ?>" />
					</a>
				</p>
			</div>

			<div class="plg_system_aitiny_imagemodal_wait" id="plg_system_aitiny_imagemodal_wait">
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
