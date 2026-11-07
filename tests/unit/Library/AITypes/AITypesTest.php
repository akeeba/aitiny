<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\AITypes;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Attachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\DocumentMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic\ImageMessage as AnthropicImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\ImageMessage as OpenAIImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AITypesTest extends TestCase
{
	public static function ratios(): iterable
	{
		foreach (AspectRatioEnum::cases() as $case)
		{
			yield $case->value => [$case];
		}
	}

	#[DataProvider('ratios')]
	public function testAspectRatioRoundTripsThroughPixels(AspectRatioEnum $ratio): void
	{
		[$x, $y] = $ratio->toPixels(1024);

		$this->assertSame(1024, max($x, $y));
		$this->assertSame($ratio, AspectRatioEnum::fromPixelSize($x, $y));
		$this->assertEqualsWithDelta($x / $y, $ratio->asFloat(), 0.01);
	}

	public function testOpenAITextMessagePayload(): void
	{
		$this->assertSame(
			['role' => 'system', 'content' => 'Hello'],
			TextMessage::fromString('Hello')->role(RoleEnum::SYSTEM)->asPayloadArray()
		);
	}

	public function testOpenAIImageMessagePayload(): void
	{
		$this->assertSame(
			['role' => 'user', 'content' => [['type' => 'image_url', 'image_url' => ['url' => 'https://x/y.png']]]],
			OpenAIImageMessage::fromURL('https://x/y.png')->asPayloadArray()
		);
	}

	public function testAnthropicImageMessageSplitsDataUri(): void
	{
		$payload = (new AnthropicImageMessage('data:image/webp;base64,QUJD'))->asPayloadArray();

		$this->assertSame(
			['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/webp', 'data' => 'QUJD']],
			$payload['content'][0]
		);
	}

	public function testAnthropicImageMessageAcceptsHttpUrl(): void
	{
		$payload = (new AnthropicImageMessage('https://example.com/a.png'))->asPayloadArray();

		$this->assertSame(['type' => 'url', 'url' => 'https://example.com/a.png'], $payload['content'][0]['source']);
	}

	public function testAnthropicImageMessageRejectsOtherSchemes(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		(new AnthropicImageMessage('ftp://example.com/a.png'))->asPayloadArray();
	}

	public function testAnthropicDocumentMessageAcceptsHttpUrl(): void
	{
		$payload = (new DocumentMessage('https://example.com/a.pdf'))->asPayloadArray();

		$this->assertSame(['type' => 'url', 'url' => 'https://example.com/a.pdf'], $payload['content'][0]['source']);
	}

	public function testAnthropicDocumentMessage(): void
	{
		$payload = (new DocumentMessage('data:application/pdf;base64,JVBERi0='))->asPayloadArray();

		$this->assertSame(
			['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => 'JVBERi0=']],
			$payload['content'][0]
		);
	}

	public static function invalidAttachments(): array
	{
		return [
			'empty path'     => [fn() => new Attachment('', 'a.png', 'image/png', 1)],
			'empty mime'     => [fn() => new Attachment('/tmp/a', 'a.png', '', 1)],
			'negative size'  => [fn() => new Attachment('/tmp/a', 'a.png', 'image/png', -1)],
			'embedded name'  => [fn() => new EmbeddedAttachment('', 'image/png', 'data:,')],
			'embedded mime'  => [fn() => new EmbeddedAttachment('a.png', '', 'data:,')],
			'embedded data'  => [fn() => new EmbeddedAttachment('a.png', 'image/png', '')],
		];
	}

	#[DataProvider('invalidAttachments')]
	public function testAttachmentValidation(\Closure $make): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$make();
	}
}
