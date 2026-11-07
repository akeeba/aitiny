<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\AIService;

use Akeeba\Plugin\System\AITiny\Library\AIService\DeepSeek\Service as DeepSeekService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The OpenAI-compatible chat payload, using OpenAI as the representative connector.
 */
final class ChatPayloadTest extends ServiceTestCase
{
	private function payload(array $useCaseParams = [], string|array $prompt = 'Hi', ?array $schema = null, array $config = []): array
	{
		[$service] = $this->makeService('OpenAI', $config);

		return json_decode(
			json_encode($this->call($service, 'prepareChatCompletionPayload', $this->useCase($useCaseParams), $prompt, $schema)),
			true
		);
	}

	public function testMessageOrderSystemUseCaseToneUser(): void
	{
		$payload = $this->payload(['gen_system_prompt' => 'USE CASE', 'gen_tone' => 'concise'], 'USER TEXT');

		$this->assertSame(
			[
				['role' => 'developer', 'content' => 'GLOBAL SYSTEM'],
				['role' => 'developer', 'content' => 'USE CASE'],
				['role' => 'developer', 'content' => ToneOfVoice::getPrompt('concise')],
				['role' => 'user', 'content' => 'USER TEXT'],
			],
			$payload['messages']
		);
	}

	public function testOverrideSystemDropsGlobalPrompt(): void
	{
		$payload = $this->payload(['gen_system_prompt' => 'USE CASE', 'gen_override_system' => 1]);

		$this->assertSame('USE CASE', $payload['messages'][0]['content']);
		$this->assertCount(2, $payload['messages']);
	}

	public function testNonOpenAIProvidersUseSystemRole(): void
	{
		[$service] = $this->makeService('Mistral');
		$payload = $this->call($service, 'prepareChatCompletionPayload', $this->useCase(), 'Hi', null);

		$this->assertSame('system', $payload['messages'][0]->asPayloadArray()['role']);
	}

	public function testSamplingParametersBelowThresholdAreDropped(): void
	{
		$payload = $this->payload(['gen_temperature' => 0, 'gen_top_p' => 0.0005]);

		$this->assertArrayNotHasKey('temperature', $payload);
		$this->assertArrayNotHasKey('top_p', $payload);

		$payload = $this->payload(['gen_temperature' => 0.3, 'gen_top_p' => 0.8]);

		$this->assertSame(0.3, $payload['temperature']);
		$this->assertSame(0.8, $payload['top_p']);
	}

	public function testMaxCompletionTokens(): void
	{
		$this->assertSame(256, $this->payload(['gen_max_completion_tokens' => 256])['max_completion_tokens']);
		$this->assertSame(64, $this->payload([], 'Hi', null, ['max_completion_tokens' => 64])['max_completion_tokens']);
		$this->assertArrayNotHasKey('max_completion_tokens', $this->payload());
		$this->assertArrayNotHasKey('max_tokens', $this->payload(['gen_max_completion_tokens' => 256]));
	}

	public function testJsonSchemaBecomesResponseFormat(): void
	{
		$schema  = ['name' => 'metagen', 'schema' => ['type' => 'object']];
		$payload = $this->payload([], 'Hi', $schema);

		$this->assertSame(['type' => 'json_schema', 'json_schema' => $schema], $payload['response_format']);
	}

	public function testJsonSchemaOnProviderWithoutResponseFormatThrows(): void
	{
		// No connector rejects response_format since Perplexity moved to its Agent API; this stands in for one.
		$service = new class(new AIServiceConfiguration(['apiKey' => 'k', 'model' => 'm', 'systemPrompt' => 'x'])) extends DeepSeekService
		{
			public function supportsParameter(string $parameterName): bool
			{
				return $parameterName !== 'response_format';
			}
		};

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_JSON_SCHEMA_NOT_SUPPORTED');

		$this->call($service, 'prepareChatCompletionPayload', $this->useCase(), 'Hi', ['name' => 'x', 'schema' => []]);
	}

	public static function providersWithoutMaxCompletionTokens(): array
	{
		return ['Cohere' => ['Cohere'], 'GitHub' => ['GitHub'], 'Mistral' => ['Mistral']];
	}

	#[DataProvider('providersWithoutMaxCompletionTokens')]
	public function testTokenLimitIsSentAsMaxTokens(string $connector): void
	{
		[$service] = $this->makeService($connector);
		$payload = $this->call($service, 'prepareChatCompletionPayload', $this->useCase(['gen_max_completion_tokens' => 256]), 'Hi', null);

		$this->assertSame(256, $payload['max_tokens'] ?? null);
	}

