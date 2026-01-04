<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Plugin\CMSPlugin;

/**
 * Interface to an AJAX handler.
 *
 * @since   1.0.0
 */
interface AjaxHandlerInterface
{
	/**
	 * The public constructor for the AJAX handler.
	 *
	 * @param   CMSApplicationInterface  $app     The Joomla application.
	 * @param   CMSPlugin                $plugin  The plugin instance.
	 *
	 * @since   1.0.0
	 */
	public function __construct(CMSApplicationInterface $app, CMSPlugin $plugin);

	/**
	 * Handles the AJAX request and returns the data to be sent back to the client.
	 *
	 * @return  mixed  An array, object, or scalar to return to the client.
	 * @throws  \RuntimeException  If the handler is unable to handle the request.
	 *
	 * @since   1.0.0
	 */
	public function handle(): mixed;
}