<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ImageConversion;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\KnownBug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class ImageOperationsTest extends TestCase
{
	use KnownBug;

	public static function pngBytes(): string
	{
		$image = imagecreatetruecolor(2, 2);
		ob_start();
		imagepng($image);

		return ob_get_clean();
	}

	public static function imageSignatures(): array
	{
		return [
			'png'  => ["\x89PNG\r\n\x1a\n" . str_repeat("\0", 8)],
			'jpeg' => ["\xFF\xD8\xFF\xE0" . str_repeat("\0", 8)],
			'webp' => ['RIFF' . "\0\0\0\0" . 'WEBPVP8 '],
			'gif'  => ['GIF89a' . str_repeat("\0", 8)],
		];
	}

	#[DataProvider('imageSignatures')]
	public function testIsValidImageAcceptsKnownSignatures(string $bytes): void
	{
		$this->assertTrue(ImageOperations::isValidImage($bytes));
	}

	public function testIsValidImageRejectsText(): void
	{
		$this->assertFalse(ImageOperations::isValidImage('<?php echo "hello"; ?>'));
		$this->assertFalse(ImageOperations::isValidImage("\x89PNG"));
	}

	#[RequiresPhpExtension('gd')]
	public function testValidateDataUriImageDecodes(): void
	{
		$png = self::pngBytes();

		$this->assertSame($png, ImageOperations::validateDataUriImage('data:image/png;base64,' . base64_encode($png)));
	}

	public static function badDataUris(): array
	{
		return [
			'not a data uri' => ['http://example.com/a.png'],
			'not base64'     => ['data:image/png,abcd'],
			'svg'            => ['data:image/svg+xml;base64,' . base64_encode('<svg/>')],
			'not an image'   => ['data:image/png;base64,' . base64_encode('<?php phpinfo();')],
		];
	}

	#[DataProvider('badDataUris')]
	public function testValidateDataUriImageRejects(string $uri): void
	{
		$this->expectException(\RuntimeException::class);

		ImageOperations::validateDataUriImage($uri);
	}

	public function testIsHostUnderSite(): void
	{
		$check = self::privateStatic(ImageOperations::class, 'isHostUnderSite');

		$this->assertTrue($check('Example.com', 'example.com'));
		$this->assertTrue($check('cdn.example.com', 'example.com'));
		$this->assertFalse($check('evilexample.com', 'example.com'));
		$this->assertFalse($check('example.com', ''));
	}

	public static function formats(): array
	{
		return [
			'png'  => ['png', "\x89PNG"],
			'jpg'  => ['jpg', "\xFF\xD8\xFF"],
			'webp' => ['webp', 'RIFF'],
		];
	}

	#[DataProvider('formats')]
	#[RequiresPhpExtension('gd')]
	public function testConvertToImageFormat(string $format, string $magic): void
	{
		$this->assertStringStartsWith($magic, ImageConversion::convertToImageFormat(self::pngBytes(), $format));
	}

	public function testGdInvalidDataWithThrowFalseReturnsNull(): void
	{
		$this->knownBug(45, 'GD conversion throws even when $throw is false');

		$this->assertNull(ImageConversion::convertToImageFormat('definitely not an image', 'png', false));
	}
}
