<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Request;

use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAIRequestTest extends TestCase
{
	/** @var array<int, array{method: string, url: string, options: array}> */
	private array $sent = [];

	private function client(MockResponse ...$responses): MockHttpClient
	{
		return new MockHttpClient(
			function (string $method, string $url, array $options) use (&$responses): MockResponse {
				$this->sent[] = compact('method', 'url', 'options');

				return array_shift($responses);
			}
		);
	}

	public function testPostSendsBodyAndHeadersToEndpointPlusPath(): void
	{
		$request = new OpenAIRequest(
			'https://api.example.com/v1/', ['Authorization' => 'Bearer k'], $this->client(new MockResponse('{"ok":true}'))
		);

		$this->assertSame(['ok' => true], $request->request('/chat/completions', 'POST', '{"a":1}', 30));

		$this->assertSame('POST', $this->sent[0]['method']);
		$this->assertSame('https://api.example.com/v1/chat/completions', $this->sent[0]['url']);
		$this->assertSame('{"a":1}', $this->sent[0]['options']['body']);
		$this->assertContains('Authorization: Bearer k', $this->sent[0]['options']['headers']);
	}

	public function testAbsolutePathOverridesEndpoint(): void
	{
		$request = new OpenAIRequest('https://api.example.com/v1/', [], $this->client(new MockResponse('[]')));

		$request->request('https://other.example.com/models', 'GET');

		$this->assertSame('GET', $this->sent[0]['method']);
		$this->assertSame('https://other.example.com/models', $this->sent[0]['url']);
	}

	public static function errorBodies(): array
	{
		return [
			'error.message' => ['{"error":{"message":"Model not found"}}', 'PLG_SYSTEM_AITINY_LIB_ERR_HTTP:404|Model not found'],
			'error string'  => ['{"error":"Bad key"}', 'PLG_SYSTEM_AITINY_LIB_ERR_HTTP:404|Bad key'],
			'plain text'    => ['<p>Not found</p>', 'PLG_SYSTEM_AITINY_LIB_ERR_HTTP:404|Not found'],
		];
	}

	#[DataProvider('errorBodies')]
	public function testNon2xxBecomesRuntimeException(string $body, string $message): void
	{
		$request = new OpenAIRequest('https://api.example.com/', [], $this->client(new MockResponse($body, ['http_code' => 404])));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage($message);

		$request->request('/x');
	}

	public function testInvalidJsonBodyThrows(): void
	{
		$request = new OpenAIRequest('https://api.example.com/', [], $this->client(new MockResponse('not json')));

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_BODY');

		$request->request('/x');
	}

	public function testWithEndpointAndWithHeadersKeepTheClient(): void
	{
		$request = (new OpenAIRequest('https://a.example.com/', [], $this->client(new MockResponse('[]'), new MockResponse('[]'))))
			->withEndpoint('https://b.example.com/');

		$request->request('/x', 'GET');
		$request->withHeaders(['X-Test' => '1'])->request('/y', 'GET');

		$this->assertSame('https://b.example.com/x', $this->sent[0]['url']);
		$this->assertSame('https://b.example.com/y', $this->sent[1]['url']);
		$this->assertContains('X-Test: 1', $this->sent[1]['options']['headers']);
	}

	public function testClearOutputBuffersRaisesNoNotice(): void
	{
		$base = ob_get_level();
		ob_start();
		ob_start();
		$this->assertSame($base + 2, ob_get_level());

		set_error_handler(fn() => $this->fail('A PHP notice was raised'), E_ALL);

		try
		{
			(new \ReflectionMethod(OpenAIRequest::class, 'clearOutputBuffers'))->invoke(null, $base);
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertSame($base, ob_get_level());
	}
}
