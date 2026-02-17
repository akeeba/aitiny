<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\API;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AjaxHandler\Generate as GenerateAjaxHandler;
use Joomla\CMS\Document\Document;
use Joomla\Input\Input;

/**
 * Handles text generation API requests.
 *
 * @since  2.0.0
 */
class Generate extends AbstractHandler
{
	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function handle(Input $input, Document $document): void
	{
		parent::handle($input, $document);

		$this->renderItem(
			[
				'message' => (new GenerateAjaxHandler($this->getApplication(), $this->getPlugin()))
					->setCheckToken(false)
					->handle(),
			]
		);
	}
}