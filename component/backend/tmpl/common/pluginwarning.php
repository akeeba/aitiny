<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var  \Akeeba\Component\AITiny\Administrator\View\Services\HtmlView $this */

$returnUrl = base64_encode('index.php?option=com_aitiny&view=' . $this->getName());

?>

<?php if(!$this->pluginExists): ?>
	<div class="alert alert-danger small">
		<span class="fa fa-exclamation-triangle" aria-hidden="true"></span>
		<?=Text::_('COM_AITINY_COMMON_ERR_NOPLUGINEXISTS'); ?>
	</div>
<?php elseif(!$this->pluginActive): ?>
	<div class="alert alert-danger small">
		<p>
			<span class="fa fa-exclamation-triangle" aria-hidden="true"></span>
			<?=Text::_('COM_AITINY_COMMON_ERR_NOPLUGINACTIVE'); ?>
		</p>
		<a class="btn btn-primary text-light small"
		   href="<?= Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $this->pluginId) ?>">
			<?=Text::_('COM_AITINY_COMMON_ERR_NOPLUGINACTIVE_DOIT'); ?>
		</a>
	</div>
<?php elseif(!$this->pluginLoaded): ?>
	<p class="alert alert-danger small">
		<span class="fa fa-exclamation-triangle" aria-hidden="true"></span>
		<?=Text::_('COM_AITINY_COMMON_ERR_PLUGINNOTLOADED'); ?>
	</p>
<?php endif; ?>
