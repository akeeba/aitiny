<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ExtrasSigner;
use PHPUnit\Framework\TestCase;

final class ExtrasSignerTest extends TestCase
{
	private const SECRET = 'site-secret-for-unit-tests';

	private const NOW = 1_800_000_000;

	public function testRoundTrip(): void
	{
		$signer = new ExtrasSigner(self::SECRET, 42, fn() => self::NOW);
		$token  = $signer->sign(ExtrasSigner::TYPE_FILE, '/var/www/images/foo.jpg');

		$this->assertSame(
			['type' => ExtrasSigner::TYPE_FILE, 'ref' => '/var/www/images/foo.jpg'],
			$signer->verify($token)
		);
	}

	public function testTokenDoesNotRevealTheReference(): void
	{
		$signer = new ExtrasSigner(self::SECRET, 42, fn() => self::NOW);
		$token  = $signer->sign(ExtrasSigner::TYPE_FILE, '/var/www/secret-folder/foo.jpg');

		$this->assertStringNotContainsString('secret-folder', $token);
		$this->assertStringNotContainsString('secret-folder', base64_decode(strtr(substr($token, 3), '-_', '+/')));
	}

	public function testTwoTokensForTheSameReferenceDiffer(): void
	{
		$signer = new ExtrasSigner(self::SECRET, 42, fn() => self::NOW);

		$this->assertNotSame(
			$signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/a.jpg'),
			$signer->sign(ExtrasSigner::TYPE_URL, 'https://example.com/a.jpg')
		);
	}

	public function testTamperedTokenIsRejected(): void
	{
		$signer = new ExtrasSigner(self::SECRET, 42, fn() => self::NOW);
		$token  = $signer->sign(ExtrasSigner::TYPE_FILE, '/var/www/images/foo.jpg');

		// Flip one character in the middle of the encrypted part.
		$pos      = intdiv(strlen($token), 2);
		$tampered = substr($token, 0, $pos) . ($token[$pos] === 'A' ? 'B' : 'A') . substr($token, $pos + 1);

		$this->assertNull($signer->verify($tampered));
	}

	public function testExpiredTokenIsRejected(): void
	{
		$now    = self::NOW;
		$signer = new ExtrasSigner(self::SECRET, 42, function () use (&$now) {
			return $now;
		});
		$token  = $signer->sign(ExtrasSigner::TYPE_FILE, '/var/www/images/foo.jpg');

		$now += ExtrasSigner::TTL - 1;
		$this->assertNotNull($signer->verify($token));

		$now += 2;
		$this->assertNull($signer->verify($token));
	}

	public function testTokenIssuedToAnotherUserIsRejected(): void
	{
		$token = (new ExtrasSigner(self::SECRET, 42, fn() => self::NOW))
			->sign(ExtrasSigner::TYPE_FILE, '/var/www/images/foo.jpg');

		$this->assertNull((new ExtrasSigner(self::SECRET, 43, fn() => self::NOW))->verify($token));
	}

	public function testTokenFromAnotherSiteIsRejected(): void
	{
		$token = (new ExtrasSigner(self::SECRET, 42, fn() => self::NOW))
			->sign(ExtrasSigner::TYPE_FILE, '/var/www/images/foo.jpg');

		$this->assertNull((new ExtrasSigner('another-secret', 42, fn() => self::NOW))->verify($token));
	}

	public static function garbage(): array
	{
		return [
			'empty'          => [''],
			'no prefix'      => ['abcdef'],
			'prefix only'    => ['v1.'],
			'not base64'     => ['v1.!!!!'],
			'too short'      => ['v1.' . rtrim(strtr(base64_encode('short'), '+/', '-_'), '=')],
			'raw path'       => ['/etc/passwd'],
			'raw media path' => ['images/foo.jpg'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('garbage')]
	public function testGarbageIsRejected(string $token): void
	{
		$this->assertNull((new ExtrasSigner(self::SECRET, 42, fn() => self::NOW))->verify($token));
	}

	public function testEmptySecretIsRefused(): void
	{
		$this->expectException(\RuntimeException::class);

		new ExtrasSigner('', 42);
	}
}
