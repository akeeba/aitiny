<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Library\ImageService;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;
use Akeeba\Plugin\System\AITiny\Library\ImageService\ImageServiceInterface;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\ImageServiceTestCase;

final class ImagenServiceTest extends ImageServiceTestCase
{
	private static function reply(): array
	{
		return ['predictions' => [['bytesBase64Encoded' => base64_encode(self::IMAGE)]]];
	}

	public function testTextToImageOnly(): void
	{
		$service = $this->makeImageService('Imagen');

		$this->assertTrue($service->hasCapability(ImageServiceInterface::CAP_TXT2IMG));
		$this->assertFalse($service->hasCapability(ImageServiceInterface::CAP_IMG2IMG));

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_NOCAP_IMG2IMG');

		$service->imageToImage('x', [self::pngBytes()]);
	}

	public function testModelLabelsAreTranslated(): void
	{
		$this->assertSame('PLG_SYSTEM_AITINY_CONFIG_IMAGE_MODEL_OPT_IMAGEN_4', $this->makeImageService('Imagen')->getModels()['imagen-4.0-generate-001']);
	}

	public function testPayload(): void
	{
		$service = $this->makeImageService('Imagen', ['model' => 'imagen-4.0-generate-001', 'size' => ImageSizeEnum::LARGE, 'aspectRatio' => AspectRatioEnum::SCREEN_PORTRAIT]);
		$service->fake->queue(self::reply());

		$this->assertSame(self::IMAGE, $service->textToImage('A red dot'));

		$this->assertSame('imagen-4.0-generate-001:predict', $service->fake->calls[0]['path']);
		$this->assertSame(
			['instances' => [['prompt' => 'A red dot']], 'parameters' => ['sampleCount' => 1, 'sampleImageSize' => '2K', 'aspectRatio' => '3:4', 'imageSize' => '2K']],
			$service->fake->lastPayload()
		);
	}

	public function testFastModelHasNoImageSizeAndUnsupportedRatioBecomesSquare(): void
	{
		$service = $this->makeImageService('Imagen', ['model' => 'imagen-4.0-fast-generate-001', 'aspectRatio' => AspectRatioEnum::CINEMASCOPE]);
		$service->fake->queue(self::reply());

		$service->textToImage('A red dot');

		$parameters = $service->fake->lastPayload()['parameters'];
		$this->assertArrayNotHasKey('imageSize', $parameters);
		$this->assertSame('1:1', $parameters['aspectRatio']);
	}

	public function testMissingPredictionThrows(): void
	{
		$service = $this->makeImageService('Imagen');
		$service->fake->queue(['predictions' => []]);

		$this->expectExceptionMessage('PLG_SYSTEM_AITINY_LIB_ERR_TXT2IMG_FAILED');

		$service->textToImage('A red dot');
	}
}
