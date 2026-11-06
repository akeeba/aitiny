<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Sidecar;

use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ChatPromptBuilder;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ServiceTestCase;

/**
 * The Ask tab's configuration and prompt (spec §6, "System prompt").
 */
final class ChatPromptBuilderTest extends ServiceTestCase
{
	private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	private function custom(array $params = []): UseCaseConfiguration
	{
		return $this->useCase($params + ['custom_system_prompt' => 'CUSTOM PROMPT'], 'custom');
	}

	public function testMemoryAndSiteInfoAreAppendedUnderTheirHeadings(): void
	{
		[$config] = (new ChatPromptBuilder())->build(
			$this->custom(), null, "# Memory\n\n- Name: Alice\n", 'Joomla! 5.4.1, MySQL 8.0.36, PHP 8.3.6', [], 'Hi'
		);

		$this->assertSame(
			"CUSTOM PROMPT\n\n## What you know about the user\n\n# Memory\n\n- Name: Alice\n\n"
			. "## The user's site\n\nJoomla! 5.4.1, MySQL 8.0.36, PHP 8.3.6",
			$config->systemPrompt
		);
	}

	public function testSiteInfoWithoutMemory(): void
	{
		[$config] = (new ChatPromptBuilder())->build($this->custom(), null, null, 'Joomla! 5.4.1', [], 'Hi');

		$this->assertSame("CUSTOM PROMPT\n\n## The user's site\n\nJoomla! 5.4.1", $config->systemPrompt);
		$this->assertStringNotContainsString(ChatPromptBuilder::MEMORY_HEADING, $config->systemPrompt);
	}

	public function testNoMemoryMeansNoHeading(): void
	{
		[$config] = (new ChatPromptBuilder())->build($this->custom(), null, null, null, [], 'Hi');

		$this->assertSame('CUSTOM PROMPT', $config->systemPrompt);

		[$config] = (new ChatPromptBuilder())->build($this->custom(), null, "  \n ", '', [], 'Hi');

		$this->assertSame('CUSTOM PROMPT', $config->systemPrompt);
	}

	public function testOverrideSystemIsKeptWithACustomPrompt(): void
	{
		[$config] = (new ChatPromptBuilder())->build(
			$this->custom(['custom_override_system' => 1]), null, 'MEMORY', null, [], 'Hi'
		);

		$this->assertTrue($config->overrideSystem);
		$this->assertSame("CUSTOM PROMPT\n\n## What you know about the user\n\nMEMORY", $config->systemPrompt);

		// The service's own prompt is replaced by the Custom prompt with the memory.
		[$service] = $this->makeService('OpenAI');
		$messages  = $this->messages($service, $config, 'Hi');

		$this->assertSame("CUSTOM PROMPT\n\n## What you know about the user\n\nMEMORY", $messages[0]['content']);
		$this->assertStringNotContainsString('GLOBAL SYSTEM', json_encode($messages));
	}

	public function testOverrideSystemWithoutACustomPromptKeepsTheServicePrompt(): void
	{
		$config = $this->custom(['custom_system_prompt' => '', 'custom_override_system' => 1]);

		[$config] = (new ChatPromptBuilder())->build($config, null, 'MEMORY', null, [], 'Hi');

		$this->assertFalse($config->overrideSystem);
		$this->assertSame("## What you know about the user\n\nMEMORY", $config->systemPrompt);

		[$service] = $this->makeService('OpenAI');
		$messages  = $this->messages($service, $config, 'Hi');

		$this->assertSame('GLOBAL SYSTEM', $messages[0]['content']);
		$this->assertSame("## What you know about the user\n\nMEMORY", $messages[1]['content']);
	}

	public function testOverrideSystemWithoutMemoryIsUntouched(): void
	{
		[$config] = (new ChatPromptBuilder())->build(
			$this->custom(['custom_override_system' => 1]), null, null, null, [], 'Hi'
		);

		$this->assertTrue($config->overrideSystem);
		$this->assertSame('CUSTOM PROMPT', $config->systemPrompt);
	}

	public function testPromptOrderIsHistoryMessageImagesAttachments(): void
	{
		$attachment = new EmbeddedAttachment('doc.pdf', 'application/pdf', 'data:application/pdf;base64,JVBERi0=');

		[, $prompt] = (new ChatPromptBuilder())->build(
			$this->custom(),
			null,
			null,
			null,
			[
				['role' => 'user', 'content' => 'First question'],
				['role' => 'assistant', 'message' => 'First answer'],
				(object) ['role' => 'user', 'content' => 'Second question'],
				['role' => 'assistant', 'content' => '   '],
				['role' => 'system', 'content' => 'Not allowed'],
			],
			'New question',
			[self::PNG],
			[$attachment]
		);

		$this->assertSame(
			[
				['role' => 'user', 'message' => 'First question'],
				['role' => 'assistant', 'message' => 'First answer'],
				['role' => 'user', 'message' => 'Second question'],
				'New question',
				self::PNG,
				$attachment,
			],
			$prompt
		);
	}

