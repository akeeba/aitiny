<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

use Akeeba\Plugin\System\AITiny\Library\Request\RequestInterface;
use Akeeba\Plugin\System\AITiny\Library\Request\StreamFilterInterface;
use PHPUnit\Framework\Assert;

/**
 * Records every request a service makes and answers from a FIFO queue of canned responses or exceptions.
 *
 * A queued \Closure is called with the request's path, method and post data, at the time of the request, and returns
 * the response (or throws); use it to assert on state while the request is being made.
 */
final class FakeRequest implements RequestInterface
{
	/** @var array<int, array{path: string, method: string, postData: string|array|null, timeout: int}> */
	public array $calls = [];

	/** @var array<int, array|\Throwable|\Closure> */
	private array $queue = [];

	public function __construct(public string $endpoint = '', public array $headers = []) {}

	public function queue(array|\Throwable|\Closure $response): static
	{
		$this->queue[] = $response;

		return $this;
	}

	public function request(string $path, string $method = 'POST', string|array|null $postData = '', int $timeout = 600): array
	{
		$this->calls[] = compact('path', 'method', 'postData', 'timeout');

		if (empty($this->queue))
		{
			Assert::fail(sprintf('Unexpected %s request to %s: no canned response queued', $method, $path));
		}

		$next = array_shift($this->queue);

		if ($next instanceof \Closure)
		{
			$next = $next($path, $method, $postData);
		}

		if ($next instanceof \Throwable)
		{
			throw $next;
		}

		return $next;
	}

	public function proxyRequest(string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600, ?StreamFilterInterface $filter = null): void
	{
		throw new \LogicException('proxyRequest() is not unit-testable');
	}

	/**
	 * The JSON-decoded body of the most recent request.
	 */
	public function lastPayload(): array
	{
		Assert::assertNotEmpty($this->calls, 'No request was made');

		$postData = end($this->calls)['postData'];

		return is_array($postData) ? $postData : json_decode((string) $postData, true, flags: JSON_THROW_ON_ERROR);
	}
}
