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
 * Perplexity's Agent API, which replaced Sonar Chat Completions on 2026-09-27 (gh-46).
 *
 * @link https://docs.perplexity.ai/docs/agent-api/migrate-from-sonar/how-to
 */
final class PerplexityServiceTest extends ServiceTestCase
{
	private static function agentReply(string ...$texts): array
	{
		return [
			'id'     => 'resp_1',
			'object' => 'response',
			'status' => 'completed',
			'output' => [
				['type' => 'search_results', 'results' => [['title' => 'A source', 'url' => 'https://example.com']]],
				[
					'type'    => 'message',
					'role'    => 'assistant',
					'content' => array_map(fn(string $text) => ['type' => 'output_text', 'text' => $text, 'annotations' => []], $texts),
				],
			],
		];
	}

	public function testUsesTheAgentEndpoint(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(self::agentReply('HELLO'));

		$this->assertSame('https://api.perplexity.ai/v1/', $service->getEndpoint());
		$this->assertSame('HELLO', $service->getChatCompletion($this->useCase(), 'Say hello'));
		$this->assertSame('/agent', $fake->calls[0]['path']);
	}

	/**
	 * The models are Perplexity's effort levels; there is no model listing endpoint.
	 */
	public function testModelsAreTheEffortLevels(): void
	{
		[$service, $fake] = $this->makeService('Perplexity');

		$this->assertSame(['fast', 'low', 'medium', 'high', 'xhigh'], $service->getModels());
		$this->assertSame([], $fake->calls);
	}

	public function testPayload(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'high']);
		$fake->queue(self::agentReply('HELLO'));

		$service->getChatCompletion(
			$this->useCase(['gen_system_prompt' => 'BE BRIEF', 'gen_max_completion_tokens' => 256, 'gen_temperature' => 0.5]),
			'Say hello'
		);

		$this->assertSame(
			[
				'effort'            => 'high',
				'input'             => [['role' => 'user', 'content' => 'Say hello']],
				'stream'            => false,
				'instructions'      => "GLOBAL SYSTEM\n\nBE BRIEF",
				'temperature'       => 0.5,
				'max_output_tokens' => 256,
			],
			$fake->lastPayload()
		);
	}

	public function testConversationHistoryKeepsItsRoles(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(self::agentReply('HELLO'));

		$service->getChatCompletion(
			$this->useCase(),
			[['role' => 'user', 'message' => 'Hi'], ['role' => 'assistant', 'message' => 'Hello!'], 'And now?']
		);

		$this->assertSame(
			[
				['role' => 'user', 'content' => 'Hi'],
				['role' => 'assistant', 'content' => 'Hello!'],
				['role' => 'user', 'content' => 'And now?'],
			],
			$fake->lastPayload()['input']
		);
	}

	public function testJsonSchemaBecomesResponseFormat(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$schema = ['name' => 'metagen', 'schema' => ['type' => 'object']];
		$fake->queue(self::agentReply('{}'));

		$service->getChatCompletion($this->useCase(), 'Hi', $schema);

		$this->assertSame(['type' => 'json_schema', 'json_schema' => $schema], $fake->lastPayload()['response_format']);
	}

	/**
	 * Alt text generation sends the image as a data URI prompt, which the Agent API takes as an input_image part.
	 */
	public function testImagePromptBecomesInputImage(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(self::agentReply('A red dot'));
		$image = 'data:image/png;base64,iVBORw0KGgo=';

		$service->getChatCompletion($this->useCase(), $image);

		$this->assertSame(
			[['role' => 'user', 'content' => [['type' => 'input_image', 'image_url' => $image]]]],
			$fake->lastPayload()['input']
		);
	}

	/**
	 * The Sonar models saved before 2.2.0 use the effort level Perplexity maps them to. sonar-reasoning was removed on
	 * 2025-12-15; Perplexity's replacement for it, sonar-reasoning-pro, maps to low.
	 */
	public static function sonarModels(): array
	{
		return [
			'sonar'               => ['sonar', 'fast'],
			'sonar-pro'           => ['sonar-pro', 'fast'],
			'sonar-reasoning'     => ['sonar-reasoning', 'low'],
			'sonar-reasoning-pro' => ['sonar-reasoning-pro', 'low'],
			'sonar-deep-research' => ['sonar-deep-research', 'high'],
			'none'                => ['', 'fast'],
		];
	}

	#[DataProvider('sonarModels')]
	public function testSonarModelUsesItsEffortLevel(string $model, string $effort): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => $model]);
		$fake->queue(self::agentReply('HELLO'));

		$service->getChatCompletion($this->useCase(), 'Say hello');

		$this->assertSame($effort, $fake->lastPayload()['effort']);
		$this->assertArrayNotHasKey('model', $fake->lastPayload());
	}

	/**
	 * Anything else is an Agent API model in provider/model form, sent as it is.
	 */
	public function testOtherModelIsSentAsModel(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'perplexity/sonar']);
		$fake->queue(self::agentReply('HELLO'));

		$service->getChatCompletion($this->useCase(), 'Say hello');

		$this->assertSame('perplexity/sonar', $fake->lastPayload()['model']);
		$this->assertArrayNotHasKey('effort', $fake->lastPayload());
	}

	public function testTextPartsAreJoined(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(self::agentReply('Hello, ', 'world.'));

		$this->assertSame('Hello, world.', $service->getChatCompletion($this->useCase(), 'Say hello'));
	}

	public function testFailedResponseReportsItsError(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(['status' => 'failed', 'output' => [], 'error' => ['code' => 'x', 'message' => 'Out of credits', 'type' => 'y']]);

		$this->expectExceptionMessage('Out of credits');

		$service->getChatCompletion($this->useCase(), 'Say hello');
	}

	public function testReplyWithoutTextThrows(): void
	{
		[$service, $fake] = $this->makeService('Perplexity', ['model' => 'fast']);
		$fake->queue(['status' => 'completed', 'output' => [['type' => 'search_results', 'results' => []]]]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT');

		$service->getChatCompletion($this->useCase(), 'Say hello');
	}
}
