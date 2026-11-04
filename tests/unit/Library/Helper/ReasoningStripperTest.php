<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ReasoningStripper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReasoningStripperTest extends TestCase
{
	public static function cases(): array
	{
		return [
			'no think'                  => ['Hello world', 'Hello world'],
			'leading block'             => ["<think>reasoning\nmore</think>\n\nHello", 'Hello'],
			'leading whitespace'        => ["  \n<think>x</think> Hello", 'Hello'],
			'uppercase tags'            => ['<THINK>x</THINK>Hello', 'Hello'],
			'mixed case close'          => ['<think>x</Think>Hello', 'Hello'],
			'mid-text left alone'       => ['Hello <think>x</think> there', 'Hello <think>x</think> there'],
			'second block left alone'   => ['<think>a</think>One <think>b</think>', 'One <think>b</think>'],
			'unclosed'                  => ['<think>never ends', ''],
			'closing tag lookalike'     => ['<think>a</thin></think>Hi', 'Hi'],
			'other tag'                 => ['<p>Hello</p>', '<p>Hello</p>'],
			'think-like tag'            => ['<thinker>Hello</thinker>', '<thinker>Hello</thinker>'],
			'prefix of think'           => ['<thi', '<thi'],
			'whitespace then prefix'    => [" \n<thi", " \n<thi"],
			'whitespace only'           => ["  \n", "  \n"],
			'empty'                     => ['', ''],
			'empty block'               => ['<think></think>Answer', 'Answer'],
			'multibyte after block'     => ['<think>α</think>Καλημέρα', 'Καλημέρα'],
			'inner angle brackets'      => ['<think>if a < b </ thing></think>Done', 'Done'],
			'leading whitespace kept'   => ["  Hello", "  Hello"],
		];
	}

	#[DataProvider('cases')]
	public function testStrip(string $input, string $expected): void
	{
		$this->assertSame($expected, ReasoningStripper::strip($input));
	}

	#[DataProvider('cases')]
	public function testOneByteAtATime(string $input, string $expected): void
	{
		$stripper = new ReasoningStripper();
		$out      = '';

		foreach (str_split($input) as $byte)
		{
			$out .= $stripper->feed($byte);
		}

		$this->assertSame($expected, $out . $stripper->finish());
	}

	#[DataProvider('cases')]
	public function testRandomChunks(string $input, string $expected): void
	{
		mt_srand(1234);

		for ($i = 0; $i < 25; $i++)
		{
			$stripper = new ReasoningStripper();
			$out      = '';
			$offset   = 0;

			while ($offset < strlen($input))
			{
				$size   = mt_rand(1, 6);
				$out   .= $stripper->feed(substr($input, $offset, $size));
				$offset += $size;
			}

			$this->assertSame($expected, $out . $stripper->finish());
		}
	}
}
