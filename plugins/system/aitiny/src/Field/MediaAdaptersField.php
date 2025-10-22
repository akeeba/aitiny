<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;

/**
 * Joomla list field to select a media filesystem adapter.
 *
 * @since  2.0.0
 */
class MediaAdaptersField extends ListField
{
	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	protected function getOptions()
	{
		$options = parent::getOptions();

		$mediaProviderHelper = new MediaProviderHelper();

		$providers = $mediaProviderHelper->getProviders();

		foreach ($providers as $provider)
		{
			$displayName = $provider->getDisplayName();
			$adapters    = $mediaProviderHelper->getAdapters($provider->getID());

			foreach ($adapters as $adapter)
			{
				$options[] = HTMLHelper::_(
					'select.option',  $provider->getID() . '-' . $adapter->getAdapterName(), $displayName . ' – ' . $adapter->getAdapterName()
				);
			}
		}

		return $options;
	}
}