<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\Helpers\Select;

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
				// Not HTMLHelper::_(), which raises deprecation notices on Joomla 6.2 (see tmpl/modal.php)
				$options[] = Select::option(
					$provider->getID() . '-' . $adapter->getAdapterName(), $displayName . ' – ' . $adapter->getAdapterName()
				);
			}
		}

		return $options;
	}
}