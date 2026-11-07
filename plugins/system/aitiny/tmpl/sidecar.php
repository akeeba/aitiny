<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;

/**
 * The AI overlay ("sidecar"). Rendered by SidecarTrait::renderSidecar() only for users who may use it.
 *
 * Each tab's panel content comes from tmpl/sidecar_<tab>.php, included inside the tab's <section> below.
 *
 * @var SidecarAccess $access          The current user's access decisions.
 * @var array         $sidecarOptions  The overlay's script options.
 */

$l = $this->getApplication()->getLanguage();
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

// The tabs, in display order: name => [language key, Font Awesome icon]
$sidecarTabs = array_filter(
	[
		'ask'           => $access->canAsk() ? ['PLG_SYSTEM_AITINY_SIDECAR_TAB_ASK', 'fa-comments'] : null,
		'image'         => $access->canImage() ? ['PLG_SYSTEM_AITINY_SIDECAR_TAB_IMAGE', 'fa-paintbrush'] : null,
		'conversations' => $access->saveConversations()
			? ['PLG_SYSTEM_AITINY_SIDECAR_TAB_CONVERSATIONS', 'fa-clock-rotate-left'] : null,
	]
);

?>
<div id="aitiny-sidecar" class="aitiny-sidecar"
	 role="dialog" aria-modal="false" aria-labelledby="aitiny-sidecar-title" tabindex="-1" hidden>
	<div class="aitiny-sidecar-header">
		<h2 class="aitiny-sidecar-title" id="aitiny-sidecar-title">
			<img src="<?= $e(Uri::root(true)) ?>/media/plg_system_aitiny/icon/logo_rainbow.svg" alt="" width="24" height="24">
			<span><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_TITLE')) ?></span>
		</h2>
		<button type="button" class="btn-close" data-aitiny-sidecar-close
				aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CLOSE')) ?>"
				title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_CLOSE')) ?>"></button>
	</div>

	<div class="aitiny-sidecar-tablist" role="tablist"
		 aria-label="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_TABLIST')) ?>">
		<?php foreach ($sidecarTabs as $tabName => [$tabLabel, $tabIcon]): ?>
			<button type="button" class="aitiny-sidecar-tabbutton" role="tab"
					id="aitiny-sidecar-tab-<?= $tabName ?>"
					data-tab="<?= $tabName ?>"
					aria-controls="aitiny-sidecar-panel-<?= $tabName ?>"
					aria-selected="false" tabindex="-1">
				<span class="fa fa-fw <?= $tabIcon ?>" aria-hidden="true"></span>
				<span><?= $e($l->_($tabLabel)) ?></span>
			</button>
		<?php endforeach; ?>
	</div>

	<div class="aitiny-sidecar-panels">
		<?php foreach (array_keys($sidecarTabs) as $tabName): ?>
			<section class="aitiny-sidecar-tab aitiny-sidecar-tab-<?= $tabName ?>"
					 id="aitiny-sidecar-panel-<?= $tabName ?>"
					 data-tab="<?= $tabName ?>"
					 role="tabpanel" aria-labelledby="aitiny-sidecar-tab-<?= $tabName ?>"
					 tabindex="-1" hidden>
				<?php include PluginHelper::getLayoutPath('system', 'aitiny', 'sidecar_' . $tabName); ?>
			</section>
		<?php endforeach; ?>
	</div>

	<div class="aitiny-sidecar-toasts" role="status" aria-live="polite"></div>
</div>
