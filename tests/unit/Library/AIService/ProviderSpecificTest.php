<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\AIService;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ServiceTestCase;

/**
 * Connector-specific behaviour beyond the OpenAI-compatible defaults.
 */
final class ProviderSpecificTest extends ServiceTestCase
{
	private function anthropicPayload(array $useCaseParams = [], string|array $prompt = 'Hi', ?array $schema = null, array $config = []): array
	{
		[$service] = $this->makeService('Anthropic', $config);

		return json_decode(
			json_encode($this->call($service, 'prepareChatCompletionPayload', $this->useCase($useCaseParams), $prompt, $schema)),
			true
		);
	}

	public function testAnthropicSystemIsTopLevel(): void
	{
		$payload = $this->anthropicPayload(['gen_system_prompt' => 'USE CASE']);

		$this->assertSame("GLOBAL SYSTEM\n\nUSE CASE", $payload['system']);
		$this->assertSame([['role' => 'user', 'content' => 'Hi']], $payload['messages']);
	}

	public function testAnthropicAltSchemaBecomesEnglishInstructions(): void
	{
		$payload = $this->anthropicPayload([], 'Hi', ['name' => 'altgen', 'schema' => DefaultConfig::jsonSchema('alt')]);

		$this->assertStringEndsWith(DefaultConfig::jsonSchemaAsEnglishText('alt'), $payload['system']);
		$this->assertArrayNotHasKey('response_format', $payload);
	}

