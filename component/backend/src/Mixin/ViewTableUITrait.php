<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

/**
 * A Joomla MVC View trait to support table columns auto-hiding, and multiple row selection.
 *
 * @since  1.0.0
 */
trait ViewTableUITrait
{
	/**
	 * Load the script which handles table columns auto-hiding.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function tableColumnsAutohide(): void
	{
		try
		{
			$this->getDocument()->getWebAssetManager()->useScript('table.columns');
		}
		catch (\Throwable $e)
		{
			// This might indeed fail on old Joomla! versions.
		}
	}

	/**
	 * Load the script which handles multiple table row selection.
	 *
	 * @param   string|null  $tableSelector  The CSS selector for the HTML table.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function tableColumnsMultiselect(?string $tableSelector = null): void
	{
		try
		{
			$this->getDocument()->getWebAssetManager()->useScript('multiselect');

			if (empty($tableSelector))
			{
				return;
			}

			$this->getDocument()->addScriptOptions('js-multiselect', [
				'formName' => $tableSelector
			]);
		}
		catch (\Throwable $e)
		{
			// This might indeed fail on old Joomla! versions.
		}
	}
}