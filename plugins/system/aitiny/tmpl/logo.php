<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Factory;

var_dump();

$l = Factory::getApplication()->getLanguage();
?>
<div class="d-flex flex-row align-items-start gap-2 border-bottom pb-2 border-2 border-info mb-3">
	<img src="<?= \Joomla\CMS\Uri\Uri::root() ?>media/plg_system_aitiny/icon/logo_rainbow.svg" alt="AITiny"
	     class="img-fluid w-10"
	>
	<div>
		<p class="h3">AITiny</p>
		<p class="mb-0"><?= $l->_('PLG_SYSTEM_AITINY_XML_DESCRIPTION') ?></p>
		<p class="small mb-0 text-muted">
			<?= sprintf(
				$l->_('PLG_SYSTEM_AITINY_CONFIG_FANCYHEADER_COPYRIGHT'),
				gmdate('Y') === '2025' ? '2025' : '2025 - ' . gmdate('Y'),
				'https://www.akeeba.com'
			)
			?>
			<?= sprintf(
				$l->_('PLG_SYSTEM_AITINY_CONFIG_FANCYHEADER_LICENSE'),
				'https://www.akeeba.com/license.html'
			)
			?>
		</p>
	</div>
</div>