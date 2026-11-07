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
 * The CONTENT of the AI overlay's Conversations tab panel.
 *
 * Included by tmpl/sidecar.php inside `<section class="aitiny-sidecar-tab" data-tab="conversations" role="tabpanel">`,
 * which it must not repeat. The search box carries `data-autofocus`. The behaviour is in
 * media/src/sidecar/conversations.js, which finds its elements by their `data-conv-*` attributes.
 *
 * @var SidecarAccess $access          The current user's access decisions.
 * @var array         $sidecarOptions  The overlay's script options.
 * @var Language      $l               The language object.
 * @var callable      $e               HTML escaper.
 */

// value => language key; the values are parsed by parseOrdering() in media/src/sidecar/text.js.
$convOrderings = [
	'modified:desc' => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_MODIFIED_DESC',
	'modified:asc'  => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_MODIFIED_ASC',
	'created:desc'  => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_CREATED_DESC',
	'created:asc'   => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_CREATED_ASC',
	'title:asc'     => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_TITLE_ASC',
	'title:desc'    => 'PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDER_TITLE_DESC',
];

?>
<div class="aitiny-sidecar-conversations">
	<div class="aitiny-sidecar-conversations-filters">
		<form class="input-group input-group-sm" role="search" data-conv-search-form>
			<label class="visually-hidden" for="aitiny-sidecar-conv-search">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_SEARCH')) ?>
			</label>
			<input type="search" class="form-control" id="aitiny-sidecar-conv-search" maxlength="200"
				   placeholder="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_SEARCH_PLACEHOLDER')) ?>"
				   autocomplete="off" data-conv-search data-autofocus>
			<button type="submit" class="btn btn-primary"
					title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_SEARCH_BUTTON')) ?>">
				<span class="fa fa-fw fa-magnifying-glass" aria-hidden="true"></span>
				<span class="visually-hidden"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_SEARCH_BUTTON')) ?></span>
			</button>
		</form>

		<div class="aitiny-sidecar-conversations-ordering">
			<label class="visually-hidden" for="aitiny-sidecar-conv-ordering">
				<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_ORDERING')) ?>
			</label>
			<select class="form-select form-select-sm" id="aitiny-sidecar-conv-ordering" data-conv-ordering>
				<?php foreach ($convOrderings as $convValue => $convLabel): ?>
					<option value="<?= $e($convValue) ?>"><?= $e($l->_($convLabel)) ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="btn btn-sm btn-outline-danger" data-conv-delete-all disabled>
				<span class="fa fa-fw fa-trash" aria-hidden="true"></span>
				<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_DELETE_ALL')) ?></span>
			</button>
		</div>
	</div>

	<div class="aitiny-sidecar-conversations-notices" data-conv-notices></div>

	<div class="aitiny-sidecar-conversations-status small text-body-secondary" data-conv-status
		 role="status" aria-live="polite"></div>

	<ul class="list-unstyled aitiny-sidecar-conversations-list" data-conv-list
		aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CONV_LIST')) ?>"></ul>

	<nav class="aitiny-sidecar-conversations-pagination" data-conv-pagination hidden
		 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_JS_CONV_PAGINATION')) ?>"></nav>
</div>
