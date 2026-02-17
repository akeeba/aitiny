<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\API;

defined('_JEXEC') || die;

use Joomla\CMS\Document\Document;
use Joomla\Input\Input;

interface APIHandlerInterface
{
	/**
	 * Handles an API request.
	 *
	 * @param   Input     $input     The application input object.
	 * @param   Document  $document  The application document.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function handle(Input $input, Document $document): void;
}