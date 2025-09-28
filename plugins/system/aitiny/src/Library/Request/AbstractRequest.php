<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Request;

defined('_JEXEC') || die;

/**
 * Abstract base class representing a request processor.
 *
 * @since  2.0.0
 */
abstract class AbstractRequest implements RequestInterface
{
	public function __construct(
		protected string $endpoint,
		protected array $headers = [],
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
		return new static($endpoint, $this->headers);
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
		return new static($this->endpoint, $headers);
	}
}