<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIImageConfig;
use Akeeba\Plugin\System\AITiny\Library\ImageService\A1111\Service as A1111Service;
use Akeeba\Plugin\System\AITiny\Library\ImageService\Flux\Service as FluxService;
use Akeeba\Plugin\System\AITiny\Library\ImageService\Gemini\Service as GeminiService;
use Akeeba\Plugin\System\AITiny\Library\ImageService\Imagen\Service as ImagenService;
use Akeeba\Plugin\System\AITiny\Library\ImageService\Minimax\Service as MinimaxService;
use Akeeba\Plugin\System\AITiny\Library\ImageService\OpenAI\Service as OpenAIService;
use PHPUnit\Framework\TestCase;

/**
 * Base for image service tests. Builds the real service class with its HTTP seams replaced (RecordsImageHttp).
 */
abstract class ImageServiceTestCase extends TestCase
{
	use KnownBug;

	protected const IMAGE = "\x89PNG\r\n\x1a\nFAKE-IMAGE-BYTES";

	/**
	 * A private temporary directory for this test; services write their temporary files here.
	 */
	protected string $tempDir;

	protected function setUp(): void
	{
		$this->tempDir = sys_get_temp_dir() . '/aitiny_unit_' . bin2hex(random_bytes(6));
		mkdir($this->tempDir);
	}

	protected function tearDown(): void
	{
		foreach (scandir($this->tempDir) as $file)
		{
			if (is_file($this->tempDir . '/' . $file))
			{
				unlink($this->tempDir . '/' . $file);
			}
		}

		rmdir($this->tempDir);
	}

	protected function tempFiles(): array
	{
		return array_values(array_diff(scandir($this->tempDir), ['.', '..']));
	}

	protected function makeImageService(string $name, array $config = []): object
	{
		$config = new AIImageConfig(
			$config + [
				'apiKey'      => 'img-key',
				'model'       => '',
				'aspectRatio' => AspectRatioEnum::SQUARE,
				'size'        => ImageSizeEnum::SMALL,
			]
		);

		$service = match ($name)
		{
			'A1111'   => new class($config) extends A1111Service { use RecordsImageHttp; },
			'Flux'    => new class($config) extends FluxService { use RecordsImageHttp; },
			'Gemini'  => new class($config) extends GeminiService { use RecordsImageHttp; },
			'Imagen'  => new class($config) extends ImagenService { use RecordsImageHttp; },
			'Minimax' => new class($config) extends MinimaxService { use RecordsImageHttp; },
			'OpenAI'  => new class($config) extends OpenAIService { use RecordsImageHttp; },
		};

		$service->fake    = new FakeRequest();
		$service->tempDir = $this->tempDir;

		return $service;
	}

	protected static function pngBytes(int $width = 4, int $height = 4): string
	{
		$image = imagecreatetruecolor($width, $height);
		ob_start();
		imagepng($image);

		return ob_get_clean();
	}

	protected function call(object $object, string $method, mixed ...$args): mixed
	{
		return (new \ReflectionMethod($object, $method))->invoke($object, ...$args);
	}
}
