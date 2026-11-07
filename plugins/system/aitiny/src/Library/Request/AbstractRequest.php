<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Request;

defined('_JEXEC') || die;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Abstract base class representing a request processor.
 *
 * @since  2.0.0
 */
abstract class AbstractRequest implements RequestInterface
{
	/**
	 * @param   string                    $endpoint    The service endpoint URL.
	 * @param   array                     $headers     HTTP headers to send with every request.
	 * @param   HttpClientInterface|null  $httpClient  The HTTP client to use; NULL creates one per request. (Since 3.0.0)
	 *
	 * @since   2.0.0
	 */
	public function __construct(
		protected string $endpoint,
		protected array $headers = [],
		protected ?HttpClientInterface $httpClient = null,
	) {}

	/**
	 * Sets the endpoint for the request processor and returns a new instance with the updated value.
	 *
	 * @param   string  $endpoint  The endpoint URL to be set.
	 *
	 * @return  static A new instance with the updated endpoint.
	 * @since   2.0.0
	 */
	public function withEndpoint(string $endpoint): static
	{
		return new static($endpoint, $this->headers, $this->httpClient);
	}

	/**
	 * Sets the headers for the request processor and returns a new instance with the updated headers.
	 *
	 * @param   array  $headers  An associative array of headers to be set.
	 *
	 * @return  static A new instance with the updated headers.
	 * @since   2.0.0
	 */
	public function withHeaders(array $headers): static
	{
		return new static($this->endpoint, $headers, $this->httpClient);
	}
}