<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ToneOfVoiceTest extends TestCase
{
	public static function voiceKeys(): iterable
	{
		$voices = json_decode(file_get_contents(__DIR__ . '/../../../../plugins/system/aitiny/src/voices.json'), true);

		foreach (array_keys($voices) as $key)
		{
			if ($key !== 'none')
			{
				yield $key => [$key];
			}
		}
	}

	public function testNoneReturnsNull(): void
	{
		$this->assertNull(ToneOfVoice::getPrompt('none'));
		$this->assertNull(ToneOfVoice::getPrompt(''));
		$this->assertNull(ToneOfVoice::getPrompt('no-such-voice'));
	}

	public function testKnownVoiceStartsWithHeading(): void
	{
		$this->assertStringStartsWith("# Tone Of Voice Instructions\n\n- ", ToneOfVoice::getPrompt('concise'));
	}

	#[DataProvider('voiceKeys')]
	public function testEveryVoiceInJsonHasAPrompt(string $key): void
	{
		$prompt = ToneOfVoice::getPrompt($key);

		$this->assertIsString($prompt);
		$this->assertGreaterThan(strlen("# Tone Of Voice Instructions\n\n- "), strlen($prompt));
	}
}