	public function testUnsupportedParametersAreFiltered(): void
	{
		[$service] = $this->makeService('GitHub');
		$payload = $this->call($service, 'prepareChatCompletionPayload', $this->useCase(['gen_max_completion_tokens' => 256, 'gen_temperature' => 0.5]), 'Hi', null);

		$this->assertArrayNotHasKey('n', $payload);
		$this->assertArrayNotHasKey('max_completion_tokens', $payload);
		$this->assertSame(256, $payload['max_tokens']);
		$this->assertArrayHasKey('temperature', $payload);
	}

	public function testStringPrompt(): void
	{
		$this->assertSame(['role' => 'user', 'content' => 'Hi'], $this->payload()['messages'][1]);
	}

	public function testDataUriPromptBecomesImage(): void
	{
		$message = $this->payload([], 'data:image/png;base64,iVBORw0KGgo=')['messages'][1];

		$this->assertSame('image_url', $message['content'][0]['type']);
		$this->assertSame('data:image/png;base64,iVBORw0KGgo=', $message['content'][0]['image_url']['url']);
	}

	public function testContextMessageKeepsRole(): void
	{
		$messages = $this->payload([], [['role' => 'assistant', 'message' => 'Earlier reply'], 'Follow-up'])['messages'];

		$this->assertSame(['role' => 'assistant', 'content' => 'Earlier reply'], $messages[1]);
		$this->assertSame(['role' => 'user', 'content' => 'Follow-up'], $messages[2]);
	}

	public function testMessageObjectsPassThrough(): void
	{
		$messages = $this->payload([], [TextMessage::fromString('As is')->role(RoleEnum::ASSISTANT)])['messages'];

		$this->assertSame(['role' => 'assistant', 'content' => 'As is'], $messages[1]);
	}

	public function testSupportedAttachmentBecomesImageMessage(): void
	{
		$attachment = new EmbeddedAttachment('a.png', 'image/png', 'data:image/png;base64,QUJD');
		$messages   = $this->payload([], ['Describe this', $attachment])['messages'];

		$this->assertSame('data:image/png;base64,QUJD', $messages[2]['content'][0]['image_url']['url']);
	}

	public function testUnsupportedAttachmentThrows(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED');

		$this->payload([], ['Read this', new EmbeddedAttachment('a.pdf', 'application/pdf', 'data:application/pdf;base64,QUJD')]);
	}

	public function testAttachmentOnProviderWithoutSupportThrows(): void
	{
		[$service] = $this->makeService('DeepSeek');

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED');

		$this->call($service, 'prepareChatCompletionPayload', $this->useCase(), ['x', new EmbeddedAttachment('a.png', 'image/png', 'data:image/png;base64,QUJD')], null);
	}

	public function testImageUrlBecomesImageUrlMessage(): void
	{
		$attachment = new RemoteAttachment('https://example.com/a.png', 'a.png', 'image/png');
		$messages   = $this->payload([], ['Describe this', $attachment])['messages'];

		$this->assertSame('https://example.com/a.png', $messages[2]['content'][0]['image_url']['url']);
	}

	public function testPdfUrlThrowsOnOpenAI(): void
	{
		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED');

		$this->payload([], ['Read this', new RemoteAttachment('https://example.com/a.pdf', 'a.pdf', 'application/pdf')]);
	}

	public function testUrlOnProviderWithoutSupportThrows(): void
	{
		[$service] = $this->makeService('Google');

		$this->assertSame([], $service->getSupportedAttachmentUrlMimeTypes());

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED');

		$this->call($service, 'prepareChatCompletionPayload', $this->useCase(), ['x', new RemoteAttachment('https://example.com/a.png', 'a.png', 'image/png')], null);
	}

	public function testOpenAIWithoutKeyIsNotConfigured(): void
	{
		[$service] = $this->makeService('OpenAI', ['apiKey' => '']);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_NOT_CONFIGURED');

		$service->getChatCompletion($this->useCase(), 'Hi');
	}

	public function testLeadingThinkBlockIsStrippedFromTheReply(): void
	{
		[$service, $fake] = $this->makeService('Custom');
		$fake->queue(self::chatReply("<think>x</think>\n\nHello"));

		$this->assertSame('Hello', $service->getChatCompletion($this->useCase(), 'Hi'));
	}
}
