<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

/**
 * The CONTENT of the AI overlay's Image tab panel. The behaviour is in media/src/sidecar/image.js, which also fills in
 * the style, size and aspect ratio lists from the `image` script options.
 *
 * Included by tmpl/sidecar.php inside `<section class="aitiny-sidecar-tab" data-tab="image" role="tabpanel">`, which
 * it must not repeat. Toolbar buttons carry `data-action="new|options"`; the element to focus when the tab activates
 * carries `data-autofocus`. The script finds the other elements by their `data-image-*` attributes.
 *
 * Available: $this (the plugin), $access (SidecarAccess), $sidecarOptions (array), $l (Language), $e (escaper).
 *
 * @var \Joomla\CMS\Language\Language $l
 * @var callable                      $e
 * @var array                         $sidecarOptions
 */

$imgOptions = is_array($sidecarOptions['image'] ?? null) ? $sidecarOptions['image'] : [];
$canEdit    = !empty($imgOptions['img2img']);

?>
<div class="aitiny-sidecar-image" data-image-root>
	<div class="aitiny-sidecar-image-toolbar" role="toolbar"
		 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_TOOLBAR')) ?>">
		<button type="button" class="btn btn-sm btn-outline-secondary" data-action="new"
				title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_NEW_DESC')) ?>">
			<span class="fa fa-fw fa-file-circle-plus" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_NEW')) ?></span>
		</button>
		<button type="button" class="btn btn-sm btn-outline-secondary" data-action="options"
				aria-expanded="false" aria-controls="aitiny-sidecar-image-options">
			<span class="fa fa-fw fa-sliders" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_OPTIONS')) ?></span>
		</button>
	</div>

	<fieldset class="aitiny-sidecar-image-options" id="aitiny-sidecar-image-options" data-image-options hidden>
		<legend class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_OPTIONS')) ?></legend>

		<div class="aitiny-sidecar-image-option">
			<label class="form-label" for="aitiny-sidecar-image-style">
				<?= $e($l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-image-style" data-image-style></select>
		</div>

		<div class="aitiny-sidecar-image-option">
			<label class="form-label" for="aitiny-sidecar-image-aspect">
				<?= $e($l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-image-aspect" data-image-aspect></select>
		</div>

		<div class="aitiny-sidecar-image-option" data-image-size-row hidden>
			<label class="form-label" for="aitiny-sidecar-image-size">
				<?= $e($l->_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_SIZE')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-image-size" data-image-size></select>
		</div>
	</fieldset>

	<?php if ($canEdit): ?>
		<div class="aitiny-sidecar-image-reference" data-image-reference hidden>
			<img src="" alt="" data-image-reference-img>
			<div class="aitiny-sidecar-image-reference-text">
				<strong><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_EDITING')) ?></strong>
				<span class="form-text"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_EDITING_DESC')) ?></span>
			</div>
			<button type="button" class="btn-close" data-image-reference-cancel
					aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_EDITING_CANCEL')) ?>"
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_EDITING_CANCEL')) ?>"></button>
		</div>
	<?php endif; ?>

	<div class="aitiny-sidecar-image-prompt">
		<label class="form-label" for="aitiny-sidecar-image-prompt" data-image-prompt-label>
			<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGETAB_PROMPT')) ?>
		</label>
		<textarea class="form-control" id="aitiny-sidecar-image-prompt" rows="4" data-image-prompt data-autofocus
				  aria-describedby="aitiny-sidecar-image-prompt-hint"></textarea>
		<div class="form-text" id="aitiny-sidecar-image-prompt-hint" data-image-prompt-hint></div>
	</div>

	<div class="aitiny-sidecar-image-buttons">
		<button type="button" class="btn btn-primary" data-image-generate>
			<span class="fa fa-fw fa-wand-magic-sparkles" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_GENERATE')) ?></span>
		</button>
		<button type="button" class="btn btn-danger" data-image-stop hidden>
			<span class="fa fa-fw fa-stop" aria-hidden="true"></span>
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_STOP')) ?></span>
		</button>
	</div>

	<div class="aitiny-sidecar-image-status" role="status" aria-live="polite">
		<span class="spinner-border spinner-border-sm" aria-hidden="true" data-image-spinner hidden></span>
		<span data-image-status></span>
	</div>

	<div class="alert alert-danger aitiny-sidecar-image-error" role="alert" data-image-error hidden></div>

	<div class="aitiny-sidecar-image-result" data-image-result hidden>
		<figure class="aitiny-sidecar-image-preview">
			<img src="" alt="" data-image-preview>
		</figure>

		<div class="aitiny-sidecar-image-save" data-image-save-form>
			<label class="form-label" for="aitiny-sidecar-image-filename">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_FILENAME')) ?>
			</label>
			<div class="input-group input-group-sm">
				<input type="text" class="form-control" id="aitiny-sidecar-image-filename" data-image-filename
					   maxlength="100" autocomplete="off" spellcheck="false"
					   aria-describedby="aitiny-sidecar-image-filename-hint">
				<button type="button" class="btn btn-success" data-image-save>
					<span class="fa fa-fw fa-floppy-disk" aria-hidden="true"></span>
					<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_SAVE')) ?></span>
				</button>
			</div>
			<div class="form-text" id="aitiny-sidecar-image-filename-hint">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_FILENAME_DESC')) ?>
			</div>
		</div>

		<div class="aitiny-sidecar-image-saved" data-image-saved hidden>
			<div class="aitiny-sidecar-image-link">
				<label class="form-label" for="aitiny-sidecar-image-media">
					<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_MEDIA_URI')) ?>
				</label>
				<div class="input-group input-group-sm">
					<input type="text" class="form-control" id="aitiny-sidecar-image-media" data-image-media readonly>
					<button type="button" class="btn btn-outline-secondary" data-image-copy="media"
							aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_COPY_MEDIA')) ?>"
							title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_COPY_MEDIA')) ?>">
						<span class="fa fa-fw fa-copy" aria-hidden="true"></span>
					</button>
				</div>
			</div>
			<div class="aitiny-sidecar-image-link" data-image-url-row>
				<label class="form-label" for="aitiny-sidecar-image-url">
					<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_URL')) ?>
				</label>
				<div class="input-group input-group-sm">
					<input type="text" class="form-control" id="aitiny-sidecar-image-url" data-image-url readonly>
					<button type="button" class="btn btn-outline-secondary" data-image-copy="url"
							aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_COPY_URL')) ?>"
							title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_COPY_URL')) ?>">
						<span class="fa fa-fw fa-copy" aria-hidden="true"></span>
					</button>
				</div>
			</div>
		</div>

		<div class="aitiny-sidecar-image-actions">
			<button type="button" class="btn btn-sm btn-outline-secondary" data-image-discard
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_DISCARD_DESC')) ?>">
				<span class="fa fa-fw fa-trash-can" aria-hidden="true"></span>
				<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_DISCARD')) ?></span>
			</button>
			<button type="button" class="btn btn-sm btn-outline-secondary" data-image-retry
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_RETRY_DESC')) ?>">
				<span class="fa fa-fw fa-rotate" aria-hidden="true"></span>
				<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_IMAGETAB_RETRY')) ?></span>
			</button>
			<?php if ($canEdit): ?>
				<button type="button" class="btn btn-sm btn-outline-secondary" data-image-edit
						title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGEMODAL_EDIT_DESC')) ?>">
					<span class="fa fa-fw fa-pen-to-square" aria-hidden="true"></span>
					<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_IMAGEMODAL_EDIT')) ?></span>
				</button>
			<?php endif; ?>
		</div>
	</div>
</div>
