<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Plugin\PluginHelper;

trait ModalsTrait
{
	/**
	 * Is the HTML for the AI response modal already loaded?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $hasLoadedResponseModal = false;

	/**
	 * Is the HTML for the ALT attribute generator modal already loaded?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private bool $hasLoadedAltGenModal = false;

	/**
	 * Is the HTML for the image generator modal already loaded?
	 *
	 * @var   bool
	 * @since 2.0.0
	 */
	private bool $hasLoadedImageModal = false;

	/**
	 * Inject the HTML for the AI response modal into the Joomla HTML document buffer.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function loadResponseModal(): void
	{
		if ($this->hasLoadedResponseModal)
		{
			return;
		}

		$this->hasLoadedResponseModal = true;

		$this->outputTemplate('modal');
	}

	/**
	 * Inject the HTML for the AI ALT attribute generator modal into the Joomla HTML document buffer.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function loadAltGeneratorModal(): void
	{
		if ($this->hasLoadedAltGenModal)
		{
			return;
		}

		$this->hasLoadedAltGenModal = true;

		$this->outputTemplate('altmodal');
	}

	/**
	 * Inject the HTML for the AI image generator modal into the Joomla HTML document buffer.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	private function loadImageGeneratorModal(): void
	{
		if ($this->hasLoadedImageModal)
		{
			return;
		}

		$this->hasLoadedImageModal = true;

		$this->outputTemplate('imagemodal');
	}

	/**
	 * Inject the output of a plugin template into the Joomla HTML document buffer.
	 *
	 * @param   string  $template  The name of the template.
	 * @param   array   $params    Any variables to make available in the execution context of the template.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function outputTemplate(string $template, array $params = []): void
	{
		/** @var HtmlDocument $document */
		$document = $this->getApplication()->getDocument();
		$path     = PluginHelper::getLayoutPath('system', 'aitiny', $template);

		if (!empty($params))
		{
			extract($params);
		}

		ob_start();

		include $path;

		$extraContent = ob_get_clean();
		$buffer       = $document->getBuffer('component');

		// Echo output when called before the component outputs its content.
		if (empty($buffer))
		{
			echo $extraContent;

			return;
		}

		// Update the document buffer if the component has already output its content.
		$document->setBuffer($buffer . $extraContent, 'component');
	}
}