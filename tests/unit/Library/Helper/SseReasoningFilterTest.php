<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\SseReasoningFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SseReasoningFilterTest extends TestCase
{
	private static function event(string $content): string
	{
		return 'data: ' . json_encode(
				['id' => 'x', 'choices' => [['index' => 0, 'delta' => ['content' => $content]]]],
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			) . "\n\n";
	}

	private static function thinkStream(string $eol = "\n"): string
	{
		$stream = '';

		foreach (['<th', 'ink>I should ', 'say hi.</th', "ink>\n\n", 'Hello, ', '<b>wor', 'ld</b>'] as $piece)
		{
			$stream .= self::event($piece);
		}

		$stream .= "data: [DONE]\n\n";

		return $eol === "\n" ? $stream : str_replace("\n", $eol, $stream);
	}

	private static function feed(string $stream, array $chunks): string
	{
		$filter = new SseReasoningFilter();
		$out    = '';

		foreach ($chunks as $chunk)
		{
			$out .= $filter->write($chunk);
		}

		return $out . $filter->finish();
	}

	private static function content(string $output): string
	{
		$content = '';

		foreach (preg_split('/\r?\n/', $output) as $line)
		{
			if (!str_starts_with($line, 'data: ') || trim(substr($line, 6)) === '[DONE]')
			{
				continue;
			}

			foreach (json_decode(substr($line, 6), true)['choices'] as $choice)
			{
				$content .= $choice['delta']['content'] ?? '';
			}
		}

		return $content;
	}

	public function testEveryTwoWaySplit(): void
	{
		$stream = self::thinkStream();

		for ($i = 0; $i <= strlen($stream); $i++)
		{
			$out = self::feed($stream, [substr($stream, 0, $i), substr($stream, $i)]);

			$this->assertSame('Hello, <b>world</b>', self::content($out), "split at $i");
			$this->assertStringNotContainsString('think', $out);
			$this->assertStringEndsWith("data: [DONE]\n\n", $out);
		}
	}

	public function testOneByteAtATime(): void
	{
		$stream = self::thinkStream();
		$out    = self::feed($stream, str_split($stream));

		$this->assertSame('Hello, <b>world</b>', self::content($out));
		$this->assertStringNotContainsString('think', $out);
	}

	public function testCrLfEndings(): void
	{
		$stream = self::thinkStream("\r\n");
		$out    = self::feed($stream, str_split($stream));

		$this->assertSame('Hello, <b>world</b>', self::content($out));
		$this->assertStringNotContainsString('think', $out);
		$this->assertStringContainsString("\r\n", $out);
	}

	public function testHeldTextIsFlushedBeforeDone(): void
	{
		$stream = self::event('<thi') . "data: [DONE]\n\n";
		$out    = self::feed($stream, [$stream]);

		$this->assertSame('<thi', self::content($out));
		$this->assertLessThan(strpos($out, '[DONE]'), strpos($out, '<thi'));
	}

	public function testHeldTextIsFlushedWithoutDone(): void
	{
		$out = self::feed('', [self::event('<thi')]);

		$this->assertSame('<thi', self::content($out));
	}

	public function testUnclosedThinkYieldsNoContent(): void
	{
		$stream = self::event('<think>endless') . "data: [DONE]\n\n";
		$out    = self::feed($stream, [$stream]);

		$this->assertSame('', self::content($out));
		$this->assertStringContainsString('[DONE]', $out);
	}

	#[DataProvider('passThroughStreams')]
	public function testPassesThroughByteForByte(string $stream): void
	{
		$this->assertSame($stream, self::feed($stream, [$stream]));
		$this->assertSame($stream, self::feed($stream, str_split($stream)));
	}

	public static function passThroughStreams(): array
	{
		$noThink = self::event('Hello ') . self::event('wörld ✓ / done') . "data: [DONE]\n\n";

		return [
			'no think'          => [$noThink],
			'non-data lines'    => [": keep-alive\nevent: ping\nid: 7\nretry: 100\n\n" . self::event('Hi') . "\n"],
			'crlf'              => [str_replace("\n", "\r\n", $noThink)],
			'pretty error json' => ["data: {\n  \"error\": {\n    \"message\": \"<think>nope\"\n  }\n}\n\n"],
			'anthropic event'   => ["event: content_block_delta\ndata: {\"type\":\"content_block_delta\",\"delta\":{\"type\":\"text_delta\",\"text\":\"<think>x</think>Hi\"}}\n\n"],
			'perplexity event'  => ["data: {\"type\":\"response.output_text.delta\",\"delta\":\"<think>x\"}\n\n"],
			'no trailing eol'   => ['data: {"choices":[{"delta":{"role":"assistant"}}]}'],
			'null content'      => ["data: {\"choices\":[{\"delta\":{\"content\":null}}]}\n\n"],
		];
	}
}
