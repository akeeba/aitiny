<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

trait TinyMCETrait
{
	/**
	 * Does the current page have a TinyMCE editor loaded?
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	private function hasTinyMCEEditorOnPage(): bool
	{
		$app      = $this->getApplication();
		$document = $app->getDocument();
		$tinyOpts = $document->getScriptOptions('plg_editor_tinymce');

		return !(empty($tinyOpts) || !is_array($tinyOpts));
	}

	/**
	 * Adds AITiny's toolbar button(s) to a TinyMCE profile's toolbar.
	 *
	 * @param   string|null  $toolbar  The toolbar core built. NULL when the TinyMCE set has no toolbar buttons.
	 * @param   string       $buttons  AITiny's button(s), space-separated.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function addAITinyToToolbar(?string $toolbar, string $buttons): string
	{
		/**
		 * Core sends no toolbar when a set has a menu but no toolbar buttons, and TinyMCE then shows its own default
		 * toolbar. Keep those buttons: this is TinyMCE's default toolbar (`defaultToolbar` in the Silver theme, the same
		 * in TinyMCE 6 and 8) without the buttons of premium plugins Joomla does not ship.
		 */
		if ($toolbar === null || trim($toolbar) === '')
		{
			$toolbar = 'undo redo | styles | bold italic | alignleft aligncenter alignright alignjustify | outdent indent';
		}

		// Core always prepends `jxtdbuttons` to a toolbar it builds, but another extension may have changed it.
		if (!preg_match('/\bjxtdbuttons\b/', $toolbar))
		{
			return $toolbar . ' | ' . $buttons;
		}

		/**
		 * Only after the first `jxtdbuttons`, which is the one core always prepends to the toolbar. The toolbar sets
		 * themselves may contain it too: Joomla 6.2.1's installation SQL (joomla/joomla-cms#48679) copied TinyMCE's
		 * toolbar presets, which list it, and so does any site where an administrator applied a preset. Replacing
		 * every occurrence showed AITiny's button twice.
		 */
		return preg_replace('/\bjxtdbuttons\b/', sprintf('jxtdbuttons | %s | ', $buttons), $toolbar, 1);
	}
}