	public function testThePromptMapsToChatMessages(): void
	{
		[$config, $prompt] = (new ChatPromptBuilder())->build(
			$this->custom(),
			null,
			null,
			null,
			[['role' => 'user', 'content' => 'Q1'], ['role' => 'assistant', 'content' => 'A1']],
			'Q2',
			[self::PNG]
		);

		[$service] = $this->makeService('OpenAI');
		$messages  = $this->messages($service, $config, $prompt);
		$userParts = array_slice($messages, 2);

		$this->assertSame(['role' => 'user', 'content' => 'Q1'], $userParts[0]);
		$this->assertSame(['role' => 'assistant', 'content' => 'A1'], $userParts[1]);
		$this->assertSame(['role' => 'user', 'content' => 'Q2'], $userParts[2]);
		$this->assertSame('user', $userParts[3]['role']);
		$this->assertStringContainsString('image_url', json_encode($userParts[3]));
		$this->assertCount(4, $userParts);
	}

	public function testToneAndModel(): void
	{
		$builder = new ChatPromptBuilder();
		$base    = $this->custom(['tone' => 'concise', 'custom_model' => 'base-model']);

		[$config] = $builder->build($base, null, null, null, [], 'Hi');
		$this->assertSame(ToneOfVoice::getPrompt('concise'), $config->tonePrompt);
		$this->assertSame('base-model', $config->model);

		[$config] = $builder->build($base, ToneOfVoice::getPrompt('knowledgeable_companion'), null, null, [], 'Hi', [], [], 'other-model');
		$this->assertSame(ToneOfVoice::getPrompt('knowledgeable_companion'), $config->tonePrompt);
		$this->assertSame('other-model', $config->model);

		// An explicit "no tone".
		[$config] = $builder->build($base, '', null, null, [], 'Hi', [], [], '');
		$this->assertNull($config->tonePrompt);
		$this->assertSame('base-model', $config->model);
	}

	public function testTheBaseConfigurationIsNotChanged(): void
	{
		$base = $this->custom();

		(new ChatPromptBuilder())->build($base, '', 'MEMORY', 'SITE', [], 'Hi', [], [], 'x');

		$this->assertSame('CUSTOM PROMPT', $base->systemPrompt);
	}

	public function testTitleRequest(): void
	{
		$base = $this->custom(['tone' => 'concise', 'custom_model' => 'base-model', 'custom_override_system' => 0]);

		[$config, $prompt] = (new ChatPromptBuilder())->buildTitle(
			$base,
			[
				(object) ['role' => 'user', 'content' => 'How do I add a menu item?'],
				(object) ['role' => 'assistant', 'content' => 'Go to Menus.'],
				(object) ['role' => 'user', 'content' => 'Thanks'],
			]
		);

		$this->assertSame(ChatPromptBuilder::TITLE_SYSTEM_PROMPT, $config->systemPrompt);
		$this->assertTrue($config->overrideSystem);
		$this->assertNull($config->tonePrompt);
		$this->assertSame('base-model', $config->model);
		$this->assertSame("USER: How do I add a menu item?\n\nASSISTANT: Go to Menus.", $prompt);
	}

	public function testTitleRequestShortensLongMessages(): void
	{
		[, $prompt] = (new ChatPromptBuilder())->buildTitle(
			$this->custom(), [['role' => 'user', 'content' => str_repeat('a', 5000)]], 'm'
		);

		$this->assertSame('USER: ' . str_repeat('a', ChatPromptBuilder::TITLE_MESSAGE_CHARS) . '…', $prompt);
	}

	public function testTitleRequestNeedsAUserMessage(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		(new ChatPromptBuilder())->buildTitle($this->custom(), [['role' => 'assistant', 'content' => 'Hello']]);
	}

	/**
	 * The chat messages a service would send, as plain arrays.
	 */
	private function messages(object $service, UseCaseConfiguration $config, string|array $prompt): array
	{
		return json_decode(
			json_encode($this->call($service, 'prepareChatCompletionPayload', $config, $prompt, null)),
			true
		)['messages'];
	}
}
