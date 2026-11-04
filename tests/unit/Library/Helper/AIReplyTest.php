<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\AIReply;
use PHPUnit\Framework\Attributes\DataProvider;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\KnownBug;
use PHPUnit\Framework\TestCase;

final class AIReplyTest extends TestCase
{
	use KnownBug;

	public static function jsonReplies(): array
	{
		return [
			'plain'        => ['{"alt":"A cat"}'],
			'json fence'   => ["```json\n{\"alt\":\"A cat\"}\n```"],
			'bare fence'   => ["```\n{\"alt\":\"A cat\"}\n```"],
			'trailing newline'      => ["```json\n{\"alt\":\"A cat\"}\n```\n"],
			'CRLF line endings'     => ["```json\r\n{\"alt\":\"A cat\"}\r\n```\r\n"],
			'leading whitespace'    => ["  \n```json\n{\"alt\":\"A cat\"}\n```"],
			'uppercase tag'         => ["```JSON\n{\"alt\":\"A cat\"}\n```"],
			'padded plain JSON'     => ["\n {\"alt\":\"A cat\"} \n"],
		];
	}

	#[DataProvider('jsonReplies')]
	public function testDecodeJson(string $reply): void
	{
		$this->assertEquals((object) ['alt' => 'A cat'], AIReply::decodeJson($reply));
	}

	public function testDecodeJsonInvalidThrows(): void
	{
		$this->expectException(\JsonException::class);

		AIReply::decodeJson('Sure! Here is your JSON: {');
	}

	/**
	 * Providers return the reply untrimmed, and a fenced reply commonly ends with a newline after the closing fence.
	 */
	public function testTrailingWhitespaceAfterFenceIsTolerated(): void
	{
		$this->assertEquals((object) ['alt' => 'A cat'], AIReply::decodeJson("```json\n{\"alt\":\"A cat\"}\n```\n"));
	}

	public function testTruncateTextCutsAtWordBoundary(): void
	{
		$this->assertSame('The quick brown', AIReply::truncateText('The quick brown fox jumps', 18));
		$this->assertSame('Short', AIReply::truncateText('Short', 18));
	}

	public function testLimitStringsTruncatesTheLastString(): void
	{
		$this->assertSame(
			['aaaa bbbb', 'cccc'],
			AIReply::limitStrings(['aaaa bbbb', 'cccc dddd', 'eeee'], 15)
		);
	}

	public function testLimitStringsCountsDataUrisByDefault(): void
	{
		$dataUri = 'data:image/png;base64,' . str_repeat('A', 100);

		$this->assertSame(['data:image/png;base6'], AIReply::limitStrings([$dataUri, 'Some text'], 20));
	}

	public function testLimitStringsPassesDataUrisThroughWhenAsked(): void
	{
		$dataUri = 'data:image/png;base64,' . str_repeat('A', 100);

		$this->assertSame([$dataUri, 'Some text'], AIReply::limitStrings([$dataUri, 'Some text'], 20, true));
	}
}
