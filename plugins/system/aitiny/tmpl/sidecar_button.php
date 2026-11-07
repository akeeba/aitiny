<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Uri\Uri;

/**
 * The AI overlay's button in the `status` module position (Atum's header).
 *
 * No id: Atum repeats status modules in its "more" dropdown on narrow screens. The overlay's JavaScript finds every
 * copy by `data-aitiny-sidecar-toggle`, keeps their `aria-expanded` current, and adds the shortcut to the title.
 */

$l = $this->getApplication()->getLanguage();
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>
<button type="button" class="header-item-content aitiny-sidecar-button"
		data-aitiny-sidecar-toggle
		aria-controls="aitiny-sidecar" aria-expanded="false"
		title="<?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_BUTTON_TITLE')) ?>">
	<span class="header-item-icon">
		<span class="aitiny-sidecar-button-logo">
			<img src="<?= $e(Uri::root(true)) ?>/media/plg_system_aitiny/icon/logo_rainbow.svg" alt="" width="18"
				 height="18">
		</span>
	</span>
	<span class="header-item-text"><?= $e($l->_('PLG_SYSTEM_AITINY_SIDECAR_BUTTON')) ?></span>
</button>
