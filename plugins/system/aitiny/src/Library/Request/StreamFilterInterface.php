<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Request;

defined('_JEXEC') || die;

/**
 * A filter for the response body which RequestInterface::proxyRequest() relays to the browser.
 *
 * @since  2.2.0
 */
interface StreamFilterInterface
{
	/**
	 * Filters a chunk of the response body.
	 *
	 * @param   string  $chunk  The bytes received from the service.
	 *
	 * @return  string  The bytes to send to the browser now.
	 * @since   2.2.0
	 */
	public function write(string $chunk): string;

	/**
	 * Called once the response has been received in full.
	 *
	 * @return  string  Any remaining bytes to send to the browser.
	 * @since   2.2.0
	 */
	public function finish(): string;
}
