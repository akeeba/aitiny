<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\AIService;

use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins, per connector, where requests go, how they authenticate, and how replies and errors come back.
 */
final class ProviderMatrixTest extends ServiceTestCase
{
	private const BEARER = ['Authorization' => 'Bearer test-key'];

	public static function connectors(): array
	{
		return [
			// connector => [endpoint, chat path, models path (null: no HTTP), auth headers, reply]
			'Anthropic'  => ['Anthropic', 'https://api.anthropic.com/v1/', '/messages', '/models', ['x-api-key' => 'test-key', 'Anthropic-Version' => '2023-06-01'], ['content' => [['type' => 'text', 'text' => 'HELLO']]]],
			'Cohere'     => ['Cohere', 'https://api.cohere.ai/compatibility/v1/', '/chat/completions', 'https://api.cohere.ai/v1/models?page_size=1000', self::BEARER, null],
			'Custom'     => ['Custom', 'http://llm.local/v1/', '/chat/completions', '/models', self::BEARER, null],
			'DeepSeek'   => ['DeepSeek', 'https://api.deepseek.com/v1/', '/chat/completions', '/models', self::BEARER, null],
			'GitHub'     => ['GitHub', 'https://models.github.ai/', '/inference/chat/completions', '/catalog/models', self::BEARER + ['X-GitHub-Api-Version' => '2022-11-28'], null],
			'Google'     => ['Google', 'https://generativelanguage.googleapis.com/v1beta/openai/', '/chat/completions', '/models', self::BEARER, null],
			'Groq'       => ['Groq', 'https://api.groq.com/openai/v1/', '/chat/completions', '/models', self::BEARER, null],
			'Mistral'    => ['Mistral', 'https://api.mistral.ai/v1/', '/chat/completions', '/models', self::BEARER, null],
			'OpenAI'     => ['OpenAI', 'https://api.openai.com/v1/', '/chat/completions', '/models', self::BEARER, null],
			'OpenRouter' => ['OpenRouter', 'https://openrouter.ai/api/v1/', '/chat/completions', '/models', self::BEARER, null],
			'Perplexity' => ['Perplexity', 'https://api.perplexity.ai/v1/', '/agent', null, self::BEARER, ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'HELLO']]]]]],
			'Scaleway'   => ['Scaleway', 'https://api.scaleway.ai/v1/', '/chat/completions', '/models', self::BEARER, null],
		];
	}

	public static function attachmentTypes(): array
	{
		$images = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

		return [
			'Anthropic'  => ['Anthropic', [...$images, 'application/pdf']],
			'OpenAI'     => ['OpenAI', $images],
			'Custom'     => ['Custom', $images],
			'Google'     => ['Google', ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif']],
			'Cohere'     => ['Cohere', []],
			'DeepSeek'   => ['DeepSeek', []],
			'GitHub'     => ['GitHub', []],
			'Groq'       => ['Groq', []],
			'Mistral'    => ['Mistral', []],
			'OpenRouter' => ['OpenRouter', []],
			'Perplexity' => ['Perplexity', []],
			'Scaleway'   => ['Scaleway', []],
		];
	}

	#[DataProvider('connectors')]
	public function testEndpointAndHeaders(string $connector, string $endpoint, string $chatPath, ?string $modelsPath, array $auth): void
	{
		[$service] = $this->makeService($connector);

		$this->assertSame($endpoint, $service->getEndpoint());

		$headers = $this->call($service, 'requestHTTPHeaders');

		foreach ($auth as $name => $value)
		{
			$this->assertSame($value, $headers[$name] ?? null, "Header $name");
		}
	}

	#[DataProvider('connectors')]
	public function testChatCompletionHitsChatPath(string $connector, string $endpoint, string $chatPath, ?string $modelsPath, array $auth, ?array $reply): void
	{
		[$service, $fake] = $this->makeService($connector);
		$fake->queue($reply ?? self::chatReply('HELLO'));

		$this->assertSame('HELLO', $service->getChatCompletion($this->useCase(['gen_temperature' => 0.5]), 'Say hello'));

		$call = end($fake->calls);
		$this->assertSame($chatPath, $call['path']);
		$this->assertSame('POST', $call['method']);
		$this->assertSame(600, $call['timeout']);
		$this->assertSame('test-model', $fake->lastPayload()['model']);
	}

	#[DataProvider('connectors')]
	public function testModelsListParsed(string $connector, string $endpoint, string $chatPath, ?string $modelsPath): void
	{
		[$service, $fake] = $this->makeService($connector);

		if ($modelsPath === null)
		{
			$this->assertNotEmpty($service->getModels());
			$this->assertSame([], $fake->calls, 'Models must not need an HTTP request');

			return;
		}

		$fake->queue(
			$connector === 'Cohere'
				? ['models' => [['name' => 'command-r', 'endpoints' => ['chat']], ['name' => 'embed', 'endpoints' => ['embed']]]]
				: ['data' => [['id' => 'model-a'], ['id' => 'model-b']]]
		);

		$raw    = $this->call($service, 'getModelsRawData');
		$models = array_values(array_filter($raw['data'] ?? $raw, fn($m) => $this->call($service, 'filterModels', $m)));

		$this->assertSame($modelsPath, $fake->calls[0]['path']);
		$this->assertSame('GET', $fake->calls[0]['method']);
		$this->assertCount($connector === 'Cohere' ? 1 : 2, $models);
	}

	#[DataProvider('connectors')]
	public function testHttpErrorPropagates(string $connector): void
	{
		[$service, $fake] = $this->makeService($connector);
		$error = new \RuntimeException('PLG_SYSTEM_AITINY_LIB_ERR_HTTP:429|Rate limited');
		$fake->queue($error);

		try
		{
			$service->getChatCompletion($this->useCase(), 'Say hello');
			$this->fail('The HTTP error was swallowed');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame($error, $e);
		}
	}

	#[DataProvider('connectors')]
	public function testMissingContentThrows(string $connector): void
	{
		[$service, $fake] = $this->makeService($connector);
		$fake->queue(['id' => 'nothing-useful']);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT');

		$service->getChatCompletion($this->useCase(), 'Say hello');
	}

	#[DataProvider('attachmentTypes')]
	public function testSupportedAttachmentMimeTypes(string $connector, array $expected): void
	{
		[$service] = $this->makeService($connector);

		$this->assertSame($expected, $service->getSupportedAttachmentMimeTypes());
	}
}
