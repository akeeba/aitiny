<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\Helper;

use Akeeba\Plugin\System\AITiny\Library\Helper\ImageConversion;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\JoomlaMedia\MediaProviderHelper;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\KnownBug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Joomla\Component\Media\Administrator\Adapter\AdapterInterface;
use Joomla\Component\Media\Administrator\Provider\ProviderManager;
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
		$this->assertNull(ImageConversion::convertToImageFormat('definitely not an image', 'png', false));
	}

	/**
	 * Media URIs (local-images:/x.png) must resolve through their adapter, like media field values and URLs do.
	 */
	public function testNormaliseToUrlResolvesMediaUriThroughItsAdapter(): void
	{
		$this->useFakeMediaAdapter(sys_get_temp_dir());

		$normalise = self::privateStatic(ImageOperations::class, 'normaliseToUrl');

		$this->assertSame('http://localhost/images/aitiny/x.png', $normalise('local-images:/aitiny/x.png'));
	}

	public function testNormaliseToUrlResolvesMediaFieldUriThroughItsAdapter(): void
	{
		$this->useFakeMediaAdapter(sys_get_temp_dir());

		$normalise = self::privateStatic(ImageOperations::class, 'normaliseToUrl');

		$this->assertSame(
			'http://localhost/images/aitiny/x.png',
			$normalise('images/aitiny/x.png#joomlaImage://local-images/aitiny/x.png?width=2&height=2')
		);
	}

	/**
	 * The image generation cache looks generated images up by the Media URI makeMediaURI() returns.
	 */
	#[RequiresPhpExtension('gd')]
	public function testReadImageReadsMediaUri(): void
	{
		$root = sys_get_temp_dir() . '/aitiny-unit-' . bin2hex(random_bytes(4));
		mkdir($root . '/aitiny', 0777, true);
		$png = self::pngBytes();
		file_put_contents($root . '/aitiny/x.png', $png);

		try
		{
			$this->useFakeMediaAdapter($root);

			$this->assertSame($png, ImageOperations::readImage('local-images:/aitiny/x.png'));
		}
		finally
		{
			@unlink($root . '/aitiny/x.png');
			@rmdir($root . '/aitiny');
			@rmdir($root);
		}
	}

	/**
	 * Points ImageOperations at a MediaProviderHelper whose only adapter, local-images, serves files from $root as
	 * http://localhost/images/…
	 *
	 * The typed static property cannot be unset afterwards; no other test reads it, so the fake is left in place.
	 */
	private function useFakeMediaAdapter(string $root): void
	{
		$adapter = new class($root) implements AdapterInterface {
			public function __construct(private string $root) {}

			public function getFile(string $path = '/'): \stdClass
			{
				if (!is_file($this->root . $path))
				{
					throw new \RuntimeException('File not found: ' . $path);
				}

				return (object) ['path' => $path];
			}

			public function getResource(string $path)
			{
				return fopen($this->root . $path, 'rb');
			}

			public function getUrl(string $path): string
			{
				return 'http://localhost/images' . $path;
			}

			public function getAdapterName(): string
			{
				return 'images';
			}
		};

		$manager = new ProviderManager();
		$manager->addAdapter('local-images', $adapter);

		$reflection = new \ReflectionClass(MediaProviderHelper::class);
		$helper     = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('defaultAdapterName')->setValue($helper, 'local-images');
		$reflection->getProperty('providerManager')->setValue($helper, $manager);

		(new \ReflectionProperty(ImageOperations::class, 'mediaProviderHelper'))->setValue(null, $helper);
	}
}
