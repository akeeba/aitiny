<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Joomla\CMS\Document\HtmlDocument;

trait WAMDependenciesTrait
{
	/**
	 * Have I already loaded the JavaScript and CSS dependencies?
	 *
	 * @var   true
	 * @since 1.0.0
	 */
	private bool $hasLoadedDependencies = false;

	/**
	 * Load the CSS and JS dependencies.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function loadDependencies(): void
	{
		if ($this->hasLoadedDependencies)
		{
			return;
		}

		$this->hasLoadedDependencies = true;

		/** @var HtmlDocument $document */
		$document    = $this->getApplication()->getDocument();
		$wam         = $document->getWebAssetManager();
		$wamRegistry = $wam->getRegistry();

		if (!$wamRegistry->exists('preset', 'plg_system_aitiny.dependencies'))
		{
			$wamRegistry->addExtensionRegistryFile('plg_system_aitiny');
		}

		$wam->usePreset('plg_system_aitiny.dependencies');
	}
}