<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

use Akeeba\Plugin\System\AITiny\Library\Request\RequestInterface;
use PHPUnit\Framework\Assert;

/**
 * Mixed into a test subclass of an image service: replaces every network and filesystem side channel with
 * recorders and canned answers.
 */
trait RecordsImageHttp
{
	public FakeRequest $fake;

	/** @var array<int, array{endpoint: string, headers: array}> */
	public array $requestsCreated = [];

	/** @var array<int, array{url: string, fields: array, headers: array}> */
	public array $multipartCalls = [];

	/** @var array<int, array|\Throwable> */
	public array $multipartQueue = [];

	/** @var string[] */
	public array $downloads = [];

	public string|false $downloadResult = false;

	public int $pauses = 0;

	public string $tempDir = '';

	protected function createRequest(string $endpoint, array $headers): RequestInterface
	{
		$this->requestsCreated[] = compact('endpoint', 'headers');

		return $this->fake;
	}

	protected function postMultipart(string $url, array $fields, array $headers): array
	{
		// Snapshot uploaded files now: the service deletes its temporary files afterwards.
		$fields = array_map(
			fn($field) => $field instanceof \CURLFile
				? ['file' => file_get_contents($field->getFilename()), 'mime' => $field->getMimeType()]
				: $field,
			$fields
		);

		$this->multipartCalls[] = compact('url', 'fields', 'headers');

		if (empty($this->multipartQueue))
		{
			Assert::fail('Unexpected multipart POST to ' . $url);
		}

		$next = array_shift($this->multipartQueue);

		if ($next instanceof \Throwable)
		{
			throw $next;
		}

		return $next;
	}

	protected function getTemporaryDirectory(): string
	{
		return $this->tempDir;
	}

	protected function downloadImage(string $url): string|false
	{
		$this->downloads[] = $url;

		return $this->downloadResult;
	}

	protected function pause(int $microseconds): void
	{
		$this->pauses++;
	}
}