	public function testAnthropicMetagenSchemaBecomesEnglishInstructions(): void
	{
		$handler = set_error_handler(fn() => $this->fail('A PHP warning was raised'), E_ALL);

		try
		{
			$payload = $this->anthropicPayload([], 'Hi', ['name' => 'metagen', 'schema' => DefaultConfig::jsonSchema('metagen')]);
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertStringEndsWith(DefaultConfig::jsonSchemaAsEnglishText('metagen'), $payload['system']);
	}

	public function testAnthropicMaxTokens(): void
	{
		$this->assertSame(8192, $this->anthropicPayload()['max_tokens']);
		$this->assertSame(300, $this->anthropicPayload(['gen_max_completion_tokens' => 300])['max_tokens']);
	}

	public function testAnthropicPrefersTemperatureOverTopP(): void
	{
		$payload = $this->anthropicPayload(['gen_temperature' => 0.4, 'gen_top_p' => 0.9]);
		$this->assertSame(0.4, $payload['temperature']);
		$this->assertArrayNotHasKey('top_p', $payload);

		$payload = $this->anthropicPayload(['gen_temperature' => 0, 'gen_top_p' => 0.9]);
		$this->assertArrayNotHasKey('temperature', $payload);
		$this->assertSame(0.9, $payload['top_p']);
	}

	public function testAnthropicTemperatureIsClampedToOne(): void
	{
		// Anthropic only accepts temperature and top_p between 0 and 1.
		$this->assertEquals(1.0, $this->anthropicPayload(['gen_temperature' => 1.3])['temperature']);
		$this->assertSame(0.7, $this->anthropicPayload(['gen_temperature' => 0.7])['temperature']);
		$this->assertArrayNotHasKey('temperature', $this->anthropicPayload(['gen_temperature' => 0]));

		$payload = $this->anthropicPayload(['gen_temperature' => 0, 'gen_top_p' => 1.5]);
		$this->assertArrayNotHasKey('temperature', $payload);
		$this->assertEquals(1.0, $payload['top_p']);
	}

	public function testAnthropicPdfBecomesDocumentBlock(): void
	{
		$payload = $this->anthropicPayload([], ['Summarise', new EmbeddedAttachment('a.pdf', 'application/pdf', 'data:application/pdf;base64,JVBE')]);

		$this->assertSame('document', $payload['messages'][1]['content'][0]['type']);
		$this->assertSame('JVBE', $payload['messages'][1]['content'][0]['source']['data']);
	}

	public function testAnthropicImageBecomesBase64Source(): void
	{
		$payload = $this->anthropicPayload([], ['Describe', new EmbeddedAttachment('a.png', 'image/png', 'data:image/png;base64,QUJD')]);

		$this->assertSame(['type' => 'base64', 'media_type' => 'image/png', 'data' => 'QUJD'], $payload['messages'][1]['content'][0]['source']);
	}

	public function testAnthropicImageUrlBecomesUrlSource(): void
	{
		$payload = $this->anthropicPayload([], ['Describe', new RemoteAttachment('https://example.com/a.png', 'a.png', 'image/png')]);

		$this->assertSame('image', $payload['messages'][1]['content'][0]['type']);
		$this->assertSame(['type' => 'url', 'url' => 'https://example.com/a.png'], $payload['messages'][1]['content'][0]['source']);
	}

	public function testAnthropicPdfUrlBecomesDocumentUrlSource(): void
	{
		$payload = $this->anthropicPayload([], ['Summarise', new RemoteAttachment('https://example.com/a.pdf', 'a.pdf', 'application/pdf')]);

		$this->assertSame('document', $payload['messages'][1]['content'][0]['type']);
		$this->assertSame(['type' => 'url', 'url' => 'https://example.com/a.pdf'], $payload['messages'][1]['content'][0]['source']);
	}

	public function testAnthropicWithoutKeyRaisesNoDeprecation(): void
	{
		$handler = set_error_handler(fn() => $this->fail('A PHP notice/deprecation was raised'), E_ALL);

		try
		{
			$service = (new AIServiceFactory())->get('Anthropic', new AIServiceConfiguration(['model' => 'm', 'systemPrompt' => 'x']));
			$this->assertArrayNotHasKey('x-api-key', $this->call($service, 'requestHTTPHeaders'));
		}
		finally
		{
			restore_error_handler();
		}
	}

	public function testCohereModelsUseAbsoluteUrlAndRemap(): void
	{
		[$service, $fake] = $this->makeService('Cohere');
		$fake->queue(['models' => [['name' => 'command-a', 'endpoints' => ['chat', 'generate']], ['name' => 'rerank', 'endpoints' => ['rerank']], ['name' => 'bare']]]);

		$raw = $this->call($service, 'getModelsRawData');

		$this->assertSame('https://api.cohere.ai/v1/models?page_size=1000', $fake->calls[0]['path']);
		$this->assertSame(['command-a'], array_column(array_filter($raw['data'], fn($m) => $this->call($service, 'filterModels', $m)), 'name'));
	}

	public function testCustomEndpointFromConfig(): void
	{
		[$service] = $this->makeService('Custom', ['endpoint' => 'https://example.com/api//']);

		$this->assertSame('https://example.com/api/', $service->getEndpoint());
	}

	public function testCustomWithoutEndpointThrows(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_NO_ENDPOINT');

		$this->makeService('Custom', ['endpoint' => '']);
	}

	public function testCustomRejectsNonHttpEndpoint(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_ENDPOINT');

		$this->makeService('Custom', ['endpoint' => 'file:///etc/passwd']);
	}

	public function testCustomFiltersModelsNotDownloaded(): void
	{
		[$service] = $this->makeService('Custom');

		$this->assertTrue($this->call($service, 'filterModels', ['id' => 'a']));
		$this->assertTrue($this->call($service, 'filterModels', ['id' => 'b', 'status' => 'downloaded']));
		$this->assertFalse($this->call($service, 'filterModels', ['id' => 'c', 'status' => 'not-downloaded']));
	}

	public function testCustomTryStartStartsModelFirst(): void
	{
		[$service, $fake] = $this->makeService('Custom', ['try_start' => true]);
		$fake->queue(['ok' => true])->queue(self::chatReply('HELLO'));

		$service->getChatCompletion($this->useCase(), 'Hi');

		$this->assertSame('/models/start', $fake->calls[0]['path']);
		$this->assertSame(['model' => 'test-model'], json_decode($fake->calls[0]['postData'], true));
		$this->assertSame('/chat/completions', $fake->calls[1]['path']);
	}

	public function testCustomTryStartFailureIsIgnored(): void
	{
		[$service, $fake] = $this->makeService('Custom', ['try_start' => true]);
		$fake->queue(new \RuntimeException('not supported'))->queue(self::chatReply('HELLO'));

		$this->assertSame('HELLO', $service->getChatCompletion($this->useCase(), 'Hi'));
	}

	public function testPerplexityModelsAreFixed(): void
	{
		[$service, $fake] = $this->makeService('Perplexity');

		$this->assertContains('fast', $service->getModels());
		$this->assertSame([], $fake->calls);
	}

	public function testFactoryListsAllConnectors(): void
	{
		$this->assertEqualsCanonicalizing(
			['Anthropic', 'Cohere', 'Custom', 'DeepSeek', 'GitHub', 'Google', 'Groq', 'Mistral', 'OpenAI', 'OpenRouter', 'Perplexity', 'Scaleway'],
			(new AIServiceFactory())->list()
		);
	}

	public function testFactoryRejectsUnknownConnector(): void
	{
		$this->expectException(\RuntimeException::class);

		(new AIServiceFactory())->get('NoSuchProvider', new AIServiceConfiguration(['systemPrompt' => 'x']));
	}
}
