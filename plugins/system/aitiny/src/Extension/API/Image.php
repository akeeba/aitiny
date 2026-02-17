<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\API;

use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\Image as ImageAjaxHandler;
use Joomla\CMS\Document\Document;
use Joomla\Input\Input;

defined('_JEXEC') || die;

/**
 * Handles image generation API requests.
 *
 * @since  2.0.0
 */
class Image extends AbstractHandler
{
	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function handle(Input $input, Document $document): void
	{
		parent::handle($input, $document);

		$this->renderItem(
			(new ImageAjaxHandler($this->getApplication(), $this->getPlugin()))
				->setCheckToken(false)
				->handle()
		);
	}
}