<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\AccessLevelTrait;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Registry\Registry;

/**
 * Abstract implementation of an AJAX handler.
 *
 * @since    1.0.0
 */
abstract class AbstractHandler implements AjaxHandlerInterface
{
	use AccessLevelTrait;

	/**
	 * Use case keys that map to built-in presets. Attachments are suppressed for these.
	 *
	 * @since  2.1.0
	 */
	protected const PRESET_USE_CASES = ['gen', 'proofread', 'friendly', 'professional', 'concise'];

	/**
	 * The public constructor for the AJAX handler.
	 *
	 * @param   CMSApplicationInterface  $app     The Joomla application.
	 * @param   CMSPlugin                $plugin  The plugin instance.
	 *
	 * @since   1.0.0
	 */
	public function __construct(private CMSApplicationInterface $app, private CMSPlugin $plugin)
	{
	}

	/**
	 * Returns the Joomla application instance.
	 *
	 * @return  CMSApplicationInterface|CMSApplication
	 *
	 * @since   1.0.0
	 */
	protected function getApplication(): CMSApplicationInterface
	{
		return $this->app;
	}

	/**
	 * Returns the plugin's configuration parameters.
	 *
	 * @return  Registry|null
	 * @since   1.0.0
	 */
	protected function getPluginParams(): ?Registry
	{
		return $this->plugin->params;
	}
}