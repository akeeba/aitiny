<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Request;

defined('_JEXEC') || die;

use Exception;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Interface for a request processor.
 *
 * @since  2.0.0
 */
interface RequestInterface
{
	/**
	 * Make an HTTP request to the service and return the parsed JSON response.
	 *
	 * @param   string             $path      The relative path to the endpoint URL.
	 * @param   string             $method    The HTTP method (default: POST).
	 * @param   string|array|null  $postData  POST data to send.
	 * @param   int                $timeout   Timeout in seconds (default: 600).
	 *
	 * @return  array
	 * @throws ClientExceptionInterface
	 * @throws RedirectionExceptionInterface
	 * @throws ServerExceptionInterface
	 * @throws TransportExceptionInterface
	 * @since   2.0.0
	 */
	public function request(string $path, string $method = 'POST', string|array|null $postData = '', int $timeout = 600): array;

	/**
	 * Make an HTTP request to the service and proxy the response to the browser.
	 *
	 * @param   string       $path      The relative path to the endpoint URL.
	 * @param   string       $method    The HTTP method (default: POST).
	 * @param   string|null  $postData  POST data to send.
	 * @param   int          $timeout   Timeout in seconds (default: 600).
	 * @param   StreamFilterInterface|null  $filter  Optional filter for the response body sent to the browser.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   2.0.0
	 */
	public function proxyRequest(
		string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600,
		?StreamFilterInterface $filter = null
	): void;
}